# 06 — QA and Release Readiness

Session task #8. This phase converts the program into something that can be shipped and
kept shipped.

---

## 0. Baseline (as of 2026-11-16)

| Check | Command | State |
| --- | --- | --- |
| Pest suite | `artisan test --compact` | 2 pre-existing failures |
| PHPStan (level 7) | `composer types:check` | run and record |
| TypeScript | `npm run types:check` | 46 pre-existing errors |
| ESLint / Prettier | `npm run lint:check`, `npm run format:check` | run and record |
| Vite build | `npm run build` | passing |
| PWA tests | `artisan test --compact --filter=Pwa` | 6 passed / 46 assertions |

Known failing tests:

1. `Tests\Feature\Auth\RegistrationTest > new users can register` — "The user is not
   authenticated".
2. `Tests\Feature\MemberManagementTest > it allows member to submit kyc details` —
   "Call to a member function all() on array".

Known TypeScript error clusters (re-run `npm run types:check` for the full list):

- `resources/js/pages/portal/dashboard.tsx` — framer-motion `transition.type` inferred as
  `string` instead of `AnimationGeneratorType`.
- `resources/js/pages/portal/kyc/edit.tsx` — implicit `any` params in a `.map` callback.
- `resources/js/pages/portal/loans/index.tsx` — `Link` used without import.
- `resources/js/pages/settings/profile.tsx` — `unknown`/`{}` assigned to input values.

---

## OPS-01 — Replace fake dashboard metrics

**Problem.** `Admin\DashboardController` (lines ~35–60) returns `rand()`/mock values for
money metrics. Admins are making decisions on invented numbers.

**Change.** Compute from the ledger and domain tables:

- Total member savings: `LedgerService::balance('savings.control')`.
- Loans outstanding: `LedgerService::balance('loan.receivable')` (or `sum(loans.balance)`).
- Cash position: `balance('cash.bank') + balance('cash.petty')`.
- Income this month / YTD: posted revenue lines in the current fiscal period.
- Pending approvals: loans `pending`, KYC `submitted`, GRNs `draft`, orders
  `pending_payment`.
- Recent activity: last 10 `activity_logs` entries.

Use one query service (`App\Reporting\DashboardMetrics`) so the member dashboard and
admin dashboard share definitions. Remove every `rand(` from controllers.

**Acceptance.** No random values; every number is traceable to a table; partial failures
(days with no data) render zeros, not errors.

**Test.** `DashboardMetricsTest` with a seeded ledger; assert exact expected values.

---

## OPS-02 — Authorization regression suite

**Change.** `tests/Feature/AdminAuthorizationTest.php`:

- Enumerates the routes in `routes/admin.php` (exclude login/logout, `/` redirect).
- For each route, asserts:
  - guest → redirect to admin login;
  - member (web guard) → redirect/403;
  - admin with an unrelated role → 403;
  - admin with the required permission → not 403.
- A companion test asserts every route file declares a capability, using a static scan
  so new unguarded routes fail CI.

**Acceptance.** Any new unguarded admin route fails this test.

**Test.** The suite itself.

---

## OPS-03 — Accounting invariant suite

**Change.** `tests/Feature/AccountingInvariantsTest.php` running against seeded data:

1. Every journal entry has equal debits and credits.
2. No posted line targets `is_postable = false`.
3. Reversing an entry nets to zero and leaves the original immutable.
4. Replaying a posting with the same idempotency key creates nothing.
5. Closed periods reject new postings.
6. Savings subledger per member equals `user_savings_accounts.balance`.
7. `sum(loans.balance)` equals the `loan.receivable` balance.
8. Inventory valuation equals `inventory` balance.
9. Reports exclude draft/voided lines.
10. Trial balance balances; balance sheet balances.

Run it in CI and after every accounting task.

**Acceptance.** All ten invariants pass on the demo seed. A deliberately unbalanced entry
inserted in a test makes the suite fail.

---

## OPS-04 — Fix the two failing tests

**Status.** The `MemberManagementTest` KYC failure was a stale payload (missing the
employment/guarantor fields that are now required) and was fixed during SEC-05. Only
`RegistrationTest` remains.

**Change.**

- `RegistrationTest`: registration likely logs the user in via Fortify but the test
  asserts an authenticated user without following the flow. Align the assertion with the
  actual controller/redirect, or fix the controller if it genuinely fails to authenticate.

**Acceptance.** Full suite green locally and in CI.

---

## OPS-05 — Fix the 46 TypeScript errors

**Approach.** Fix by cluster, not one by one:

1. `portal/loans/index.tsx` — import `Link` from `@inertiajs/react`.
2. `portal/kyc/edit.tsx` — type the guarantor map callback.
3. `portal/dashboard.tsx` — annotate motion variants with `Variants` or type
   `transition.type` as `const`.
4. `settings/profile.tsx` — narrow `unknown`/`{}` form values before binding inputs.
5. Remaining files: re-run `npm run types:check`, fix the file groups, re-run until zero.

**Rule.** Do not silence errors with `as any` or `@ts-ignore`. Prefer a typed prop or a
type guard.

**Acceptance.** `npm run types:check` exits 0. Add it to CI (OPS-06).

---

## OPS-06 — CI gates

Current gaps: `tests.yml` runs PHPStan and Pest but **not** TypeScript, ESLint, or
Prettier; `lint.yml` runs fixers (`composer lint`, `npm run format`) without failing on
dirty output, and its commit step is commented out.

**Change.**

`tests.yml` — add after `npm run build`:

```yaml
- name: TypeScript
  run: npm run types:check

- name: ESLint
  run: npm run lint:check

- name: Prettier
  run: npm run format:check

- name: Pint
  run: vendor/bin/pint --test --format=github

- name: PWA assets
  run: php artisan test --compact --filter=Pwa
```

`lint.yml` — replace fixers with checks (`composer lint:check`, `npm run format:check`,
`npm run lint:check`) and remove the auto-commit block.

Add a security job:

```yaml
- name: Composer audit
  run: composer audit --locked

- name: NPM audit
  run: npm audit --audit-level=high
```

**Acceptance.** A PR with a type error, lint error, unformatted file, failing test, or
vulnerable dependency fails CI.

---

## OPS-07 — Seeders

**Change.**

- `DatabaseSeeder` order: `ChartOfAccountsSeeder` → `AccountMappingSeeder` →
  `FiscalPeriodSeeder` (current + next month) → `RbacSeeder` → `ManualTestSeeder`.
- Add `DemoSeeder` (local/testing only) creating: 20 members, 3 savings plans, accounts
  with contributions, 5 loan products, 10 loans in mixed states, 2 stores, 20 products,
  40 batches, 3 suppliers, 5 GRNs, 10 POS sales (cash + loan), 5 portal orders.
- Add `ProductionSeeder` (idempotent): chart, mappings, periods, RBAC, and a super admin
  from env (`SEED_ADMIN_EMAIL` / `SEED_ADMIN_PASSWORD`), refusing to run if the password
  is missing or weak.
- Never run `DemoSeeder` in production; guard with `app()->environment(['local','testing'])`.

**Acceptance.** `migrate:fresh --seed` gives a working demo with a balanced ledger;
`athrift:reconcile` is clean.

---

## OPS-08 — Production checklist

### Application

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` set and backed up.
- [ ] `APP_URL` is the real HTTPS origin; `SESSION_SECURE_COOKIE=true`,
      `SESSION_SAME_SITE=lax`, `SESSION_ENCRYPT=true`.
- [ ] Trusted proxies configured for the load balancer; `TrustProxies` restricted.
- [ ] Queue worker supervised (`queue:work --tries=3 --timeout=120`), restarted on deploy.
- [ ] Scheduler running (`php artisan schedule:run` each minute) for recurring debits,
      reconciliation, and reservation expiry.
- [ ] Health check `/up` monitored.
- [ ] Log level `warning`; logs shipped or rotated.
- [ ] Error reporting (Sentry/Flare or equivalent) connected; no PII in payloads.
- [ ] Rate limits active on login/reset/checkout/upload.
- [ ] Backups: nightly DB dump + off-site copy; restore tested quarterly.
- [ ] Private KYC disk on durable storage; public disk only for catalog images.
- [ ] Nightly `athrift:reconcile` scheduled; alert on non-zero exit.
- [ ] Fiscal periods created ahead of time; month-end close runbook written.

### Web server / assets

- [ ] `public/build` deployed with the release; `npm run build` run in CI.
- [ ] `public/sw.js` served with `Cache-Control: no-cache` (must revalidate) so updates
      propagate. Do **not** add long-lived caching for the worker.
- [ ] `manifest.webmanifest` served as `application/manifest+json` (verify the header; add
      a server rule if it falls back to `octet-stream`).
- [ ] `offline.html` served with a short cache and correct `text/html`.
- [ ] HTTPS everywhere; HSTS enabled at the edge.
- [ ] Security headers: `X-Content-Type-Options`, `X-Frame-Options`/`frame-ancestors`,
      `Referrer-Policy`, and a CSP compatible with Inertia/Vite.
- [ ] Icons are cacheable long-term (hashed or versioned by `VERSION` in the worker).

### Release process

1. Run `composer ci:check` locally (after OPS-06 additions).
2. `php artisan migrate --force` on deploy (review destructive migrations manually).
3. `php artisan config:cache route:cache view:cache` in the deploy script.
4. Restart queue workers. On an upgrade from a pre-register database, run
   `php artisan athrift:backfill-receivables`, then
   `php artisan athrift:reconstruct-credit-sale-receivables` to preview missing sale-level
   credit receivables. Review the ready/skipped/conflict counts; if there are no conflicts,
   rerun with `--apply` (add `--sale=<ulid>` to process one sale). Apply mode preflights all
   selected sales before writing, reduces opening rows instead of double counting them,
   and audits each reconstruction. Finish with `php artisan athrift:reconcile receivables`.
   Backfill and reconstruction are safe to re-run. A legacy credit sale with a conflict or
   without a reconstructed row must not be returned by credit note until investigated.
5. Bump the service worker `VERSION` if static assets changed.
6. Smoke test: login (member + admin), savings deposit, POS cash sale, report page,
   offline page.

### Incident runbook (minimum)

- **Ledger mismatch:** stop postings (set maintenance flag), run
  `athrift:reconcile`, identify the source module from `journal_entries.source`, correct
  by reversal only, re-run reconciliation.
- **Duplicate postings from a replayed job:** verify idempotency keys, reverse the
  duplicate entry, fix the job, replay.
- **Suspected account compromise:** force logout (`sessions` table purge), rotate
  `APP_KEY` only as a last resort (invalidates all sessions), audit `activity_logs`,
  require password change for affected users.
- **PWA serving stale pages:** bump `VERSION`, deploy; verify `sw.js` is not cached.

---

---

## OPS-09 — Restore missing admin pages

**Problem.** Several controllers render Inertia pages that do not exist, producing a Vite
`Unable to locate file in Vite manifest` 500 when reached:

| Controller render | Missing page |
| --- | --- |
| `Rbac\PermissionController@index` | `admin/rbac/permissions` |
| `Rbac\RoleController@create` | `admin/rbac/roles/create` |
| `Rbac\RoleController@edit` | `admin/rbac/roles/edit` |
| `Accounting\BillController@show` | `admin/accounting/bills/show` |

Their routes were intentionally not registered in SEC-01 so the route table only exposes
working endpoints.

**Change.** Build the pages (follow `vibrant-ui`), then re-register the routes with the
capabilities they had: `admin.rbac.permissions.index` → `rbac.permissions.view`;
roles create/edit → `rbac.roles.manage`; bills show → `accounting.bills.view`.

**Acceptance.** `route:list` includes the routes, each page renders for an authorised
admin, and the SEC-01 structural test still passes.

**Test.** Extend `AdminAuthorizationTest`'s capability dataset with the restored GET
routes.

---

## Final definition of done for the program

- All SEC, ACC, MKT, OPS tasks are `completed` in [TASK_LOG.md](TASK_LOG.md).
- CI is green on PHPStan, Pest, TypeScript, ESLint, Prettier, Pint, and audits.
- A fresh install seeds a balanced demo ledger and a working storefront.
- Replaying any job or checkout does not duplicate money or stock.
- Every admin route is capability-gated and covered by the authz suite.
- The PWA installs, works offline, and never caches authenticated pages.
- The production checklist is signed off by the user.
