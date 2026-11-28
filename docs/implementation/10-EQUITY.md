# 10 — Equity Module (Shares, Dividends, Fines)

Status: **completed (Phase 1 + EQ-11)** (2026-11-28) — see TASK_LOG entries
EQ-01…EQ-10 and EQ-11.

Scope: Phase 1 makes the existing equity posting gateway reachable through registers,
admin screens, reconciliation and RBAC. EQ-11 adds the share-capital refund on
membership exit. Withholding tax, share transfers, and fines receivable/waivers remain
out of scope (Phase 2 and later).

## Decisions locked with the product owner

| Question | Decision |
| --- | --- |
| Share unit model | **Par-value whole shares.** One share costs `equity.share_par_value` (default ₦100). Members buy whole numbers of shares; the amount posted is `quantity × par value at purchase time`. |
| Dividend payout | **Cash only.** Declaring a dividend credits `dividend.payable`; paying an allocation debits it and credits `cash.bank`. |
| Exit refund of share capital | **Implemented (EQ-11).** Approving a membership exit refunds every remaining share at the member's contributed capital (cost basis), never at the current par value, and posts a separate `share.refund` journal. |
| Fines | **Core only.** Fines are recorded when collected (cash or savings). No receivable fines, no waivers, no write-offs. |
| Withholding tax on dividends | **Out of scope.** Gross dividend is posted and paid; WHT is a later module. |
| Dividend basis | Holdings as at the **basis date** (end of day), computed from the share register. |
| Pro-rata rounding | **Largest remainder** in integer kobo; the sum of allocations always equals the declared total. |

## Initial state (before Phase 1)

- `App\Services\EquityService` can post share purchases, dividend declarations/payments,
  fines, bank charges, inventory adjustments and reserve transfers, keyed by
  `event:reference` (`app/Services/EquityService.php:21`).
- Only the inventory methods are called (from `StockAdjustmentService`); shares,
  dividends, fines and reserve transfers are unreachable from any screen or route.
- No share register exists, so `equity.share_capital` can never be reconciled or
  explained member by member.
- `ReconciliationService::checkDividends()` always reports a mismatch when
  `dividend.payable` is non-zero because no dividend register exists
  (`app/Services/ReconciliationService.php:187`). `MODULES` covers savings, loans,
  inventory and dividends only (`app/Services/ReconciliationService.php:21`).
- No equity settings, permissions, routes or pages exist.

## Ledger accounts (already seeded)

| Purpose | Code | Use |
| --- | --- | --- |
| `cash.bank` | 1000 | Share purchase proceeds, dividend payouts, cash fines |
| `savings.control` | 2100 | Fines collected by savings deduction |
| `dividend.payable` | 2300 | Dividend liability between declaration and payment |
| `payable.members` | 2400 | Approved membership exits awaiting bank payout |
| `equity.share_capital` | 3000 | Share capital control (credit) |
| `equity.retained` | 3100 | Dividend declarations (debit) |
| `equity.reserve` | 3200 | Reserve transfers (year-end close) |
| `revenue.fines` | 4200 | Fine income |

No new accounts or mappings are required.

## Target flow

1. **Buy shares.** Admin records a member purchase: quantity × current par value. The
   register row and the `Dr cash.bank / Cr equity.share_capital` journal (member-tagged)
   are created in one transaction under the key `share.purchase:{reference}`.
2. **Declare a dividend.** Admin enters the financial year, basis date and total amount.
   The service computes holdings per member as at the basis date, allocates the amount
   pro rata (largest remainder), creates the dividend plus pending allocations, and posts
   `Dr equity.retained / Cr dividend.payable`. Key: `dividend.declared:{reference}`.
3. **Pay allocations.** Paying one allocation posts
   `Dr dividend.payable (member) / Cr cash.bank` under
   `dividend.paid:{allocationId}` and marks it paid; when every allocation is paid the
   dividend becomes `completed`. "Pay all pending" repeats this per member.
4. **Record a fine.** Admin records a fine against a member, choosing cash or savings.
   - Cash: `Dr cash.bank / Cr revenue.fines` (member-tagged).
   - Savings: lock the member's active savings account, assert sufficient balance,
     reduce it (recording a `fee` savings contribution for the statement without
     changing the savings balance twice), and post
     `Dr savings.control / Cr revenue.fines` (member-tagged).
5. **Reconcile.** `athrift:reconcile shares` compares the share register to `3000`;
   `athrift:reconcile dividends` compares pending allocations to `2300`.

## Data model

### 1. Setting — `equity.share_par_value`

`cooperative_settings` key, nullable numeric, default **100**. `SettingController` maps
the `share_par_value` form field to the dotted key (same pattern as the loan rates). A
blank value falls back to ₦100 so the module is usable immediately. Validation: numeric,
minimum 1, maximum 1,000,000.

### 2. `share_transactions` (new, append-only)

| Column | Type | Notes |
| --- | --- | --- |
| `id` | ulid PK | |
| `user_id` | foreignUlid, cascade delete | Member holding the shares. |
| `type` | string(20), indexed | `purchase` \| `refund`. |
| `quantity` | integer | Signed: `+n` purchase, `−n` refund. |
| `unit_price` | decimal(15,2) | Par value snapshotted at transaction time. |
| `amount` | decimal(15,2) | `abs(quantity) × unit_price`. Always positive; sign lives in `type`/`quantity`. |
| `reference` | string(40), unique | e.g. `SHT-{ULID}`. |
| `idempotency_key` | string, unique | Replays cannot double post. |
| `journal_entry_id` | foreignUlid nullable, null on delete | |
| `created_by_id` | foreignUlid nullable (users), null on delete | |
| `notes` | string(255) nullable | |
| timestamps | | |

Index `(user_id, created_at)`. Holdings at a date =
`SUM(quantity) WHERE created_at <= basis date`, floored at zero per member.

### 3. `dividends` (new)

| Column | Type | Notes |
| --- | --- | --- |
| `id` | ulid PK | |
| `reference` | string(40), unique | `DIV-{ULID}`. |
| `financial_year` | string(9), unique | e.g. `2026`. One declaration per year. |
| `basis_date` | date | Holdings date used for the allocation. |
| `total_amount` | decimal(15,2) | Declared amount. |
| `total_shares` | unsigned bigint | Shares outstanding at the basis date. |
| `status` | string(20), indexed | `declared` \| `completed`. |
| `declared_by_id` | foreignUlid nullable (users), null on delete | |
| `journal_entry_id` | foreignUlid nullable, null on delete | |
| `notes` | text nullable | |
| timestamps | | |

### 4. `dividend_allocations` (new)

| Column | Type | Notes |
| --- | --- | --- |
| `id` | ulid PK | |
| `dividend_id` | foreignUlid, cascade delete | |
| `user_id` | foreignUlid, cascade delete | |
| `shares_held` | unsigned bigint | Snapshot. |
| `amount` | decimal(15,2) | Pro-rata share, kobo-exact. |
| `status` | string(20), indexed | `pending` \| `paid`. |
| `paid_at` | timestamp nullable | |
| `journal_entry_id` | foreignUlid nullable, null on delete | |
| timestamps | | |

Unique `(dividend_id, user_id)`; index `(status, dividend_id)`.

### 5. `member_fines` (new)

| Column | Type | Notes |
| --- | --- | --- |
| `id` | ulid PK | |
| `user_id` | foreignUlid, cascade delete | |
| `reference` | string(40), unique | `FIN-{ULID}`; anchors the posting key. |
| `amount` | decimal(15,2) | |
| `reason` | string(255) | |
| `collected_via` | string(20) | `cash` \| `savings`. |
| `status` | string(20), default `recorded`, indexed | Only `recorded` in Phase 1. |
| `journal_entry_id` | foreignUlid nullable, null on delete | |
| `savings_account_id` | foreignUlid nullable, null on delete | Set when collected via savings. |
| `charged_by_id` | foreignUlid nullable (users), null on delete | |
| timestamps | | |

Index `(user_id, created_at)`.

All models use `HasUlids`, `HasFactory`, explicit `$fillable`, and casts
(`quantity` integer, `basis_date` date, `paid_at` datetime, money as decimal strings).
Factories provide a `refund()` share state, a `completed()` dividend state with
allocations, and cash/savings fine states.

## Posting rules

| Event | Debit | Credit | Member tag | Idempotency key |
| --- | --- | --- | --- | --- |
| Share purchase | `cash.bank` | `equity.share_capital` | both lines | `share.purchase:{reference}` |
| Share refund (exit) | `equity.share_capital` | `cash.bank` | both lines | `share.refund:{exitRequestId}` |
| Dividend declared | `equity.retained` | `dividend.payable` | none | `dividend.declared:{reference}` |
| Dividend allocation paid | `dividend.payable` | `cash.bank` | debit line | `dividend.paid:{allocationId}` |
| Fine (cash) | `cash.bank` | `revenue.fines` | both lines | `fine.charged:{reference}` |
| Fine (savings) | `savings.control` | `revenue.fines` | both lines | `fine.savings:{fineId}` |

`EquityService` gains a `JournalEntry` return on every method (existing callers ignore
it), a `payDividendTo(string $memberId, ...)` method for member-tagged payable debits,
and a `collectFineFromSavings(string $memberId, ...)` method. Existing method signatures
and keys are unchanged, so `EquityPostingTest` keeps passing.

## Services

### `ShareService`

- `parValue(): float` — reads `equity.share_par_value`, falls back to 100, rejects ≤ 0.
- `purchase(User $member, int $quantity, User $admin, ?string $note = null): ShareTransaction`
  — transaction: lock member's rows, validate member active, quantity ≥ 1, create the
  register row, post the journal, store `journal_entry_id`, write an `ActivityLog`
  (`equity.shares.purchased`). Reference `SHT-{ULID}`.
- `refundable(User $member): array{shares: int, kobo: int}` — remaining holdings and the
  member's contributed capital: `Σ purchase.amount − Σ refund.amount` in kobo (both
  floored at zero). Cost basis, not current par value, so a par increase never
  over-refunds.
- `refund(User $member, User $admin, string $idempotencyKey, ?string $note = null, string $creditPurpose = 'cash.bank'): ?ShareTransaction`
  — transaction: lock the member, return the existing refund row when the key already
  exists, otherwise refuse when nothing is refundable. Creates a `refund` row with
  `quantity = −shares`, `amount = contributed kobo`, posts `refundShares` against the
  given credit purpose, stores `journal_entry_id`, logs `equity.shares.refunded`.
- `holdings(User $member, ?CarbonInterface $asOf = null): int` — `SUM(quantity)`.
- `holdingsByMember(?CarbonInterface $asOf): array<string,int>` — positive holdings only.

### Membership exit integration (EQ-11)

- `MembershipExitService` depends on `ShareService`. `preview()` and `submit()` snapshot
  `share_quantity` and `share_refund`; `total_payout = net savings + share refund`, and a
  member with no savings but share capital can still apply.
- `approve()` recomputes the refundable amount, refunds shares with the deterministic key
  `share.refund:{exitRequestId}`, and stores `share_transaction_id`. The share journal
  credits `payable.members` (not cash), and the savings payout journal is only posted when
  savings remain, so a share-only exit posts a single approval journal.
- `confirmPayout()` (EXIT-03) posts `membership.exit.payout`: one
  `Dr payable.members / Cr cash.bank` for `net_payout + share_refund`, keyed
  `membership.exit.payout:{exitRequestId}`, then sets `status = paid` with `paid_by_id`,
  `paid_at` and an optional bank `payout_reference`. Re-confirming is a no-op.
- `membership_exit_requests` gains `share_quantity`, `share_refund`,
  `share_transaction_id` (null on delete), plus `payout_reference`, `paid_by_id`, `paid_at`.
  Double approval is idempotent: the early `approved` return plus the unique refund key
  produce exactly one refund row and journal.
- The `exits` reconciliation module requires `payable.members` to equal approved, unpaid
  requests.

### `DividendService`

- `declare(string $financialYear, CarbonInterface $basisDate, float $amount, User $admin, ?string $notes): Dividend`
  — validations: unique year, amount > 0, total shares > 0, amount kobo ≥ number of
  holders (so nobody is allocated ₦0 by rounding alone); allocates with the largest
  remainder; persists dividend + allocations; posts the declaration journal; logs
  `equity.dividend.declared`. All inside one DB transaction.
- `payAllocation(DividendAllocation $allocation, User $admin): DividendAllocation` —
  lock; only `pending`; post `payDividendTo`; mark paid; complete the dividend when no
  pending allocations remain; log `equity.dividend.paid`.
- `payPending(Dividend $dividend, User $admin): int` — pays every pending allocation,
  returns the count.

Allocation algorithm (integer kobo):

```text
totalKobo = round(amount * 100)
base_i    = intdiv(totalKobo * shares_i, totalShares)
rem_i     = (totalKobo * shares_i) % totalShares
leftover  = totalKobo - Σ base_i
add 1 kobo to the `leftover` holders with the highest remainder (tie: lowest user id)
```

Zero-amount allocations are skipped (no row), so a member with dust holdings cannot
create a ₦0 payable.

### `FineService`

- `record(User $member, float $amount, string $reason, string $channel, User $admin): MemberFine`
  — validates amount > 0, reason non-blank, channel `cash|savings`, member exists.
  - Cash: post `chargeFine(..., collected: true)` with reference `FIN-{ULID}`.
  - Savings: transaction locks the member's active savings account (highest balance
    first), asserts balance ≥ amount, records a `fee` savings contribution, decrements
    the account balance, posts `collectFineFromSavings`, stores `savings_account_id`.
  - Logs `equity.fine.recorded`; stores `journal_entry_id`.

### `EquityService` changes

- Every public method returns the posted `JournalEntry` instead of `void`.
- `payDividendTo(string $memberId, float $amount, string $reference, ?string $key = null): JournalEntry`
  — debit `dividend.payable` is member-tagged; credit cash untagged.
- `collectFineFromSavings(string $memberId, float $amount, string $reference, ?string $key = null): JournalEntry`
  — debit `savings.control` and credit `revenue.fines`, both member-tagged.

## Reconciliation

- Add `shares` to `ReconciliationService::MODULES`.
- `checkShares()`: expected = `Σ purchase.amount − Σ refund.amount` from
  `share_transactions`; actual = `balance('equity.share_capital')`. Report subject
  `control` when they differ.
- Rewrite `checkDividends()`: expected = `Σ dividend_allocations.amount WHERE status = pending`;
  actual = `balance('dividend.payable')`. Message names the pending register.
- Update the reconcile command help text and `03-ACCOUNTING-CORE.md` module list.
- Existing tests that expected dividends to always mismatch are updated to seed or
  expect the register-based comparison (a payable with no register still mismatches,
  because expected is 0).

## Routes, controllers and permissions

New `admin/equity` group in `routes/admin.php`:

```php
Route::get('/equity', [EquityController::class, 'index'])->name('equity.index')
    ->middleware('can:equity.view');
Route::get('/equity/shares', [ShareController::class, 'index'])->name('equity.shares.index')
    ->middleware('can:equity.view');
Route::post('/equity/shares', [ShareController::class, 'store'])->name('equity.shares.store')
    ->middleware('can:equity.shares.manage');
Route::get('/equity/dividends', [DividendController::class, 'index'])->name('equity.dividends.index')
    ->middleware('can:equity.view');
Route::post('/equity/dividends', [DividendController::class, 'store'])->name('equity.dividends.store')
    ->middleware('can:equity.dividends.manage');
Route::get('/equity/dividends/{dividend}', [DividendController::class, 'show'])->name('equity.dividends.show')
    ->middleware('can:equity.view');
Route::post('/equity/dividends/{dividend}/allocations/{allocation}/pay', [DividendController::class, 'payAllocation'])
    ->name('equity.dividends.allocations.pay')->middleware('can:equity.dividends.manage');
Route::post('/equity/dividends/{dividend}/pay-pending', [DividendController::class, 'payPending'])
    ->name('equity.dividends.pay-pending')->middleware('can:equity.dividends.manage');
Route::get('/equity/fines', [FineController::class, 'index'])->name('equity.fines.index')
    ->middleware('can:equity.view');
Route::post('/equity/fines', [FineController::class, 'store'])->name('equity.fines.store')
    ->middleware('can:equity.fines.manage');
```

Permissions in `RbacSeeder::PERMISSIONS['equity']`:

| Permission | Label | admin | auditor | loan_officer |
| --- | --- | --- | --- | --- |
| `equity.view` | View Equity | yes | yes | no |
| `equity.shares.manage` | Manage Share Transactions | yes | no | no |
| `equity.dividends.manage` | Manage Dividends | yes | no | no |
| `equity.fines.manage` | Record Fines | yes | no | no |

Super admin receives all automatically. Every route carries `can:` so the structural
route-permission test covers it.

Controllers follow `ExecutiveController`: validated Form Requests or inline validation,
`DomainException` → `back()->withErrors(['error' => ...])`, `ActivityLog` through the
services, pagination with `withQueryString()`.

## UI

- `admin/equity/index.tsx` — balance cards for share capital, retained earnings, reserves
  and dividend payable (from `LedgerService`), holdings summary, links to the three
  registers. Deferred-free; a few aggregate queries.
- `admin/equity/shares.tsx` — register table (member, type, quantity, unit price, amount,
  reference, date), member search, summary (total shares outstanding, share capital), and
  a **Record purchase** dialog (member picker, quantity, live amount preview at current
  par value, note).
- `admin/equity/dividends/index.tsx` — declarations table (year, basis date, total,
  shares, status, paid/pending counts) plus a **Declare dividend** dialog.
- `admin/equity/dividends/show.tsx` — allocation table (member, shares, amount, status,
  paid at), **Pay** per pending row and **Pay all pending**, with an allocation summary.
- `admin/equity/fines.tsx` — fines register with member search, channel filter, totals,
  and a **Record fine** dialog (member, amount, reason, channel; savings shows the
  available balance after selection).
- `AdminLayout` nav: **Equity** under Accounting (shares, dividends, fines), gated by
  `equity.view`.
- Settings page: **Equity** section with share par value and helper text.

All pages use the existing vibrant design system (`vibrant-ui`), TanStack `DataTable`
patterns from `admin/loans/index.tsx`, and Wayfinder actions.

## Tests

- `ShareServiceTest` / feature `ShareRegisterTest`
  - purchase posts member-tagged `Dr 1000 / Cr 3000`; unit price snapshots the setting;
    quantity below 1 and exited members rejected; replay with same reference is
    idempotent; holdings and register totals correct.
- `DividendTest`
  - declaration allocates pro rata with largest remainder (sum equals total, kobo-exact
    across 3+ members with awkward ratios); zero-holding members get nothing; duplicate
    year rejected; zero total shares rejected.
  - declaration posts `Dr 3100 / Cr 2300`; pay posts member-tagged `Dr 2300 / Cr 1000`;
    allocation cannot be paid twice; dividend completes when all are paid;
    `payPending` pays remaining rows only.
  - permissions: auditor can view but not declare/pay; admin can; member guard blocked.
- `FineTest`
  - cash fine posts `Dr 1000 / Cr 4200`; savings fine decrements the account, posts
    `Dr 2100 / Cr 4200`, and keeps savings reconciliation aligned; insufficient balance
    rejected; validation for amount/reason/channel.
- `EquityReconciliationTest`
  - clean register reconciles for shares and dividends; tampering either control account
    produces a mismatch; `athrift:reconcile` exit code reflects both modules.
- Settings persistence test for `equity.share_par_value` (blank falls back to 100).
- Existing `EquityPostingTest`, reconciliation command tests and route-permission tests
  updated where they assume dividend mismatches or a fixed module list.

## Task breakdown and acceptance criteria

| ID | Task | Acceptance |
| --- | --- | --- |
| EQ-01 | Migrations, models, factories, setting | `migrate` works; factories produce valid rows; par value persists/falls back |
| EQ-02 | EquityService return types + new methods | Existing posting tests green; new methods post the documented journals |
| EQ-03 | ShareService + register page | Purchase posts and registers; idempotent; holdings correct |
| EQ-04 | DividendService + declaration page | Kobo-exact allocation; declaration journal; duplicate year rejected |
| EQ-05 | Dividend allocation page + payments | Per-row and bulk payment post correctly; double pay blocked; completion |
| EQ-06 | FineService + fines page | Cash and savings channels post correctly; savings balance/reconciliation intact |
| EQ-07 | Equity dashboard page + nav + settings | Balances render; nav gated by permission; setting editable |
| EQ-08 | Reconciliation shares/dividends + command text | Registers reconcile; mismatches surface with non-zero exit |
| EQ-09 | RBAC + routes | Seeder matrix correct; every route has `can:` |
| EQ-10 | Tests, docs, regression sweep | New tests green; full suite, PHPStan 7, Pint, `types:check`, `build` clean |
| EQ-11 | Share refund on membership exit | Exit refunds contributed capital (cost basis) via a separate `share.refund` journal; share-only exits work; double approval refunds once; portal and admin show the refund and total payout |

## Deployment

1. `php artisan migrate --force` (four new tables).
2. `php artisan db:seed --class=RbacSeeder` (equity permissions).
3. Optionally set `equity.share_par_value` in Settings; blank uses ₦100.
4. `npm run build` (new pages plus Wayfinder actions).
5. Run `php artisan athrift:reconcile shares` and `dividends` after importing historical
   share capital; a pre-existing `3000`/`2300` balance with no register will be reported
   until opening register rows are entered.

Rollback caveat: dropping the tables does not reverse journals already posted; they
remain immutable.

## Risks and non-goals

- **Opening balances:** historical share capital with no register shows as a
  reconciliation mismatch. The module does not invent opening rows.
- **Par value changes:** changing the setting only affects new purchases; existing
  transactions keep their snapshotted unit price. Holdings are share counts, so a par
  change does not revalue capital.
- **Dividend basis:** holdings are derived from register `created_at`; backdated rows
  entered after a declaration do not change that declaration.
- **Savings fines** bypass `SavingsService::withdraw` because money does not leave the
  society; the account balance and `savings.control` are updated in the same transaction
  and the statement records a `fee` contribution.
- **Exit refunds at cost basis:** a member is refunded `Σ purchase − Σ refund`, not
  holdings × current par. A later par increase therefore does not over-refund capital,
  and a par decrease does not under-refund it.
- Non-goals (Phase 2+): share transfers between members, WHT,
  dividends payable by bank file, fines receivable/waivers/installments, revaluation,
  per-post share entitlements.