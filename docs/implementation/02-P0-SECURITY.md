# 02 — P0 Security and Money-Flow Lockdown

Tasks SEC-01..SEC-16. Complete these before accounting integration.

> Session task #1 = SEC-01..SEC-10. Session task #2 = SEC-11..SEC-16.

---

## SEC-01 — Gate every admin route with a capability

**Problem.** `routes/admin.php` protects the whole group with `auth:admin` +
`AdminGuard`, but several sub-groups have **no capability check**. Any logged-in admin —
including one holding only `members.view` — can manage roles, edit cooperative settings,
post journal entries, manage suppliers, and read every financial report.

**Files.** `routes/admin.php` (RBAC group ~72–81; members ~86–90; settings ~95–96;
accounting ~101–111; reports ~116–121; dashboard ~66).

**Change.** Add `can:` middleware per route/group, using the already-seeded permissions:

| Area | Middleware |
| --- | --- |
| Dashboard | `can:reports.view` |
| RBAC group | `can:rbac.roles.manage` (`permissions.index` → `rbac.permissions.view`) |
| Members | `can:members.view` (store → `members.create`, verifyKyc → `members.kyc.verify`, import → `members.create`) |
| Settings | `can:settings.view` (update → `settings.edit`) |
| Accounting dashboard | `can:accounting.dashboard.view` |
| Journals | `can:accounting.journals.view` (write methods → `accounting.journals.manage`) |
| Accounts | `can:accounting.accounts.manage` |
| Suppliers | `can:accounting.suppliers.manage` |
| Vouchers | `can:accounting.vouchers.manage` |
| Bills | `can:accounting.bills.view` / `accounting.bills.manage` |
| Petty cash | `can:accounting.petty-cash.view` / `accounting.petty-cash.manage` |
| Ledger | `can:accounting.ledger.view` |
| Reports | `can:reports.financial` (export → `reports.export`) |
| Logout / dashboard redirect | no capability (any authenticated admin) |

**Acceptance.**

- Every route inside the authenticated admin group has either a `can:`/`permission:`
  middleware or is listed in an explicit allowlist comment (`logout`, `/` redirect).
- A non-super-admin with a narrow role gets `403` on every gated route.

**Test.** `tests/Feature/AdminAuthorizationTest.php` — data-driven over a
`routes/admin.php` route list; create a member-role admin and assert 403 on RBAC,
settings, accounting, and reports; assert 200 on `admin.dashboard` only if the role
has `reports.view`.

---

## SEC-02 — Remove POS and stock routes from the member guard

**Problem.** `routes/web.php:11-17` registers `/commerce/pos`, `/commerce/pos/checkout`,
and `/commerce/stock` behind plain `auth`. `auth` resolves the **member** guard, so any
logged-in member can open the POS and create sales. Admin commerce routes already exist
and are correctly gated in `routes/admin.php`.

**Files.** `routes/web.php:11-17`; `app/Http/Controllers/Commerce/POSController.php`;
`app/Http/Controllers/Commerce/StockLevelController.php`.

**Change.**

1. Delete the `/commerce/*` group from `routes/web.php`.
2. Move POS routes into the gated commerce group in `routes/admin.php`:
   `GET /admin/commerce/pos` → `can:commerce.sales.process`,
   `POST /admin/commerce/pos/checkout` → `can:commerce.sales.process`.
   Reuse the existing `admin.commerce.pos` name if the page component is the same;
   otherwise rename to `admin.commerce.pos.checkout`.
3. Drop the separate stock route — `admin.commerce.inventory` already shows stock.
4. Update the Inertia page and Wayfinder imports to the new route names.

**Acceptance.** No commerce route is reachable with the member guard. Members get 404/403
depending on entry point; admins with `commerce.sales.process` reach the POS.

**Test.** `AdminAuthorizationTest`: `actingAs($member)` GET `/commerce/pos` → 404;
`actingAs($adminWithPermission, 'admin')` GET `/admin/commerce/pos` → 200;
admin without permission → 403.

---

## SEC-03 — Fix `ForcePasswordChange` (500 on first login)

**Problem.** `app/Http/Middleware/ForcePasswordChange.php:22-25` redirects to
`route('password.change')` and allow-lists `'password.change'`. The real route is
`portal.password.change` (`routes/portal.php:47` inside `->name('portal.')`). Any user
with `requires_password_change = true` — every imported member and TSCC-created admin —
hits `RouteNotFoundException` on their next request. It also uses `Auth::user()`
(default guard), so it never sees an admin session, and it would redirect admins to a
portal route.

**Change.**

- Resolve the current user per guard: `Auth::guard('admin')->user() ?? Auth::guard('web')->user()`.
- Allow-list both `portal.password.change` and `portal.password.change.store`, plus both
  logout route names.
- Redirect admins with a forced change to the **admin** change-password screen if one
  exists; otherwise explicitly defer admin forced changes until the admin screen exists
  (document the choice in the task log). Do not send an admin to `/portal/*`.
- Skip the middleware when `$request->route() === null` (e.g. 404s) to avoid null deref.

**Acceptance.** A member with the flag can reach `/portal/force-password-change`,
submit, and is released on all other portal routes. No 500s. Admin sessions are unaffected.

**Test.** `tests/Feature/ForcePasswordChangeTest.php` — flag user logs in, requests
`/portal/dashboard` → redirect to `/portal/force-password-change`; POST new password →
flag cleared, dashboard 200. Same assertion for an admin: no redirect to a portal URL.

---

## SEC-04 — Constrain impersonation

**Problem.** `ImpersonationController::start()` logs the admin into the **web** guard but
leaves the admin guard session alive, has no expiry, no password confirmation, and no
guard against the impersonated browser using `/admin/*`. `stop()` is admin-gated, so if
the admin session is lost there is no member-facing exit.

**Files.** `app/Http/Controllers/Admin/ImpersonationController.php`; portal layout
(banner component).

**Change.**

- Require password confirmation before `start` (Fortify `password.confirm` middleware or
  a `current_password` validation).
- Store `impersonator_id`, `impersonator_guard`, and `impersonation_started_at`.
- Add a `BlockDuringImpersonation` middleware on the admin group: if
  `session('impersonator_id')` is present, reject `/admin/*` except `admin.impersonate.stop`.
- Add a TTL (e.g. 30 minutes) checked on each request; auto-stop and log when exceeded.
- Add `POST /portal/impersonation/stop` (web guard, only reachable while impersonating)
  that logs the member out and returns to the admin dashboard.
- Keep both `ActivityLog` entries; add `reason` (validated, required).

**Acceptance.** While impersonating: `/admin/*` is blocked except stop; the banner is
visible; sessions expire; ending restores the admin exactly once. Start without a reason
or password confirmation fails validation.

**Test.** `tests/Feature/ImpersonationTest.php` — start requires confirmation; admin
route blocked during impersonation; `stop` restores admin; expired session auto-stops.

---

## SEC-05 — Move KYC documents to a private disk

**Problem.** `Portal\KycController::update()` stores NIN/passport scans and guarantor
forms on the **public** disk (`Storage::disk('public')->store('kyc-documents', 'public')`,
lines 50–64). Anyone who guesses a path can download sensitive identity documents.

**Change.**

- Add a `kyc` disk in `config/filesystems.php` rooted at `storage/app/private/kyc`
  (`'visibility' => 'private'`).
- Store new uploads there; keep the DB column as the relative path.
- Add a controller action `GET /admin/members/{member}/documents/{type}` gated by
  `can:members.kyc.verify` that streams the file with `Storage::disk('kyc')->download()`.
- For files already written to `public/`, add a one-time migration command
  (`php artisan athrift:kyc:privatise`) that moves them and deletes the public copies.
- Do not expose document URLs in Inertia props; expose only the route to the admin.

**Acceptance.** No KYC file is reachable at `/storage/...`. Members cannot fetch another
member's documents. Admins with `members.kyc.verify` can.

**Test.** `KycDocumentTest` — upload asserts file exists on `kyc` disk; `GET` the public
URL returns 404; member A cannot download member B's document (403); verifying admin can.

---

## SEC-06 — Harden TSCA/TSCC uploads

**Problem.** Bulk upload endpoints accept spreadsheets and create users/contributions.
Current validation is thin (extension-based), job credentials are hardcoded, and there is
no row-count or processing limit.

**Change.**

- Validate with `mimes:xlsx,xls,csv` **and** `mimetypes` of the real types; cap at 5 MB.
- Cap rows (e.g. 5,000) and reject files over the cap with a clear error before dispatch.
- Use `UploadedFile::getRealPath()` + a spreadsheet reader; never trust the client
  filename for storage.
- Confirm the approving user has `uploads.tsca.manage` / `uploads.tscc.manage` inside the
  controller too (defence in depth, not only route middleware).
- Remove hardcoded `'Master1234'` (see SEC-16); generated accounts get a random temporary
  password and `requires_password_change = true`.

**Acceptance.** Invalid MIME, oversized file, and over-limit row count are rejected with
422 and no job dispatched. Non-privileged admin gets 403.

**Test.** `UploadHardeningTest` — fake job assertions plus one real small fixture for the
happy path.

---

## SEC-07 — Fix GRN controller on the admin guard

**Problem.** `Commerce\GoodsReceivedNoteController` calls `$request->user()` (lines ~61,
90, 107, 122). On `auth:admin`, the default `web` guard is empty, so the prepared-by /
received-by fields are `null` or the code fatals.

**Change.** Use `auth('admin')->user()` / `auth('admin')->id()` everywhere in the
controller; type-hint the actor explicitly (`User $actor = auth('admin')->user()`).
Rename the Inertia props accordingly (e.g. `received_by`).

**Acceptance.** Confirming a GRN records the acting admin's id; no null actor.

**Test.** `GrnFlowTest` — admin confirms GRN; assert `received_by_id` (or the actual
column) equals the admin ULID.

---

## SEC-08 — Replace undefined gate `confirm-grn`

**Problem.** The GRN confirm action authorises with a gate named `confirm-grn` that is
never defined. Depending on `Gate::before`, this either always fails or is bypassed for
super admins. It is not a real capability.

**Change.** Authorise with the existing capability: `can:commerce.inventory.manage`
(route already carries it); inside the controller use
`$this->authorize('commerce.inventory.manage')` or remove the redundant check. Delete any
`Gate::define('confirm-grn', ...)` remnants and frontend `can.confirm-grn` props.

**Acceptance.** A user with `commerce.inventory.manage` can confirm; others get 403;
no reference to `confirm-grn` remains.

**Test.** Extend `GrnFlowTest` with a permission-negative case.

---

## SEC-09 — Bind statements to the owning member

**Problem.** Portal statement endpoints (`StatementController::savingsStatement`,
`loanStatement`) load by route-model binding but do not assert ownership. Any member can
read another member's statement by ID.

**Change.** Assert `$account->user_id === auth()->id()` (and `$loan->user_id`) or use a
scoped binding (`->scopeBindings()`); return 404 rather than 403 to avoid enumeration.
Apply the same rule to `portal.savings.show`, `portal.loans.show`, and any transaction
detail endpoint.

**Acceptance.** Cross-member access returns 404 for savings accounts, loans, statements,
and transactions.

**Test.** `PortalOwnershipTest` — member A requests member B's routes → 404 each.

---

## SEC-10 — Rate-limit and audit auth endpoints

**Problem.** Login endpoints (`/portal/login`, `/admin/login`) and password reset have no
throttle. Admin login is a high-value target. Audit context is stamped per request but
failed logins are not recorded.

**Change.** Add `throttle:5,1` to both login POST routes and `throttle:3,1` to password
reset/forgot routes. Record failed attempts in `activity_logs` with email + IP (never the
password). Ensure `AuditRequest` runs on auth routes too.

**Acceptance.** Sixth attempt in a minute returns 429; failed attempts appear in the audit
log; correct credentials after lockout still succeed once the window passes.

**Test.** `AuthThrottleTest` — loop requests, assert 429 and log rows.

---

## SEC-11 — Members must not self-mark loan repayments paid

**Problem.** `Portal\LoanController::pay()` (lines ~153–163) lets a member POST to a
repayment and marks it paid, reducing the loan balance with no money received and no admin
approval.

**Change.** Portal `pay` becomes an **intent**: it creates a pending payment/notification
for admin review (or returns a payment instruction), never mutates `loan_repayments`.
Only `Admin\LoanController` (or a `LoanRepaymentService::record()` call from an authorised
admin) may mark a repayment paid — and that must post to the ledger (ACC-07).

**Acceptance.** Member POST cannot change `paid_at`, `status`, or `balance`. Admin
recording does, and creates a balanced journal entry.

**Test.** `LoanRepaymentSecurityTest` — member pay leaves DB unchanged; admin record
changes it and creates one journal entry.

---

## SEC-12 — Savings deposit/withdraw: lock, ledger, no race

**Problem.** `Portal\SavingsController::deposit()` increments `balance` directly
(lines ~77–117) with no ledger entry and no row lock; `withdraw()` is a check-then-decrement
race. Concurrent requests can overdraw or double-credit.

**Change.**

- Both operations run in `DB::transaction` and take a row lock
  (`UserSavingsAccount::whereKey($id)->lockForUpdate()->firstOrFail()`).
- Balance mutation goes through the savings subledger service and `LedgerService`
  (ACC-06) — never a bare `increment`.
- Withdrawal validates sufficient **posted** balance inside the lock; reject otherwise.
- Add a per-account idempotency key from the request (client-supplied UUID accepted) so
  double-clicks do not double-post.
- Until ACC-06 lands, **disable member-initiated withdrawals** behind a config flag
  (`savings.member_withdrawals_enabled=false`) rather than shipping unsafe behaviour.

**Acceptance.** Parallel deposit/withdraw tests leave the balance exactly correct; every
movement has a journal entry; insufficient funds cannot race into a negative balance.

**Test.** `SavingsConcurrencyTest` using two sequential transactions in the same test
(simulating interleaving via direct service calls) + a ledger assertion.

---

## SEC-13 — Fix LOAN-mode POS checkout

**Problem.** `SaleService` LOAN branch creates a `Loan` with `['member_id', 'amount',
'reference']`; `Loan::$fillable` has none of those and `loans.user_id` is `NOT NULL`
(`database/migrations/2026_07_02_144401_create_loans_table.php:16`). It also creates a
`LoanProduct` with `['duration_months']`, which is not a column. LOAN sales either fail
or write corrupt loans.

**Change.**

- Map the member to `user_id`; map amount to `principal_amount`, tenure to
  `tenure_months`; require a `loan_product_id` chosen on the POS screen.
- Use `Loan::create()` with only fillable keys, or a dedicated
  `LoanDisbursementService::createFromSale()`.
- Remove the inline `LoanProduct::create()`; products are configured in admin.
- Gate LOAN sales on member KYC/eligibility via `LoanScoringService` (read-only check).

**Acceptance.** A LOAN sale creates a valid loan row with `user_id`, `loan_product_id`,
principal, and tenure; stock and COGS post the same as CASH.

**Test.** `PosLoanSaleTest` — seed product + savings/eligibility; checkout LOAN; assert
loan row fields and one sale row; assert no orphan `loan_products`.

---

## SEC-14 — Fix `Sale` customer mass-assignment

**Problem.** `Sale::$fillable` omits `customer_name` and `customer_phone`, so walk-in
customer data is silently dropped (the migration added the columns, the model did not).

**Change.** Add both to `$fillable`; add a `walk_in` cast/flag if the schema has one.
Add a test asserting the persisted row keeps the name and phone.

**Acceptance.** Walk-in sale persists customer name/phone; member sale leaves them null.

**Test.** Extend `PosFlowTest`.

---

## SEC-15 — Fix FIFO status mismatch

**Problem.** `InventoryService` FIFO queries `product_batches.status = 'available'`
(lines ~71–73) while GRN confirmation writes `'active'`. FIFO finds no batches, so stock
never depletes and COGS is wrong/zero.

**Change.** Choose one vocabulary and enforce it centrally (enum
`BatchStatus::Active|Depleted|Quarantined`). Update the FIFO query, GRN writes, and any
seeders/tests. Add a DB check constraint if supported.

**Acceptance.** Stocking a batch then selling decrements `quantity_current` FIFO; the
batch flips to `depleted` at zero; COGS equals the batch cost.

**Test.** `InventoryFifoTest`.

---

## SEC-16 — Remove hardcoded upload credentials and fix type filters

**Problem.** `ProcessTscaUpload` / `ProcessTsccUpload` hardcode password `'Master1234'`,
do not filter by `type` when looking up users, and create accounts without an eligibility
check.

**Change.**

- Generate a random temporary password (`Str::password(16)`) or send an activation link;
  set `requires_password_change = true`.
- Scope lookups by `type` and by the upload's cooperative/branch when available.
- Skip/report malformed rows instead of aborting the whole file; store row-level errors.
- Make jobs idempotent (see ACC-02's idempotency keys) so re-running an approved upload
  does not duplicate contributions.

**Acceptance.** Uploaded users have unique random passwords, are members only, and a
replayed job does not duplicate contributions.

**Test.** `UploadProcessingTest` with `Queue::fake()` plus a direct job invocation.
