# 03 — Accounting Core

Session tasks #3 (ACC-01..ACC-05) and #4 (ACC-06..ACC-12).

Read `01-AI-CONTEXT.md` §4–§6 first. This document defines the target engine and the
event catalogue that every financial module must use.

---

## 0. Current state (what is broken)

| Issue | Where |
| --- | --- |
| Two competing engines | `app/Services/AccountingService.php` and `src/Accounting/Application/Services/AccountingService.php` |
| Wrong account codes | `app/Services/AccountingService.php:44-45,95-97,175` — 1200 as Inventory, 2100 as AP, 4000 as Sales, 5000 as COGS |
| `balance_after` always 0 | `app/Services/AccountingService.php:65,78,118,131,146,159,197,210` and the `src/` engine |
| No fiscal periods, source links, idempotency, or reversal model | `journal_entries` migration |
| Reports include drafts/voided rows and cannot filter by period | `Admin\ReportingController` |
| Chart of accounts never seeded on install | `DatabaseSeeder` does not call `ChartOfAccountsSeeder` |
| Savings, loans, inventory, POS, uploads post nothing | Controllers/services mutate balances directly |

Target: **one engine, one chart, one event catalogue, no direct writes.**

```
Domain action (service/controller)
        │  DB::transaction
        ▼
  LedgerService::post(JournalPayload)
        │  validate + map purposes → accounts
        ▼
  journal_entries (status=posted, idempotency_key)
  ledger_lines   (debit/credit, balance_after, member_id)
        ▼
  Reports / reconciliation read posted rows only
```

---

## ACC-01 — Canonical chart of accounts + seeding

**Change.**

1. Extend the chart with the accounts the catalogue needs:
   `4500 Inventory Adjustments` (revenue) and `5600 Inventory Shrinkage` (expense).
   Keep every existing code stable — code is the public identifier.
2. Add columns to `accounts`: `normal_balance` (`debit|credit`, default derived from
   `type`) and `is_postable` (bool, default true). Control/parent accounts are
   `is_postable = false`.
3. Update `ChartOfAccountsSeeder` to set those columns, make it idempotent on `code`
   (it already uses `updateOrCreate`), and **call it from `DatabaseSeeder`** before
   `RbacSeeder` or immediately after.
4. Add a small admin guard: `AccountController` must refuse deactivating an account with
   posted lines, and refuse changing `type`.

**Acceptance.**

- `php artisan migrate:fresh --seed` yields 23+ accounts, all with `normal_balance`.
- No duplicate codes; codes are immutable once referenced.
- Accounting dashboard lists accounts ordered by code.

**Test.** `AccountingFoundationTest` — fresh seed count, normal balances match type,
`DatabaseSeeder` includes the chart.

---

## ACC-02 — Ledger schema upgrades

New migration(s). Never edit old migrations.

**`fiscal_periods`**

```php
$table->ulid('id')->primary();
$table->string('name')->unique();          // "2026-11"
$table->date('starts_on');
$table->date('ends_on');
$table->enum('status', ['open', 'closed'])->default('open');
$table->timestamp('closed_at')->nullable();
$table->foreignUlid('closed_by')->nullable()->constrained('users')->nullOnDelete();
$table->timestamps();
$table->unique(['starts_on', 'ends_on']);
```

**`account_mappings`**

```php
$table->ulid('id')->primary();
$table->string('purpose')->unique();       // see ACC-05 list
$table->foreignUlid('account_id')->constrained()->restrictOnDelete();
$table->timestamps();
```

**`journal_entries` (alter)**

- `nullableMorphs('source')` → `source_type`, `source_id`
- `string('idempotency_key')->nullable()->unique()`
- `foreignUlid('fiscal_period_id')->nullable()->constrained()->restrictOnDelete()`
- `foreignUlid('posted_by')->nullable()->constrained('users')->nullOnDelete()`
- `foreignUlid('reversal_of_id')->nullable()->constrained('journal_entries')->nullOnDelete()`
- `text('reversal_reason')->nullable()`
- extend `status` enum to `['draft', 'posted', 'reversed', 'voided']`

**`ledger_lines` (alter)**

- `foreignUlid('member_id')->nullable()->constrained('users')->nullOnDelete()` + index
- `string('memo')->nullable()`
- index `['account_id', 'id']` and `['journal_entry_id']`
- keep `type` + `amount` (the existing convention); do **not** rewrite history

**Backfill.** Existing entries: create one open fiscal period covering today; leave old
rows as-is (they are pre-ledger and excluded by the `posted` filter if status is draft).

**Acceptance.** Migrations run forward and back cleanly on SQLite and MySQL. No data loss
on rollback of the additive columns.

**Test.** Migration smoke test through `migrate:fresh`; schema assertions via
`Schema::hasColumns`.

---

## ACC-03 — `LedgerService` (the only writer)

Create `app/Accounting/LedgerService.php` and supporting classes:

```
app/Accounting/
  LedgerService.php
  JournalPayload.php        // DTO
  JournalLine.php           // DTO: purpose, type(debit|credit), amount, memberId, memo
  AccountMappingResolver.php
  Exceptions/
    UnbalancedJournalException.php
    ClosedPeriodException.php
    NonPostableAccountException.php
```

### Contract

```php
final class LedgerService
{
    /** Post a balanced entry; returns the existing entry when the idempotency key matches. */
    public function post(JournalPayload $payload): JournalEntry;

    /** Post the mirror-image entry; original becomes status=reversed. */
    public function reverse(JournalEntry $entry, string $reason, ?User $actor = null): JournalEntry;

    /** Balance for a mapping purpose as of a date (posted only). */
    public function balance(string $purpose, ?CarbonInterface $asOf = null): string;

    /** Member subledger balance for a purpose (posted only). */
    public function memberBalance(string $memberId, string $purpose): string;
}
```

### `JournalPayload`

Required: `date`, `memo`, `reference` (or generated), `lines` (≥ 2), `idempotencyKey`.
Optional: `source` (morph), `actorId`, `fiscalPeriodId` (resolved from date otherwise).

### Invariants enforced inside `post()`

1. Amounts are integer kobo or numeric strings; reject floats.
2. Each line resolves through `AccountMappingResolver` to an existing, active,
   `is_postable` account of the expected type.
3. `Σ debit === Σ credit`; otherwise `UnbalancedJournalException` and **no writes**.
4. The period containing `date` must exist and be `open`; otherwise `ClosedPeriodException`.
5. Idempotency: if `idempotency_key` exists, return that entry (do not duplicate).
6. All writes in one `DB::transaction`; lock each account row
   (`Account::whereKey(...)->lockForUpdate()`) while computing `balance_after`.
7. `balance_after` = previous line balance for that account **plus/minus** this line,
   signed by normal balance. Never 0.
8. `status = 'posted'`, `posted_at = now()`, `posted_by = actorId`.
9. Journal reference format: `JE-{YYYYMM}-{sequence}` generated under a lock or unique
   retry (catch duplicate-key and retry ≤ 3).

### `reverse()`

- Refuses entries that are draft or already reversed.
- Posts a new entry with type-swapped lines, `reversal_of_id`, reason, and a
  `REV-` reference; marks the original `reversed` inside the same transaction.
- Never deletes lines; no updates to amounts.

**Acceptance.** Unbalanced payload writes nothing. Replays are no-ops. Concurrent posts
to one account produce contiguous, correct `balance_after` values. Closed period rejects.

**Test.** `LedgerServiceTest` — balance, idempotency, closed period, non-postable account,
reversal, concurrent post (two sequential posts asserting running balances).

---

## ACC-04 — Remove the duplicate engine

**Change.**

- Delete `src/Accounting/Application/Services/AccountingService.php` after moving any
  unique helper into `app/Accounting/`.
- Rewrite `app/Services/AccountingService.php` as a **thin facade** that delegates to
  `LedgerService` (or delete it and update its callers). No direct
  `JournalEntry::create()` anywhere outside `LedgerService`.
- Add a static check to the test suite: grep for `JournalEntry::create(` and
  `LedgerLine::create(` in `app/` and fail if the file is not `LedgerService.php`.

**Acceptance.** One class writes journal entries. Existing accounting feature tests pass
after being updated to the new API.

**Test.** `ArchitectureTest` (Pest) asserting no direct creates outside the engine.

---

## ACC-05 — Account mappings replace hardcoded codes

**Purpose keys** (seed in `AccountMappingSeeder`, called from `DatabaseSeeder`):

| Purpose | Account |
| --- | --- |
| `cash.bank` | 1000 |
| `cash.petty` | 1100 |
| `receivable.members` | 1200 |
| `loan.receivable` | 1300 |
| `inventory` | 1400 |
| `payable.suppliers` | 2000 |
| `savings.control` | 2100 |
| `revenue.advance` | 2200 |
| `dividend.payable` | 2300 |
| `payable.members` | 2400 |
| `dividend.wht_payable` | 2500 |
| `equity.share_capital` | 3000 |
| `equity.retained` | 3100 |
| `equity.reserve` | 3200 |
| `revenue.loan_interest` | 4000 |
| `revenue.fees` | 4100 |
| `revenue.fines` | 4200 |
| `revenue.sales` | 4300 |
| `revenue.investment` | 4400 |
| `revenue.inventory_adjustment` | 4500 |
| `expense.admin` | 5000 |
| `expense.bank_charges` | 5100 |
| `expense.interest` | 5200 |
| `expense.cogs` | 5300 |
| `expense.bad_debt` | 5400 |
| `expense.software` | 5500 |
| `expense.inventory_shrinkage` | 5600 |

**Change.** All new code uses purposes, never numeric codes. `AccountMappingResolver`
throws a clear exception when a purpose is unmapped (fail closed, not "create account on
the fly" — the current engine's `getOrCreateAccount()` silently invents accounts).

**Acceptance.** No numeric account code appears in `app/` outside seeders and tests.
Unmapped purpose throws; it does not auto-create.

**Test.** `AccountMappingTest` — resolve all purposes; assert unmapped throws; grep-based
assertion for numeric codes in services.

---

## Event catalogue (ACC-06..ACC-10)

Every row is a balanced pair (or set). Amounts are in NGN decimal; all lines carry the
same `source` morph and idempotency key `event:source_id[:line-suffix]`.

### Savings — ACC-06

| Event | Debit | Credit | Trigger |
| --- | --- | --- | --- |
| `savings.deposit` | `cash.bank` | `savings.control` (member) | member/admin deposit recorded |
| `savings.withdrawal` | `savings.control` (member) | `cash.bank` | approved withdrawal |
| `savings.interest_credit` | `expense.interest` | `savings.control` (member) | interest run |
| `savings.recurring_debit` | `cash.bank` | `savings.control` (member) | recurring debit job |
| `savings.transfer_internal` | `savings.control` (from member) | `savings.control` (to member) | internal transfer |

Rules: after each posting, subledger check —
`SUM(posted savings.control lines where member_id = X, credit − debit)` must equal
`user_savings_accounts.balance` for that member.

### Membership exit — EXIT-01..03

| Event | Debit | Credit |
| --- | --- | --- |
| `membership.exit` | `savings.control` (member) | `revenue.fees` (exit fee), `payable.members` (member, net payout) |
| `share.refund` | `equity.share_capital` (member) | `payable.members` (member) |
| `membership.exit.payout` | `payable.members` (member) | `cash.bank` |
| `membership.exit.payout_reversal` | `cash.bank` | `payable.members` (member) |

Approval closes the savings accounts and recognises the payout as a liability, so cash is
not credited until finance confirms the bank transfer. The `exits` reconciliation module
requires the `payable.members` control to equal approved exits that are not yet paid
(`net_payout + share_refund` per request). A failed transfer is corrected by
`membership.exit.payout_reversal`, which mirrors the payout journal and returns the request
to `approved`; payout journals are keyed by attempt
(`membership.exit.payout:{id}` for the first, `:attempt` thereafter) so a retry after a
reversal posts its own cash movement instead of colliding with the original key.

### Loans — ACC-07

| Event | Debit | Credit |
| --- | --- | --- |
| `loan.disbursement` | `loan.receivable` | `cash.bank` |
| `loan.processing_fee` | `cash.bank` | `revenue.fees` (when collected) |
| `loan.repayment.principal` | `cash.bank` | `loan.receivable` |
| `loan.repayment.interest` | `cash.bank` | `revenue.loan_interest` |
| `loan.penalty` | `cash.bank` / `receivable.members` | `revenue.fines` |
| `loan.write_off` | `expense.bad_debt` | `loan.receivable` |
| `loan.recovery` | `cash.bank` | `expense.bad_debt` (credit) |

Split a repayment into principal + interest lines; the sum must equal cash received.
`loan.balance` must equal `loan.receivable` subledger for that member.

All repayment channels go through `LoanRepaymentService::repay/settle`. A TSCC salary
deduction is a cash receipt (`cash.bank`), not a savings movement; a savings-funded
repayment first posts the savings withdrawal (`savings.control` → `cash.bank`) and then the
standard repayment journal, so both subledgers move. A sale return on a loan-funded order
credits `loan.receivable`, records a paid principal-only `Sale return` repayment, and
re-spreads the unpaid instalments so the remaining schedule equals the loan balance.

After every settlement the pending instalments are re-spread onto the reduced balance, so
rows legitimately paid out of order (or receipts that matched no instalment) leave the
schedule summing to `loan.balance`. An early payoff
(`LoanRepaymentService::payOff`, `admin.loans.payoff`) collects the whole remaining balance
in one receipt with no early-settlement rebate — scheduled interest included, because flat
interest is contractual — posts it through the same `loan.repayment` journal keyed
`loan.repayment:{payoffId}`, and replaces
the unpaid instalments with one `loan.payoff:{loanId}` payoff row so the loan completes with
an empty schedule.

### Procurement / expenses — ACC-08

| Event | Debit | Credit |
| --- | --- | --- |
| `grn.received` | `inventory` | `payable.suppliers` |
| `supplier.payment` | `payable.suppliers` | `cash.bank` |
| `voucher.expense` | mapped expense purpose | `cash.bank` or `cash.petty` |
| `petty_cash.funding` | `cash.petty` | `cash.bank` |
| `petty_cash.expense` | mapped expense | `cash.petty` |
| `bill.received` | mapped expense / `inventory` | `payable.suppliers` |

GRN confirmation is the inventory recognition point (not the order). Bills without a GRN
post to expense directly only if the expense purpose is provided.

### Sales / POS — ACC-09

| Event | Debit | Credit |
| --- | --- | --- |
| `sale.cash` | `cash.bank` | `revenue.sales` + `revenue.delivery` |
| `sale.loan_funded` | `loan.receivable` | `revenue.sales` |
| `sale.credit_member` | `receivable.members` | `revenue.sales` |
| `sale.credit_settlement` | `cash.bank` | `receivable.members` |
| `sale.cogs` | `expense.cogs` | `inventory` (FIFO cost) |
| `sale.return` | `revenue.sales` / `revenue.delivery` | `cash.bank` / `receivable.members` / `loan.receivable` |
| `sale.return.inventory` | `inventory` | `expense.cogs` |

Cash sale + COGS are two entries (or one multi-line entry) with the same source id.
Delivery fees are recognised as `revenue.delivery` and reversed separately on refund.
Discounts are a reduction of `revenue.sales` (never a negative expense).

Every debit to `receivable.members` is mirrored in the `member_receivables` subledger —
credit sales, itemized loan fees, uncollected loan penalties and fines each get one row.
Cash settlements and credit-note returns are recorded in `member_receivable_allocations`.
Cash settlements apply first to the sale the money belongs to and then to the member's
oldest open charge; credit-note returns apply only to that sale's own row and are refused
when it is missing or has insufficient outstanding, so they can never settle unrelated
charges. A row flips to `settled` once fully allocated. This gives credit sales an
invoice-level AR ledger instead of an aggregate member balance. An approved return on an
unpaid credit sale also reduces that sale's pending `sale_payments` amount, so confirming
the payment collects only the remaining balance rather than over-crediting the register.
A credit sale may also be settled in instalments: each confirmed part payment posts its
own `credit.settlement` journal and allocation, and the pending `sale_payments` row keeps
the uncollected remainder until the final confirmation. Refunding or cancelling a
part-paid credit sale splits the reversal: the cash actually collected is credited back
to `cash.bank`, while only the uncollected remainder is credited to `receivable.members`
and allocated against the register, so neither the member nor the control account is
over-refunded. A credit-note return is capped at what the sale still owes (the
`member_receivables` outstanding less other requested returns), so a return can never
settle the member's unrelated charges; the cap is enforced again at approval, so a part
payment confirmed after the request blocks the return instead of spilling. A legacy
credit sale with no sale-specific register row has no safe return allocation and must be
reconciled before a credit-note return can be requested or approved; the previous
order-total-minus-payments fallback is not used.
A credit-sale return may be credited to member savings only after the sale is fully
paid; unpaid and part-paid returns must be credit notes against `receivable.members`,
so approval cannot create savings while clearing uncollected debt.
A refund that follows completed returns honours them: only the units still
out are restocked and only the order total less the amounts already credited moves on the
ledger, split the same way. Balances charged before the register existed are carried over by
`athrift:backfill-receivables`, which creates one idempotent `opening` receivable per member
for the gap between the per-member `receivable.members` control balance and the register, so
a migrated database reconciles from the first run. Re-running it tops up an existing
`opening` row by any gap that appeared later (a charge posted after the first backfill) and
reopens it when earlier settlement had already closed it, leaving `settled_amount`
untouched. A member whose register exceeds the control balance is still warned about and
needs a manual adjustment. Legacy credit sales whose sale-level rows are missing are then
rebuilt with `athrift:reconstruct-credit-sale-receivables`. The command is a dry run unless
`--apply` is supplied and can be limited to one sale with `--sale=<ulid>`. It derives the
charge and its settlements/returns from posted `receivable.members` journals, moves matching
existing allocations onto the new sale row, creates any missing allocations, and reduces
aggregate opening rows (or consumes an existing positive control gap) by the exact amount
being reclassified. It refuses reversed or unexpected journals, duplicate/over-allocated
sources, negative receivables, and any sale that cannot be reconstructed without breaking
the member's control balance. Apply mode preflights every selected sale before writing,
locks each sale/member/account while rechecking, verifies reconciliation inside the same
transaction, and appends a `member_receivable.reconstructed` activity entry. The safe
migration sequence is backfill, reconstruction dry run, reconstruction `--apply`, then
`athrift:reconcile receivables`; reruns are idempotent and the aggregate backfill does not
recreate amounts already reclassified.
Members can review the same charges and
part payments on the portal credit statement (`/portal/credit`), whose balance is read from
`member_receivables`. The statement and its PDF (`/portal/credit/statement`) accept optional
`from`/`to` sale-date bounds so a member can print just one period.

### Equity / other — ACC-10

| Event | Debit | Credit |
| --- | --- | --- |
| `share.purchase` | `cash.bank` | `equity.share_capital` |
| `share.refund` | `equity.share_capital` | `cash.bank` |
| `dividend.declared` | `equity.retained` | `dividend.payable` |
| `dividend.paid` | `dividend.payable` | `cash.bank` (net) + `dividend.wht_payable` (withheld) |
| `dividend.wht_remitted` | `dividend.wht_payable` | `cash.bank` |
| `fine.charged` | `receivable.members` / `cash.bank` | `revenue.fines` |
| `fine.savings` | `savings.control` | `revenue.fines` |
| `bank.charge` | `expense.bank_charges` | `cash.bank` |
| `inventory.shrinkage` | `expense.inventory_shrinkage` | `inventory` |
| `inventory.gain` | `inventory` | `revenue.inventory_adjustment` |
| `year_end.reserve` | `equity.retained` | `equity.reserve` |

The equity register (`10-EQUITY.md`) wraps these postings:

- `ShareService::purchase()` writes a positive `share_transactions` row (par value from
  `equity.share_par_value`, default ₦100) and posts `share.purchase` member-tagged.
  `ShareService::refund()` runs when a membership exit is approved: it returns the
  member's contributed capital (`Σ purchase − Σ refund`, not current par) and posts a
  separate `share.refund` journal, so savings payouts and share refunds are auditable
  independently. Exits pass the `payable.members` credit purpose, so the refund becomes
  part of the payout payable and cash is credited by `membership.exit.payout` when the
  transfer is confirmed.
- `DividendService::declare()` writes one `dividends` row plus `dividend_allocations`
  (largest-remainder, whole kobo) and posts `dividend.declared`; it snapshots
  `equity.dividend_wht_rate` (default 0) and each allocation's withholding.
  `payAllocation()` posts `dividend.paid` tagged to the member, paying net cash and
  accruing withheld tax to `dividend.wht_payable`; `remitWht()` clears that liability
  once every allocation is paid.
- `FineService::record()` posts `fine.charged` (cash) or `fine.savings`, which also writes
  a negative `fee` savings contribution and reduces the account balance so the savings
  subledger stays reconciled.

### Wiring rules

- Controllers/services call domain services; domain services call `LedgerService` inside
  the same transaction as the business write. Example: `SavingsService::deposit()` locks
  the account, writes `savings_contributions`, posts `savings.deposit`, commits.
- Jobs (`ProcessRecurringDebits`, TSCA/TSCC) use the same services; never raw inserts.
- Idempotency keys: `savings.deposit:{contribution_id}`,
  `loan.repayment:{repayment_id}`, `sale:{sale_id}:cogs`, etc.
- Never post from a model observer that cannot access the transaction; prefer explicit
  service calls so failures roll back together.

**Acceptance per module.**

- The business table and the journal entry are created in one transaction; injected
  failures roll both back.
- Replaying the job/request does not duplicate entries.
- Module tests assert the exact debit/credit purposes and amounts.

**Tests.** `SavingsPostingTest`, `LoanPostingTest`, `ProcurementPostingTest`,
`SalesPostingTest`, `EquityPostingTest`, `ShareRegisterTest`, `DividendTest`,
`FineTest`, plus `ProcessRecurringDebitsTest`.

---

## ACC-11 — Reports and period filtering

**Change.**

- Every query filters `journal_entries.status = 'posted'` via a relation scope
  (`LedgerLine::posted()`).
- `trialBalance`: optional `fiscal_period_id` or date range; show opening balance,
  period debits, period credits, closing balance per account; totals must match.
- `incomeStatement`: revenue − expenses for the period, with comparative previous period.
- `balanceSheet`: assets = liabilities + equity **as of** date, computed from opening
  balances + posted movements; include current-period net income in equity.
- `ledger`: per-account running balance using `balance_after`, with member filter for
  subledger accounts.
- Exports: CSV via `StreamedResponse`, gated by `reports.export`; exclude drafts.
- Cache report payloads per period and invalidate on `LedgerService::post/reverse`
  (tag or version key).

**Acceptance.** A draft entry never appears in any report. Trial balance debits equal
credits. Balance sheet balances. Date range boundaries are inclusive and timezone-safe
(`config('app.timezone')`).

**Test.** `AccountingReportsTest` with seeded posted + draft entries.

---

## ACC-12 — Reconciliation and period close

**Artisan commands.**

- `athrift:reconcile {module?}` — compares subledgers to control accounts:
  - savings: per-member subledger vs `user_savings_accounts.balance` vs `2100`
  - loans: `loans.balance` vs `1300`
  - inventory: sum(batch qty × unit cost) vs `1400`
  - dividends: pending allocations vs `2300`; withheld tax on paid allocations of
    dividends not yet remitted vs `2500` (`dividend.wht_payable`)
  - shares: purchases net of refunds vs `3000`
  - exits: approved unpaid `net_payout + share_refund` vs `2400` (`payable.members`)
  - receivables: per-member open `member_receivables` (`amount - settled_amount`) vs `1200`
  Emits a table of mismatches, writes an `activity_logs` entry for each, exits non-zero
  when mismatches exist. Scheduled nightly.
- `athrift:accounting:close {period}` — refuses if drafts exist, trial balance is
  unbalanced, or reconciliation fails; then sets period `closed`, posts the year-end
  closing entry (P&L → `equity.retained`) when closing a year, and opens the next period.
- `athrift:accounting:open {period}` — explicit reopen with `super_admin` only + audit.
- `savings:credit-interest {period?} {--dry-run}` — accrues one month of interest per
  active account from its plan's annual rate (`balance × rate% ÷ 12`), posting
  `savings.interest_credit` under `savings.interest:{period}:{account}`. Scheduled for the
  1st at 00:15; re-runs for the same period are idempotent.

**Acceptance.** Closing with a mismatch fails loudly and changes nothing. Re-running a
close is idempotent. Reopening is audited.

**Test.** `PeriodCloseTest` and `ReconciliationCommandTest` using artisan assertions;
`MemberReceivableTest` covers the AR register and its reconciliation.

---

## Implementation order (do not reorder)

1. ACC-01 → `migrate:fresh --seed` green.
2. ACC-02 → migrations + factories for `FiscalPeriod`, `AccountMapping`.
3. ACC-03 → engine + unit tests (no callers yet).
4. ACC-05 → mappings + seeder.
5. ACC-04 → delete duplicate engine, update existing tests.
6. ACC-06 → savings (highest user exposure).
7. ACC-07 → loans.
8. ACC-08 → procurement/expenses.
9. ACC-09 → sales (after MKT-04 defines the sale flow).
10. ACC-10 → equity/other.
11. ACC-11 → reports.
12. ACC-12 → close/reconcile.

## Definition of done for the accounting phase

- Every financial write path in `app/` reaches `LedgerService`; grep proves no exceptions.
- `athrift:reconcile` is clean on seeded demo data.
- Trial balance, balance sheet, and income statement tie out on the same dataset.
- No `balance_after = 0` remains; no float money remains in services.
- Reports and member statements show only posted movements.
