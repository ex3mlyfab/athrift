# TASK LOG

Append-only. **Never edit or delete an existing entry.** Add a new entry at the bottom
after every task, including failed attempts and discoveries.

Format:

```
## YYYY-MM-DDTHH:MMZ — <Task ID> — <status>
Owner: <assistant/human>
Summary: what changed and why
Files: paths
Verification: commands run + result
Follow-ups: new tasks or warnings
```

Status values: `started`, `completed`, `blocked`, `failed`, `note`.

---

## 2026-11-16T00:00Z — REVIEW — completed

Owner: AI assistant
Summary: Full review of routes, controllers, services, models, migrations, seeders, and
tests. 18 P0 defects catalogued across authorization, runtime breakage, accounting
integrity, and marketplace completeness. Target accounting architecture defined
(single ledger engine, fiscal periods, mappings, event catalogue, reconciliation).
Files: none modified (analysis only)
Verification: static review of `routes/*.php`, `app/`, `database/`, `tests/`
Follow-ups: SEC-01..16, ACC-01..12, MKT-01..10, OPS-01..08 created in the roadmap

---

## 2026-11-16T00:30Z — DOCS — completed

Owner: AI assistant
Summary: Implementation program authored for AI execution: README with protocol and
definition of done, roadmap with dependencies, AI context pack, security P0 plan,
accounting core design, marketplace design, PWA record, and QA/release plan.
Files: `docs/implementation/README.md`, `00-ROADMAP.md`, `01-AI-CONTEXT.md`,
`02-P0-SECURITY.md`, `03-ACCOUNTING-CORE.md`, `04-MARKETPLACE.md`, `05-PWA.md`,
`06-QA-RELEASE.md`, `TASK_LOG.md`
Verification: document set cross-linked; task IDs match roadmap and session tasks
Follow-ups: begin execution at SEC-01

---

## 2026-11-16T02:00Z — PWA-01..PWA-04 — completed

Owner: AI assistant
Summary: Implemented a dependency-free PWA layer. Manifest with maskable icons and
shortcuts; privacy-safe service worker (network-first navigations, stale-while-revalidate
static assets, authenticated HTML never cached); branded offline fallback; install prompt
with session dismissal; SW registration that unregisters in development; app-shell meta
tags for iOS/Android. Icons generated from a brand image and resized with PHP GD.
Files: `public/manifest.webmanifest`, `public/sw.js`, `public/offline.html`,
`resources/js/pwa.ts`, `resources/js/app.tsx`, `resources/views/app.blade.php`,
`public/icons/icon-192.png`, `icon-512.png`, `icon-1024.png`, `icon-maskable-512.png`,
`public/apple-touch-icon.png`
Verification:
- `npm run build` → success (1m 56s)
- `npm run types:check` → no errors in `pwa.ts` / `app.tsx` (46 pre-existing errors
  elsewhere, tracked in OPS-05)
- `artisan test --compact --filter=Pwa` → 6 passed, 46 assertions
- `getimagesize` confirmed every icon matches its declared dimensions
Follow-ups: push notifications and background sync remain backlog (PWA-05);
manual install audit still required on real iOS/Android devices

---

## 2026-11-16T02:10Z — OPS-00 — note (baseline)

Owner: AI assistant
Summary: Recorded the pre-existing quality baseline before implementation work:
- 2 failing tests: `Auth\RegistrationTest > new users can register`,
  `MemberManagementTest > it allows member to submit kyc details`
- 46 TypeScript errors outside the PWA module
- CI does not currently run TypeScript, ESLint, Prettier, or Pint checks; `lint.yml`
  auto-fixes instead of failing
Files: `docs/implementation/06-QA-RELEASE.md` §0
Verification: commands documented
Follow-ups: OPS-04, OPS-05, OPS-06

---

## 2026-11-16T02:15Z — SEC-01 — note (next up)

Owner: AI assistant
Summary: Plan written in `02-P0-SECURITY.md`; implementation not begun. First change is
to add `can:` middleware across RBAC, members, settings, accounting, and reports groups in
`routes/admin.php`.
Files: (pending) `routes/admin.php`, `tests/Feature/AdminAuthorizationTest.php`
Verification: pending
Follow-ups: none

---

## 2026-11-16T02:40Z — SEC-01 — completed

Owner: AI assistant
Summary: Added capability middleware to every previously ungated admin group:
dashboard (`reports.view`), RBAC (`rbac.roles.manage` / `rbac.permissions.view`),
members (`members.view` / `members.create` / `members.kyc.verify`), settings
(`settings.view` / `settings.edit`), accounting (dashboard, journals, bills, suppliers,
accounts, vouchers, ledger, petty cash), and reports (`reports.view` for the index,
`reports.financial` for statement pages). Read and write actions now carry separate
capabilities via `middlewareFor`. Restricted accounting resources to controller methods
that actually exist (removed routes that would fatal, e.g. `journals.show`), named the
`/admin` redirect `admin.home`, and granted the seeded `admin` role `reports.financial`
so general administrators can still open the statements while settings stay super-admin
only.
Files: `routes/admin.php`, `database/seeders/RbacSeeder.php`,
`tests/Feature/AdminAuthorizationTest.php`
Verification:
- `artisan test --compact --filter=AdminAuthorizationTest` → 28 passed, 54 assertions
  (capability matrix, write-vs-read split, member isolation, structural coverage scan,
  seeded-role lockout check)
- Full suite → 110 passed, 2 pre-existing failures unchanged
- `pint --dirty` → passed
- `route:list --name=admin` → 77 routes; structural test confirms every non-allowlisted
  route carries `can:`/`permission:`
Follow-ups: OPS-09 — the missing admin pages (`admin/rbac/permissions`,
`admin/rbac/roles/create`, `admin/rbac/roles/edit`, `admin/accounting/bills/show`) are
unreachable because their routes were not registered; create the pages, then re-register
those routes with the same capabilities.

---

## 2026-11-16T02:20Z — MEMORY — completed

Owner: AI assistant
Summary: Created project-scoped persistent memory so a future assistant resumes with the
right constraints and knows where the program docs live.
Files: `~/.qoder/projects/C--Users-hp-Herd-athrift/memory/MEMORY.md`,
`athrift-completion-decisions.md`, `athrift-implementation-docs.md`
Verification: memory index points to both files; content defers to the docs rather than
duplicating them
Follow-ups: none

---

## 2026-11-16T03:05Z — SEC-02 — completed

Owner: AI assistant
Summary: Removed the POS and stock routes from the member (`web`) guard. POS is now
admin-only at `/admin/commerce/pos` behind `auth:admin` + `can:commerce.sales.process`,
with checkout at `/admin/commerce/pos/checkout`. `admin.commerce.pos` now renders the
full POS screen (`Commerce/POS`) instead of the simplified page that hardcoded
`member_id: 1`. Deleted the duplicate `StockLevelController`/`StockLevels` screen (admin
inventory already covers it) and the superseded `admin/commerce/pos` page. The POS screen
now builds its checkout URL from the Wayfinder action instead of a hardcoded path.
Files: `routes/web.php`, `routes/admin.php`,
`app/Http/Controllers/Admin/CommerceController.php`,
`resources/js/pages/Commerce/POS.tsx`;
deleted `app/Http/Controllers/Commerce/StockLevelController.php`,
`resources/js/pages/Commerce/StockLevels.tsx`,
`resources/js/pages/admin/commerce/pos.tsx`
Verification:
- `artisan test --compact --filter=AdminAuthorizationTest` → 30 passed, 63 assertions
  (includes member 404s on `/commerce/*`, admin guard isolation, checkout 403 without
  the capability, validation redirect with it)
- Full suite → 112 passed, 2 pre-existing failures unchanged
- `npm run build` → passed; Wayfinder regenerated `/admin/commerce/pos{/checkout}`
- `npm run types:check` → 45 errors (down from 46), none in POS files
- grep confirms no stale `/commerce/pos`, `/commerce/stock`, or StockLevel references
Follow-ups: SEC-02 moved the routes only. Checkout runtime defects remain in SEC-13
(LOAN sale fillable fields) and SEC-14 (walk-in customer mass assignment).

---

## 2026-11-16T04:10Z — SEC-03 — completed

Owner: AI assistant
Summary: Rewrote the forced-password-change flow so it works for both guards. The
middleware previously redirected to undefined route names and used the default guard, so
flagged admins were bounced to a member-only screen (or looped). It now infers the active
guard from the route namespace, allows the change/logout routes through, skips
impersonation sessions, and redirects to `portal.password.change` or
`admin.password.change` accordingly. Added a real admin route pair
(`GET|POST /admin/force-password-change`) behind `auth:admin`, and moved the controller
to `App\Http\Controllers\Auth` as one guard-aware implementation that redirects each
guard back to its own dashboard after the change. The React page now receives
`updateUrl`/`logoutUrl` props instead of hardcoded portal paths.
Files: `app/Http/Middleware/ForcePasswordChange.php`,
`app/Http/Controllers/Auth/ForcePasswordChangeController.php` (replaces the deleted
`Portal/Auth` controller), `routes/portal.php`, `routes/admin.php`,
`resources/js/pages/auth/force-password-change.tsx`,
`tests/Feature/AdminAuthorizationTest.php` (allowlist),
`tests/Feature/ForcePasswordChangeTest.php`
Verification:
- `artisan test --compact --filter=ForcePasswordChange` → 7 passed, 45 assertions
  (member/admin redirect targets, page props, flag cleared + `Hash::check`, mismatched
  confirmation keeps the flag, logout reachable, impersonation bypass)
- `artisan test --compact --filter=AdminAuthorization` → 30 passed, 63 assertions
  (structural scan now allowlists only the two new self-service routes)
- Full suite → 119 passed, 2 pre-existing failures unchanged (OPS-04/OPS-05)
- `pint --dirty` → passed
- `npm run build` → passed; Wayfinder moved the action to
  `App/Http/Controllers/Auth/ForcePasswordChangeController.ts`
- `npm run types:check` → 45 pre-existing errors, none in changed files
Follow-ups: the post-change redirect goes to the dashboard; an admin without
`reports.view` will land on a 403 there. Acceptable for now (such an admin still sees the
nav), revisit with OPS-09 when admin landing pages are settled.

---

## 2026-11-16T05:10Z — SEC-04 — completed

Owner: AI assistant
Summary: Impersonation is now a bounded, auditable support session. Starting one requires
the admin's current password (`current_password:admin`) and a reason; it writes an
`impersonation_logs` row plus the existing `activity_logs` entry (reason included) and
stores `impersonator_id`, `impersonator_guard`, `impersonation_started_at`, and the log id
in the session. A new `BlockDuringImpersonation` middleware (appended to the `web` group)
confines the session to the portal: every `admin.*` route returns 403 except
`admin.impersonate.stop`, and sessions older than 30 minutes auto-end — restoring the
admin, closing the log row, and writing `member.impersonation.expired`. The portal also
gets a member-facing exit (`POST /portal/impersonation/stop`, 403 when not impersonating),
and an `ImpersonationBanner` in the sidebar layout shows who is viewing and posts to that
exit. Added the missing `ImpersonationLog` model over the existing audit table.
Files: `app/Http/Middleware/BlockDuringImpersonation.php`,
`app/Http/Middleware/HandleInertiaRequests.php`, `bootstrap/app.php`,
`app/Http/Controllers/Admin/ImpersonationController.php`,
`app/Models/ImpersonationLog.php`, `routes/portal.php`,
`resources/js/components/impersonation-banner.tsx`,
`resources/js/layouts/app/app-sidebar-layout.tsx`, `resources/js/types/global.d.ts`,
`tests/Feature/ImpersonationTest.php`, `tests/Feature/ForcePasswordChangeTest.php`
Verification:
- `artisan test --compact --filter=Impersonation` → 9 passed, 69 assertions (missing
  reason/password rejected, wrong password rejected, auditable start, admin area blocked
  incl. a second start, admin stop restores exactly once, portal stop exits, stop
  forbidden when idle, TTL expiry auto-restores, banner props shared)
- Full suite → 127 passed, 2 pre-existing failures unchanged (OPS-04/OPS-05)
- `pint --dirty` → passed
- `npm run build` → passed; Wayfinder generated `stopFromPortal` for
  `/portal/impersonation/stop`
- `npm run types:check` → 45 pre-existing errors, none in changed files
Follow-ups: there is still no admin UI that calls `admin.impersonate.start`, so the new
reason/password form has no front-end yet. Auto-expiry redirects to `admin.dashboard`,
which requires `reports.view`; an impersonator without that capability lands on a 403.

---

## 2026-11-16T06:20Z — SEC-05 — completed

Owner: AI assistant
Summary: KYC identity documents no longer live on the public disk. Added a private `kyc`
disk (`storage/app/private/kyc`, `visibility: private`, no `serve`), pointed
`KycController@update` at it, and made replacements delete the superseded file from both
the new disk and the legacy public disk. Admins stream documents through
`GET /admin/members/{member}/documents/{type}` (identification|guarantors) gated by
`can:members.kyc.verify`; the member show page receives only those two route URLs and the
raw paths are `makeHidden()` so they never reach Inertia — the portal KYC screens hide
them too. Added
`php artisan athrift:kyc:privatise` (with `--dry-run`) to copy legacy public files onto
the private disk, verify the write, then delete the public copy.
Files: `config/filesystems.php`, `app/Http/Controllers/Portal/KycController.php`,
`app/Http/Controllers/Admin/MemberController.php`, `routes/admin.php`,
`app/Console/Commands/PrivatiseKycDocuments.php`,
`resources/js/pages/admin/members/show.tsx`, `tests/Feature/KycDocumentTest.php`,
`tests/Feature/MemberManagementTest.php`
Verification:
- `artisan test --compact --filter=KycDocument` → 8 passed, 44 assertions (private-disk
  upload, no public URL, member blocked, unprivileged admin 403, verified admin streams
  bytes, admin/portal props hide paths but expose admin routes, migration + dry run)
- Full suite → 136 passed, 1 failure: `RegistrationTest` only, the remaining half of
  OPS-04. The stale `MemberManagementTest` KYC test (invalid payload after the
  employment/guarantor fields became required) was updated and now passes.
- `pint --dirty` → passed
- `npm run build` → passed; Wayfinder generated `MemberController::document`
- `npm run types:check` → 45 pre-existing errors, none in changed files
Follow-ups: run `athrift:kyc:privatise` once on each existing environment before enabling
the download UI. OPS-04 is now down to `RegistrationTest`.

---

## 2026-11-17T14:03Z — SEC-06 — completed

Owner: AI assistant
Summary: Hardened both spreadsheet upload endpoints. A shared
`Admin\BulkUploadRequest` now requires `month`, an integer `year` in 2000..2100, and a
file capped at 5 MB validated by both `mimes:csv,txt,xlsx` (content-sniffed extension)
and `mimetypes` for the real CSV/XLSX MIME types, with explicit error messages. Legacy
`.xls` was dropped from the accepted list because the reader (OpenSpout) cannot parse
it; the controller never trusted the client filename anyway. Both controllers read the
uploaded temp file through `SimpleExcelReader` with the type derived from
`guessExtension()` (the temp path has no extension), stop after
`MAX_ROWS + 1 = 5001` data rows, and reject anything larger before the file is stored,
rows are written, or a job is dispatched. Row inserts are chunked at 500. Each
`store()`/`approve()` re-checks `uploads.tsca.manage` / `uploads.tscc.manage` in the
controller (defence in depth beyond `can:`) and records the actor via `auth('admin')`.
Both processing jobs now give auto-created members `Hash::make(Str::password(16))`
instead of the shared `Master1234`; `requires_password_change` was already set.
Files: `app/Http/Requests/Admin/BulkUploadRequest.php`,
`app/Http/Controllers/Uploads/TscaUploadController.php`,
`app/Http/Controllers/Uploads/TsccUploadController.php`,
`app/Jobs/ProcessTscaUpload.php`, `app/Jobs/ProcessTsccUpload.php`,
`tests/Feature/UploadHardeningTest.php`
Verification:
- `artisan test --compact tests/Feature/UploadHardeningTest.php` → 9 passed, 44
  assertions: byte-level disguise rejected on both endpoints (real temp-file PNG named
  `.csv`, because `UploadedFile::fake()` reports its declared MIME rather than sniffing
  bytes), >5 MB rejected, 5001-row CSV rejected with the 5000-row message and no stored
  file/rows, capability-less admin gets 403, happy path stores 2 rows and pushes the job
  only on approval, and both jobs create members with a random password
  (`Hash::check('Master1234')` false, `requires_password_change` true).
- Legacy `TscaUploadTest`/`TsccUploadTest` → 4 passed, 23 assertions (they broke while
  the reader still auto-detected from the extension-less temp path; fixed by passing the
  sniffed type explicitly).
- Full suite → 145 passed, 1 failure: `Auth\RegistrationTest`, the pre-existing OPS-04
  remainder.
- `pint --dirty` → passed
- `npm run build` → passed; route names unchanged, Wayfinder output stable
- `npm run types:check` → 45 pre-existing errors, none in changed files
Follow-ups: the web endpoints reject invalid uploads with a redirect + validation errors
(Inertia 422 semantics), not a bare 422 response, matching the rest of the admin UI.
OPS-04 still tracks the single remaining `RegistrationTest` failure.

---

## 2026-11-17T14:35Z — SEC-07 — completed

Owner: AI assistant
Summary: `Commerce\GoodsReceivedNoteController` now resolves its actor from the admin
guard. `store()` and `confirm()` take `/** @var User $actor */ auth('admin')->user()`
and write `received_by_id` / `confirmed_by_id` from that user instead of
`$request->user()` (which is the `web` guard and empty on `/admin/*`, yielding null ids
or a fatal). Dropped the unused `Request` parameter from `confirm()`; the frontend GRN
pages did not reference the old props, so no prop rename was needed. While exercising
the confirm path, found and fixed a second latent bug: inventory transactions were
written with `type = 'in'`, but the column is an enum of `IN/OUT/ADJUSTMENT` (SQLite
CHECK is case-sensitive), so confirming a GRN failed on SQLite. Now `'IN'`, matching
`InventoryService`.
Files: `app/Http/Controllers/Commerce/GoodsReceivedNoteController.php`,
`tests/Feature/GrnFlowTest.php`
Verification:
- `artisan test --compact tests/Feature/GrnFlowTest.php` → 1 passed, 13 assertions. The
  test authenticates only the `admin` guard (`app('auth')->guard('admin')->setUser()`)
  and asserts `auth()->check()` is false on the default guard, so it reproduces the
  production guard split instead of the masked `actingAs($admin, 'admin')` path; it
  asserts `received_by_id` and `confirmed_by_id` equal the admin ULID, plus the batch,
  inventory transaction, and posted journal entry.
- Full suite → 146 passed, 1 failure: `Auth\RegistrationTest`, the pre-existing OPS-04
  remainder.
- `pint --dirty` → passed
- `npm run build` → passed
- `npm run types:check` → 45 pre-existing errors, none in changed files
Follow-ups: `app/Http/Controllers/Admin/LoanController.php` still calls
`$request->user()` in `approve()` and `disburse()`. The same guard split applies there;
`actingAs($admin, 'admin')` tests hide it. That flow is SEC-11/ACC territory and is
tracked for the money-flow phase. SEC-08 will replace the undefined `confirm-grn` gate.

---

## 2026-11-17T14:37Z — SEC-08 — completed

Owner: AI assistant
Summary: Removed `Gate::authorize('confirm-grn')` from
`GoodsReceivedNoteController@confirm`. The gate was never defined; it only ever passed
through `Gate::before` for super admins (or users literally holding a `confirm-grn`
permission), so confirm was effectively super-admin-only. The GRN route group already
carries `can:commerce.inventory.manage`, which is now the sole authorisation boundary
(defence-in-depth controller checks are not usable here because the base controller
does not include `AuthorizesRequests`). No `Gate::define('confirm-grn')` existed and no
frontend `can.confirm-grn` props existed; a repo-wide grep confirms zero references
remain.
Files: `app/Http/Controllers/Commerce/GoodsReceivedNoteController.php`,
`tests/Feature/GrnFlowTest.php`
Verification:
- `artisan test --compact tests/Feature/GrnFlowTest.php` → 3 passed, 20 assertions: the
  existing super-admin flow, a non-super admin holding `commerce.inventory.manage`
  confirming successfully (actor id recorded), and a `loan_officer` without the
  capability getting 403 with the GRN left `received` and `confirmed_by_id` null.
- Repo grep for `confirm-grn` → no matches.
- Full suite → 148 passed, 1 failure: `Auth\RegistrationTest`, the pre-existing OPS-04
  remainder.
- `pint --dirty` → passed
- `npm run build` → passed
- `npm run types:check` → 45 pre-existing errors, none in changed files

---

## 2026-11-18T14:22Z — SEC-09 — completed

Owner: AI assistant
Summary: Portal resources are now bound to the authenticated member. The savings
statement, loan statement, savings show, deposit, withdraw, commitment, loan show, and
repayment-pay actions all assert ownership and return **404** instead of 403, so account
and loan ids cannot be enumerated. Implemented as
`abort_unless($resource->user_id === $request->user()->id, 404)` (statements use
`Auth::id()`); the repayment endpoint also null-checks its loan. Transaction history
remains an index-only endpoint scoped by the member id. Route-model binding still loads
the row, but ownership is checked before any data is returned or money is moved.
Files: `app/Http/Controllers/Portal/StatementController.php`,
`app/Http/Controllers/Portal/SavingsController.php`,
`app/Http/Controllers/Portal/LoanController.php`,
`tests/Feature/PortalOwnershipTest.php`,
`tests/Feature/StatementGenerationTest.php`
Verification:
- `artisan test --compact tests/Feature/PortalOwnershipTest.php` → 9 passed (datasets
  expand the mutation case), 10 assertions: cross-member 404 for savings show/savings
  statement/loan show/loan statement/deposit/withdraw/commitment/repayment-pay, plus a
  member can still open their own account. The repayment status remains `pending` after
  the blocked attempt.
- `StatementGenerationTest` → 2 passed after changing the cross-member expectation from
  403 to 404.
- Full suite → 157 passed, 1 failure: `Auth\RegistrationTest`, the pre-existing OPS-04
  remainder.
- `pint --dirty` → passed
- `npm run build` → passed
- `npm run types:check` → 45 pre-existing errors, none in changed files
Follow-ups: SEC-11 still has to stop members marking repayments paid at all;
SEC-12 covers safe balance mutation.

---

## 2026-11-18T21:45Z — SEC-10 — completed

Owner: AI assistant
Summary: Auth endpoints are throttled and failed logins are audited.
- `POST /portal/login` and `POST /admin/login` now carry `audit` + `throttle:5,1`.
- Fortify owns the password-reset routes and offers no per-route middleware hook, so
  `ThrottlePasswordReset` (appended to the `web` group) matches `password.email` /
  `password.update` by route name and delegates to Laravel's `ThrottleRequests` with
  `3,1`, wrapping `AuditRequest` so reset requests also get a correlation id.
- New `LoginAuditLogger` writes an append-only `ActivityLog` row
  (`action = auth.login.failed`, `actor_type = system`) with `guard`, lowercased
  `email`, `ip`, optional `reason`, and the audit context (`request_id`, `url`,
  `user_agent`). The password is never recorded. Portal login logs credential failures
  and admin-account-on-portal rejections; admin login logs credential failures and
  non-admin/inactive rejections.
Files: `app/Services/LoginAuditLogger.php`,
`app/Http/Controllers/Portal/Auth/LoginController.php`,
`app/Http/Controllers/Admin/Auth/AdminLoginController.php`,
`app/Http/Middleware/ThrottlePasswordReset.php`, `bootstrap/app.php`,
`routes/portal.php`, `routes/admin.php`, `tests/Feature/AuthThrottleTest.php`
Verification:
- `artisan test --compact tests/Feature/AuthThrottleTest.php` → 3 passed, 35
  assertions: five bad portal attempts then 429; five audited failures with `guard`,
  `email`, `ip 127.0.0.1`, a non-empty `request_id` (proving `AuditRequest` ran on the
  login route) and no `password` key; after `travel(61)` the correct password logs in and
  `Auth::check()` is true. Same for the admin guard (seeded super admin), and three
  reset-link requests then 429 on the fourth.
- Full suite → 160 passed, 1 failure: `Auth\RegistrationTest`, the pre-existing OPS-04
  remainder.
- `pint --dirty` → passed
- `npm run build` → passed
- `npm run types:check` → 45 pre-existing errors, none in changed files
Follow-ups: the throttle windows are IP-based (`throttle:5,1`), so a shared NAT can lock
out several users; per-email+IP limiting (like Fortify's `login` limiter) can be layered
later. SEC-11/SEC-12 remain.

---

## 2026-11-18T22:07Z — SEC-11 — completed

Owner: AI assistant
Summary: Members can no longer mark their own loan repayments paid.
- `Portal\LoanController::pay()` is now an intent-only endpoint: it enforces ownership
  (404), refuses already-paid rows, writes an immutable `ActivityLog`
  (`action = loan.repayment.intent`, `actor_type = member`, `subject` = repayment,
  `new_values` = loan id / amount / due date, `metadata` = ip + user agent) and flashes a
  payment instruction. It no longer touches `loan_repayments`, `loans`, or the ledger.
- New admin endpoint `POST /admin/loans/repayments/{repayment}/record`
  (`admin.loans.repayments.record`, middleware `can:loans.repayments.record`) validates
  `payment_method in:bank_transfer,cash,savings,tscc`, resolves the actor from the admin
  guard, and delegates to `LoanRepaymentService::repay()`.
- `LoanRepaymentService` now stamps `created_by` on the journal entry. Fixed a latent
  bug where the `DB::transaction` closure used `$processedBy` without capturing it, so
  journal creation always threw and the controller surfaced it as a redirect error.
- `Admin\LoanController::approve()` and `disburse()` now use `auth('admin')` instead of
  `$request->user()`; on admin-guard requests the default guard is unauthenticated, so
  `approved_by_id` was previously always null and disbursement had no actor.
- Portal loan page now labels the action "Request Payment" and explains that the balance
  only changes after an admin confirms the funds were received.
Files: `app/Http/Controllers/Portal/LoanController.php`,
`app/Http/Controllers/Admin/LoanController.php`, `app/Services/LoanRepaymentService.php`,
`routes/admin.php`, `resources/js/pages/portal/loans/show.tsx`,
`tests/Feature/LoanRepaymentSecurityTest.php`
Verification:
- `artisan test --compact tests/Feature/LoanRepaymentSecurityTest.php` → 3 passed,
  27 assertions: member POST leaves `status = pending`, `paid_at`/`payment_method` null,
  loan balance `5000.00`/`active`, no journal entry, and writes exactly the
  `loan.repayment.intent` audit row; a `loan_officer` admin (authenticated only on the
  admin guard, `auth()->check()` false) records the repayment, the loan becomes
  `completed` at `0.00`, and one `posted` journal with `created_by` = admin balances at
  5000 debit / 5000 credit; an `auditor` admin receives 403 and nothing changes.
- `artisan route:list --name=repayments` → both routes registered.
- Full suite → 163 passed, 1 failure: `Auth\RegistrationTest`, the pre-existing OPS-04
  remainder.
- `pint --dirty` → passed
- `npm run build` → passed
- `npm run types:check` → 45 pre-existing errors, none in changed files
Follow-ups: there is still no admin UI control that calls
`admin.loans.repayments.record` (endpoint + permission exist). The service does not verify
that debit/credit portions match the repayment amount beyond the strict journal balance
check. SEC-12 (savings balance locking/ledger) is next.

---

## 2026-11-18T22:15Z — SEC-12 — completed

Owner: AI assistant
Summary: Savings movements are transactional, locked, idempotent, and posted to the ledger.
- New `SavingsService` (`app/Services/SavingsService.php`): `deposit()` and `withdraw()`
  run in `DB::transaction`, re-fetch the account with `lockForUpdate()`, optionally
  dedupe on a per-account `idempotency_key`, create the `savings_contributions` row, update
  the balance, and post a balanced journal through the `Athrift\Accounting` engine
  (deposit: debit `1000` / credit `2100`; withdrawal: debit `2100` / credit `1000`,
  reference `SAV-{contribution_id}`). Domain failures throw `DomainException`, which the
  controller maps to an `amount` validation error inside the lock.
- Migration adds nullable `idempotency_key` to `savings_contributions` with a unique
  `(user_savings_account_id, idempotency_key)` index; NULL keys remain unlimited.
- `config/savings.php` adds `member_withdrawals_enabled` (env
  `SAVINGS_MEMBER_WITHDRAWALS_ENABLED`, default `false`). `Portal\SavingsController::withdraw()`
  returns 403 while disabled; `.env.example` documents the flag.
- `ProcessRecurringDebits` no longer increments balances directly: it calls
  `SavingsService::deposit()` with key `recurring:{debit_id}:{run_date}`, so a retry on the
  same run date cannot double-credit and every debit posts a journal.
- Portal savings page sends a fresh UUID idempotency key per deposit attempt (regenerated
  on success), so double-clicks replay instead of double-posting.
- `SavingsCoreTest` updated for the new default (three withdrawal tests enable the flag)
  and the new message text.
Files: `app/Services/SavingsService.php`, `config/savings.php`,
`app/Http/Controllers/Portal/SavingsController.php`,
`app/Jobs/ProcessRecurringDebits.php`,
`database/migrations/2026_11_18_221027_add_idempotency_key_to_savings_contributions_table.php`,
`resources/js/pages/portal/savings/index.tsx`, `.env.example`,
`tests/Feature/SavingsConcurrencyTest.php`, `tests/Feature/SavingsCoreTest.php`
Verification:
- `artisan test --compact tests/Feature/SavingsConcurrencyTest.php` → 7 passed,
  40 assertions: deposit posts one posted journal (1000 debit / 2100 credit); replaying
  one idempotency key yields one contribution / one journal / one balance change; two
  stale models depositing sequentially yield 1500 and two journals; withdrawals are 403
  by default; an enabled over-balance withdrawal errors and changes nothing; an enabled
  within-balance withdrawal posts 2100 debit / 1000 credit; two stale models withdrawing
  800 from 1000 leave 200 with the second rejected.
- `SavingsCoreTest` → 6 passed (including the recurring-debit job, which now posts).
- Full suite → 170 passed, 1 failure: `Auth\RegistrationTest`, the pre-existing OPS-04
  remainder.
- `artisan migrate --force` → applied the idempotency migration locally.
- `pint --dirty` → passed
- `npm run build` → passed
- `npm run types:check` → 45 pre-existing errors, unchanged
Follow-ups: member-initiated deposits are still self-declared (no payment gateway
confirmation) — acceptable for now only because withdrawals are disabled; gate or mark
them pending when payments land. ACC-06 still needs the per-member savings subledger
(`ledger_lines.member_id`) and a `savings.control` reconciliation check. SEC-13 remains.

---

## 2026-11-18T22:19Z — SEC-13 — completed

Owner: AI assistant
Summary: LOAN-mode POS checkout now writes a valid loan instead of corrupt rows.
- `SaleService::processSale()` accepts `?LoanProduct $loanProduct` and `?int $tenureMonths`.
  Before any row is written it validates the product (present, active), the tenure
  (1..max_tenure_months), the product max amount, and member eligibility through
  `LoanScoringService` (`canApplyForLoan` plus the 2× savings limit).
- The loan is created with fillable columns only: `user_id`, `loan_product_id`,
  `loan_type = itemized`, `principal_amount`, `interest_rate`, `tenure_months`,
  `total_interest`, `total_payable`, `balance`, `status = active`, applied/disbursed
  timestamps. `LoanItem` rows mirror the cart. The inline
  `LoanProduct::create(['duration_months' => ...])` fallback is gone.
- `POSController::checkout()` validates `loan_product_id` / `tenure_months` when the sale
  type is LOAN, passes them to the service, and maps domain failures to a `sale` error.
  `index()` supplies active loan products to the page.
- POS UI shows loan product and tenure selectors for LOAN sales and blocks submission
  until both are chosen.
- Fixed `App\Services\AccountingService::recordSale()` `created_by` resolution: the admin
  route only authenticates the `admin` guard, so `auth()->id()` was null and the fallback
  `User::first()` referenced a missing class, making every POS sale fatal. It now uses
  `auth('admin')->id() ?? auth()->id()` (nullable column).
Files: `app/Services/SaleService.php`,
`app/Http/Controllers/Commerce/POSController.php`, `app/Services/AccountingService.php`,
`resources/js/pages/Commerce/POS.tsx`, `tests/Feature/PosLoanSaleTest.php`
Verification:
- `artisan test --compact tests/Feature/PosLoanSaleTest.php` → 3 passed, 30 assertions:
  a LOAN sale creates one loan with the member, product, principal 4000, tenure 6,
  payable/balance 4000, one linked item, plus one completed sale, one OUT inventory
  transaction, batch stock 10 → 8, one posted journal and exactly one loan product
  (no orphan); a member without savings is rejected with "You must have active savings to
  apply for a loan." and leaves no loan/sale/journal and stock untouched; a tenure over
  the product maximum and a total above the member's eligible limit are both rejected
  with nothing persisted.
- Full suite → 173 passed, 1 failure: `Auth\RegistrationTest`, the pre-existing OPS-04
  remainder.
- `pint --dirty` → passed
- `npm run build` → passed
- `npm run types:check` → 45 pre-existing errors, unchanged
Follow-ups: the POS loan is created already `active` without admin approval or a
disbursement journal (ACC-07 will post `loan.disbursement`); COGS/account codes still come
from the legacy `App\Services\AccountingService` that ACC replaces. SEC-14 remains.

---

## 2026-11-18T22:28Z — SEC-14 — completed

Owner: AI assistant
Summary: Walk-in customer details now persist on POS sales.
- `Sale::$fillable` gained `customer_name` and `customer_phone`; the schema has no
  `walk_in` column, so no extra flag/cast was needed. `SaleService` already wrote both
  keys, so the fillable omission was the only data-loss point.
- New `PosFlowTest` exercises the POS endpoint end to end for both customer kinds.
Files: `app/Models/Sale.php`, `tests/Feature/PosFlowTest.php`
Verification:
- `artisan test --compact tests/Feature/PosFlowTest.php` → 2 passed, 11 assertions:
  a walk-in CASH sale persists `customer_name = 'Ada Obi'` and the phone with a null
  `member_id`; a member CASH sale persists `member_id` and leaves both customer columns
  null.
- Full suite → 175 passed, 1 failure: `Auth\RegistrationTest`, the pre-existing OPS-04
  remainder.
- `pint --dirty` → passed
Follow-ups: no frontend or route changes, so build/types-check were not rerun this task.
SEC-15 remains.

---

## 2026-11-18T22:33Z — SEC-15 — completed

Owner: AI assistant
Summary: One batch-status vocabulary; FIFO now consumes batches received via GRN.
- New `App\Enums\BatchStatus` (`active`, `depleted`, `quarantined`) and a `status` enum
  cast on `ProductBatch` so invalid states fail loudly.
- `InventoryService` now writes `Active` on `receiveStock()`, queries FIFO batches with
  `BatchStatus::Active`, and flips to `Depleted` when a batch hits zero. GRN confirmation
  writes the same `Active`, which was the mismatch that stopped FIFO from finding
  GRN-received stock.
- Migration `2026_11_18_223222_normalize_product_batch_status` maps legacy
  `available → active` and `expired → quarantined`, then converts the column to a
  three-value enum defaulting to `active` (CHECK constraint on SQLite, native enum on
  MySQL). The down migration reverses both data and type.
- Existing POS test fixtures updated to insert `BatchStatus::Active`.
Files: `app/Enums/BatchStatus.php`, `app/Models/ProductBatch.php`,
`app/Services/InventoryService.php`,
`app/Http/Controllers/Commerce/GoodsReceivedNoteController.php`,
`database/migrations/2026_11_18_223222_normalize_product_batch_status.php`,
`tests/Feature/InventoryFifoTest.php`, `tests/Feature/PosFlowTest.php`,
`tests/Feature/PosLoanSaleTest.php`
Verification:
- `artisan test --compact tests/Feature/InventoryFifoTest.php` → 3 passed,
  25 assertions: a confirmed GRN creates one `active` batch; selling 2 of 3 decrements
  to 1 and posts COGS 3000; selling the last unit leaves 0/`depleted` and posts COGS
  1500; two batches with distinct ages are consumed oldest-first (2 from the older
  batch, 1 from the newer, COGS 4500, older depleted, newer 4); `InventoryService::receiveStock`
  also produces an `active` batch.
- `artisan migrate --force` → applied locally (MySQL) after the data normalisation.
- Full suite → 178 passed, 1 failure: `Auth\RegistrationTest`, the pre-existing OPS-04
  remainder.
- `pint --dirty` → passed
Follow-ups: no UI or route changes, so build/types-check were not rerun. `expired`
batches are now `quarantined`; no scheduled job moves expired batches yet — that belongs
to the marketplace phase. SEC-16 remains.

---

## 2026-11-18T22:38Z — SEC-16 — completed

Owner: AI assistant
Summary: Upload jobs match members only, validate each row, and are replay-safe.
- New `App\Services\UploadMemberResolver` centralises the upload identity policy:
  IPPIS lookups are scoped to `type = member`; a collision with an administrator
  account fails the row instead of applying money to it; `suspended`/`inactive`
  members are rejected; new IPPIS numbers become active members with a 16-character
  random password, `requires_password_change = true`, and a validated first/last name.
- `ProcessTscaUpload` now validates each row (IPPIS present, amount > 0, name parsable
  when creating a member), records failures on the row (`error_message`) and keeps
  going through the rest of the file. Savings credits go through `SavingsService`
  with the per-row key `tsca:{upload}:{row}`, so the balance lock and ledger journal
  apply and a replayed job returns the existing contribution instead of crediting
  twice. A completed upload is a no-op if dispatched again.
- `ProcessTsccUpload` uses the same resolver and validation, keeps the shell loan for
  newly created members, and writes `tscc:{upload}:{row}` to the new
  `loan_repayments.idempotency_key`. A replay finds the key, marks the row processed,
  and skips the balance decrement. Unique `(loan_id, idempotency_key)` enforces it in
  the database.
- No branch/cooperative columns exist on `users`, `member_profiles`, or the upload
  tables, so lookup scoping is by type/status only for now.
Files: `app/Services/UploadMemberResolver.php`, `app/Jobs/ProcessTscaUpload.php`,
`app/Jobs/ProcessTsccUpload.php`, `app/Models/LoanRepayment.php`,
`database/migrations/2026_11_18_223704_add_idempotency_key_to_loan_repayments_table.php`,
`tests/Feature/UploadProcessingTest.php`
Verification:
- `artisan test --compact tests/Feature/UploadProcessingTest.php` → 5 passed,
  34 assertions: an admin IPPIS is never matched; four rows with one valid, blank
  IPPIS, zero amount, and a single-word name produce one contribution and three
  row-level errors while the upload completes; a replayed TSCA job keeps the balance
  at 2500, one contribution, and one `SAV-*` journal; a replayed TSCC job keeps one
  repayment and the loan balance at 0; approval pushes the job (`Queue::fake()`), a
  direct `handle()` creates two members with different passwords and neither accepts
  `Master1234`.
- `artisan test --compact` on the legacy `TscaUploadTest`, `TsccUploadTest`,
  `UploadHardeningTest` → 13 passed, 67 assertions.
- Full suite → 183 passed, 1 failure: `Auth\RegistrationTest`, the pre-existing OPS-04
  remainder.
- `artisan migrate --force` → applied locally (MySQL).
- `pint --dirty` → passed
Follow-ups: duplicate IPPIS rows inside one file are still processed individually
(no intra-file dedupe); TSCC repayments still create principal/interest splits without
posting loan journals, which belongs to ACC-07; upload-created members need an
out-of-band credential handoff until the activation-link mailer exists. No frontend or
route changes, so build/types-check were not rerun.

---

## 2026-11-18T22:55Z — ACC-01..ACC-05 — completed

Owner: AI assistant
Summary: The accounting core now has one balanced, idempotent, period-aware writer.
- ACC-01 — `ChartOfAccountsSeeder` seeds 25 canonical accounts (adding 4500 Inventory
  Adjustments and 5600 Inventory Shrinkage), deriving `normal_balance` from the account
  type and marking every account postable. `Account` exposes an accessor fallback for
  legacy rows, and `AccountController::update` refuses type changes and deactivation
  once posted lines exist.
- ACC-02 — additive schema: `fiscal_periods`, `account_mappings`, journal
  `idempotency_key`/`fiscal_period_id`/`posted_by`/`reversal_of_id`/`reversal_reason`/
  source morph plus the extended status enum, and ledger `member_id`/`memo` with account
  and journal indexes. The migration backfills an open current-month period. Models and
  factories were added for periods and mappings.
- ACC-03 — `App\Accounting\LedgerService` with `JournalPayload`/`JournalLine` DTOs,
  `AccountMappingResolver`, and typed exceptions. Postings reject floats, unbalanced
  lines, unmapped or non-postable accounts, and closed periods before writing; lock
  accounts in id order, compute contiguous `balance_after` values, generate retrying
  `JE-{YYYYMM}-{sequence}` references, and deduplicate by idempotency key. Reversals
  post a `REV-` mirror entry and mark the original `reversed` in the same transaction;
  `onLedger` filtering keeps both entries counted so balances net to zero.
- ACC-05 — `AccountMappingSeeder` maps all 25 purposes. Services and admin controllers
  now resolve purposes instead of numeric codes; the petty-cash and dashboard code
  detection also reads the mapping.
- ACC-04 — deleted the duplicate `Athrift\Accounting\Application\Services\AccountingService`.
  `App\Services\AccountingService` is now a thin facade over `LedgerService`, and
  savings, loan repayment/disbursement, and manual journal flows post through the same
  engine with deterministic idempotency keys. `AccountingService::recordSale` separates
  revenue and COGS entries and debits `loan.receivable` for loan sales.

Verification:
- `artisan test --compact tests/Feature/LedgerServiceTest.php` → 10 passed, 48
  assertions: running balances across two posts, idempotent replay, actor/source
  metadata, closed period, inactive/control accounts, unmapped purpose, unbalanced and
  float rejection, mirrored reversal, and draft reversal refusal.
- `artisan test --compact tests/Feature/AccountMappingTest.php` → 29 passed, 82
  assertions: all 25 purposes resolve to the canonical postable account, resolver
  round-trip, fail-closed unmapped purpose, inactive/control rejection, and seeding from
  `DatabaseSeeder`.
- `artisan test --compact` on the accounting group (ledger, mappings, engine, modules,
  architecture) → 51 passed, 156 assertions. The architecture test proves only
  `LedgerService` creates journal entries/lines and that no numeric account code remains
  in `app/`.
- `artisan test --compact` on the money-flow group (savings, POS cash/loan, GRN,
  inventory FIFO, loans, uploads) → 40 passed, 241 assertions.
- Full suite → 228 passed, 1 failure: `Auth\RegistrationTest`, the pre-existing OPS-04
  remainder.
- `artisan migrate --force` → five migrations applied locally; chart and mappings
  seeded.
- `pint --dirty` → fixed and passed.
Follow-ups: ACC-06..ACC-12 remain — event integrations (interest runs, dividends,
transfers), financial reports, reconciliation, and period close. Reversal keeps original
lines on the ledger by design; report filters must use `onLedger`. No frontend or route
surface changed, so build/types-check were not rerun.

---

## 2026-11-18T23:20Z — ACC-06..ACC-12 — completed

Owner: AI assistant
Summary: Every money-moving flow in the app now posts through `LedgerService`, and the
ledger is reportable, exportable, reconcilable, and closeable.
- ACC-06/07/08 (finished earlier in this task): savings deposit/withdrawal, recurring
  debits, loan disbursement/repayment (including the new `processing_fee`, which posts
  to fee revenue), and procurement invoices/payment vouchers each post balanced entries
  with deterministic idempotency keys.
- ACC-09 — sales: added a `CREDIT` sale type (migration relaxes the enum), so a sale
  now debits `cash.bank` (CASH), `loan.receivable` (LOAN), or `receivable.members`
  (CREDIT); `SaleService` and POS refuse LOAN/CREDIT to walk-in customers. New
  `AccountingService::recordSaleReturn` reverses revenue into cash or the member
  receivable and restocks inventory/COGS, replay-safe per return key. Credit-sale
  returns must clear the receivable, never cash; unexpected refund purposes throw.
  POS UI exposes the credit option (disabled for walk-ins).
- ACC-10 — `EquityService` covers share purchases, dividend declaration and payment,
  uncollected and collected fines, bank charges, inventory shrinkage and gains, and
  reserve transfers. Every event requires a non-blank reference, rejects non-positive
  amounts, keys idempotency as `{event}:{reference}`, and attributes member-facing
  postings to the member.
- ACC-11 — `AccountingReportService` rebuilds trial balance (opening/period
  debit/credit/closing, normal-signed), income statement with an equal-length
  comparative window, balance sheet with a `balanced` flag, and a filterable ledger
  (account, member, date range). All read only `posted()` lines by
  `transaction_date`, so drafts and reversed originals are excluded by construction.
  `ReportCache` keeps a version key bumped by `LedgerService::post()`/`reverse()`, so
  results are cached for 5 minutes but never stale after a posting. Admin reporting
  pages gained export links backed by `exportTrialBalance`/`exportIncomeStatement`/
  `exportBalanceSheet` (streamed CSV), gated by `reports.export` — auditors hold it,
  the plain admin role does not.
- ACC-12 — `ReconciliationService` compares control accounts to their subledgers:
  savings (2100 per member vs account balances), loans (1300 vs outstanding principal),
  inventory (1400 vs on-hand value at unit cost), and dividends (2300 must net to zero
  until a dividend register exists). Mismatches are written to `activity_logs` as
  `reconciliation.mismatch`. `athrift:reconcile {module?}` exits non-zero on drift and
  is scheduled daily at 02:00. `athrift:accounting:close {period}` refuses drafts and
  unreconciled modules, posts a year-end closing entry into `equity.retained` for a
  December period (revenue debited/expense credited per purpose, replay-safe), writes
  `accounting.period.closed`, and opens the next calendar month.
  `athrift:accounting:open {period} --user=` requires a super admin and audits
  `accounting.period.reopened`.

Decisions worth remembering:
- Loan reconciliation uses outstanding principal, not `loans.balance`, because the
  loan record includes interest while `loan.receivable` tracks principal only.
- Dividends reconcile to zero because no dividend register/payout table exists yet;
  when one is added, swap the expectation for a register comparison.
- Sale returns are accounting-only until MKT-07 wires the marketplace return flow.
- Laravel 13 has no `Event::nightly()`; the schedule uses `dailyAt('02:00')`.

Verification:
- `artisan test --compact` on SalesPosting, EquityPosting, AccountingReports,
  AccountingModules, ReconciliationCommand, PeriodClose → 41 passed, 166 assertions.
  Earlier targeted runs: sales 8, equity 8, reports 8, reconciliation 5, period close 6.
- `artisan test --compact` (full suite) → 289 passed, 1272 assertions, 1 failure:
  `Auth\RegistrationTest`, the pre-existing OPS-04 remainder.
- `artisan migrate --force` → `add_processing_fee_to_loan_products`,
  `add_procurement_purposes_to_invoices_and_vouchers`,
  `allow_credit_sale_type_on_sales_table` applied.
- `npm run build` → passed; `npm run types:check` → 45 errors, identical to the
  recorded baseline (none in files touched by this task).
- `pint --dirty` → fixed four files and passed.
Follow-ups: MKT-07 should call `recordSaleReturn` from the marketplace return flow;
MKT-08 stock adjustments should go through `EquityService::recordInventoryShrinkage`/
`recordInventoryGain`. A dividends register is still needed for ACC-12's dividend check.

## 2026-11-19T03:14Z — MKT-01..MKT-05 — completed

What shipped:
- MKT-01 — `sales` is now the order header. New columns: `order_no` (unique
  `ORD-YYYYMM-####`), `channel` (pos|portal), `payment_method`, `payment_status`,
  `subtotal`/`discount_total`/`delivery_fee`, `fulfilment_type`, `delivery_address`,
  `placed_at`/`fulfilled_at`/`cancelled_at`, `processed_by`, `loan_id`; `sale_items.cost_at_sale`
  and `products.loan_eligible`. Child tables `sale_payments`, `sale_returns`,
  `sale_return_items`. Lifecycle in `App\Commerce\OrderStatus` with explicit
  `allowedTransitions()` and `InvalidOrderTransitionException`. Default status is
  `pending_payment`. Five commerce permissions seeded; auditor gets view-only
  (admin gets view/manage/approve/returns/stock adjust).
- MKT-04 — `App\Commerce\OrderService` is the single order writer for POS and portal.
  `POSController` and the legacy `SaleService` both delegate to it. Stock always moves
  through `InventoryService`, money through `AccountingService`. Prices are
  server-authoritative (client-submitted prices/totals are ignored and covered by test).
- MKT-02 — Member storefront: `/portal/shop` listing with search/category/price filters,
  product detail, session cart (`App\Commerce\Cart`), add/update/remove with stock checks.
- MKT-03 — Portal checkout: savings, transfer, cash-at-pickup and item-loan methods
  (card rejected), pickup/delivery with required address, idempotent submission.
  Savings settles via `SavingsService::withdraw`; loan creates an itemized Loan.
  Transfer/cash orders stay `pending_payment` with provisional lines and no stock or
  ledger movement. Member order history and receipt pages under `/portal/orders`.
- MKT-05 — Admin order management: `/admin/commerce/orders` (filters: channel, status,
  payment status, member, search by order number/customer/phone, date range; paginated),
  order detail with items/payments/returns/timeline, confirm bank transfer with reference,
  cancel with mandatory reason, refund gated by `commerce.orders.approve`, and
  `/admin/commerce/returns` list. Staff can only reach actions their permission allows;
  refund and cancel buttons render from a server-provided `can` prop.

Decisions worth remembering:
- Allocation happens at payment confirmation, not reservation: unpaid orders hold
  provisional per-product lines (stock checked at placement, FIFO cost estimated); on
  confirmation these are replaced with per-batch rows so cancel/refund can restore each
  batch and post matching COGS. Prevents overselling between placement and confirmation
  without a reservation table.
- Savings checkout posts two entries — savings withdrawal (Dr savings.control /
  Cr cash.bank) and the sale (Dr cash.bank / Cr revenue.sales) — netting to
  Dr savings.control / Cr revenue.sales. The whole order rolls back if the withdrawal fails.
- Idempotency for POS and portal lives on the unique `sale_payments.idempotency_key`;
  a replay returns the original sale and never duplicates stock or ledger rows.
- Credit sales settle into `processing` with `payment_status = unpaid` and post
  Dr receivable.members / Cr revenue.sales. Cancel/refund are blocked while a linked
  loan is active ("Cancel the linked loan first").
- `SaleService` is retained as a thin adapter rather than deleted because removing a
  pre-existing file needs explicit approval; its only public method now delegates.
- `sale_returns` rows are not yet created by cancel/refund — those post the reversal
  journal only. MKT-07 adds partial returns on top of this schema.
- `delivery_fee` exists but stays zero until MKT-09 introduces delivery pricing.

Verification:
- `artisan test --compact tests/Feature/AdminOrderTest.php` → 9 passed, 84 assertions.
- `artisan test --compact` across AdminOrder, PosFlow, Storefront, Checkout,
  OrderLifecycle and SalesPosting → 52 passed, 262 assertions.
- `artisan test --compact` (full suite) → 331 passed, 1486 assertions, 1 failure:
  `Auth\RegistrationTest`, the pre-existing OPS-04 remainder.
- `artisan migrate --force` → `2026_11_19_000003_set_default_order_status` applied.
- `npm run build` → passed; `npm run types:check` → 45 errors, identical to baseline.
- `pint --dirty` → fixed OrderService, SaleService and OrderLifecycleTest; no violations
  remain in the new controller or test.
Follow-ups: MKT-06 fulfilment (`ready`/`fulfilled` transitions and batch allocation view),
MKT-07 partial returns writing `sale_returns` + `recordSaleReturn`, MKT-08 stock
adjustments via `EquityService`, MKT-09 delivery fee posting to `revenue.delivery`,
MKT-10 marketplace reports. Fix the OPS-04 registration/guard mismatch in Task #8.

## 2026-11-19T04:08Z — MKT-06..MKT-10 — completed

What shipped:
- MKT-06 — Fulfilment endpoints `orders.ready`, `orders.dispatch`, `orders.fulfil`
  (`commerce.orders.manage`) built on `OrderService::markReady/dispatch/fulfil`, which
  enforce `OrderStatus` transitions (delivery must dispatch before fulfilment, pickup must
  be ready). Order detail renders the actions from server-side `can` props and shows
  per-batch item lines. No `deliveries` table: fulfilment type plus `dispatched` status is
  sufficient for courier handoff.
- MKT-07 — `App\Commerce\ReturnService` request/approve/reject on `sale_returns`;
  quantity ≤ sold − already requested, fulfilled-only, config return window
  (`commerce.returns.window_days`, default 7), refund ceiling = amount paid. Approval
  restores the original batch (traceability), posts the dedicated
  `sale.return:{id}` reversal plus matching COGS and inventory restore, supports
  cash/bank/savings/credit-note refunds, and flips the order to `refunded` when every
  line is returned. Admin returns page lists returned lines/restock flags with
  approve/reject controls; order detail exposes a per-line return request form.
- MKT-08 — `POST /admin/commerce/inventory/adjust` (`commerce.stock.adjust`) through
  `App\Commerce\StockAdjustmentService`: signed quantity, reason (damage, expiry, theft,
  count correction, transfer), note, optional unit cost for gains. Gains post
  Dr inventory / Cr 4500 (`recordInventoryGain`); shrinkage posts weighted FIFO average
  Dr 5600 / Cr inventory and burns batches oldest-first; below-zero and untracked
  products are refused. Every adjustment writes `inventory_transactions` with `reason`
  and `actor_id` (new columns via migration). Inventory page hosts the adjustment form,
  stock tones, and the last ten adjustments.
- MKT-09 — Portal delivery orders add `commerce.delivery.fee` (default ₦500) to the
  order total and persist `subtotal`/`delivery_fee`. `recordSale` debits full proceeds
  but credits goods to `revenue.sales` (4300) and fee to `revenue.delivery` (4600), both
  only when non-zero. New account 4600 and mapping `revenue.delivery` seeded by an
  idempotent migration. Cart summary shows the fee; pickup orders stay fee-free.
- MKT-10 — `App\Commerce\MarketplaceReportService` + `/admin/commerce/reports`
  (`reports.view`) and `/admin/commerce/reports/export` (`reports.export`). Reports cover
  settled statuses only (paid/processing/ready/dispatched/fulfilled): totals, per day,
  channel, member (walk-in bucket), category and product with quantity-weighted COGS,
  margin and margin rate; returns by product/reason with return rate; batch valuation vs
  the `inventory`-mapped ledger account with variance; slow movers
  (`commerce.reports.slow_mover_days`, default 30) and low stock
  (`commerce.reports.low_stock_threshold`, default 5). CSV export streams
  Summary/Channel/Category/Product rows and is gated by `reports.export` (admin views but
  cannot export; auditor can). Trade Reports entry added to the Commerce sidebar.

Decisions worth remembering:
- Returns restore the original batch instead of creating a new one; COGS reversal uses
  that batch's `cost_at_sale`, so restock and money reversal always agree.
- Report COGS is `cost_at_sale × quantity` — `sale_items.cost_at_sale` is a unit cost.
  Summing it directly understated margin by the unit count; the report now reconciles
  with `expense.cogs` for the period. Fully returned orders drop out of revenue because
  they end `refunded`, which exactly offsets their reversal, so ledger revenue/COGS and
  report totals still match.
- Inventory account lookup in reports goes through the `inventory` purpose mapping,
  never a literal `1400`, to satisfy the architecture guard.
- Delivery fee income stays zero until a fee is charged; the conditional credit keeps
  pickup/counter sales at two lines.
- Report date filtering is inclusive day-range (`placed_at` between startOfDay and
  endOfDay); returns use `created_at` because completion moves revenue at approval time.

Verification:
- `artisan test --compact tests/Feature/MarketplaceReportsTest.php` → 3 passed, 150 assertions.
- `artisan test --compact` across FulfilmentTest + ReturnsTest → 24 passed, 194 assertions.
- `artisan test --compact tests/Feature/AdminOrderTest.php` → 10 passed, 127 assertions.
- `artisan test --compact tests/Feature/StockAdjustmentTest.php` → 6 passed, 35 assertions.
- `artisan test --compact tests/Feature/DeliveryTest.php` → 4 passed, 17 assertions.
- `artisan test --compact` (full suite) → 360 passed, 1843 assertions, 1 failure:
  `Auth\RegistrationTest`, the pre-existing OPS-04 remainder.
- `artisan migrate --force` → adjustment columns and delivery-income seeding applied.
- `npm run build` → passed; `npm run types:check` → 44 errors (baseline 45; one fewer
  after the inventory layout import fix, no new errors in report code).
- `pint --dirty` → passed after fixing style in `MarketplaceReportService`,
  `ReturnService` and `StockAdjustmentService`.

Follow-ups: Task #8 turns the suite into a CI gate, fixes the OPS-04 registration/guard
mismatch, and closes the remaining TypeScript baseline debt.

---

## 2026-11-20T00:55Z — OPS-01..OPS-09 — completed

Owner: AI assistant
Summary: Finished the QA, CI, and production-readiness pass.
- OPS-01: dashboard metrics now come from real domain/ledger data (contribution,
  loan, cash, income, approval queues, revenue series); removed the mock fallbacks and
  fixed the portal dashboard prop mismatch (`stats` was read from `auth.stats`).
- OPS-02: structural authorization tests enumerate every parameterless admin route for
  guests, members, and unprivileged admins; dataset extended to orders, returns, trade
  reports, GRN, catalog, and export boundaries.
- OPS-03: accounting invariant suite proves balanced postings, rejection of unbalanced
  journals, closed-period enforcement, idempotent replay, reversal neutrality, and
  savings/loan/inventory subledger-to-ledger agreement.
- OPS-06: CI now gates TypeScript, ESLint, Prettier, Pint, PWA tests, and dependency
  audits; the old auto-commit lint workflow is checks-only.
- OPS-07: FiscalPeriodSeeder (idempotent current+next month), environment-guarded
  DemoSeeder, credential-enforcing ProductionSeeder, production-safe RbacSeeder, and a
  seeders test proving the demo dataset reconciles cleanly.
- OPS-08: `SecurityHeaders` middleware (nosniff, frame options, referrer policy,
  permissions policy, production CSP, HSTS on secure requests), `TRUSTED_PROXIES`
  support, production session guidance in `.env.example`, and
  `docs/implementation/07-PRODUCTION-RUNBOOK.md` covering configuration, web-server
  rules, release steps, and incident response.
- OPS-09: restored the missing Inertia pages (`admin/rbac/permissions`,
  `admin/rbac/roles/create`, `admin/rbac/roles/edit`, `admin/accounting/bills/show`),
  replaced the roles-index placeholder with a real role table, and re-registered the
  bill detail route under `accounting.bills.view`.
- Discovered and fixed a real production defect: no `notifications` table existed even
  though loan notifications deliver on the database channel. Added the standard
  `create_notifications_table` migration and made loan notification copy null-safe
  (`loan->product?->name`; the old code referenced a non-existent `loanProduct`
  relation and fataled when a loan had no product).
- Cleared the frontend lint/format baseline (ESLint 319 errors + Prettier 68 files) so
  the new CI gates pass, moving the mid-file `DashboardLineChart` import, removing dead
  imports, and replacing GRN `@ts-ignore` error access with a typed lookup helper.
Files: `app/Http/Middleware/SecurityHeaders.php`, `bootstrap/app.php`, `.env.example`,
`app/Notifications/LoanApprovedNotification.php`,
`app/Notifications/LoanDisbursedNotification.php`, `database/migrations/2026_11_20_005230_create_notifications_table.php`,
`routes/admin.php`, `resources/js/pages/admin/rbac/permissions.tsx`,
`resources/js/pages/admin/rbac/roles/index.tsx`,
`resources/js/pages/admin/rbac/roles/create.tsx`,
`resources/js/pages/admin/rbac/roles/edit.tsx`,
`resources/js/pages/admin/accounting/bills/show.tsx`,
`resources/js/layouts/AdminLayout.tsx`, `resources/js/pages/admin/dashboard.tsx`,
`resources/js/pages/admin/commerce/grn/create.tsx`, `eslint.config.js`,
`tests/Feature/AdminAuthorizationTest.php`, `tests/Feature/SecurityHeadersTest.php`,
`docs/implementation/07-PRODUCTION-RUNBOOK.md`
Verification:
- `artisan test --compact` → 395 passed, 2388 assertions.
- `artisan test --compact tests/Feature/AdminAuthorizationTest.php` → 41 passed, 414
  assertions (includes the restored pages and bill-detail boundary).
- `artisan test --compact tests/Feature/SecurityHeadersTest.php tests/Feature/PwaTest.php`
  → 9 passed, 61 assertions.
- `artisan test --compact tests/Feature/AccountMappingTest.php tests/Feature/AccountingFoundationTest.php`
  → 32 passed, 151 assertions (previously 3 failures from the missing table).
- `npm run build` → passed; `npm run types:check` → passed (0 errors);
  `npm run lint:check` → 0 errors (4 TanStack compiler warnings);
  `npm run format:check` → all files formatted.
- `vendor/bin/pint --test` → 325 files pass.
- `artisan route:list --path=admin/accounting/bills` and `--path=admin/rbac` confirm
  `bills.show`, `roles.create`, `roles.edit`, and `permissions.index` are registered.
Follow-ups: none for Task #8; the suite, type check, lint, format, and Pint are all
green gates. Remaining P2/P3 roadmap items are outside the completion program.

---

## 2026-11-20T09:47Z — OPS-06 (PHPStan gate) — completed

Owner: AI assistant
Summary: Closed the last release gate — the CI `Run Type Analysis` step
(`composer types:check` → PHPStan level 7) was failing with 553 errors, almost all
legacy model/docblock typing debt (`property.notFound`, `missingType.generics`,
`missingType.return`, `argument.type`) rather than runtime faults.
- Moved seeder credential reads and the trusted-proxy setting out of runtime code:
  new `config/seed.php` (admin email/password, fed by `SEED_ADMIN_*` /
  `SUPER_ADMIN_*`) is now used by `ProductionSeeder`, `RbacSeeder`, and `DemoSeeder`,
  so `config:cache` deployments keep working. `bootstrap/app.php` keeps reading
  `env('TRUSTED_PROXIES')` directly with a scoped PHPStan ignore: config is not yet
  bound when the middleware callback runs — switching it to `config()` crashed
  `artisan` during boot, which the run confirmed before reverting.
- Added `phpstan-baseline.neon` (553 frozen legacy errors) and included it from
  `phpstan.neon`; new code must not add entries and the baseline should shrink as
  typing debt is paid down.
- Updated `SeedersTest` to set `config('seed.admin.*')` instead of `putenv`, since
  config is what the seeders now read.
- Documented the baseline policy in the production runbook and added commented
  `SEED_ADMIN_*` keys to `.env.example`.
Files: `config/seed.php`, `phpstan.neon`, `phpstan-baseline.neon`,
`bootstrap/app.php`, `database/seeders/ProductionSeeder.php`,
`database/seeders/RbacSeeder.php`, `database/seeders/DemoSeeder.php`,
`tests/Feature/SeedersTest.php`, `.env.example`,
`docs/implementation/07-PRODUCTION-RUNBOOK.md`
Verification:
- `vendor/bin/phpstan analyse` → `[OK] No errors`.
- `artisan test --compact tests/Feature/SeedersTest.php` → 4 passed, 94 assertions.
- `artisan test --compact` (full suite) → 395 passed, 2388 assertions.
- `vendor/bin/pint --test` → 326 files pass.
- `artisan about` boots after the bootstrap revert (no config binding crash).
Note: generating the baseline locally required bypassing a broken Herd
`auto_prepend_file` for PHPStan's worker process (scratch ini in `.qoder-php/`,
removed afterwards; no project files involved). CI is unaffected.
Follow-ups: pay down the PHPStan baseline incrementally (start with the marketplace
services and order controllers); optionally move trusted proxies into a service
provider that runs after configuration is loaded.

---

## 2026-11-20T10:33Z — OPS-06b (PHPStan paydown) — completed

Owner: AI assistant
Summary: Paid the frozen PHPStan baseline down from 553 errors to zero and deleted it.
`phpstan.neon` no longer includes a baseline, so any new Larastan level-7 error fails
`composer types:check`/CI. The debt was typed out rather than suppressed:
- Models: added `@property`/`@property-read` annotations for aggregate and derived
  columns (e.g. `Product::$stock` from `withSum('batches as stock')`), typed relations
  with `@return BelongsTo<X, $this>`, `@use HasFactory<XFactory>`, and shape docblocks
  for JSON columns (`ActivityLog::$old_values` etc.). Added
  `JournalEntry::LEDGER_STATUSES` and made `onLedger()`/whereHas filters use it so the
  status literals are typed once.
- Services/reports: converted raw `DB::` aggregate rows to `toBase()` + `stdClass`
  accessors (`ReconciliationService`, `AccountingReportService`,
  `CloseAccountingPeriod`), `array_values()` on list-shaped returns, and explicit
  `(float)`/`(string)` casts where decimal casts and aggregates return `int|float|string`.
- Controllers/commands: `findOrFail((string) …)` for `Model|Collection` returns,
  `fopen() === false` guards on CSV exports, `fwrite`/stream narrowing for the KYC
  privatiser, typed closure params for import headers and GRN items, and widened array
  shapes for `OrderService` options (POS and portal) so call sites agree.
- Notifications: typed `memberName(object $notifiable)` helper instead of dynamic
  `$notifiable->name`.
- Seeders: seeders may run without an artisan command, so a new
  `Database\Seeders\Concerns\ReportsProgress` trait exposes `consoleCommand(): ?Command`
  (framework property is untyped and null at runtime; Larastan stub declares it
  non-null). Progress calls now use `?->`. This also fixes a real crash the suite caught
  in `SeedersTest` when invoking `DemoSeeder::run()` directly.
- Deleted `phpstan-baseline.neon` and its include, plus a stale accidental
  `phpstan-out.json` scan artifact committed earlier.
Files: ~95 files under `app/` (models, services, reporting, notifications, middleware,
controllers, console commands), `database/seeders/*`, new
`database/seeders/Concerns/ReportsProgress.php`, `database/migrations/2026_11_19_000001_extend_sales_for_orders.php`,
`phpstan.neon`, deleted `phpstan-baseline.neon` and `phpstan-out.json`,
`docs/implementation/07-PRODUCTION-RUNBOOK.md` (static-analysis policy updated)
Verification:
- `phpstan analyse` (level 7, no baseline) → `[OK] No errors`.
- `artisan test --compact` → 395 passed, 2388 assertions.
- `vendor/bin/pint --dirty --format agent` → passed.
- `npm run types:check` → clean; `npm run lint:check` → 0 errors (4 pre-existing
  react-hooks warnings); `npm run format:check` → clean.
Follow-ups: none — PHPStan debt is closed. Keep the no-baseline policy enforced in CI.

---

## 2026-11-27T21:41Z — PHASE 9 (GAP plan) — completed

Owner: AI assistant
Summary: Authored the completion-gap plan (`08-COMPLETION-GAPS.md`) covering the four
unscheduled follow-ups plus the PWA-05 backlog item, after re-verifying each gap in code:
- GAP-01: `TscaUploadController::store` / `TsccUploadController::store` persist duplicate
  IPPIS rows and the jobs post each with a row-scoped idempotency key, so duplicates in
  one file credit twice. Plan: ingest-time rejection via `UploadRowGuard` + job-level
  duplicate guard (later rows `failed`), tests for both upload types.
- GAP-02: `OrderService::createLoanForSale()` creates every sale-linked loan `active`
  with no `approved_by_id`/`approved_at` and never generates a repayment schedule; the
  same helper backs portal checkout, so members self-issue loans. Plan: extract
  `LoanIssuanceService`, POS records the staff approver + schedule, portal loan orders
  stay `pending_payment` until `approveLoanOrder()`, and add
  `athrift:backfill-loan-schedules` for existing active loans. Ledger stays single-posted
  (sale posting already debits `loan.receivable`).
- GAP-03: portal `deposit` credits the balance immediately (self-declared). Plan reuses
  the existing `savings_contributions.status` enum and `savings.contributions.approve`
  permission: declaration columns, `declareDeposit`/`confirmDeposit`/`rejectDeposit`,
  admin confirm UI, reporting filters.
- GAP-04: Paystack adapter behind a `manual` default, with signature-verified idempotent
  webhook feeding `confirmDeposit`; blocked on provider decision (blockedBy GAP-03).
- GAP-05: no `/portal/notifications` inbox and the service worker lacks push handlers;
  plan covers VAPID/subscriptions/inbox, gated on dependency approval for
  `laravel-notification-channels/webpush`.
Updated the roadmap phase table, task index, and the README document map; created board
tasks #28–#32 with GAP-04 blocked by GAP-03.
Files: `docs/implementation/08-COMPLETION-GAPS.md` (new),
`docs/implementation/00-ROADMAP.md`, `docs/implementation/README.md`,
`docs/implementation/TASK_LOG.md`
Verification: docs-only change — no PHP/TS edits, so Pint/PHPStan/Pest were not rerun;
each gap claim was re-checked against the current source before writing
(`OrderService.php:662`, `ProcessTscaUpload`, `ProcessTsccUpload`, portal
`SavingsController::deposit`, `public/sw.js`, `HandleInertiaRequests`).
Follow-ups: start with GAP-01, then GAP-02 and GAP-03; GAP-04 waits on the provider
decision/keys; GAP-05 waits on dependency approval (inbox can ship without push).




---

## 2026-11-27T21:57Z — GAP-01 (duplicate IPPIS rows) — completed

Owner: AI assistant
Summary: TSCA/TSCC uploads now reject a file that lists the same IPPIS number more than
once, and the processing jobs defend against duplicates that slip past ingest.
- New `App\Services\UploadRowGuard::assertUniqueIppis()` throws a `ValidationException`
  on the `file` key naming each duplicated IPPIS and its spreadsheet row numbers.
- Both upload controllers call the guard before storing the file; no upload row or
  contribution is created when it fails.
- Both processing jobs iterate pending rows in deterministic order and mark any later
  row for an already-processed IPPIS `failed` with a duplicate message, so a retry or a
  seeded duplicate can never credit/repay twice.
Files: `app/Services/UploadRowGuard.php` (new), `app/Http/Controllers/Uploads/TscaUploadController.php`,
`app/Http/Controllers/Uploads/TsccUploadController.php`, `app/Jobs/ProcessTscaUpload.php`,
`app/Jobs/ProcessTsccUpload.php`, `tests/Feature/UploadDuplicateTest.php` (new)
Verification:
- `artisan test --compact tests/Feature/UploadDuplicateTest.php` → 5 passed, 23 assertions.
- Upload regression files → 18 passed, 101 assertions.
- `phpstan analyse` (level 7, no baseline) → `[OK] No errors`.
- `vendor/bin/pint --dirty --format agent` → passed.
Follow-ups: none.

---

## 2026-11-27T21:58Z — GAP-02 (loan issuance integrity) — completed

Owner: AI assistant
Summary: Sale-linked loans now have an approval trail and an amortisation schedule, and
members can no longer self-issue loans through portal checkout.
- New `App\Services\LoanIssuanceService`: `activate()` records `approved_by_id`/`approved_at`/
  `disbursed_at` and builds the monthly schedule exactly once; the schedule rounds each
  instalment to 2 dp and puts the rounding remainder on the final instalment so portions
  sum to the loan's principal and interest. Sale-linked loans post no disbursement
  journal (the sale posting already debits `loan.receivable`).
- `LoanDisbursementService` delegates schedule generation to the new service; behaviour
  and journal keys are unchanged for cash loans.
- `OrderService`: POS LOAN sales require a staff actor and activate the loan with that
  approver; portal loan orders are created `pending_payment`/`unpaid` with the loan
  `pending` and only settle through new `approveLoanOrder()` (loan activation, held-stock
  allocation, confirmed payment `loan:{id}`, revenue/COGS) and `rejectLoanOrder()`
  (loan rejected, order cancelled, pending payment failed). Cancelling a pending loan
  order also rejects the linked loan. `confirmPayment()` refuses loan orders so the
  approval path cannot be bypassed.
- Admin UI: order detail shows "Approve loan & settle order" / "Reject loan order" for
  pending loan orders, gated on `loans.approve`; the general admin role intentionally
  lacks that permission, so `loan_officer` gained `commerce.orders.view` to open the
  order it approves.
- New `athrift:backfill-loan-schedules` command generates schedules for active/approved
  loans with none (skips zero-tenure loans) and is idempotent.
Files: `app/Services/LoanIssuanceService.php` (new), `app/Services/LoanDisbursementService.php`,
`app/Commerce/OrderService.php`, `app/Http/Controllers/Admin/OrderController.php`,
`routes/admin.php`, `database/seeders/RbacSeeder.php`,
`app/Console/Commands/BackfillLoanSchedules.php` (new),
`resources/js/pages/admin/commerce/orders/show.tsx`,
`tests/Feature/PosLoanSaleTest.php`, `tests/Feature/CheckoutTest.php`,
`tests/Feature/PortalLoanCheckoutTest.php` (new), `tests/Feature/BackfillLoanSchedulesTest.php` (new)
Verification:
- `artisan test --compact tests/Feature/PosLoanSaleTest.php tests/Feature/CheckoutTest.php
  tests/Feature/AdminOrderTest.php tests/Feature/LoanManagementTest.php
  tests/Feature/LoanPostingTest.php tests/Feature/LoanRepaymentSecurityTest.php
  tests/Feature/OrderLifecycleTest.php` → 53 passed, 330 assertions.
- `artisan test --compact tests/Feature/PortalLoanCheckoutTest.php
  tests/Feature/BackfillLoanSchedulesTest.php` → 8 passed, 60 assertions.
- `artisan test --compact` (full suite) → 408 passed, 2483 assertions.
- `phpstan analyse` (level 7, no baseline) → `[OK] No errors`.
- `vendor/bin/pint --dirty --format agent` → passed; `npm run types:check` → clean.
Follow-ups: run `athrift:backfill-loan-schedules` once after deploy. Portal loan orders
hold stock only by availability check while pending (same soft-hold as transfer/cash);
approval can fail on stock exhaustion, in which case nothing is issued.

---

## 2026-11-27T22:07Z — GAP-03 (deposits declare → confirm) — completed

Owner: AI assistant
Summary: Member deposits no longer credit a balance on self-declaration; they are
declared and must be confirmed by finance.
- Migration adds `channel`, `external_reference`, `declared_at`, `confirmed_at`,
  `confirmed_by_id` (FK users, nullOnDelete), `failure_reason` to
  `savings_contributions` plus a `(status, type)` index. Existing rows stay `completed`.
- `SavingsService`: new `declareDeposit()` (validates amount/channel, honours the
  checkout idempotency key, writes a `pending` deposit with `declared_at`, no balance or
  ledger movement), `confirmDeposit()` (locks the contribution and account, credits the
  balance once, posts `savings.deposit:{id}`, records `confirmed_at/confirmed_by_id`;
  re-confirm is a no-op), and `rejectDeposit()` (pending → `failed` + reason). Trusted
  `deposit()`/withdraw/interest paths are unchanged and stamp `declared_at`/`confirmed_at`.
  Every transition writes an `ActivityLog` entry.
- Portal: the deposit endpoint now declares; the savings page adds a channel select and
  payment reference, a pending-declarations panel, and a message that finance credits the
  deposit. Member statement, transaction feed, and recent-activity widget now filter
  `status = completed`.
- Admin: `GET /admin/savings/contributions/pending`, `POST .../{contribution}/confirm`,
  `POST .../{contribution}/reject` gated on `savings.contributions.approve`, a new
  `admin/savings/pending` queue page (confirm + inline reject), and a "Deposit
  Confirmations" nav entry. The `admin` role now holds `savings.contributions.approve`
  (previously only super_admin did, which made the queue unreachable).
Files: `database/migrations/2026_11_27_215824_add_declaration_columns_to_savings_contributions_table.php`
(new), `app/Models/SavingsContribution.php`, `app/Services/SavingsService.php`,
`app/Http/Controllers/Portal/SavingsController.php`, `app/Http/Controllers/Portal/DashboardController.php`,
`app/Http/Controllers/Portal/TransactionController.php`, `app/Http/Controllers/Portal/StatementController.php`,
`app/Http/Controllers/Admin/SavingsController.php`, `routes/admin.php`,
`database/seeders/RbacSeeder.php`, `resources/js/pages/portal/savings/index.tsx`,
`resources/js/pages/admin/savings/pending.tsx` (new), `resources/js/layouts/AdminLayout.tsx`,
`tests/Feature/SavingsDepositConfirmationTest.php` (new), `tests/Feature/SavingsConcurrencyTest.php`
Verification:
- `artisan test --compact tests/Feature/SavingsDepositConfirmationTest.php
  tests/Feature/SavingsConcurrencyTest.php tests/Feature/SavingsPostingTest.php
  tests/Feature/ProcessRecurringDebitsTest.php tests/Feature/PortalOwnershipTest.php`
  → 35 passed, 175 assertions.
- `artisan test --compact` (full suite) → 416 passed, 2562 assertions.
- `phpstan analyse` (level 7, no baseline) → `[OK] No errors`.
- `vendor/bin/pint --dirty --format agent` → passed; `npm run types:check` → clean;
  `npm run lint:check` → 0 errors (4 pre-existing warnings); `npm run build` → succeeded.
Follow-ups: re-run `RbacSeeder` on deploy so the admin role picks up
`savings.contributions.approve`. Provider-based auto-confirmation is GAP-04.

---

## 2026-11-28T05:28Z — GAP-05 (part 3: member notification inbox) — completed

Owner: AI assistant
Summary: Members can now read the `database` notifications the app already sends; push
delivery (parts 1–2) stays deferred pending approval for
`laravel-notification-channels/webpush`.
- `Portal\NotificationController` lists the authenticated member's notifications
  (20/page, paginated) with a derived title per notification class, message, deep link,
  read timestamp, and the member's unread count. `markRead` only updates the caller's own
  unread rows; `markAllRead` marks the caller's inbox read and flashes a success message.
- Routes: `GET /portal/notifications` (`portal.notifications.index`),
  `POST /portal/notifications/{notification}/read` (`portal.notifications.read`),
  `POST /portal/notifications/read-all` (`portal.notifications.read-all`), all inside the
  auth + `MemberActive` group.
- `HandleInertiaRequests` shares `unread_notifications`; `NavItem` gains an optional
  `badge`; `NavMain` renders it; the portal sidebar gets a Bell "Notifications" entry
  showing the unread count.
- New `portal/notifications` page: unread highlighting, per-row "Mark read" and "View"
  deep link, "Mark all as read", empty state, and pagination.
- `LoanApprovedNotification`, `LoanDisbursedNotification`, and
  `RepaymentReminderNotification` payloads now include a relative `url` deep link (the
  reminder also carries `loan_id`).
Files: `app/Http/Controllers/Portal/NotificationController.php` (new), `routes/portal.php`,
`app/Http/Middleware/HandleInertiaRequests.php`, `app/Notifications/LoanApprovedNotification.php`,
`app/Notifications/LoanDisbursedNotification.php`, `app/Notifications/RepaymentReminderNotification.php`,
`resources/js/pages/portal/notifications.tsx` (new), `resources/js/components/app-sidebar.tsx`,
`resources/js/components/nav-main.tsx`, `resources/js/types/navigation.ts`,
`resources/js/types/global.d.ts`, `tests/Feature/NotificationInboxTest.php` (new)
Verification:
- `artisan test --compact tests/Feature/NotificationInboxTest.php` → 5 passed, 31 assertions.
- `artisan test --compact` (full suite) → 421 passed, 2593 assertions.
- `phpstan analyse` (level 7, no baseline) → `[OK] No errors`.
- `vendor/bin/pint --dirty --format agent` → passed; `npm run types:check` → clean;
  `npm run lint:check` → 0 errors (4 pre-existing warnings); `npm run build` → succeeded.
Follow-ups: push subscriptions/delivery (GAP-05 parts 1–2) need approval to install
`laravel-notification-channels/webpush` plus VAPID keys; the inbox works without them.

---

## 2026-11-28T05:59Z — GAP-05 parts 1–2 (web push subscriptions + delivery) — completed

Owner: AI assistant
Summary: Members can opt this device into push and receive loan, repayment, and order
updates through the service worker. Dependency approved by the user in-session.
- Added `laravel-notification-channels/webpush:^13.0` (supports Laravel 13) and published
  `config/webpush.php` (`VAPID_PUBLIC_KEY`/`VAPID_PRIVATE_KEY`/`VAPID_SUBJECT`, table and
  connection settings) plus the package `push_subscriptions` migrations. `.env.example`
  documents the keys; local keys generated with `webpush:vapid` (Windows requires
  `OPENSSL_CONF` pointing at Herd's `extras/ssl/openssl.cnf`).
- `User` uses `HasPushSubscriptions`. New `Portal\PushSubscriptionController` handles
  `POST /portal/push/subscriptions` (validates endpoint/keys, upserts per endpoint and
  moves the endpoint to the re-subscribing member) and `DELETE` (removes only the
  caller's row); both live in the auth + `MemberActive` group.
- `HandleInertiaRequests` shares `vapid_public_key`; `app.blade.php` exposes a
  `csrf-token` meta tag for the fetch calls.
- `LoanApprovedNotification`, `LoanDisbursedNotification`, and
  `RepaymentReminderNotification` gained the WebPush channel and `toWebPush()` payloads
  (title, short body, same-origin deep link). New `OrderReadyNotification` fires from
  `OrderService::markReady()` after commit for member orders.
- `public/sw.js`: `push` renders a notification (payload title/body/data.url), 
  `notificationclick` focuses an existing window or opens the deep link, and
  `pushsubscriptionchange` asks the page to re-subscribe; URLs are restricted to the
  app origin. `VERSION` bumped to `athrift-v2`; no new cache writes.
- `resources/js/pwa.ts`: `enablePushNotifications()` (user-gesture permission, VAPID
  subscribe, authenticated POST), `disablePushNotifications()`, `hasPushSubscription()`,
  and `registerPushResubscribe()` (handles the worker's change message using the stored
  key). `app.tsx` registers the resubscribe listener.
- Settings/profile shows a member-only "Push notifications" card with Enable/Disable and
  a blocked-permission message.
Files: `composer.json`, `composer.lock`, `config/webpush.php` (new),
`database/migrations/2026_11_28_054129_create_push_subscriptions_table.php` (new),
`database/migrations/2026_11_28_054129_increase_push_subscriptions_endpoint_length.php` (new),
`app/Models/User.php`, `app/Http/Controllers/Portal/PushSubscriptionController.php` (new),
`routes/portal.php`, `app/Http/Middleware/HandleInertiaRequests.php`,
`resources/views/app.blade.php`, `app/Notifications/LoanApprovedNotification.php`,
`app/Notifications/LoanDisbursedNotification.php`, `app/Notifications/RepaymentReminderNotification.php`,
`app/Notifications/OrderReadyNotification.php` (new), `app/Commerce/OrderService.php`,
`app/Http/Controllers/Portal/NotificationController.php`, `public/sw.js`,
`resources/js/pwa.ts`, `resources/js/app.tsx`, `resources/js/components/push-notifications-card.tsx` (new),
`resources/js/pages/settings/profile.tsx`, `resources/js/types/auth.ts`,
`resources/js/types/global.d.ts`, `.env.example`, `tests/Feature/PushSubscriptionTest.php` (new),
`tests/Feature/WebPushNotificationTest.php` (new), `tests/Feature/PwaTest.php`,
`resources/js/pages/admin/savings/pending.tsx`, `resources/js/pages/portal/savings/index.tsx`
(prettier)
Verification:
- `artisan test --compact tests/Feature/PushSubscriptionTest.php
  tests/Feature/WebPushNotificationTest.php tests/Feature/PwaTest.php` → 16 passed, 100 assertions.
- `artisan test --compact` (full suite) → 431 passed, 2647 assertions.
- `phpstan analyse` (level 7, no baseline) → `[OK] No errors`.
- `vendor/bin/pint --dirty --format agent` → passed; `npm run types:check` → clean;
  `npm run lint:check` → 0 errors (4 pre-existing warnings); `npm run format:check` →
  clean; `npm run build` → succeeded.
- `artisan migrate --force` applied the two push tables on the local MySQL database.
Follow-ups: production deploy needs `VAPID_*` keys and `php artisan migrate --force`;
service workers only run on HTTPS or localhost, so push cannot be exercised on
`http://athrift.test` — browser verification of the opt-in prompt remains manual on a
secure origin. Background sync stays intentionally unused (no money actions offline).

---

## 2026-11-28T06:20Z — GAP-04 — completed

Owner: AI assistant
Summary: Added a provider-agnostic payment adapter with Paystack behind the `manual`
default. `config/payments.php` selects `manual|paystack`; a `payment_transactions` table
records each attempt (ULID, unique reference, kobo-safe decimal amount, status, payload,
paid_at). `PaymentGateway` contract + `ManualGateway` (declare only) + `PaystackGateway`
(POST `transaction/initialize` in kobo, HMAC-SHA512 raw-body signature check,
`parseEvent`). `PaymentServiceProvider` binds by config. Portal deposits under the
paystack driver declare a pending contribution, create a pending transaction and redirect
to the hosted checkout (resuming an in-flight attempt via the stored authorization URL);
manual deployments keep the GAP-03 declare → finance-confirm flow untouched. New
`POST /webhooks/payments/paystack` (throttled, CSRF-exempt) rejects invalid signatures
with 401 and no writes, ignores unknown references, marks amount/status mismatches failed,
and on success calls the idempotent `SavingsService::confirmDeposit()` inside a
transaction; replays are no-ops via a terminal-status guard. Admin pending queue now
renders the provider reference and payment status.
Files: `config/payments.php` (new),
`database/migrations/2026_11_28_062000_create_payment_transactions_table.php` (new),
`app/Models/PaymentTransaction.php` (new), `app/Models/SavingsContribution.php`,
`app/Payments/Contracts/PaymentGateway.php` (new), `app/Payments/PaymentEvent.php` (new),
`app/Payments/ManualGateway.php` (new), `app/Payments/PaystackGateway.php` (new),
`app/Providers/PaymentServiceProvider.php` (new), `bootstrap/providers.php`,
`bootstrap/app.php`, `routes/web.php`,
`app/Http/Controllers/Webhooks/PaymentWebhookController.php` (new),
`app/Http/Controllers/Portal/SavingsController.php`,
`app/Http/Controllers/Admin/SavingsController.php`,
`resources/js/pages/admin/savings/pending.tsx`, `.env.example`,
`tests/Feature/PaymentGatewayTest.php` (new), `tests/Feature/PaymentWebhookTest.php` (new)
Verification:
- `artisan test --compact tests/Feature/PaymentGatewayTest.php
  tests/Feature/PaymentWebhookTest.php` → 16 passed, 70 assertions.
- `artisan test --compact` (full suite) → 447 passed, 2717 assertions.
- `phpstan analyse` (level 7, no baseline) → `[OK] No errors`.
- `vendor/bin/pint --dirty --format agent` → passed; `npm run types:check` → clean;
  `npm run lint:check` → 0 errors (4 pre-existing warnings); `npm run format:check` →
  clean; `npm run build` → succeeded.
- `artisan migrate --force` created `payment_transactions` on the local MySQL database.
Follow-ups: production needs `PAYMENTS_DRIVER=paystack`, `PAYSTACK_PUBLIC_KEY`,
`PAYSTACK_SECRET_KEY`, and the webhook URL registered in the Paystack dashboard as
`https://<domain>/webhooks/payments/paystack`. `Inertia::location()` answers 409 for
Inertia visits and 302 for plain form posts, so the checkout redirect is asserted with
the `X-Inertia` header. Paystack charges above the declared amount are rejected as
mismatches rather than partially credited; refunds/settlement reconciliation stay out of
scope for this gap.

---

## 2026-11-28T06:58Z — LANDING-01 — completed

Owner: AI assistant
Summary: Replaced the default Laravel welcome screen with an editable marketing landing
page. `LandingPage` is a singleton content record (hero, CTA, stats, features, steps,
testimonials, FAQs, contact, SEO) backed by shipped defaults so `/` renders before any
content is seeded. A public `LandingController` renders `landing`; an admin editor at
`/admin/landing` is gated by `settings.view` for viewing and `settings.edit` for saving,
with repeater fields for every collection. CTA URLs are restricted to internal paths or
http(s) links. A "Landing Page" entry is added under Administration in the admin sidebar,
and the seeder is registered in both DatabaseSeeder and ProductionSeeder.
Files: `app/Models/LandingPage.php` (new),
`database/migrations/2026_11_28_064745_create_landing_pages_table.php` (new),
`database/seeders/LandingPageSeeder.php` (new), `database/seeders/DatabaseSeeder.php`,
`database/seeders/ProductionSeeder.php`, `app/Http/Controllers/LandingController.php` (new),
`app/Http/Controllers/Admin/LandingPageController.php` (new), `routes/web.php`,
`routes/admin.php`, `resources/js/pages/landing.tsx` (new; replaces `welcome.tsx`),
`resources/js/pages/admin/landing/edit.tsx` (new), `resources/js/types/landing.ts` (new),
`resources/js/app.tsx`, `resources/js/layouts/AdminLayout.tsx`,
`tests/Feature/LandingPageTest.php` (new)
Verification:
- `artisan test --compact tests/Feature/LandingPageTest.php
  tests/Feature/AdminAuthorizationTest.php` → 48 passed, 500 assertions.
- `artisan test --compact` (full suite) → 454 passed, 2797 assertions.
- `phpstan analyse` (level 7, no baseline) → `[OK] No errors`.
- `vendor/bin/pint --dirty --format agent` → passed; `npm run types:check` → clean;
  `npm run lint:check` → 0 errors (4 pre-existing warnings); `npm run format:check` on
  the new files → clean; `npm run build` → succeeded.
- `artisan migrate --force` created `landing_pages`; `LandingPageSeeder` seeded the
  local MySQL database.
Follow-ups: browser verification of `/` and `/admin/landing` was not possible because
Herd Desktop was not running (ERR_CONNECTION_REFUSED on http/https athrift.test); start
Herd and confirm the two pages visually. The editor uses the existing `settings.*`
permissions, so no new RBAC rows or reseeding are required for deploys beyond running
`php artisan migrate --force`.

## 2026-11-28T08:20Z — LANDING-01b — completed

Owner: AI assistant
Summary: Live browser verification of the landing page and admin editor against a
temporary `artisan serve` instance at `http://127.0.0.1:8000` (started per user request).
Confirmed the public page renders every section with correct branding and no console
errors, the admin can sign in, the `/admin/landing` editor loads all content, and a
save round-trip works: editing the hero eyebrow to "Live verification test" persisted
and appeared on `/`, then restoring "Member-owned cooperative finance" saved and
reflected publicly again. Temporary dev server stopped after verification.
Files: none modified
Verification: `artisan serve` + browser MCP — `/` title "Athrift — Cooperative Savings,
Loans & Marketplace - Athrift", 4 stats, 6 features, 3 steps, 3 testimonials, 5 FAQs,
clean console; admin login (admin@athrift.local) → dashboard; `/admin/landing` shows all
fields and the "Landing Page" sidebar entry; POST `/admin/landing` persisted and Inertia
reloaded; public hero eyebrow changed and was restored.
Follow-ups: the locally seeded `landing_pages` row keeps the older meta title
("Athrift — Cooperative Savings, Loans & Marketplace"); fresh installs seed the shorter
"Cooperative Savings, Loans & Marketplace" default. No action needed unless a reseed is
wanted.

## 2026-11-28T08:30Z — LANDING-01c — completed

Owner: AI assistant
Summary: Aligned the locally seeded `landing_pages` row with the shipped defaults by
updating `meta_title` from the older "Athrift — Cooperative Savings, Loans & Marketplace"
to "Cooperative Savings, Loans & Marketplace". A full field diff confirmed this was the
only divergence; the row now matches `LandingPage::defaults()` exactly.
Files: none (local database row only)
Verification: tinker diff against `LandingPage::defaults()` → "in sync".
Follow-ups: none.

## 2026-11-28T09:10Z — EXIT-01 — completed

Owner: AI assistant
Summary: Implemented membership exit as the only member savings withdrawal path.
Members submit an exit application; the system blocks members with any non-terminal
loan (pending/approved/active/defaulted) and snapshots the configured fee percentage
and per-account fee/payout split. Finance approves through a new admin queue, which
re-checks loans, closes every open savings account, pauses recurring debits, writes
`withdrawal` + `fee` contributions, posts one balanced journal (debit `savings.control`,
credit `cash.bank` and `revenue.fees`), and marks the member `exited` (login blocked,
history retained). Removed the direct portal withdrawal route/controller method and the
`savings.member_withdrawals_enabled` flag. Added the `savings.withdrawal_fee_percentage`
admin setting (0–100, default 0) with a settings UI field, plus `members.exit.view` /
`members.exit.approve` permissions and admin navigation.
Files: `database/migrations/2026_11_28_070000_add_exited_status_to_users_table.php`,
`database/migrations/2026_11_28_070100_create_membership_exit_requests_table.php`,
`app/Models/MembershipExitRequest.php`, `app/Models/User.php`,
`app/Services/MembershipExitService.php`,
`app/Http/Controllers/Portal/MembershipExitController.php`,
`app/Http/Controllers/Admin/MembershipExitController.php`,
`app/Http/Controllers/Portal/SavingsController.php`,
`app/Http/Controllers/Admin/SavingsController.php`, `app/Http/Middleware/MemberActive.php`,
`app/Http/Controllers/Portal/Auth/LoginController.php`,
`app/Http/Controllers/Admin/SettingController.php`, `routes/portal.php`, `routes/admin.php`,
`database/seeders/RbacSeeder.php`, `resources/js/pages/portal/membership/exit.tsx`,
`resources/js/pages/admin/membership-exits/index.tsx`,
`resources/js/pages/admin/settings/edit.tsx`, `resources/js/components/app-sidebar.tsx`,
`resources/js/layouts/AdminLayout.tsx`, `tests/Feature/MembershipExitTest.php`,
`tests/Feature/SavingsCoreTest.php`, `tests/Feature/SavingsConcurrencyTest.php`,
`tests/Feature/PortalOwnershipTest.php`, deleted `config/savings.php`
Verification:
- `artisan test --compact tests/Feature/MembershipExitTest.php` → 13 passed (86 assertions)
- `artisan test --compact` (full suite) → 466 passed (2884 assertions)
- `vendor/bin/phpstan analyse` → no errors
- `npm run types:check` → no errors; `npx eslint` on changed pages → no warnings
- `npm run build` → succeeded; `pint --dirty` → passed
- `artisan route:list --path=membership` shows the portal + admin exit routes;
  `--path=portal/savings` confirms `/portal/savings/{account}/withdraw` is gone
Follow-ups: guarantor obligations on other members' loans are not checked; payout bank
details are not captured (admin records the disbursement outside the system); run
`php artisan migrate --force` and re-run `db:seed --class=RbacSeeder` on deploy to add
the new permissions.

## 2026-11-28T09:55Z — EXIT-02 — completed

Owner: AI assistant
Summary: Closes the EXIT-01 payout-destination gap. Exit applications now capture the
bank account that should receive the net payout (bank name, account name, 10-digit
NUBAN) and store it on the request so finance has a definite disbursement destination.
The portal application dialog requires the three fields with inline validation, the
pending-application card shows the recorded destination, and the admin queue shows the
bank and account number under the payout amount plus a full payout-account block in the
approve dialog. `MembershipExitService::submit()` now takes a typed payout array and
persists it alongside the fee snapshot. The other EXIT-01 follow-up (guarantor
obligations) was assessed and is not applicable: the existing `guarantors` table holds
KYC referees attached to `member_profiles`, and no loan-guarantor concept exists.
Files: `database/migrations/2026_11_28_070200_add_payout_details_to_membership_exit_requests_table.php`
(new), `app/Models/MembershipExitRequest.php`, `app/Services/MembershipExitService.php`,
`app/Http/Controllers/Portal/MembershipExitController.php`,
`resources/js/pages/portal/membership/exit.tsx`,
`resources/js/pages/admin/membership-exits/index.tsx`,
`tests/Feature/MembershipExitTest.php`
Verification:
- `artisan test --compact tests/Feature/MembershipExitTest.php` → 15 passed (124 assertions)
- `artisan test --compact` (full suite) → 468 passed (2922 assertions)
- `vendor/bin/phpstan analyse` → no errors; `pint --dirty` → passed
- `npm run types:check` → no errors; Prettier/ESLint on the changed pages → clean;
  `npm run build` → succeeded
- `artisan migrate --force` applied the payout-details migration to the local database
Follow-ups: production needs `php artisan migrate --force`. Any exit requests created
before this change have no bank details stored; finance must collect them out-of-band.
Bank names are free text — there is no directory lookup or account-name verification.

## 2026-11-28T12:30Z — LD-01..LD-13 — completed

Owner: AI assistant
Summary: Implemented cash-loan net disbursements and executive pricing. Cash loans now
charge flat interest upfront: the member applies with a payout bank account, approval
snapshots a prepared bank disbursement, and disbursement posts a three-line journal
(debit `loan.receivable` gross, credit `cash.bank` gross−interest, credit
`revenue.loan_interest` interest), generates a principal-only schedule, and marks the
disbursement record completed. Itemized and grandfathered cash loans keep the previous
journals and schedules (`loans.interest_upfront = false`). Added the executive registry
(post, term dates, active/finished status, one active post per member) with an admin
page, end-term action and daily `executives:sync-status` command. Added cooperative rate
settings (`loans.member_interest_rate`, `loans.executive_interest_rate`) and a resolver
(executive → member → product) applied to portal applications, POS loan sales and CSV
imports, storing `loans.interest_rate_category`. Added the admin disbursement history
page with filters, whitelisted sorting, pagination, formula-injection-safe CSV export and
prepared-only bank-detail edits, plus `loans:backfill-disbursements --dry-run`.
Files: `database/migrations/2026_11_28_090838_create_executives_table.php`,
`database/migrations/2026_11_28_090840_add_disbursement_fields_to_loans_table.php`,
`database/migrations/2026_11_28_090841_create_loan_disbursements_table.php`,
`app/Models/Executive.php`, `app/Models/LoanDisbursement.php`, `app/Models/Loan.php`,
`app/Models/User.php`, `app/Services/ExecutiveService.php`,
`app/Services/LoanInterestRateResolver.php`, `app/Services/LoanDisbursementService.php`,
`app/Services/LoanIssuanceService.php`, `app/Commerce/OrderService.php`,
`app/Http/Controllers/Admin/ExecutiveController.php`,
`app/Http/Controllers/Admin/LoanController.php`,
`app/Http/Controllers/Admin/LoanDisbursementController.php`,
`app/Http/Controllers/Admin/SettingController.php`,
`app/Http/Controllers/Portal/LoanController.php`,
`app/Console/Commands/ExecutivesSyncStatus.php`,
`app/Console/Commands/BackfillLoanDisbursements.php`, `routes/admin.php`,
`routes/console.php`, `database/seeders/RbacSeeder.php`,
`resources/js/layouts/AdminLayout.tsx`,
`resources/js/pages/admin/executives/index.tsx`,
`resources/js/pages/admin/loans/disbursements.tsx`,
`resources/js/pages/admin/loans/index.tsx`,
`resources/js/pages/admin/settings/edit.tsx`,
`resources/js/pages/portal/loans/index.tsx`, `resources/js/pages/portal/loans/show.tsx`,
factories for executives and disbursements, and feature tests for disbursements, the
history/export surface, backfill, executives and rate resolution.
Verification:
- targeted suites (`LoanDisbursementTest`, `LoanDisbursementIndexTest`,
  `BackfillLoanDisbursementsTest`, `LoanInterestRateTest`, `ExecutiveManagementTest`,
  plus the existing loan/POS/portal/dashboard suites) → all green
- `artisan test --compact` (full suite) → 501 passed (3150 assertions)
- `vendor/bin/phpstan analyse` → no errors; `pint --dirty` → passed
- `npm run types:check` → no errors; `npm run build` → succeeded
Follow-ups: run `php artisan migrate --force`, `db:seed --class=RbacSeeder`, then
`loans:backfill-disbursements --dry-run` and a real run on deploy; keep `schedule:run`
active for the daily executive sync. Historical backfilled fees use today's product fee
because fees were not snapshotted in the past. The flat rate is monthly
(`principal × rate% × months`), so interest plus fees must stay below the principal —
applications where it does not are rejected. Browser walkthrough of the new admin pages
was not exercised in this session; the pages are type-checked and covered by Inertia
feature tests.

## 2026-11-28T14:10Z — ACC-REVIEW-FIXES (repayment, credit settlement, refunds, guards) — completed

Owner: AI assistant
Summary: Closed the gaps found in the accounting review. Built one shared repayment
posting path: `LoanRepaymentService::repay/settle` posts `Dr cash.bank / Cr loan.receivable`
plus `Cr revenue.loan_interest` for any interest portion, marking the loan completed at zero.
Savings-funded repayments first withdraw the savings subledger (`Dr savings.control /
Cr cash.bank`, split across accounts above the plan minimum) so both journals reconcile.
TSCC uploads now treat the deduction as a cash receipt, mark a matching pending instalment
paid (preserving its principal/interest split) or record a paid principal-only row.
Credit sales now settle: confirming payment on an already-processing CREDIT order posts
`Dr cash.bank / Cr receivable.members` keyed per payment (idempotent) and flips the order to
paid; the order screen offers confirmation for unsettled credit orders. Refunds reverse the
delivery fee separately (`Dr revenue.sales`, `Dr revenue.delivery`, `Cr cash.bank`) and
refund savings-funded orders back to savings. LOAN-funded returns must use the loan method:
they post `Cr loan.receivable` and write a paid `Sale return` principal repayment, reducing
the schedule balance. Full refunds/cancels are blocked once a return completes. Sale-linked
loans can no longer be approved or disbursed from the generic loan queue. Savings reject new
deposits/interest on non-active accounts and withdrawals on closed/matured accounts. Added
`savings:credit-interest` (monthly accrual, dry-run, idempotent per account/period) scheduled
for the 1st at 00:15.
Files: `app/Services/LoanRepaymentService.php`, `app/Jobs/ProcessTsccUpload.php`,
`app/Services/AccountingService.php`, `app/Services/SavingsService.php`,
`app/Commerce/OrderService.php`, `app/Commerce/ReturnService.php`,
`app/Http/Controllers/Admin/OrderController.php`, `app/Http/Controllers/Admin/LoanController.php`,
`app/Services/LoanDisbursementService.php`, `app/Console/Commands/CreditSavingsInterest.php`,
`routes/console.php`, `resources/js/pages/admin/commerce/orders/show.tsx`,
`resources/js/pages/admin/commerce/returns/index.tsx`, and feature tests
(`LoanPostingTest`, `UploadProcessingTest`, `SalesPostingTest`, `DeliveryTest`,
`ReturnsTest`, `LoanManagementTest`, `SavingsPostingTest`).
Verification:
- `artisan test --compact` (full suite) → 512 passed (3221 assertions)
- `vendor/bin/phpstan analyse` → no errors; `pint --dirty` → applied
- `npm run types:check` → no errors; `npm run build` → succeeded
Follow-ups: membership-exit payout is still credited to cash at approval without a separate
payout-confirmation step (product decision needed); a LOAN return reduces the loan balance
but does not rebuild the remaining instalment schedule (the balance now leads the schedule);
credit settlements reduce the receivable but do not allocate against specific invoices
(no invoice-level AR ledger exists).

## 2026-11-28T12:47Z — EQ-01…EQ-10 (equity module) — completed

Owner: AI assistant
Summary: Built the core-only equity register described in `10-EQUITY.md`. Four new tables
(`share_transactions`, `dividends`, `dividend_allocations`, `member_fines`) back services
that post through `EquityService`: par-value share purchases (`Dr cash.bank / Cr
equity.share_capital`, default ₦100 overridable via `equity.share_par_value`), dividend
declaration (`Dr equity.retained / Cr dividend.payable`) with largest-remainder kobo-exact
allocation, member-tagged dividend payouts, and fines collected from cash (`Dr cash.bank`)
or savings (`Dr savings.control`, plus a negative `fee` savings contribution and balance
reduction so savings reconciliation stays intact). Added an equity dashboard plus share
register, dividend index/detail and fines pages, nav items and settings field; `equity.view`
/ `equity.shares.manage` / `equity.dividends.manage` / `equity.fines.manage` permissions;
reconciliation modules `shares` (purchases net of refunds vs `3000`) and `dividends`
(pending allocations vs `2300`). Period close now refuses when either register diverges;
the PeriodCloseTest fixture was moved off `equity.share_capital` because that account is
now controlled by the share register.
Files: `database/migrations/2026_11_28_1225xx_create_{share_transactions,dividends,dividend_allocations,member_fines}_tables.php`,
`app/Models/{ShareTransaction,Dividend,DividendAllocation,MemberFine}.php`,
`database/factories/{ShareTransaction,Dividend,DividendAllocation,MemberFine}Factory.php`,
`app/Services/{EquityService,ShareService,DividendService,FineService,ReconciliationService}.php`,
`app/Http/Controllers/Admin/{EquityController,ShareController,DividendController,FineController,SettingController}.php`,
`app/Console/Commands/ReconcileAccounting.php`, `routes/admin.php`,
`database/seeders/RbacSeeder.php`, `resources/js/layouts/AdminLayout.tsx`,
`resources/js/pages/admin/equity/{index,shares,fines}.tsx`,
`resources/js/pages/admin/equity/dividends/{index,show}.tsx`,
`resources/js/pages/admin/settings/edit.tsx`, feature tests (`ShareRegisterTest`,
`DividendTest`, `FineTest`, `EquityReconciliationTest`, `EquityPostingTest`) and
`tests/Feature/PeriodCloseTest.php`, `docs/implementation/03-ACCOUNTING-CORE.md`.
Verification:
- `artisan test --compact` (full suite) → 543 passed (3441 assertions)
- equity-focused run → 39 passed (215 assertions)
- `vendor/bin/phpstan analyse` → no errors; `pint --dirty` → clean
- `npm run types:check` → no errors; `npm run build` → succeeded
Follow-ups: share refunds at membership exit, withholding tax on dividends, fines
receivable/waivers and share transfers remain Phase 2; historical `3000`/`2300` balances
need opening register rows or reconciliation will report them until entered.

## 2026-11-28T14:05Z — EQ-11 (share refund on membership exit) — completed

Owner: AI assistant
Summary: Membership exit now refunds a departing member's share capital. `ShareService`
gained `refundable()` (remaining holdings and contributed capital, computed as
`Σ purchase − Σ refund` in kobo) and `refund()`, which writes a negative `refund`
`share_transactions` row and posts a separate `share.refund` journal (`Dr
equity.share_capital / Cr cash.bank`, both member-tagged). Refunds pay out the member's
cost basis, so a later par-value increase cannot over-refund capital. `MembershipExitService`
now depends on `ShareService`: preview and submit snapshot `share_quantity` /
`share_refund` (adding `total_payout`), share-only exits are allowed, and approval refunds
shares with the deterministic key `share.refund:{exitRequestId}` while posting the savings
payout journal only when savings remain. Double approval stays idempotent (one refund row
and one journal). `membership_exit_requests` gained `share_quantity`, `share_refund` and
`share_transaction_id`. Portal preview, pending card, confirmation dialog and the admin
queue/approve dialog now show the refund and total payout.
Files: `database/migrations/2026_11_28_130536_add_share_refund_to_membership_exit_requests_table.php`,
`app/Models/MembershipExitRequest.php`, `app/Services/{EquityService,ShareService,MembershipExitService}.php`,
`app/Http/Controllers/Portal/MembershipExitController.php`,
`resources/js/pages/portal/membership/exit.tsx`,
`resources/js/pages/admin/membership-exits/index.tsx`,
`tests/Feature/MembershipExitTest.php` and `docs/implementation/{03-ACCOUNTING-CORE,10-EQUITY}.md`.
Verification:
- `artisan test --compact tests/Feature/MembershipExitTest.php` → 22 passed (191 assertions)
- `artisan test --compact` (full suite) → 550 passed (3508 assertions)
- `vendor/bin/phpstan analyse` → no errors; `pint --dirty` → applied
- `npm run types:check` → no errors; `npm run build` → succeeded
Follow-ups: dividends already paid are unaffected by exit; share transfers between members,
WHT on dividends and fines receivable/waivers remain Phase 2.

## 2026-11-28T15:40Z — Loan return schedule rebuild — completed

Owner: AI assistant
Summary: A LOAN-funded sale return reduced the loan balance (paid principal-only `Sale
return` repayment plus `Cr loan.receivable`) but left the instalment schedule untouched, so
the outstanding balance drifted ahead of the schedule. `LoanIssuanceService` gained
`rebuildRemainingSchedule()`, which re-spreads the balance over the unpaid instalments:
paid rows and due dates are preserved, remaining interest stays scheduled
(`total_interest − paid interest`, zero for upfront-interest loans) because a return
reduces principal only, kobo-exact allocation lets the final instalment absorb the
remainder, and a zero balance deletes any remaining unpaid rows. `ReturnService::applyToLoan`
now locks the loan row and calls the rebuild after updating the balance, so a fully
returned loan finishes with no pending instalments.
Files: `app/Services/LoanIssuanceService.php`, `app/Commerce/ReturnService.php`,
`tests/Feature/ReturnsTest.php`, `docs/implementation/{03-ACCOUNTING-CORE,04-MARKETPLACE}.md`.
Verification:
- `artisan test --compact tests/Feature/ReturnsTest.php` → 14 passed (100 assertions)
- loan-related feature run (management, posting, disbursement, POS/portal loan sale,
  backfill) → 34 passed (216 assertions)
- `artisan test --compact` (full suite) → 553 passed (3530 assertions)
- `vendor/bin/phpstan analyse` → no errors; `pint --dirty` → clean
Follow-ups: rebuilding assumes returns repay principal first, matching the journal; a
mid-schedule early payoff (schedule rows paid out of order) is still not re-spread.

## 2026-11-28T16:50Z — EXIT-03 (payout confirmation before cash) — completed

Owner: AI assistant
Summary: Approval no longer credits cash. Approving an exit still closes the savings
accounts, records the fee/withdrawal contributions, refunds share capital, and marks the
member exited, but the net payout and share refund now credit `payable.members` (new
`2400` Members Payable account) instead of `cash.bank`. A new "Mark paid" action
(`MembershipExitService::confirmPayout`, route `admin.membership-exits.pay`, permission
`members.exit.approve`) posts `membership.exit.payout` (`Dr payable.members /
Cr cash.bank`) keyed `membership.exit.payout:{id}`, stores `paid_by_id`, `paid_at` and an
optional bank `payout_reference`, and flips the request to `paid`; re-confirming is a
no-op. `ShareService::refund`/`EquityService::refundShares` accept a credit purpose so the
`share.refund` journal joins the payable. Added the `exits` reconciliation module
(approved unpaid `net_payout + share_refund` vs `2400`). The migration adds the payout
columns and backfills pre-existing `approved` requests to `paid`, since those already
credited cash at approval. Admin queue gained Awaiting payout/Paid states, a paid summary
card, and the confirmation dialog.
Files: `database/migrations/2026_11_28_164416_add_payout_confirmation_to_membership_exit_requests_table.php`,
`database/seeders/{ChartOfAccounts,AccountMapping}Seeder.php`,
`app/Models/MembershipExitRequest.php`,
`app/Services/{MembershipExitService,ShareService,EquityService,ReconciliationService}.php`,
`app/Http/Controllers/Admin/MembershipExitController.php`, `routes/admin.php`,
`resources/js/pages/admin/membership-exits/index.tsx`, `tests/Feature/{MembershipExitTest,AccountMappingTest}.php`,
`docs/implementation/{03-ACCOUNTING-CORE,07-PRODUCTION-RUNBOOK,10-EQUITY}.md`.
Verification:
- exit/mapping focused run → 57 passed (307 assertions)
- `artisan test --compact` (full suite) → 559 passed (3566 assertions)
- `vendor/bin/phpstan analyse` → no errors; `pint --dirty` → clean
- `npm run types:check` → no errors; `npm run build` → succeeded
- Browser walkthrough was not exercised (Herd not confirmed running); the page is
  type-checked, built, and covered by Inertia feature tests.
Follow-ups: production deploy must migrate and re-run `ChartOfAccountsSeeder` /
`AccountMappingSeeder` so `2400` and `payable.members` exist; approved requests migrated
from before this change are treated as already paid. A failed bank transfer has no
reversal path yet — finance would need a manual correcting entry.

## 2026-11-28T18:20Z — AR-01 (receivable settlement allocation) — completed

Owner: AI assistant
Summary: Credit settlements now allocate against an invoice-level member receivables
register instead of only netting the aggregate control. New `member_receivables` rows are
written for every debit to `receivable.members` — POS credit sales, itemized loan
processing fees, uncollected loan penalties and uncollected fines — keyed so retries
never double-charge. `member_receivable_allocations` records each cash settlement
(`credit.settlement:{payment}`) and credit-note return (`sale.return:{sale}:{key}`),
applied first to the sale the money belongs to and then to the member's oldest open
charge; rows flip to `settled` when fully allocated and `settled_at` is stamped.
`MemberReceivableService` writes the register in the same transaction as the ledger
posting, called from `AccountingService` (recordSale, recordSaleReturn,
recordCreditSettlement), `LoanDisbursementService`, `LoanServicingService` and
`EquityService`. Added the `receivables` reconciliation module (per-member open balances vs
`1200`) and surfaced the sale's register row, outstanding amount and allocation history on
the admin order page.
Files: `database/migrations/2026_11_28_170457_create_member_receivables_tables.php`,
`app/Models/{MemberReceivable,MemberReceivableAllocation}.php`,
`database/factories/{MemberReceivable,MemberReceivableAllocation}Factory.php`,
`app/Services/MemberReceivableService.php` (new),
`app/Services/{AccountingService,LoanDisbursementService,LoanServicingService,EquityService,ReconciliationService}.php`,
`app/Http/Controllers/Admin/OrderController.php`,
`resources/js/pages/admin/commerce/orders/show.tsx`, `tests/Feature/MemberReceivableTest.php`,
`docs/implementation/{03-ACCOUNTING-CORE,04-MARKETPLACE}.md`.
Verification:
- `artisan test --compact tests/Feature/MemberReceivableTest.php` → 7 passed (37 assertions)
- `artisan test --compact` (full suite) → 566 passed (3603 assertions)
- `vendor/bin/phpstan analyse` (level 7, no baseline) → no errors; `pint --dirty` → applied
- `npm run types:check` → no errors; `npm run build` → succeeded
- Browser walkthrough was not exercised (Herd not confirmed running); the receivable card
  is type-checked, built, and covered by service and model tests.
Follow-ups: pre-existing `1200` balances are not backfilled, so the `receivables` module
will report members with historical charges until opening register rows are entered. A
credit-note return on an unpaid credit sale does not shrink the pending
`sale_payments.amount`, so confirming the stale full amount can over-credit the receivable
— needs a payment-adjustment or partial-settlement path.

## 2026-11-28T19:10Z — EQ-12 (dividend withholding tax) — completed

Owner: AI assistant
Summary: Dividend payouts can now withhold tax. `equity.dividend_wht_rate` (Settings;
blank or 0 disables) is read once per declaration and snapshotted on the dividend, with
each allocation's withholding computed in integer kobo and capped at its gross amount.
Declaration still posts the gross `dividend.declared` entry; paying an allocation now posts
`Dr dividend.payable (gross)` / `Cr cash.bank (net)` / `Cr dividend.wht_payable (withheld)`
under the existing member-tagged `dividend.paid` key, omitting the cash line when 100% is
withheld. A new `dividend.wht_remitted` posting and **Remit WHT** action clear the accrued
liability once every allocation is paid. Added account `2500` (Withholding Tax Payable)
mapped to `dividend.wht_payable`, and the `dividends` reconciliation now also compares
paid-but-unremitted withholding against `2500`. The dividend detail page shows WHT and net
per allocation plus a WHT summary card and remit button.
Files: `database/migrations/2026_11_28_180000_add_dividend_withholding_tax.php`,
`database/seeders/{ChartOfAccounts,AccountMapping}Seeder.php`,
`app/Models/{Dividend,DividendAllocation}.php`,
`app/Services/{EquityService,DividendService,ReconciliationService}.php`,
`app/Http/Controllers/Admin/{DividendController,SettingController}.php`, `routes/admin.php`,
`resources/js/pages/admin/equity/dividends/show.tsx`,
`resources/js/pages/admin/settings/edit.tsx`,
`tests/Feature/{DividendTest,AccountMappingTest}.php`,
`docs/implementation/{03-ACCOUNTING-CORE,10-EQUITY}.md`.
Verification:
- `artisan test --compact tests/Feature/DividendTest.php` → 17 passed (101 assertions)
- `artisan test --compact` (full suite) → 574 passed (3648 assertions)
- `vendor/bin/phpstan analyse` (level 7, no baseline) → no errors; `pint --dirty` → clean
- `npm run types:check` → no errors; `npx prettier --check` on edited pages → clean;
  `npm run build` → succeeded
- Browser walkthrough was not exercised (Herd not confirmed running); the WHT card,
  remit button and settings field are type-checked, built, and covered by service and
  feature tests.
Follow-ups: dividends declared before this change keep `wht_rate`/`wht_total` at 0 and
cannot be retroactively withheld; production must re-run `ChartOfAccountsSeeder` and
`AccountMappingSeeder` so `2500` and `dividend.wht_payable` exist. Remittance is
per-dividend only and has no tax-authority receipt reference or batch payout file.

## 2026-11-28T19:55Z — AR-02 (credit-note return shrinks pending settlement) — completed

Owner: AI assistant
Summary: Closes the AR-01 follow-up. An approved return on an unpaid credit sale now
reduces the sale's pending `sale_payments` amount by the returned value (floored at zero)
in the same transaction as the revenue reversal, so a later `confirmPayment` collects and
settles only the outstanding `member_receivables` balance instead of the stale full total.
The `sale_return.completed` activity log records the remaining `collectible_amount`.
A fully returned order zeroes the payment before the existing full-return branch flips it
to `refunded`, leaving nothing to confirm.
Files: `app/Commerce/ReturnService.php`, `tests/Feature/MemberReceivableTest.php`,
`docs/implementation/{03-ACCOUNTING-CORE,04-MARKETPLACE}.md`.
Verification:
- `artisan test --compact tests/Feature/MemberReceivableTest.php` → 9 passed (51 assertions)
- `artisan test --compact tests/Feature/{ReturnsTest,OrderLifecycleTest,AdminOrderTest}.php`
  → 41 passed (257 assertions)
- `artisan test --compact` (full suite) → 576 passed (3662 assertions)
- `vendor/bin/phpstan analyse` → no errors; `pint --dirty` → clean
- No frontend changes, so types:check/build were not rerun; browser walkthrough not
  exercised (Herd not running) — the flow is covered end to end by service tests.
Follow-ups: confirming a credit payment still settles the whole (adjusted) payment — a
member paying only part of the outstanding amount needs a partial-settlement path.
`sale_payments.amount` now reflects the collectible balance rather than the original
order total, so any payment reporting should use the receivable register for outstanding
debt.

## 2026-11-28T20:25Z — AR-03 (partial credit settlement) — completed

Owner: AI assistant
Summary: Closes the AR-02 follow-up. `OrderService::confirmPayment()` now takes an optional
settlement amount and idempotency key. A credit sale can be settled in parts: the part
payment is split into its own confirmed `sale_payments` row (key
`credit.partial:{pendingId}:{key}`), the pending row keeps the uncollected remainder in
integer kobo, the sale moves to `payment_status = partial`, and each part posts its own
`credit.settlement` journal plus a receivable allocation. Confirming the final remainder
marks the pending row confirmed and the sale paid via the existing path. Zero or
above-balance amounts and part payments on non-credit orders are rejected; replays with the
same key are no-ops. The admin order page gains an optional "Amount received" field for
credit sales (placeholder shows the full balance), rotates the idempotency key after a
successful submit, and logs `order.credit.partial` on the timeline.
Files: `app/Commerce/OrderService.php`, `app/Http/Controllers/Admin/OrderController.php`,
`resources/js/pages/admin/commerce/orders/show.tsx`,
`tests/Feature/{MemberReceivableTest,AdminOrderTest}.php`,
`docs/implementation/{03-ACCOUNTING-CORE,04-MARKETPLACE}.md`.
Verification:
- `artisan test --compact tests/Feature/{MemberReceivableTest,AdminOrderTest}.php`
  → 23 passed (213 assertions)
- `artisan test --compact` (full suite) → 580 passed (3697 assertions)
- `vendor/bin/phpstan analyse` → no errors; `pint --dirty` → clean
- `npm run types:check` → no errors; `npx prettier --write` on the order page; `npm run build`
  → succeeded
- Browser walkthrough was not exercised (Herd not running); the amount field and key
  rotation are type-checked, built, and covered by the HTTP route tests.
Follow-ups: cancelling or fully refunding a partially paid credit sale still settles the
whole order total through the existing refund path — that combination has no dedicated
test. There is no member-facing statement listing the part payments, so the portal relies
on the order page's payment list.

## 2026-11-28T19:20Z — AR-04 (refund/cancel a part-paid credit sale) — completed

Owner: AI assistant
Summary: Closes the AR-03 follow-up. Cancelling or fully refunding a credit sale that was
only partly collected no longer refunds the whole order total against
`receivable.members`. `OrderService` now splits the reversal through a shared helper:
the sum of confirmed `sale_payments` is returned as cash (`cash.bank`) — deposited to
savings only for savings-funded orders — while the uncollected remainder is credited to
`receivable.members` and allocated against the sale's register, with delivery reversed
across the two parts and COGS restocked once. Fully paid and fully unpaid orders keep the
existing single-entry path. Settled cancellation now also closes any leftover pending
payment as `refunded` instead of leaving it open. `AccountingService::recordSaleReturn`
accepts cash refunds for `payment_status = partial` while still rejecting cash refunds for
unpaid credit sales.
Files: `app/Commerce/OrderService.php`, `app/Services/AccountingService.php`,
`tests/Feature/MemberReceivableTest.php`,
`docs/implementation/{03-ACCOUNTING-CORE,04-MARKETPLACE}.md`.
Verification:
- `artisan test --compact tests/Feature/{MemberReceivableTest,SalesPostingTest,AdminOrderTest}.php`
  → 34 passed (279 assertions)
- `artisan test --compact tests/Feature/{MarketplaceReportsTest,PosFlowTest}.php`
  → 7 passed (174 assertions)
- `artisan test --compact` (full suite) → 582 passed (3718 assertions)
- `vendor/bin/phpstan analyse` → no errors; `pint --dirty` → clean
- No frontend changes, so types:check/build were not rerun; browser walkthrough not
  exercised (Herd not running) — the split is covered end to end by service tests.
Follow-ups: a part-paid credit sale still has no member-facing statement of part payments;
refund/cancel remains blocked once any return is `completed`, so mixed return-then-refund
flows still go through the return flow only.

## 2026-11-28T19:35Z — AR-05 (member credit statement) — completed

Owner: AI assistant
Summary: Closes the AR-04 follow-up. Members now have a credit statement at
`GET /portal/credit` listing every credit purchase with each confirmed part payment, the
returns raised against it, the amount paid to date and the balance still owed. The
outstanding figure is read from the sale's `member_receivables` row, so a credit-note
return immediately lowers the statement balance instead of showing the original total.
Pending payment rows are listed last as the outstanding balance; a pending-only order
shows no payments received yet. Cash and loan purchases are excluded, and the query is
scoped to the authenticated member. The portal sidebar gains a My Credit link.
Files: `app/Http/Controllers/Portal/CreditController.php`, `routes/portal.php`,
`resources/js/pages/portal/credit.tsx`, `resources/js/components/app-sidebar.tsx`,
`tests/Feature/PortalCreditStatementTest.php`,
`docs/implementation/{03-ACCOUNTING-CORE,04-MARKETPLACE}.md`.
Verification:
- `artisan test --compact tests/Feature/PortalCreditStatementTest.php` → 5 passed (81 assertions)
- `artisan test --compact` (full suite) → 587 passed (3799 assertions)
- `vendor/bin/phpstan analyse` → no errors; `pint --dirty` → clean
- `npm run types:check` → no errors; `npm run build` → succeeded
- Browser walkthrough was not exercised (Herd not running); the page is type-checked,
  built, and covered by HTTP/Inertia assertions for scoping, part payments and returns.
Follow-ups: the statement is per credit sale and has no PDF/print export; refund/cancel
of a credit sale after a completed return still has to go through the return flow.

## 2026-11-28T20:05Z — AR-06 (credit statement PDF) — completed

Owner: AI assistant
Summary: Closes the AR-05 follow-up. Members can now download their credit statement as a
PDF from `GET /portal/credit/statement` (`portal.credit.statement`); the page gains a
"Download PDF" control next to the title. `CreditController` now builds the rows and
totals once in a private `statementData()` helper shared by the Inertia page and the PDF,
so the two views can never drift. The PDF view mirrors the loan/savings statement style:
member meta, purchased/paid/outstanding totals, then per-order payment and return tables
with paid versus outstanding status labels. Filename is `credit_statement_{member}.pdf`.
Files: `app/Http/Controllers/Portal/CreditController.php`, `routes/portal.php`,
`resources/views/pdf/credit-statement.blade.php`, `resources/js/pages/portal/credit.tsx`,
`tests/Feature/PortalCreditStatementTest.php`,
`docs/implementation/{03-ACCOUNTING-CORE,04-MARKETPLACE}.md`.
Verification:
- `artisan test --compact tests/Feature/{PortalCreditStatementTest,StatementGenerationTest}.php`
  → 9 passed (92 assertions)
- `artisan test --compact` (full suite) → 589 passed (3806 assertions)
- `vendor/bin/phpstan analyse` → no errors; `pint --dirty` → clean
- `npm run types:check` → no errors; `npm run build` → succeeded
- The PDF download is asserted via content-type and filename headers; no browser
  walkthrough was run (Herd not running).
Follow-ups: ~~the PDF reflects the page's current data only (no date-range selection)~~
(closed by the 2026-11-28 date-range entry below); refund/cancel of a credit sale after a
completed return still has to go through the return flow.

## 2026-11-28T20:45Z — AR-07 (refund after completed returns) — completed

Owner: AI assistant
Summary: Closes the AR-04/AR-06 follow-up that blocked refunds once any return had been
completed. `OrderService::refund()` now refunds the order total less the amounts already
credited through completed returns instead of refusing outright, and `restockItems()` skips
units a completed return already put back, so stock and COGS are not double-counted.
`refundPartiallyPaidCreditSale()` takes the refundable remainder and splits it against the
sale's live receivable balance: the cash actually collected is credited to `cash.bank` and
only the outstanding receivable is cleared, which keeps the split correct when a part-paid
credit sale was partially returned (total 2,000 / paid 500 / returned 1,000 → refund 500
cash + clear 500 receivable). A new `receivableOutstandingKobo()` falls back to
total − returns − collections for legacy sales without a register row. Refunds are refused
while a return is still `requested`, so an approval cannot race a refund. Cancel remains
unchanged in effect: returns require a `fulfilled` order, which can only transition to
`refunded`.
Files: `app/Commerce/OrderService.php`, `tests/Feature/{ReturnsTest,MemberReceivableTest}.php`,
`docs/implementation/{03-ACCOUNTING-CORE,04-MARKETPLACE}.md`.
Verification:
- `artisan test --compact tests/Feature/{ReturnsTest,MemberReceivableTest}.php`
  → 29 passed (213 assertions)
- commerce-adjacent run (AdminOrder, SalesPosting, PosFlow, MarketplaceReports,
  PortalCreditStatement, StatementGeneration) → 37 passed (454 assertions)
- `artisan test --compact` (full suite) → 591 passed (3828 assertions)
- `vendor/bin/phpstan analyse` → no errors; `pint --dirty` → passed
- No frontend changes, so types:check/build were not rerun.
Follow-ups: ~~a return whose value exceeds the sale's outstanding receivable still spills
the excess onto the member's other open charges~~ (closed by the return cap entry below);
refunding in that state throws rather than silently over-refund. Cancel-after-return stays
unreachable because returns require a fulfilled order.

## 2026-11-28T21:20Z — AR-08 (receivables opening backfill) — completed

Owner: AI assistant
Summary: Closes the AR-01 follow-up that pre-register `receivable.members` balances were
never carried into the register, leaving the receivables reconciliation reporting
historical members until rows were entered by hand. New idempotent command
`athrift:backfill-receivables` compares each member's posted control balance with the
register's open outstanding and creates one `opening` receivable (`idempotency_key =
receivable.opening:{member}`) for the gap, so a migrated database reconciles on the first
run and a second run changes nothing. A member whose register exceeds the control balance
is warned about and the command exits non-zero so a deploy/alert pipeline notices.
`MemberReceivableService::chargeOpeningBalance()` owns the write so every register row is
still created through the keyed service.
Files: `app/Console/Commands/BackfillReceivables.php`, `app/Models/MemberReceivable.php`,
`app/Services/MemberReceivableService.php`,
`tests/Feature/BackfillReceivablesCommandTest.php`,
`docs/implementation/{03-ACCOUNTING-CORE,06-QA-RELEASE}.md`.
Verification:
- `artisan test --compact tests/Feature/BackfillReceivablesCommandTest.php`
  → 5 passed (24 assertions)
- `artisan test --compact` (full suite) → 596 passed (3852 assertions)
- `vendor/bin/phpstan analyse` → no errors; `pint --dirty` → passed
- No frontend changes, so types:check/build were not rerun.
Follow-ups: an existing `opening` row is never topped up, so legacy charges that appear
after a first backfill run need a manual adjustment; the release runbook now calls the
command before `athrift:reconcile` on upgrades from pre-register databases.

## 2026-11-28T22:10Z — Loan early payoff and schedule re-spread — completed

Owner: AI assistant
Summary: Closes the loan-return follow-up that a mid-schedule payoff was impossible and that
instalments paid out of order were never re-spread. `LoanRepaymentService::payOff()` now
settles an active loan in one receipt: it locks the loan, treats an existing
`loan.payoff:{loanId}` row as an idempotent no-op, collects the full `loan.balance`
(remaining scheduled interest included, because flat interest is contractual), splits it
into pending interest (capped at the balance) and principal, withdraws savings first when
that channel is chosen (`loan.payoff.withdrawal:{loanId}:{account}`), writes one paid
`Early payoff` row, deletes every superseded unpaid row, and posts the standard
`loan.repayment` journal through `settle()` before completing the loan. `settle()` now calls
`rebuildRemainingSchedule()` after each receipt, so rows paid out of order or unmatched
partial TSCC receipts leave the unpaid instalments summing exactly to the reduced balance
(the flat schedule re-spreads to the same amounts). Members keep the intent-only model:
`POST /portal/loans/{loan}/payoff` records a `loan.payoff.intent` activity with the balance
and pending count, and only an admin holding `loans.repayments.record` confirms via
`POST /admin/loans/{loan}/payoff`. The portal loan page shows an early-payoff panel with the
outstanding balance while the loan is active, and its statement link was demoted to a
secondary button so the payoff is the single primary action.
Files: `app/Services/LoanRepaymentService.php`,
`app/Http/Controllers/{Portal,Admin}/LoanController.php`, `routes/{portal,admin}.php`,
`resources/js/pages/portal/loans/show.tsx`, `tests/Feature/LoanEarlyPayoffTest.php`,
`docs/implementation/{03-ACCOUNTING-CORE,09-LOAN-DISBURSEMENTS}.md`.
Verification:
- `artisan test --compact tests/Feature/LoanEarlyPayoffTest.php` → 10 passed (65 assertions)
- loan/receivable feature run (posting, management, repayment security, returns, backfills,
  disbursements, portal checkout, POS loan sale, credit statement, receivables) →
  88 passed (629 assertions)
- `artisan test --compact` (full suite) → 606 passed (3917 assertions)
- `vendor/bin/phpstan analyse` → no errors; `pint --dirty` → applied
- `npm run types:check` → no errors; `npm run build` → succeeded
Follow-ups: a payoff collects the remaining scheduled interest with no early-settlement
rebate; defaulted loans stay on the recovery/write-off path; an admin payoff still has no
dedicated screen (route only, like individual repayment recording).

## 2026-11-28T19:43Z — Failed payout reversal — completed

Owner: AI assistant
Summary: Closes the EXIT-03 follow-up that a failed or recalled bank transfer had no
reversal path, leaving finance to post a manual correcting entry. `MembershipExitService`
gains `reversePayout()`: it requires `status = paid`, posts the mirror journal
`membership.exit.payout_reversal` (`Dr cash.bank / Cr payable.members`) for
`net_payout + share_refund`, then returns the request to `approved`, clearing
`paid_by_id`, `paid_at` and `payout_reference` and logging
`membership.exit.payout_reversed` with the reason and the previous reference. The member
stays exited and share refunds are not unwound — only the cash movement is corrected so the
payable reappears in the queue and the `exits` reconciliation stays balanced. Payout
journals are now attempt-keyed: `payout_attempts` is added to
`membership_exit_requests` (seeded to 1 for exits already paid), the first confirmation
keeps `membership.exit.payout:{id}`, and a retry after a reversal posts
`membership.exit.payout:{id}:{attempt}` instead of being swallowed by the ledger's
idempotency check. Reversals are keyed the same way and are idempotent: repeating one while
the request is `approved` with `payout_attempts >= 1` is a no-op. Finance reaches it through
`POST /admin/membership-exits/{exitRequest}/reverse-payout`
(`admin.membership-exits.reverse-payout`, permission `members.exit.approve`, reason
required); paid rows on the admin queue show a red "Reverse payout" action with a
confirmation dialog, and reversed rows show an amber "retry the transfer" note.
Also fixed a MySQL-only failure in the earlier receivables migration: the generated
`member_receivable_allocations_member_receivable_id_created_at_index` name exceeds MySQL's
64-character identifier limit, so `artisan migrate` aborted (SQLite tests never caught it).
The index now uses the explicit name `mra_receivable_created_index`.
Files: `app/Services/MembershipExitService.php`,
`app/Http/Controllers/Admin/MembershipExitController.php`,
`app/Models/MembershipExitRequest.php`, `routes/admin.php`,
`resources/js/pages/admin/membership-exits/index.tsx`,
`database/migrations/2026_11_28_193831_add_payout_attempts_to_membership_exit_requests_table.php`,
`database/migrations/2026_11_28_170457_create_member_receivables_tables.php`,
`tests/Feature/MembershipExitTest.php`,
`docs/implementation/{03-ACCOUNTING-CORE,10-EQUITY}.md`.
Verification:
- `artisan test --compact tests/Feature/MembershipExitTest.php` → 33 passed (269 assertions)
- `artisan test --compact` (full suite) → 612 passed (3964 assertions)
- `vendor/bin/phpstan analyse` → no errors; `pint --dirty` → applied
- `npm run types:check` → no errors; `npm run build` → succeeded
- `artisan migrate` on the MySQL dev database → all pending migrations applied; the
  `payout_attempts` column and the renamed allocation index were confirmed present
Follow-ups: a reversal leaves the member `exited` and does not reopen savings accounts (the
exit itself was not undone); reversing a zero-value payout posts no journal but still
returns the request to `approved`; the admin payoff screen and the payoff rebate policy
remain open.

## 2026-11-28T19:54Z — Receivable opening top-up on backfill re-run — completed

Owner: AI assistant
Summary: Closes the AR-01 follow-up that `athrift:backfill-receivables` was create-only:
once a member had an `opening` row, a legacy charge posted after the first run left the
control balance above the register and the command silently "created" a row that
`firstOrCreate` returned unchanged, so `athrift:reconcile` kept failing with no actionable
signal. `MemberReceivableService::topUpOpeningBalance()` now locks the member's
`receivable.opening:{member}` row and adds the gap to its `amount`, creating the row when it
does not exist. Adding a gap reopens a row that an earlier settlement had closed
(`status = open`, `settled_at = null`) while leaving `settled_amount` untouched, so
outstanding becomes exactly the new control balance. The command calls it with the computed
gap and reports created vs topped-up counts separately
(`Created X opening receivable(s) and topped up Y existing one(s).`), still warning and
exiting non-zero when the register exceeds the control balance.
Files: `app/Services/MemberReceivableService.php`,
`app/Console/Commands/BackfillReceivables.php`,
`tests/Feature/BackfillReceivablesCommandTest.php`,
`docs/implementation/{03-ACCOUNTING-CORE,06-QA-RELEASE}.md`.
Verification:
- `artisan test --compact tests/Feature/BackfillReceivablesCommandTest.php` → 7 passed
  (38 assertions)
- receivable feature run (backfill, register, returns, portal credit statement) →
  43 passed (339 assertions)
- `artisan test --compact` (full suite) → 614 passed (3978 assertions)
- `vendor/bin/phpstan analyse` → no errors; `pint --dirty` → passed
- No frontend changes, so types:check/build were not rerun.
Follow-ups: a register that exceeds the control balance (a legacy credit with no register
counterpart) still needs a manual adjustment; the added gap is not allocated against any
other charge, so it remains on the opening row for the oldest-first settlement order.

## 2026-11-28T20:05Z — Credit-statement date-range selection — completed

Owner: AI assistant
Summary: Closes the AR-06 follow-up that the credit statement (page and PDF) always
reflected all data. `CreditController` now validates an optional `from`/`to` pair
(`Y-m-d`, with `to` required to be `after_or_equal:from` when `from` is present) and passes
it through the shared `statementData()` helper, so the filtered rows and totals are built
once for both views. The page receives the applied range as `filters.from`/`filters.to`,
renders From/To date inputs with Apply and (when filtered) Clear, echoes the period under
the title, keeps the PDF link carrying the applied query, and shows a range-specific empty
state instead of the "no purchases yet" copy. The PDF template shows a "Statement Period"
line and the download name becomes `credit_statement_{member}_{from}_{to}.pdf` (an omitted
side becomes `start`/`end`), leaving the unfiltered `credit_statement_{member}.pdf` name
unchanged.
Files: `app/Http/Controllers/Portal/CreditController.php`,
`resources/js/pages/portal/credit.tsx`,
`resources/views/pdf/credit-statement.blade.php`,
`tests/Feature/PortalCreditStatementTest.php`,
`docs/implementation/{04-MARKETPLACE,03-ACCOUNTING-CORE}.md`.
Verification:
- `artisan test --compact tests/Feature/PortalCreditStatementTest.php` → 12 passed
  (145 assertions)
- `artisan test --compact` (full suite) → 619 passed (4035 assertions)
- `vendor/bin/phpstan analyse app/Http/Controllers/Portal/CreditController.php` → no errors
- `pint --dirty` → passed; `npm run types:check` → no errors; `npm run build` → succeeded
- The PDF filename for a filtered range is asserted via its content-disposition header; no
  browser walkthrough was run (Herd not started).
Follow-ups: the range filters on the sale date only (not payment date), so a period
statement still shows every part payment of a sale placed in that window; refund/cancel of
a credit sale after a completed return still has to go through the return flow.

## 2026-11-28T20:31Z — Credit-note return capped at outstanding — completed

Owner: AI assistant
Summary: Closes the AR-07 follow-up that a credit return worth more than the sale's
outstanding receivable settled the excess against the member's other open charges.
`ReturnService::assertWithinOutstanding()` now refuses a return when its value exceeds
what the sale still owes — the sale's `member_receivables` outstanding (falling back to
order total less confirmed payments when no register row exists) minus the refund amount
of other `requested` returns. The cap is checked both when the return is requested and
again at approval (excluding the return itself), so a part payment confirmed in between
blocks approval instead of spilling; the approval path runs inside its transaction, so a
failed check also rolls back the restock. Fully paid credit sales are exempt because their
returns refund cash (`cash.bank`) rather than the receivable. The error is surfaced to the
admin return form through the existing `order`/`return` bags with the naira amount still
owed.
Files: `app/Commerce/ReturnService.php`, `tests/Feature/ReturnsTest.php`,
`docs/implementation/{04-MARKETPLACE,03-ACCOUNTING-CORE}.md`.
Verification:
- `artisan test --compact tests/Feature/ReturnsTest.php` → 19 passed (127 assertions)
- receivable/commerce run (MemberReceivable, AdminOrder, PortalCreditStatement,
  SalesPosting) → 47 passed (436 assertions)
- `artisan test --compact` (full suite) → 623 passed (4052 assertions)
- `vendor/bin/phpstan analyse app/Commerce/ReturnService.php` → no errors; `pint --dirty`
  → passed
- No frontend changes, so types:check/build were not rerun.
Follow-ups: a legacy credit sale with no register row still validates against the
order-total-minus-payments fallback, so a return there can allocate beyond the sale's own
row; the savings refund method on an unpaid credit sale still deposits to savings while
crediting `receivable.members`, which deserves its own policy review.

## 2026-11-29T05:19Z — Loan admin early-settlement screen — completed

Owner: AI assistant
Summary: Closes the payoff follow-up that the admin endpoint existed without an admin
surface. `Admin\LoanController::index()` now exposes `can.payoff` from
`loans.repayments.record`. The admin loans table shows **Settle early** only for active
loans with a positive balance and that capability. Its confirmation dialog shows the
member, product and exact outstanding amount, explains the contractual-interest treatment
(principal only when interest was deducted upfront), requires a payment method, warns that
savings-funded settlement needs sufficient available savings, keeps server errors visible,
and disables repeat submission while the request is in flight. The existing payoff route,
service and journal behavior are unchanged.
Files: `app/Http/Controllers/Admin/LoanController.php`,
`resources/js/pages/admin/loans/index.tsx`, `tests/Feature/LoanEarlyPayoffTest.php`,
`docs/implementation/09-LOAN-DISBURSEMENTS.md`.
Verification:
- `artisan test --compact tests/Feature/LoanEarlyPayoffTest.php` → 12 passed (89 assertions)
- `artisan test --compact` (full suite) → 625 passed (4076 assertions)
- `vendor/bin/phpstan analyse app/Http/Controllers/Admin/LoanController.php` → no errors
- `pint --dirty` → passed; `npm run types:check` → no errors; `npm run build` → succeeded
- `npx prettier --check` and `npx eslint` on the page → formatting passed; no lint errors
  (the existing TanStack `useReactTable` React Compiler warning remains)
- No browser walkthrough was run because the dev server was not started.
Follow-ups: the early-settlement rebate policy remains open; defaulted loans still use the
recovery/write-off path rather than this active-loan action.

## 2026-11-29T06:03Z — LOAN-PAYOFF-NO-REBATE — completed

Owner: AI assistant
Summary: Closes the open early-settlement rebate policy with the explicit decision that
early payment earns no rebate. `LoanRepaymentService::payOff()` already collected the full
outstanding balance, including all remaining scheduled interest, so its calculation and
journal behavior are unchanged. The service contract, portal payoff panel, confirmation
prompt and success message, and the accounting/loan documentation now state the policy;
upfront-interest cash loans remain principal-only because their interest was already
collected at disbursement. The payoff feature tests name the no-rebate outcomes explicitly
and assert that the member-facing request message carries the policy.
Files: `app/Services/LoanRepaymentService.php`,
`app/Http/Controllers/Portal/LoanController.php`,
`resources/js/pages/portal/loans/show.tsx`, `tests/Feature/LoanEarlyPayoffTest.php`,
`docs/implementation/{03-ACCOUNTING-CORE,09-LOAN-DISBURSEMENTS,TASK_LOG}.md`.
Verification:
- `artisan test --compact tests/Feature/LoanEarlyPayoffTest.php` → 12 passed (90 assertions)
- `artisan test --compact` (full suite, final tree) → 625 passed (4077 assertions)
- `vendor/bin/phpstan analyse` → no errors; `pint --dirty` → passed
- `npm run types:check` → no errors; `npm run build` → succeeded
- `npx prettier --check` on both payoff pages → passed; `npx eslint` → no errors (the
  existing TanStack `useReactTable` React Compiler warning remains on the admin page)
- Authenticated browser walkthrough was not completed: Herd HTTP redirected to member
  login and no authenticated browser session was available.
Follow-ups: none for the rebate policy; defaulted loans still use the recovery/write-off
path rather than the active-loan payoff action.

## 2026-11-29T06:51Z — CREDIT-RETURN-SAVINGS-POLICY — completed

Owner: AI assistant
Summary: Closes the AR-07 follow-up where an unpaid or part-paid credit-sale return
approved as `savings` both created a savings deposit and cleared `receivable.members`.
`ReturnService` now permits savings refunds for credit sales only when `payment_status`
is `paid`; unpaid and part-paid returns must use `credit_note`. The rule is enforced when
the return is requested and checked again against the locked sale at approval, before any
restock, savings contribution, journal or receivable allocation can occur. The admin order
and returns screens expose only methods valid for the sale, default credit sales to a credit
note, and explain the restriction. Fully paid credit-sale savings refunds remain supported.
Files: `app/Commerce/ReturnService.php`, `app/Http/Controllers/Admin/OrderController.php`,
`resources/js/pages/admin/commerce/{orders/show,returns/index}.tsx`,
`tests/Feature/ReturnsTest.php`, `docs/implementation/{03-ACCOUNTING-CORE,04-MARKETPLACE,TASK_LOG}.md`.
Verification:
- `artisan test --compact tests/Feature/ReturnsTest.php` → 24 passed (176 assertions)
- `artisan test --compact` (full suite) → 630 passed (4126 assertions)
- `vendor/bin/phpstan analyse` → no errors; `pint --dirty` → passed
- `npm run types:check` → no errors; `npm run build` → succeeded
- Prettier and ESLint on both changed pages → passed
- Project-wide Prettier/ESLint still report pre-existing issues in unrelated equity/portal
  pages; those files were left untouched
- Authenticated browser walkthrough was not completed: Herd responded, but the in-app
  browser navigation timed out and no authenticated admin session was available.
Follow-ups: none for this mismatch; any legacy requested savings return on an unpaid or
part-paid credit sale must be changed to `credit_note` before it can be approved.

## 2026-11-29T07:30:50Z — CREDIT-RETURN-LEGACY-REGISTER — completed

Owner: AI assistant
Summary: Closes the return-cap follow-up for legacy credit sales without a sale-specific
receivable row. `ReturnService::saleOutstandingKobo()` no longer falls back to order total
less confirmed payments: unpaid and part-paid credit-note returns are refused at request
and approval until the sale has its own register entry. `MemberReceivableService` now
allocates return-type entries only to the target sale under lock and rejects a missing or
insufficient open sale receivable, so returns, refunds and cancellations cannot spill into
unrelated member charges. Cash settlements keep their existing sale-first, oldest-next
allocation behavior.
Files: `app/Commerce/ReturnService.php`, `app/Services/MemberReceivableService.php`,
`tests/Feature/{ReturnsTest,MemberReceivableTest,SalesPostingTest}.php`,
`docs/implementation/{03-ACCOUNTING-CORE,04-MARKETPLACE,06-QA-RELEASE,TASK_LOG}.md`.
Verification:
- `artisan test --compact tests/Feature/SalesPostingTest.php tests/Feature/ReturnsTest.php tests/Feature/MemberReceivableTest.php`
  → 51 passed (349 assertions)
- `artisan test --compact` (full suite, final tree) → 634 passed (4151 assertions)
- `vendor/bin/phpstan analyse app/Commerce/ReturnService.php app/Services/MemberReceivableService.php`
  → no errors; `pint --dirty` → passed; `git diff --check` → passed
- No frontend files changed for this task, so types/build and a browser walkthrough were
  not rerun.
Follow-ups: legacy sale-specific receivable rows still need manual reconstruction before
credit-note returns can proceed; `athrift:backfill-receivables` creates only member-level
opening rows. Zero-value payout reversal and production deploy/authenticated browser
verification remain open.

## 2026-11-29T08:47:16Z — CREDIT-SALE-RECEIVABLE-RECONSTRUCTION — completed

Owner: AI assistant
Summary: Closes the legacy sale-level register reconstruction follow-up. The new
`athrift:reconstruct-credit-sale-receivables` command previews missing `credit_sale`
receivables by default and writes only with `--apply`; `--sale=<ulid>` limits a run to one
sale. `CreditSaleReceivableReconstructor` derives charges, settlements and returns from
posted `receivable.members` journals, moves matching existing allocations without changing
their idempotency keys, and creates allocations only for unallocated ledger remainders.
Reconstructed outstanding is offset by reducing aggregate opening rows and then consuming
an existing positive member control-account gap, so the register and control account stay
equal without double counting. Reversed or unexpected journals, duplicate rows,
over-allocation, cross-member evidence, negative receivable state and insufficient
reclassification capacity are refused. Apply mode preflights every selected sale before
writing, uses an execution lock plus per-sale/member/account row locks, verifies
reconciliation before commit, and appends a `member_receivable.reconstructed` activity
entry. The operator runbook is backfill, reconstruction dry run, reconstruction `--apply`,
then `athrift:reconcile receivables`; reruns are idempotent.
Files: `app/Services/CreditSaleReceivableReconstructor.php`,
`app/Console/Commands/ReconstructCreditSaleReceivables.php`, `app/Models/Sale.php`,
`tests/Feature/CreditSaleReceivableReconstructionTest.php`,
`docs/implementation/{03-ACCOUNTING-CORE,04-MARKETPLACE,06-QA-RELEASE,TASK_LOG}.md`.
Verification:
- `artisan test --compact tests/Feature/CreditSaleReceivableReconstructionTest.php`
  → 14 passed (119 assertions)
- `artisan test --compact` (full suite, final tree) → 648 passed (4270 assertions)
- `vendor/bin/phpstan analyse` → no errors; `pint --dirty` → passed;
  `git diff --check` → passed
- `artisan help athrift:reconstruct-credit-sale-receivables` → command and options
  registered correctly
- No frontend files changed for this task, so types/build and a browser walkthrough were
  not rerun.
Follow-ups: zero-value payout reversal and production deploy/authenticated browser
verification remain open. Run the documented reconstruction sequence on each upgrade from
a pre-register database before permitting credit-note returns on legacy sales.

## 2026-11-29T09:00:36Z — ZERO-VALUE-PAYOUT-REVERSAL — completed

Owner: AI assistant
Summary: Closes the zero-value membership-exit payout follow-up. Confirming a payout whose
net savings and share refund are both zero still records the paid confirmation, payer,
timestamp, reference and attempt count, but posts no cash journal and now returns a truthful
success message. `MembershipExitService::reversePayout()` refuses zero-value reversals
because there is no cash movement to correct, preserving the paid state without a journal,
status reset or reversal audit entry. The admin queue hides the reversal action for
zero-value payouts and the confirmation dialog explains that no transfer or journal is
required. Positive-value payout and reversal behavior is unchanged.
Files: `app/Services/MembershipExitService.php`,
`app/Http/Controllers/Admin/MembershipExitController.php`,
`resources/js/pages/admin/membership-exits/index.tsx`,
`tests/Feature/MembershipExitTest.php`, `docs/implementation/{10-EQUITY,TASK_LOG}.md`.
Verification:
- `artisan test --compact tests/Feature/MembershipExitTest.php` → 35 passed (289 assertions)
- `artisan test --compact` (full suite, final tree) → 650 passed (4290 assertions)
- `vendor/bin/phpstan analyse` → no errors; `pint --dirty` → passed;
  `git diff --check` → passed
- `npm run types:check` → no errors; `npm run build` → succeeded
- Prettier and ESLint on the changed admin page → passed
- Browser navigation reached the admin login, but an authenticated admin session was not
  available for the payout-dialog walkthrough.
Follow-ups: production deploy and authenticated browser verification remain open.

## 2026-11-29T09:37Z — UI-POS-LAYOUT — completed

Owner: AI assistant
Summary: Fixed the commerce POS layout wrapper. The page now renders from the
`admin/commerce/pos` namespace and declares `AdminLayout` as its persistent page layout,
so the member portal `AppLayout` is no longer wrapped around the admin shell. This removes
duplicate navigation/header chrome and nested main landmarks while preserving the POS UI.
Files: `app/Http/Controllers/Commerce/POSController.php`,
`resources/js/pages/Commerce/POS.tsx` (moved to `resources/js/pages/admin/commerce/pos.tsx`),
`tests/Feature/AdminAuthorizationTest.php`, `docs/implementation/TASK_LOG.md`.
Verification:
- Targeted Pest filter `serves the point of sale only for permitted admins` → 1 passed
  (15 assertions), including the `admin/commerce/pos` Inertia component assertion
- Full Pest suite → 650 passed (4298 assertions)
- `npm run types:check` → passed; `npm run build` → succeeded
- Pint on both changed PHP files → passed; Prettier on the moved POS page → passed;
  `git diff --check` → passed
- Browser navigation reached the admin login; authenticated desktop/mobile visual
  verification is pending user sign-in.
Follow-ups: sign in through the selected in-app browser tab, then verify one admin shell,
no portal sidebar, one main landmark, and no viewport overflow on the POS page.

## 2026-11-29T10:02Z — BUG-POS-UNDEFINED-MAP — completed

Owner: AI assistant
Summary: Traced the reported `undefined.map` crash to `admin/commerce/pos`, not the
TSCC upload pages, using the production manifest and minified `pos-BzHoAQeu.js` chunk.
The POS page now defaults absent `products`, `members`, and `loanProducts` props to empty
arrays and renders an explicit empty-catalog state instead of calling `.map()` on an
undefined value. Added regression coverage for empty and populated POS collection props
and inactive-product filtering; the server response contract remains unchanged.
Files: `resources/js/pages/admin/commerce/pos.tsx`,
`tests/Feature/AdminAuthorizationTest.php`, `docs/implementation/TASK_LOG.md`.
Verification:
- Targeted Pest filter `POS` after the production build → 2 passed (36 assertions)
- Full `AdminAuthorizationTest.php` suite → 42 passed (531 assertions)
- `npm run types:check` → passed; Prettier and ESLint on the POS page → passed
- Scoped Pint on `tests/Feature/AdminAuthorizationTest.php` → passed
- `git diff --check` → passed; `npm run build` → succeeded, producing
  `public/build/assets/pos-BPeq48Un.js` with the empty state and safe defaults
- Unauthenticated POS route returned the expected redirect to the admin login.
Follow-ups: authenticated browser verification remains pending because the in-app
browser has no signed-in admin session; sign in and reload the POS page to confirm the
crash is gone in both populated and empty-catalog states.

## 2026-11-29T15:16:17Z — PROC-PLAN — completed

Owner: AI assistant
Summary: Added the Phase 10 procurement and supplier-payables implementation plan. It
covers supplier master data, purchase orders, PO-linked GRNs, three-way invoice matching,
supplier advances and credit notes, physical returns, payments, withholding tax, the AP
subledger, reconciliation, reporting, RBAC, maker/checker controls, admin screens, legacy
backfill, and release verification. The plan was checked against current code and records
the existing duplicate GRN/bill AP risk, split inventory writers, non-atomic voucher
posting, missing supplier ledger dimension, unreliable AP dashboard, four-decimal ledger
precision, and current same-actor GRN test. PROC-01..PROC-11 are registered with acceptance
criteria and tests; no application behavior changed.
Files: `docs/implementation/11-PROCUREMENT.md`,
`docs/implementation/{00-ROADMAP,README,TASK_LOG}.md`.
Verification:
- Read-only architecture and RBAC/UI audits completed; plan reconciled with their findings
- Local Markdown links in all three changed documents → valid
- Prettier check on `11-PROCUREMENT.md` → passed
- `git diff --check` on tracked documentation and new-plan whitespace check → passed
- PROC IDs and dependencies match between the plan and roadmap
- Documentation-only change: Pest, Pint, PHPStan, TypeScript, build, and browser checks were
  not applicable and were not run
Follow-ups: begin with PROC-01 — Accounting and RBAC foundation. Implementation has not
started and requires a separate task.

## 2026-11-29T16:06:22Z — PROC-01 — completed

Owner: AI assistant
Summary: Established the procurement accounting and RBAC foundation. Ledger lines now
carry an indexed supplier dimension through posting and reversal; journal payload hashes
make reused idempotency keys conflict when the payload changes; decimal parsing and GRN
totals use integer-scaled arithmetic; GRN accounting uses the receipt business date. Added
input VAT, supplier advances, supplier WHT payable, and purchase-variance accounts and
mappings. Seeded granular procurement permissions plus procurement officer, storekeeper,
accountant, and finance manager roles without broadening custom roles, and split existing
supplier/GRN route capabilities. Supplier bills and payment vouchers now use validated,
client-idempotent services and atomic transactions, restrict paying accounts to mapped
cash/bank purposes, enforce active suppliers, supplier/GRN consistency, outstanding
supplier and partial-GRN caps, and roll back document state when ledger posting fails.
Inventory-purpose bills are blocked until matching exists. Dashboard AP now comes from the
supplier payable control, and narrow procurement screens no longer serialize supplier
banking details.
Files: `app/Accounting/{JournalLine,LedgerService}.php`,
`app/Accounting/Exceptions/IdempotencyConflictException.php`,
`app/Commerce/Exceptions/InvalidProcurementStateException.php`, `app/Enums/PaymentVoucherStatus.php`,
`app/Http/Controllers/Admin/Accounting/{BillController,DashboardController,PaymentVoucherController,SupplierController}.php`,
`app/Http/Controllers/Commerce/GoodsReceivedNoteController.php`,
`app/Http/Requests/Admin/Accounting/{StoreBillRequest,StorePaymentVoucherRequest}.php`,
`app/Models/{GoodsReceivedNote,Invoice,JournalEntry,LedgerLine,PaymentVoucher}.php`,
`app/Services/{AccountingService,SupplierInvoiceService,SupplierPaymentVoucherService}.php`,
`config/procurement.php`, `database/migrations/2026_11_29_1535*.php`,
`database/seeders/{AccountMappingSeeder,ChartOfAccountsSeeder,RbacSeeder}.php`,
`resources/js/pages/admin/accounting/{bills/create,dashboard,vouchers/create}.tsx`,
`routes/admin.php`, `tests/Feature/{AccountMappingTest,AccountingFoundationTest,AccountingInvariantsTest,AccountingModulesTest,AdminAuthorizationTest,EquityPostingTest,GrnFlowTest,InventoryFifoTest,LedgerServiceTest,ProcurementFoundationTest,ProcurementPostingTest}.php`,
`docs/implementation/{00-ROADMAP,11-PROCUREMENT,TASK_LOG}.md`.
Verification:
- Focused PROC-01/regression set → 145 passed (1003 assertions)
- Full `artisan test --compact` suite → 670 passed (4439 assertions)
- `vendor/bin/phpstan analyse --no-progress` → no errors
- `vendor/bin/pint --dirty --format agent` → passed
- `npm run types:check` → passed; `npm run build` → succeeded
- ESLint and Prettier on all changed React pages → passed; `git diff --check` → passed
- Authenticated browser walkthrough was not completed: the in-app Browser could not attach
  or create a tab in this session, so no visual/interaction result is claimed
Follow-ups: continue with PROC-02. Legacy supplier ledger lines remain untagged until the
PROC-10 backfill, so supplier-level payment capacity is intentionally fail-closed for those
balances. GRN maker/checker and extraction of stock movement into `InventoryService` remain
PROC-04 work. Authenticated browser verification of the bill/voucher forms and dashboard
remains pending.

## 2026-11-29T17:58:56Z — PROC-02 — completed

Owner: AI assistant
Summary: Implemented the supplier master and payable register. Suppliers now have unique
codes, legal names, active/inactive/blocked status, payment terms, credit limits, VAT/WHT
defaults, encrypted bank details, and maker/checker bank approval with masked immutable
audit entries. Legacy `suspended` suppliers normalize to inactive, legacy codes are
backfilled, and legacy plaintext bank details migrate to encrypted storage. Added supplier
payables, append-only payable adjustments, and payment allocations with restrictive
foreign keys and idempotency keys. New invoice and GRN recognition atomically creates the
payable and ledger evidence; supplier payments allocate oldest-first or to the linked GRN
under locks, update settled/outstanding state, and fail closed when the register cannot
support the full amount. Supplier summaries, aging, statements, and register-to-ledger
reconciliation now derive from posted register evidence. Built paginated supplier
list/detail/edit/banking/statement screens, repaired supplier navigation for view-only
roles, and kept full bank numbers out of serialized props and audit history.
Files: `app/Enums/{SupplierStatus,SupplierBankStatus}.php`,
`app/Models/{Supplier,SupplierPayable,SupplierPayableAdjustment,SupplierPaymentAllocation,PaymentVoucher}.php`,
`app/Services/{SupplierMasterService,SupplierPayableService,SupplierInvoiceService,SupplierPaymentVoucherService}.php`,
`app/Http/Controllers/Admin/Accounting/{SupplierController,DashboardController}.php`,
`app/Http/Controllers/Commerce/GoodsReceivedNoteController.php`,
`app/Http/Requests/Admin/Accounting/{StoreSupplierRequest,UpdateSupplierRequest,UpdateSupplierBankingRequest,StorePaymentVoucherRequest}.php`,
`database/migrations/2026_11_29_1608*.php`,
`database/factories/{SupplierFactory,SupplierPayableFactory,SupplierPayableAdjustmentFactory,SupplierPaymentAllocationFactory,PaymentVoucherFactory}.php`,
`database/seeders/DemoSeeder.php`, `resources/js/layouts/AdminLayout.tsx`,
`resources/js/pages/admin/accounting/suppliers/{create,index,show,edit,banking,statement}.tsx`,
`routes/admin.php`, `tests/Feature/{SupplierManagementTest,ProcurementFoundationTest,AdminAuthorizationTest}.php`,
`docs/implementation/{00-ROADMAP,11-PROCUREMENT,TASK_LOG}.md`.
Verification:
- `artisan test --compact tests/Feature/SupplierManagementTest.php` → 7 passed (83 assertions)
- Full `artisan test --compact` suite → 678 passed (4538 assertions)
- `vendor/bin/phpstan analyse --no-progress` → no errors
- `vendor/bin/pint --dirty --format agent` → passed
- `npm run types:check` → passed; `npm run build` → succeeded
- Wayfinder actions/routes regenerated; ESLint and Prettier on changed pages → passed
- `git diff --check` → passed
- Authenticated browser walkthrough remains pending because the in-app Browser could not
  attach or create a tab in this session
Follow-ups: continue with PROC-03. Legacy supplier ledger lines and documents still require
the PROC-10 backfill before their AP can be allocated from the new register. Supplier
advance balances remain zero until PROC-06, and PO-linked receipt orchestration remains
PROC-04 work.

## 2026-11-29T19:00:00Z — PROC-03 — completed

Owner: AI assistant
Summary: Implemented the purchase-order lifecycle with immutable headers, lines, and
revision snapshots; exact integer-kobo calculations; supplier/product/store/terms/tax
snapshots; draft editing; submit, approve, reject, revise, cancel, and close actions;
service-enforced maker/checker approval for every admin including super admins; supplier
credit-exposure checks covering payables and other live commitments; and receipt progress
derived only from confirmed PO-linked GRN lines. Approved values remain unchanged while a
revision is pending, linked receipt lines cannot be removed or reduced below existing GRN
quantity, and every PO action remains non-financial. Added validated Form Requests,
capability-gated routes, a payload-safe controller, exact client previews, paginated admin
screens, lifecycle and revision controls, receipt/credit-exposure detail, an audit trail,
and a standalone printable purchase order. Existing inactive suppliers, stores, and products
remain available on historical documents without becoming selectable for new documents.
Files: `database/migrations/2026_11_29_18240{5,6}_*.php`,
`app/Enums/{PurchaseOrderStatus,PurchaseOrderRevisionStatus}.php`,
`app/Models/{PurchaseOrder,PurchaseOrderItem,PurchaseOrderRevision,GoodsReceivedNote,GoodsReceivedNoteItem}.php`,
`database/factories/PurchaseOrder*Factory.php`, `app/Services/{PurchaseOrderCalculator,PurchaseOrderService}.php`,
`app/Http/Requests/Admin/Procurement/*PurchaseOrderRequest.php`,
`app/Http/Controllers/Admin/Procurement/PurchaseOrderController.php`,
`resources/js/components/admin/procurement/purchase-order-*.tsx`,
`resources/js/pages/admin/procurement/orders/{index,create,edit,show,revision,print}.tsx`,
`resources/js/layouts/AdminLayout.tsx`, `routes/admin.php`,
`tests/Feature/{PurchaseOrderLifecycleTest,AdminAuthorizationTest}.php`,
`docs/implementation/{00-ROADMAP,11-PROCUREMENT,TASK_LOG}.md`.
Verification:
- `artisan test --compact tests/Feature/PurchaseOrderLifecycleTest.php` → 13 passed (132 assertions)
- Lifecycle plus admin authorization → 58 passed (694 assertions)
- Full `artisan test --compact` suite → 693 passed (4689 assertions)
- `vendor/bin/phpstan analyse --no-progress` → no errors
- `vendor/bin/pint --dirty --format agent` → passed
- `npm run types:check`, procurement-scoped ESLint and Prettier → passed
- `npm run build` → succeeded (3325 modules transformed); `git diff --check` → passed
- Repository-wide ESLint/Prettier retain unrelated pre-existing portal/equity/loan findings;
  those unchanged files were not modified
- Authenticated browser walkthrough remains pending because the in-app Browser could not
  attach or create a tab in this session
Follow-ups: continue with PROC-04. PO invoice-progress derivation waits for PROC-05 receipt
allocations; authenticated desktop/mobile browser verification remains part of the release
gate.

## 2026-11-29T20:30:00Z — PROC-04 — completed

Owner: AI assistant
Summary: Implemented PO-linked goods receipt recognition and controlled reversal. GRN
writes now run through `GoodsReceiptService`; PO supplier/store/product/cost/tax/terms are
server-authoritative; partial and rejected quantities, cumulative PO caps, exact VAT and
landed-cost allocation, maker/checker, idempotent confirmation, fiscal-period checks, and
downstream reversal blockers are enforced. Procurement stock is created and reversed only
through `InventoryService`, with GRN-item/batch/movement traceability, unique movement keys,
and an exact kobo residual so four-decimal unit costs do not lose value. Payable recognition
and the `grn.received` journal commit with stock in one outer transaction. Linked supplier
vouchers now settle the full GRN payable including VAT and landed costs. Added granular GRN
routes/screens/print output, exact action visibility, and a separate legacy item/header totals
backfill after the structural migration.
Files: `database/migrations/2026_11_29_192853_extend_goods_received_notes_for_procurement.php`,
`database/migrations/2026_11_29_202319_backfill_legacy_goods_received_note_totals.php`,
`app/Models/{GoodsReceivedNote,GoodsReceivedNoteItem,ProductBatch,InventoryTransaction,Supplier}.php`,
`app/Services/{GoodsReceiptService,InventoryService,AccountingService,SupplierPayableService,SupplierPaymentVoucherService,PurchaseOrderService}.php`,
`app/Commerce/{OrderService,StockAdjustmentService,MarketplaceReportService}.php`,
`app/Services/ReconciliationService.php`,
`app/Http/Controllers/Commerce/GoodsReceivedNoteController.php`,
`app/Http/Requests/Admin/Procurement/{StoreGoodsReceivedNoteRequest,UpdateGoodsReceivedNoteRequest,GoodsReceiptDecisionRequest}.php`,
`database/seeders/RbacSeeder.php`, `routes/admin.php`,
`resources/js/components/admin/procurement/goods-receipt-*.tsx`,
`resources/js/pages/admin/commerce/grn/{create,edit,index,show,print}.tsx`,
`resources/js/layouts/AdminLayout.tsx`,
`tests/Feature/{GoodsReceiptTest,ProcurementPostingTest,GrnFlowTest,AdminAuthorizationTest,SupplierManagementTest,PurchaseOrderLifecycleTest,InventoryFifoTest}.php`,
`docs/implementation/{00-ROADMAP,11-PROCUREMENT,TASK_LOG}.md`.
Verification:
- Focused receipt/posting/authorization/inventory set → 119 passed (1264 assertions)
- Full `artisan test --compact` suite → 732 passed (5099 assertions)
- `vendor/bin/phpstan analyse --no-progress` → no errors
- `vendor/bin/pint --dirty --format agent` → passed
- `npm run types:check`, procurement-scoped ESLint and Prettier → passed
- `npm run build` → succeeded (3329 modules transformed); `git diff --check` → passed
- Repository-wide ESLint/Prettier retain unrelated pre-existing findings in unchanged files
- Authenticated browser walkthrough was not completed: the in-app Browser timed out while
  creating/navigating a tab, so no visual/interaction result is claimed
Follow-ups: continue with PROC-05 supplier invoices and three-way matching. Development
database migrations have not been run; apply them in the target environment before using the
new GRN flow. Authenticated desktop/mobile browser verification remains a release gate.

## 2026-11-29T22:05:00Z — PROC-05 — completed

Owner: AI assistant
Summary: Implemented supplier invoices and three-way matching with multi-GRN partial
allocations, cumulative billed-quantity caps, supplier-scoped invoice numbers, snapshotted
terms and due dates, visible match variances, reasoned overrides, and independent approval.
Stock invoices reuse GRN payables and post only landed-cost/VAT differences; direct expense
bills post mapped expense, recoverable VAT, and AP. Draft editing, dispute/cancellation,
audited due-date changes, private validated attachments, payable allocation links, and
proportional invoice payment statuses are included. The final review also aligned GRN reversal
blockers with active match statuses, preserved stale receipt selections with zero-availability
warnings, and repaired stock-to-direct purpose conversion.
Files: `database/migrations/2026_11_29_20392{3,4}_*.php`,
`app/Models/{Invoice,InvoiceItem,InvoiceGrnAllocation,SupplierInvoicePayable,InvoiceAttachment}.php`,
`app/Services/{SupplierInvoiceCalculator,SupplierInvoiceService,AccountingService,SupplierPayableService,GoodsReceiptService}.php`,
`app/Http/Requests/Admin/Accounting/*Bill*Request.php`,
`app/Http/Controllers/Admin/Accounting/BillController.php`, `config/procurement.php`,
`resources/js/pages/admin/accounting/bills/{create,index,show}.tsx`, `routes/admin.php`,
`tests/Feature/SupplierInvoiceMatchingTest.php`,
`docs/implementation/{00-ROADMAP,11-PROCUREMENT,TASK_LOG}.md`.
Verification:
- `artisan test --compact tests/Feature/SupplierInvoiceMatchingTest.php` → 20 passed (217 assertions)
- Full `artisan test --compact` suite → 752 passed (5355 assertions)
- `vendor/bin/phpstan analyse --no-progress` → no errors
- `vendor/bin/pint --dirty --format agent` → passed
- `npm run types:check`, changed-page ESLint and Prettier → passed
- `npm run build` → succeeded (3330 modules transformed); `git diff --check` → passed
- Authenticated browser verification was not completed because Herd Desktop is stopped and
  `http://athrift.test` refused connections; no visual/interaction result is claimed
Follow-ups: continue with PROC-06 supplier advances. Development database migrations remain
unapplied locally; tests migrate fresh databases. Payable status has no credit-balance state,
and migration rollback with rows using the new invoice statuses remains untested.

---

## 2026-11-29T22:28:25Z — PROC-06 — completed

Owner: AI assistant
Summary: Implemented supplier advances and prepayments with draft/submission/independent
approval, same-supplier applications to explicitly named payables, capped cash refunds, an
append-only register, and register-to-ledger reconciliation. Prepayment debits
`advance.suppliers` without touching AP; application debits AP and credits the advance;
refund debits cash and credits the advance. Supplier/advance/payable/account row locks,
request-hash idempotency, exact-kobo limits, model-enforced immutability, and supplier bank
privacy are enforced throughout.
Files: `database/migrations/2026_11_29_220109_create_supplier_advances_tables.php`,
`app/Models/{SupplierAdvance,SupplierAdvanceApplication,SupplierAdvanceTransaction,SupplierPayable,Supplier}.php`,
`app/Services/{SupplierAdvanceService,SupplierPayableService,AccountingService}.php`,
`app/Http/Controllers/Admin/Accounting/SupplierAdvanceController.php`,
`app/Http/Requests/Admin/Accounting/*SupplierAdvance*Request.php`, `routes/admin.php`,
`database/seeders/RbacSeeder.php`, `resources/js/layouts/AdminLayout.tsx`,
`resources/js/pages/admin/accounting/supplier-advances/{index,create,show}.tsx`,
`tests/Feature/SupplierAdvanceTest.php`,
`docs/implementation/{00-ROADMAP,11-PROCUREMENT,TASK_LOG}.md`.
Verification:
- `artisan test --compact tests/Feature/SupplierAdvanceTest.php` → 9 passed (106 assertions)
- Full `artisan test --compact` suite → 761 passed (5476 assertions)
- `vendor/bin/phpstan analyse --no-progress` → no errors
- `vendor/bin/pint --dirty --format agent` → passed
- `npm run types:check`, changed-page ESLint and Prettier → passed
- `npm run build` → succeeded (3334 modules transformed); `git diff --check` → passed
- Repository-wide ESLint/Prettier retain unrelated pre-existing findings in unchanged files
- Authenticated browser verification was not completed because Herd Desktop is stopped and
  `http://athrift.test` refused connections; no visual/interaction result is claimed
Follow-ups: continue with PROC-07 supplier credits and returns. Development database migrations
remain unapplied locally; tests migrate fresh databases. Concurrency coverage exercises stale
sequential actors rather than parallel database connections; end-to-end browser verification
remains a release gate.

---

## 2026-11-29T23:04:51Z — PROC-07 — completed

Owner: AI assistant
Summary: Implemented supplier price credits and physical returns with source-linked drafts,
independent approval, cumulative source-value and original-batch controls, recorded finance
overrides, same-supplier payable applications, capped cash refunds, full reversal of unused
credits, append-only registers, and supplier-asset reconciliation. Price credits post to input
VAT and purchase variance without inventory movement; returns consume and restore the exact
original batch value, including signed return-cost true-ups.
Files: `database/migrations/2026_11_29_223057_create_supplier_credits_tables.php`,
`app/Models/{SupplierCredit,SupplierCreditItem,SupplierCreditApplication,SupplierCreditTransaction,Supplier,SupplierPayable}.php`,
`database/factories/*SupplierCredit*Factory.php`,
`app/Services/{SupplierCreditService,AccountingService,SupplierPayableService,InventoryService,SupplierAdvanceService}.php`,
`app/Http/Controllers/Admin/Accounting/SupplierCreditController.php`,
`app/Http/Requests/Admin/Accounting/*SupplierCredit*Request.php`, `routes/admin.php`,
`database/seeders/RbacSeeder.php`, `resources/js/layouts/AdminLayout.tsx`,
`resources/js/pages/admin/accounting/supplier-credits/{index,create,show}.tsx`,
`tests/Feature/{SupplierCreditTest,SupplierReturnTest}.php`,
`docs/implementation/{00-ROADMAP,11-PROCUREMENT,TASK_LOG}.md`.
Verification:
- `artisan test --compact tests/Feature/SupplierCreditTest.php tests/Feature/SupplierReturnTest.php` → 14 passed (160 assertions)
- Full `artisan test --compact` suite → 775 passed (5651 assertions)
- `vendor/bin/phpstan analyse --memory-limit=1G --no-progress` → no errors
- `vendor/bin/pint --dirty --format agent` → passed
- `npm run types:check`, changed-page ESLint and Prettier → passed
- `npm run build` → succeeded (3338 modules transformed); `git diff --check` → passed
- Authenticated browser verification remains blocked: the in-app Browser could not attach or
  create a tab, and Herd Desktop remains stopped; no visual/interaction result is claimed
Follow-ups: continue with PROC-08 supplier payments and WHT. Development database migrations
remain unapplied locally; tests migrate fresh databases. Create-page source selectors expose
the latest 100 eligible invoices/GRNs. Concurrency coverage uses stale sequential actors;
end-to-end browser verification remains a release gate.

---

## 2026-11-30T00:25:31Z — PROC-08 — completed

Owner: AI assistant
Summary: Implemented supplier payment preparation, submission, independent approval,
confirmation, failed-attempt recording, exact multi-bill allocations, per-allocation WHT
snapshots, supplier-scoped partial remittances, reversal evidence, admin screens, and a
print view. Approval remains non-financial; confirmation alone posts gross AP settlement as
net cash plus WHT. Supplier/payable/account locks, attempt-keyed idempotency, append-only
allocations/attempts/adjustments, exact-capability route guards, and maker-checker separation
for super admins protect the workflow. Reversal restores payables and is blocked once the
related WHT has been remitted. MySQL-safe explicit names were added to procurement indexes
and foreign keys that exceeded the 64-character identifier limit.
Files: `database/migrations/{2026_11_29_182405_create_purchase_orders_tables,2026_11_29_182406_add_purchase_order_links_to_goods_received_notes_tables,2026_11_29_220109_create_supplier_advances_tables,2026_11_29_223057_create_supplier_credits_tables,2026_11_29_230745_create_supplier_payment_workflow_tables}.php`,
`app/Models/{PaymentVoucher,PaymentVoucherStatus,SupplierPayableAdjustment,SupplierPaymentAllocation,SupplierPaymentAttempt,SupplierWhtRemittance,SupplierWhtRemittanceItem}.php`,
`app/Services/{SupplierPaymentService,SupplierWhtService,SupplierPayableService,AccountingService,SupplierPaymentVoucherService}.php`,
`app/Http/Controllers/Admin/Accounting/{SupplierPaymentController,SupplierWhtController,PaymentVoucherController}.php`,
`app/Http/Requests/Admin/Accounting/*SupplierPayment*Request.php`,
`app/Http/Requests/Admin/Accounting/*SupplierWht*Request.php`, `routes/admin.php`,
`database/seeders/RbacSeeder.php`, `resources/js/layouts/AdminLayout.tsx`,
`resources/js/pages/admin/accounting/supplier-payments/{index,create,show,print,wht/index,wht/create}.tsx`,
`resources/js/pages/admin/accounting/vouchers/{index,create}.tsx`,
`tests/Feature/{SupplierPaymentTest,SupplierManagementTest,ProcurementPostingTest,ProcurementFoundationTest,GoodsReceiptTest}.php`,
`tests/SupplierPaymentConcurrency.php`, `docs/implementation/{00-ROADMAP,11-PROCUREMENT,TASK_LOG}.md`.
Verification:
- `artisan test --compact tests/Feature/SupplierPaymentTest.php` → 14 passed (215 assertions)
- Focused procurement/payment suite → 56 passed (734 assertions), rerun after migration fixes
- Full `artisan test --compact` suite → 789 passed (5894 assertions)
- `vendor/bin/phpstan analyse --no-progress` → no errors
- `vendor/bin/pint --dirty --format agent` → passed
- `npm run types:check`, changed-page ESLint and Prettier → passed
- `npm run build` → succeeded (3347 modules transformed); `git diff --check` → passed
- `artisan migrate --force --no-interaction` → all procurement migrations applied locally;
  `artisan migrate:status --no-interaction` → no pending migrations
- Authenticated browser verification remains blocked: the in-app Browser opens a tab, but
  Herd Desktop is stopped and `http://athrift.test` refuses connections; no visual or
  interaction result is claimed
Follow-ups: continue with PROC-09 reconciliation, reports, and period close. Authenticated
browser verification and production deployment remain release gates.
