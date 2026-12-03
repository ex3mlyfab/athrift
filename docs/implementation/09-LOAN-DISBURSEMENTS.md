# 09 — Cash Loan Net Disbursements

Status: **implemented** (2026-11-28) — see TASK_LOG entry LD-01…LD-13.

Scope: net-upfront disbursement is **cash loans only**; itemized loans keep their
existing disbursement posting (goods, not cash). The executive registry and
member/executive interest-rate resolution apply to **all new loans**, because the
settings define the applicable rate before the loan type branches.

## Decisions locked with the product owner

| Question | Decision |
| --- | --- |
| Repayment after the flat interest is deducted | **Principal only.** The member receives `principal − flat interest − processing fee` and repays the principal over the tenure. Interest is recognised once, at disbursement. |
| What "completed" means | **The disbursement record.** It moves `prepared → completed` when the loan is disbursed. The loan itself stays `active` until fully repaid (unchanged). |
| Export format | **CSV (`.csv`)** served as `text/csv`, matching existing report exports; opens in Excel. No new dependency. |
| When the bank disbursement is prepared | **Automatically at approval.** Approving a cash loan creates a `prepared` disbursement record with the net amount; finance reviews/exports it and marks it paid. |
| What the configured rates do | Two cooperative settings (`loans.member_interest_rate`, `loans.executive_interest_rate`) **override** the loan product's `interest_rate` for new loans. The product rate is the fallback when a setting is blank. Existing loans keep their stored rate. |
| Who counts as an executive | A member with an executive record whose status is `active` **and** whose term covers today (`term_start_date ≤ today ≤ term_end_date`, or open-ended). Ended or expired terms fall back to the member rate. |
| Executive posts | One **active** post per member at a time. Posts are labels (with common suggestions in the UI); a term ends explicitly or automatically when its end date passes. |
| Which loans use the resolved rate | **All newly created loans** — portal cash and itemized applications, POS loan sales, and the admin CSV import. Only cash loans get the net-upfront treatment. |

Worked example — principal ₦12,000, flat rate 2%/month, 12 months, processing fee ₦500:

- Flat interest `= 12,000 × 2% × 12 = ₦2,880`
- Cash credited in the ledger `= 12,000 − 2,880 = ₦9,120`
- Net bank transfer `= 9,120 − 500 = ₦8,620`
- Member repays `12 × ₦1,000 = ₦12,000` principal; no interest in the schedule.

With an executive rate of 1%/month configured (same loan): flat interest `₦1,440`,
ledger cash credit `₦10,560`, net transfer `₦10,060`, same `₦12,000` principal repayment.
The member rate setting only applies when the applicant is **not** a current executive.
If both settings are blank, the product's own `interest_rate` is used.

## Current behaviour (verified)

- Portal application computes flat interest as
  `principal × rate / 100 × tenure` and sets `total_payable = balance = principal + interest`
  (`app/Http/Controllers/Portal/LoanController.php:113`).
- The rate always comes straight from `loan_products.interest_rate` in three places:
  portal application (`app/Http/Controllers/Portal/LoanController.php:113`), POS loan
  sales (`app/Commerce/OrderService.php:781`), and the admin CSV import
  (`app/Http/Controllers/Admin/LoanController.php:125`). There is no notion of an
  executive member and no cooperative-level rate setting.
- `LoanIssuanceService::generateRepaymentSchedule()` spreads that interest across
  installments (`app/Services/LoanIssuanceService.php:45`).
- `LoanDisbursementService::disburse()` posts the **full** principal to `cash.bank`,
  then posts the processing fee as a separate collected-fee journal
  (`app/Services/LoanDisbursementService.php:25`).
- Approval only flips status to `approved` (`app/Http/Controllers/Admin/LoanController.php:169`);
  there is no bank payout artefact and no disbursement history.
- No member bank-account fields exist anywhere (`member_profiles` has none); the exit
  flow captured its own payout columns. Loan applications therefore must capture them.
- Loan permissions are `loans.view|apply|approve|reject|disburse|repayments.record`
  (`database/seeders/RbacSeeder.php:53`).

## Target flow

1. **Apply (cash).** Member enters principal, tenure and the payout bank account
   (bank name, account name, 10-digit NUBAN). The server resolves the applicable flat
   rate — executive rate for a current executive, otherwise the member rate, otherwise
   the product rate — and the form previews gross principal, flat interest, processing
   fee and net payout. Server stores the resolved rate, the rate category, the flat
   interest, `total_payable = balance = principal`, and sets `interest_upfront`.
2. **Approve.** Admin approval creates one `loan_disbursements` row in `prepared`
   status, snapshotting gross, flat interest, fee, net amount and bank details.
3. **Prepare/export.** Finance opens **Loan Disbursements**, filters/sorts, and
   downloads the CSV for the bank.
4. **Disburse.** The existing disburse action posts the net cash journal, generates a
   principal-only schedule, and marks the disbursement record `completed`.
5. **Repay.** Admin-recorded repayments clear principal only; the loan completes when
   the balance reaches zero.

## Executive recognition and interest-rate resolution

### Executives are members, not admins

An executive post is a governance record, not an authentication role. Executives keep
`users.type = member` and use the portal; no `admin`-guard role is attached. This keeps
the dual-guard and admin-route permission invariants untouched.

### Executive registry — `executives` table

| Column | Type | Notes |
| --- | --- | --- |
| `id` | ulid PK | |
| `user_id` | foreignUlid, cascade delete | Must reference a `users.type = member` record. |
| `post` | string(80) | e.g. President, Vice President, Secretary, Treasurer, PRO, Auditor. UI offers a suggestion list; stored as a label. |
| `term_start_date` | date | Required. |
| `term_end_date` | date, nullable | Null means open-ended. This is the tenure indication. |
| `status` | string, default `active`, indexed | `active` \| `finished`. |
| `notes` | text nullable | Optional handover/context note. |
| timestamps | | |

Index `(user_id, status)`. One **active** post per member is enforced in the service
inside a transaction with a `lockForUpdate` on the member's executive rows (MySQL has no
partial unique index). Finished historical terms may repeat.

A member is a **current executive** when all of these hold:

- `status = active`
- `term_start_date <= today`
- `term_end_date` is null or `>= today`

The date check makes eligibility correct even before a status sync runs. A daily
command `executives:sync-status` marks active records whose `term_end_date` has passed
as `finished`, scheduled in `routes/console.php`. Ending a term early is an explicit
admin action that sets `term_end_date = today` and `status = finished`.

Admin surface:

- `App\Http\Controllers\Admin\ExecutiveController` — `index`, `store`, `update`,
  `endTerm`.
- Page `resources/js/pages/admin/executives/index.tsx`: search by member, filter by post
  and status, add/edit dialog (member, post, term dates), and **End term** action.
- Validation: member exists and is a member; post required; end date not before start;
  no second active post; a record whose end date is already past is saved as `finished`
  (historical record-keeping is allowed).
- `AdminLayout` nav: **Executives** → `/admin/executives`, permission
  `executives.view`.

### Rate settings

Two `cooperative_settings` keys, both nullable flat percentages per month (same
semantics as `loan_products.interest_rate`):

- `loans.member_interest_rate` — applied to members who are not current executives.
- `loans.executive_interest_rate` — applied to current executives.

The Settings page gains a **Loan Interest Rates** section (member rate, executive rate)
with helper text explaining the fallback. `SettingController::update` validates and
writes the two namespaced keys (same mapping pattern as the withdrawal fee); `edit`
exposes them to `resources/js/pages/admin/settings/edit.tsx`. Validation: numeric,
0–100, nullable. On the admin loan-product form, relabel `interest_rate` as the
**default/fallback rate** used only when the cooperative rates are blank. Existing
settings routes already require `settings.view` / `settings.edit`; no new rate
permission is needed. Blank settings change nothing until an admin fills them in.

### Resolver

`App\Services\LoanInterestRateResolver::resolve(User $member, LoanProduct $product)`
returns the rate plus a category:

1. Current executive **and** `loans.executive_interest_rate` set → that rate,
   category `executive`.
2. `loans.member_interest_rate` set → that rate, category `member`.
3. Otherwise `$product->interest_rate`, category `product` (legacy behaviour).

Integrate it everywhere a loan is created:

- Portal application (`Portal\LoanController::store`) — replaces the direct product rate.
- POS loan sale (`Commerce\OrderService::createLoanForSale`) — replaces the direct
  product rate; the member is already in scope.
- Admin CSV import (`Admin\LoanController::import`) — resolves per row's member.

Persist `interest_rate_category` (`product|member|executive`) on the loan for audit and
reporting. The resolved rate is already stored in `loans.interest_rate`; changing a
setting never rewrites an existing loan. The portal form receives the effective rate,
category and a display label from the server, but the server recomputes on submit —
client values are never trusted.

Rate resolution applies to itemized loans too; only the net-upfront deduction is
cash-specific. Per-post rates, retroactive rate changes and executive badges on the
member portal are out of scope.

## Data model

### 1. `loans` additions

| Column | Type | Notes |
| --- | --- | --- |
| `interest_upfront` | boolean, default `false` | Distinguishes the new cash model from grandfathered loans. Drives netting, schedule and journal shape. |
| `payout_bank_name` | string(100), nullable | Required at application for new cash loans. |
| `payout_account_name` | string(120), nullable | |
| `payout_account_number` | string(20), nullable | Validate `/^\d{10}$/`. |
| `interest_rate_category` | string(20), default `product` | `product` \| `member` \| `executive`; records which rate source was applied. |

`Loan` model: add to `$fillable`, cast `interest_upfront` to boolean, add
`disbursement(): HasOne`, and an `isUpfrontCash(): bool` helper.

The `executives` table is defined in the executive section above; it is independent of
the loan tables and is read through the rate resolver.

### 2. `loan_disbursements` (new)

| Column | Type | Notes |
| --- | --- | --- |
| `id` | ulid PK | |
| `loan_id` | foreignUlid, **unique**, cascade delete | One cash disbursement per loan. |
| `reference` | string(30), unique | `LD-{ULID}`. |
| `status` | string, default `prepared`, indexed | `prepared` \| `completed` only. |
| `gross_amount` | decimal(15,2) | Loan principal at approval. |
| `flat_interest` | decimal(15,2), default 0 | Deducted upfront. |
| `processing_fee` | decimal(15,2), default 0 | Snapshot of the product fee. |
| `net_amount` | decimal(15,2) | `gross − flat_interest − processing_fee`; what leaves the bank. |
| `bank_name` | string(100), nullable | Snapshot. |
| `account_name` | string(120), nullable | Snapshot. |
| `account_number` | string(20), nullable | Snapshot. |
| `prepared_by_id` | foreignUlid nullable, null on delete | |
| `prepared_at` | timestamp nullable | |
| `completed_by_id` | foreignUlid nullable, null on delete | |
| `completed_at` | timestamp nullable | |
| `notes` | text nullable | |

Index `(status, prepared_at)`. Add `LoanDisbursementFactory` (prepared cash state,
completed state) and relations `loan`, `preparedBy`, `completedBy`.

All money arithmetic goes through `Athrift\Shared\Domain\Money` (integer kobo);
interest kobo `= round(principalKobo × rate × tenure / 100)`. No floats in new code.

## Behaviour changes

### Portal application — `app/Http/Controllers/Portal/LoanController.php`

- Cash only: require `payout_bank_name`, `payout_account_name`, `payout_account_number`
  (10 digits) after the product type is resolved.
- Replace the product-rate lookup with `LoanInterestRateResolver::resolve($user, $product)`
  and persist both the rate and `interest_rate_category`.
- Compute flat interest in kobo and reject the request when
  `flat_interest + processing_fee >= principal` ("interest and fees must be less than
  the principal").
- Persist `interest_upfront = true`, `total_payable = balance = principal`, plus the
  three payout columns. Itemized path keeps today's totals and `interest_upfront = false`.
- `resources/js/pages/portal/loans/index.tsx`: capture the bank fields for cash
  products and render a live breakdown (applicable rate + category, gross, flat
  interest, fee, net payout); `portal/loans/show.tsx` shows the same breakdown and rate
  category for disbursed loans.

### POS loan sales and CSV import

- `Commerce\OrderService::createLoanForSale` calls the resolver with the sale member and
  the loan product instead of reading `$product->interest_rate` directly, and stores
  `interest_rate_category`. POS loan totals therefore reflect executive pricing.
- `Admin\LoanController::import` resolves per member per row. Imported loans remain the
  legacy `interest_upfront = false`, `active` records (bulk migration path); the backfill
  command supplies their disbursement history.

### Approval — `app/Http/Controllers/Admin/LoanController.php::approve`

Wrap in a transaction with `lockForUpdate` on the loan, re-check `pending`, then update
status/approver and call `LoanDisbursementService::prepareForApproval($loan, $admin)`.
Preparation is idempotent (`firstOrCreate` on `loan_id`), cash-upfront only, and fails
loudly if `net_amount <= 0`. Notification stays after commit. Success flash states that
a bank disbursement is ready. Rejection is unchanged (it can only happen while pending).

### Disbursement — `app/Services/LoanDisbursementService.php`

Re-check `approved` under a row lock, then inside one transaction:

1. Activate the loan / schedule (`LoanIssuanceService::activate`).
2. Post the disbursement journal:
   - **Upfront cash:** debit `loan.receivable` gross; credit `cash.bank`
     `gross − flat_interest`; credit `revenue.loan_interest` flat interest.
   - **Legacy cash (`interest_upfront = false`):** unchanged (credit `cash.bank` gross).
   - **Itemized:** unchanged (credit `revenue.sales` gross).
   Idempotency key stays `loan.disbursement:{loanId}`.
3. Processing fee journal unchanged (debit `cash.bank`, credit `revenue.fees`), so the
   combined cash movement equals the bank transfer (`gross − interest − fee`).
4. Mark the prepared disbursement `completed` with `completed_at` / `completed_by_id`.
   For legacy cash loans with no record, create a completed history row
   (`flat_interest = 0`, `net = gross − fee`, actors/dates from loan columns) so history
   is complete. Upfront cash with a missing record is a data-integrity error.

`LoanIssuanceService::generateRepaymentSchedule()`: when `interest_upfront` is true,
treat interest as `0` (principal-only installments, same rounding remainder rule).
Legacy/itemized loans are unchanged.

`LoanIssuanceService::rebuildRemainingSchedule()` re-spreads the balance over the unpaid
instalments when the balance changes outside a repayment — currently a loan-funded sale
return. Paid rows and due dates are kept, remaining scheduled interest
(`total_interest − paid interest`, zero when upfront) is preserved because a return
reduces principal only, and the last instalment absorbs the kobo remainder.

`LoanRepaymentService::settle()` also calls the rebuild after every receipt, so a row paid
out of order, or an unmatched partial amount (TSCC uploads), cannot leave the unpaid
instalments summing to more than the new balance; for the regular flat schedule the
re-spread reproduces the same amounts.

### Early payoff

`LoanRepaymentService::payOff($loan, $actor, $paymentMethod)` settles an active loan in one
receipt:

1. Lock the loan; a loan whose payoff row (`idempotency_key = loan.payoff:{loanId}`) already
   exists is a no-op, so retries are safe.
2. The amount is the full `loan.balance` with no early-settlement rebate — remaining
   scheduled interest included, since flat interest is contractual and recognised as it is
   paid. Pending instalments supply the interest split (capped at the balance);
   upfront-interest cash loans therefore post principal only.
3. A savings-funded payoff withdraws the balance first (key
   `loan.payoff.withdrawal:{loanId}:{account}`), then the single paid `Early payoff` row is
   written, every other unpaid row is deleted, and `settle()` posts the ledger and completes
   the loan.

Members cannot settle a loan themselves: `POST /portal/loans/{loan}/payoff`
(`portal.loans.payoff`) records a `loan.payoff.intent` activity with the balance and pending
instalment count, exactly like an instalment request. Only an admin holding
`loans.repayments.record` confirms via `POST /admin/loans/{loan}/payoff`
(`admin.loans.payoff`). The portal loan page shows the outstanding balance and a **Request
early payoff** action while the loan is active. The admin loans index exposes the matching
**Settle early** action for active loans with a positive balance through `can.payoff`; its
confirmation dialog shows the exact amount, explains that remaining scheduled interest is
included (upfront-interest cash loans are principal only), and requires a payment method.
Savings-funded settlement warns that the member's available savings must cover the full
balance, and server-side errors stay visible in the dialog.

`LoanRepaymentService` needs no change: with `interest_portion = 0` it credits only
`loan.receivable` and marks the loan `completed` at zero balance.

## Admin disbursement history

- New `App\Http\Controllers\Admin\LoanDisbursementController`:
  - `index` — `LoanDisbursement::with(['loan.user', 'preparedBy', 'completedBy'])`,
    filters, whitelisted sort, `paginate(...)->withQueryString()`, summary cards, and a
    `can.export` prop via `Gate::forUser($request->user('admin'))`.
  - `export` — same filtered/sorted query (not paginated), streamed CSV with columns:
    Reference, Loan ID, Member, Email, Bank, Account Name, Account Number, Gross,
    Flat Interest, Processing Fee, Net Payout, Status, Prepared By, Prepared At,
    Completed By, Completed At. Escape cells starting with `=`, `+`, `-`, `@` (CSV
    formula injection) since bank/account names are member input.
  - `updateBankDetails` — `PATCH`, only while `prepared`; re-validates the three fields
    and the NUBAN. Needed for legacy approved loans that predate the application
    requirement.
- Filters: `search` (reference, loan id, member name/email, bank, account number),
  `status`, `from`, `to` on `prepared_at`. Sort whitelist: `reference`, `gross_amount`,
  `flat_interest`, `processing_fee`, `net_amount`, `status`, `prepared_at`,
  `completed_at`. `perPage` capped at 100.
- New page `resources/js/pages/admin/loans/disbursements.tsx` using the existing
  TanStack `DataTable` pattern from `admin/loans/index.tsx`: filter bar, sortable
  headers, pagination, summary cards (prepared count/value, completed this month,
  lifetime net paid), row actions **Mark disbursed** (existing
  `POST /admin/loans/{loan}/disburse`) and **Edit bank details** for prepared rows.
  Export button goes through the named route with current filters.
- `AdminLayout` nav: add **Loan Disbursements** → `/admin/loans/disbursements`,
  permission `loans.disbursements.view`. Add a shortcut button on the loans index.

## Routes and permissions

Routes (inside the existing `admin/loans` group, **before** `/{loan}/...`):

```php
Route::get('/disbursements', [LoanDisbursementController::class, 'index'])
    ->name('disbursements.index')->middleware('can:loans.disbursements.view');
Route::get('/disbursements/export', [LoanDisbursementController::class, 'export'])
    ->name('disbursements.export')->middleware('can:loans.disbursements.export');
Route::patch('/disbursements/{disbursement}/bank-details', [LoanDisbursementController::class, 'updateBankDetails'])
    ->name('disbursements.bank-details')->middleware('can:loans.disburse');
```

Executive routes (new `admin/executives` group):

```php
Route::get('/executives', [ExecutiveController::class, 'index'])
    ->name('executives.index')->middleware('can:executives.view');
Route::post('/executives', [ExecutiveController::class, 'store'])
    ->name('executives.store')->middleware('can:executives.manage');
Route::patch('/executives/{executive}', [ExecutiveController::class, 'update'])
    ->name('executives.update')->middleware('can:executives.manage');
Route::post('/executives/{executive}/end-term', [ExecutiveController::class, 'endTerm'])
    ->name('executives.end-term')->middleware('can:executives.manage');
```

New permissions in `RbacSeeder::PERMISSIONS['loans']`:

| Permission | Label | admin | loan_officer | auditor |
| --- | --- | --- | --- | --- |
| `loans.disbursements.view` | View Loan Disbursements | yes | yes | yes |
| `loans.disbursements.export` | Export Loan Disbursements | yes | yes | yes |

`super_admin` receives all automatically. No separate "prepare" permission: preparation
is part of `loans.approve`, and completion stays behind `loans.disburse`.

New permissions in `RbacSeeder::PERMISSIONS['executives']`:

| Permission | Label | admin | loan_officer | auditor |
| --- | --- | --- | --- | --- |
| `executives.view` | View Executives | yes | yes | yes |
| `executives.manage` | Manage Executives | yes | no | no |

Rate settings reuse existing `settings.view` / `settings.edit` (currently super admin
only), so pricing changes stay with platform administrators. The existing structural
route-permission test covers all new routes because each carries `can:`.

## One-time backfill

New command `loans:backfill-disbursements` (`--dry-run`), chunked and idempotent:

- Cash loans with `disbursed_at` set and no record → completed row. `gross = principal`,
  `flat_interest = 0` (legacy loans paid full principal; their interest came through
  installments), fee = current product fee, `net = gross − fee` (floored at 0),
  actors/dates from `approved_by_id` / `approved_at` / `disbursed_at`.
- Skips loans that already have a record; reports created/skipped counts.
- Limitation to note in the log: historical fees use today's product fee because the
  fee was not snapshotted in the past.

## Task breakdown and acceptance criteria

| ID | Task | Acceptance |
| --- | --- | --- |
| LD-01 | Migrations, `LoanDisbursement` model/factory, `Loan` fields | `migrate` works; model relations/casts tested; factory states produce valid rows |
| LD-02 | Portal cash application: bank capture, kobo flat interest, principal-only totals, preview UI | Cash validation rejects missing/bad NUBAN and `interest + fee >= principal`; stored totals/flags correct; itemized unchanged |
| LD-03 | Approval prepares disbursement | Pending cash → `approved` + one `prepared` row with correct net; double approve does not duplicate; itemized creates none; legacy flag creates none |
| LD-04 | Net disbursement accounting, schedule, completion | 3-line journal for upfront cash, cash movement ties to net transfer; principal-only schedule; record `completed`; legacy and itemized journals unchanged; disbursement idempotent |
| LD-05 | Disbursement history page (filters, sort, pagination, nav) | Page renders with correct props; filters/sort/pagination behave; empty state; permission-gated nav |
| LD-06 | CSV export | Filtered/sorted rows exported, correct headers/filename, formula-injection escaped, unauthorized users get 403 |
| LD-07 | RBAC + routes | Seeder adds permissions to admin/loan_officer/auditor; every new route has `can:`; capability tests pass |
| LD-08 | Backfill command + deployment notes | Dry-run and real run idempotent; counts correct; TASK_LOG/deploy notes updated |
| LD-09 | Executive registry (migration, model, service, admin page, routes, permissions) | Member-only records with post, term dates and status; one active post per member; validation and permission matrix pass |
| LD-10 | Executive term lifecycle | End-term action sets finished + end date today; daily sync finishes expired terms; boundary tests at term end |
| LD-11 | Rate settings + resolver + integration | Settings persist nullable 0–100 rates; resolver picks executive → member → product; portal, POS and import all use it and store the category; existing loans unchanged |
| LD-12 | Executive and rate test coverage | Resolver, lifecycle, settings and application-rate tests green, including permission and boundary cases |
| LD-13 | Regression sweep | Pint, PHPStan level 7, `npm run types:check`, targeted then full Pest suite, `npm run build` |

## Test plan

New:

- `tests/Feature/LoanDisbursementTest.php`
  - cash application stores flat interest, `interest_upfront`, principal-only totals and bank fields
  - validation: missing bank fields, non-NUBAN, interest+fee ≥ principal
  - approval creates exactly one prepared record (net math, reference, snapshot)
  - itemized approval creates none; legacy cash approval creates none
  - disbursement journal: debit `1300` gross, credit `1000` net-of-interest, credit `4000` interest; fee journal unchanged
  - schedule is principal-only and sums to principal; repayment credits only `1300`; loan completes at zero
  - double approve / double disburse guarded (unique record, idempotency keys, status checks)
- `tests/Feature/LoanDisbursementIndexTest.php`
  - capability matrix for view/export/update/disburse, including auditor read-only
  - filters (search/status/date), whitelisted sort, pagination, per-page cap
  - CSV content, filename, header row, and formula-escape behaviour
  - bank-details update only while prepared, validated, blocked for completed rows
- `tests/Feature/BackfillLoanDisbursementsTest.php`
  - creates completed records for historical cash loans, skips existing, dry-run writes nothing
- `tests/Feature/ExecutiveManagementTest.php`
  - create/edit/end-term lifecycle; only members accepted; validation of dates and posts
  - one active post per member (second active blocked, historical finished allowed)
  - permission matrix: admin manages, loan officer/auditor view only, member guard blocked
  - `executives:sync-status` finishes expired terms and is idempotent; a term ending
    today still counts as current, tomorrow does not
- `tests/Feature/LoanInterestRateTest.php`
  - resolver order: current executive → executive rate; non-executive → member rate;
    blank settings → product rate; blank executive rate with member rate set →
    executive applicant falls back to member rate
  - portal cash and itemized applications store the resolved rate and category
  - POS loan sale and CSV import use the resolved rate
  - changing settings never rewrites existing loans; expired/finished executives get the
    member rate
  - settings validation rejects non-numeric and out-of-range rates

Updated: `LoanManagementTest`, `LoanPostingTest`, `AccountingInvariantsTest`,
`DashboardMetricsTest`, `PosLoanSaleTest` and any settings-page test where they assert
cash loan totals, the disbursement credit amount, schedule interest, or the
product-rate-only assumption. Existing fixtures keep `interest_upfront = false`, so
grandfathered behaviour remains the default in old tests.

Frontend verification: build, then exercise portal apply (cash + itemized), admin
approval, history filters/sort/pagination, export download, mark-disbursed, and bank
details edit in the browser at `https://athrift.test`. Also add an executive with a
current term, set both rates in Settings, confirm the executive application previews and
stores the executive rate, end the term, and confirm the next application falls back to
the member rate. Confirm the loan show page and admin index still render.

## Deployment

1. `php artisan migrate --force` (`loans` columns + `loan_disbursements` + `executives`).
2. `php artisan db:seed --class=RbacSeeder` (loan-disbursement and executive permissions).
3. `php artisan loans:backfill-disbursements` (after a `--dry-run`).
4. Ensure the scheduler runs (`schedule:run` every minute via cron) so
   `executives:sync-status` finishes expired terms daily.
5. Optionally set `loans.member_interest_rate` / `loans.executive_interest_rate` in
   Settings; leave blank to keep using product rates.
6. `npm run build` (new pages + Wayfinder actions; `resources/js/actions` is gitignored).
7. Assign the new permissions to any custom non-system roles manually, and populate the
   executive registry before relying on executive pricing.

Rollback caveat: dropping the tables/columns does not reverse journals already posted
under the new cash treatment; those entries remain immutable.

## Risks and non-goals

- **Revenue timing:** recognising flat interest at disbursement front-loads income. If
  accounting policy later requires unearned-interest deferral, credit a liability
  (`revenue.advance`) at disbursement and amortise on repayments — a separate decision.
- **Fee assumption:** the net formula assumes the processing fee is deducted from the
  transfer, matching today's cash movement. If fees are invoiced separately later,
  `net_amount` changes.
- **Rate governance:** settings override product rates for every new loan, so a
  misconfigured setting reprices all new lending. The application preview shows the rate
  and category, and the category is stored for audit; changes are never retroactive.
- **Executive data accuracy:** pricing depends on accurate term dates and posts. Expired
  terms fall back to the member rate at the next application even if the daily sync has
  not run. One active post per member is enforced in application code (MySQL has no
  partial unique index), inside a transaction.
- Bank names stay free text; there is no account-name verification (same limitation as
  EXIT-02).
- Non-goals: itemized loan netting, partial/tranche disbursements, changing the
  repayment collection flow, auto-sending bank files to a payment provider, per-post
  rates, executive portal badges, executive-specific loan limits, and retroactive
  repricing of existing loans.