# 01 — AI Context Pack

Read this before touching any code. It is the fastest way to become productive and the
fastest way to avoid the mistakes that produced the P0 list.

---

## 1. Stack and runtime

| Thing | Value |
| --- | --- |
| Framework | Laravel 13, PHP 8.5 |
| Frontend | Inertia v3, React 19, Tailwind v4 |
| Auth | Fortify v1, custom dual guards |
| Tests | Pest 4 (`phpunit.xml`) |
| Router helpers | Wayfinder (`@/actions`, `@/routes`) |
| Serving | Laravel Herd at `https://athrift.test` — never run `artisan serve` |
| PHP binary (this machine) | `/c/Users/hp/.config/herd/bin/php85.bat` |

Herd serves the site automatically. If a frontend change is not visible, run
`npm run dev` or `npm run build` — do not restart the server.

Useful commands:

```bash
/c/Users/hp/.config/herd/bin/php85.bat artisan route:list --except-vendor
/c/Users/hp/.config/herd/bin/php85.bat artisan test --compact --filter=Accounting
vendor/bin/pint --dirty --format agent
npm run types:check
npm run build
```

---

## 2. Directory map

```
app/
  Http/Controllers/
    Admin/            admin guard endpoints (dashboard, members, savings, loans,
                      accounting, rbac, reporting, settings, impersonation)
    Admin/Auth/       admin login/logout
    Commerce/         POS, GRN, stock levels — currently on the MEMBER guard (bug)
    Portal/           member self-service (dashboard, savings, loans, KYC, statements)
    Uploads/          TSCA/TSCC bulk upload controllers
  Http/Middleware/
    AdminGuard.php        asserts user->type === 'admin'
    MemberActive.php      asserts member status === 'active'
    CheckPermission.php   alias 'permission', capability check
    ForcePasswordChange.php  redirects to password.change
    AuditRequest.php      stamps correlation id
  Jobs/               ProcessTscaUpload, ProcessTsccUpload, ProcessRecurringDebits
  Models/             single User model for BOTH guards (see §3)
  Services/           AccountingService, InventoryService, LoanDisbursementService,
                      LoanRepaymentService, LoanScoringService, SaleService
src/
  Accounting/Application/Services/AccountingService.php   ← SECOND ledger engine (to delete)
  Shared/Domain/Money.php                                  ← canonical money VO (unused today)
routes/
  web.php      home + settings + POS/stock (auth only — WRONG guard)
  admin.php    /admin/*, auth:admin + AdminGuard + AuditRequest
  portal.php   /portal/*, auth + MemberActive
  console.php  scheduler
database/
  migrations/  domain tables (see §6)
  seeders/     RbacSeeder (canonical permissions), ChartOfAccountsSeeder,
               ManualTestSeeder, DatabaseSeeder (does NOT call ChartOfAccountsSeeder)
tests/Feature/ existing feature tests (some mask authz — see §7)
public/        PWA assets: manifest.webmanifest, sw.js, offline.html, icons/
docs/implementation/  this program
```

---

## 3. Authentication and authorization — the rules

There are **two guards**, both backed by the same `User` model
(`config/auth.php`):

- `web` → members (`/portal/*`)
- `admin` → admins (`/admin/*`)

`AdminGuard` asserts `type === 'admin'`; `MemberActive` asserts member status.

### Hard rules

1. **Never call `$request->user()` in an admin controller.** Pass the guard
   explicitly: `auth('admin')->user()`, `$request->user('admin')`, or
   `auth('admin')->id()`. `$request->user()` resolves the *default* guard (`web`),
   which is empty on admin requests. This already caused the GRN null-user bug.
2. **Never mix guards in middleware.** Admin routes get `auth:admin`; portal routes
   get `auth`. POS and stock routes currently sit on `auth` in `routes/web.php` —
   that is a P0, being moved under `auth:admin`.
3. **Every admin route must declare a capability.** Use `->middleware('can:<permission>')`
   or `->middleware('permission:<permission>')`. Groups without it (RBAC, members,
   settings, accounting, reports in `routes/admin.php`) are P0 holes.
4. **Do not rely on `Gate::before` alone.** `AppServiceProvider` grants everything to
   `super_admin` and also grants when *a permission name equals the ability name*.
   That second branch means `can:some.thing` passes if a permission literally named
   `some.thing` exists — intentional, but it also means **policy methods must not be
   named after permissions unknowingly**. Read the gate block before adding abilities.
5. **New permissions go into `RbacSeeder::PERMISSIONS`** and are mapped to roles.
   Seeder is idempotent (`firstOrCreate` + `sync`), so rerun it after editing.

### Permission namespaces already seeded

`members.*`, `savings.*`, `loans.*`, `reports.*`, `audit.*`, `uploads.*`,
`commerce.*`, `accounting.*`, `rbac.*`, `settings.*`, `users.*`.

---

## 4. Finance invariants (apply from Phase 3 onward)

These are the acceptance tests for accounting work. A change that violates one is wrong,
even if the UI looks right.

1. **Double entry.** For every journal entry: `Σ debit == Σ credit`, per currency.
2. **No posting to control/parent accounts.** Post only to leaf accounts flagged
   `is_postable` (to be added in ACC-02).
3. **Posted is immutable.** Corrections happen only by posting a reversing entry that
   references the original. Never `update` or `delete` a posted `ledger_lines` row.
4. **Period lock.** Nothing posts into a `closed` fiscal period. Closing is a state
   transition, never a delete.
5. **Idempotency.** Every event-driven posting carries an idempotency key
   (`event_type + source_type + source_id`). Replaying a job must not double-post.
6. **Subledger agreement.** For each member, the sum of savings subledger movements
   equals the balance in `2100 Member Savings Control`. Loans: sum of loan balances
   equals `1300 Loans Receivable`. Inventory: batch quantities at cost equal `1400`.
7. **Money type.** Store amounts as `decimal(18,2)` and use `Money`
   (`src/Shared/Domain/Money.php`, integer kobo). Never `float`, never raw `*` on
   currency strings.
8. **Balances are derived, not guessed.** `ledger_lines.balance_after` must be computed
   from the account's prior balance inside the same transaction. `balance_after => 0`
   is a bug.
9. **One engine.** All postings go through `App\Accounting\LedgerService` (ACC-03).
   No service may write `journal_entries` / `ledger_lines` directly.
10. **Reports read posted rows only.** Trial balance, balance sheet, income statement,
    and ledger views filter `status = 'posted'`.

---

## 5. Canonical chart of accounts

`database/seeders/ChartOfAccountsSeeder.php` is the source of truth. Current codes:

| Code | Name | Type |
| --- | --- | --- |
| 1000 | Cash in Bank | asset |
| 1100 | Petty Cash | asset |
| 1200 | Accounts Receivable | asset |
| 1300 | Loans Receivable | asset |
| 1400 | Inventory | asset |
| 2000 | Accounts Payable | liability |
| 2100 | Member Savings Control | liability |
| 2200 | Unearned Revenue | liability |
| 2300 | Dividends Payable | liability |
| 3000 | Share Capital | equity |
| 3100 | Retained Earnings | equity |
| 3200 | Statutory Reserve | equity |
| 4000 | Loan Interest Income | revenue |
| 4100 | Processing Fees | revenue |
| 4200 | Fines and Penalties | revenue |
| 4300 | Sales Revenue | revenue |
| 4400 | Investment Income | revenue |
| 5000 | Administrative Expenses | expense |
| 5100 | Bank Charges | expense |
| 5200 | Interest Expense | expense |
| 5300 | Cost of Goods Sold | expense |
| 5400 | Provision for Bad Debts | expense |
| 5500 | Software & Hosting | expense |

**Landmine:** `app/Services/AccountingService.php` uses a *different* mapping —
`1200` as Inventory, `2100` as AP, `4000` as Sales, `5000` as COGS. This is wrong and
is the first thing ACC-05 removes. Never copy those codes into new code.

---

## 6. Domain tables (existing)

RBAC/audit: `roles`, `permissions`, `role_permissions`, `user_roles`, `activity_logs`,
`audit_*`. Auth: `users`, `member_profiles`, `guarantors`, `passkeys`.

Accounting: `accounts`, `journal_entries`, `ledger_lines`, `suppliers`, `invoices`,
`payment_vouchers`.

Savings: `savings_plans`, `user_savings_accounts`, `savings_contributions`,
`recurring_debits`.

Loans: `loan_products`, `loans`, `loan_repayments`, `loan_items`.

Commerce: `stores`, `product_categories`, `unit_of_measures`, `products`,
`product_batches`, `inventory_transactions`, `sales`, `sale_items`, `goods_received_notes`,
`goods_received_note_items`.

Uploads: `tsca_uploads`, `tsca_upload_rows`, `tscc_uploads`, `tscc_upload_rows`.

Notable schema facts:

- `loans.user_id` is `NOT NULL` (migration `2026_07_02_144401_create_loans_table.php:16`).
  `Loan::$fillable` includes `user_id`, not `member_id`.
- `sales` was altered for walk-in customers (`2026_07_05_212655_...`); `Sale::$fillable`
  is missing `customer_name` / `customer_phone`, so walk-in data is silently dropped.
- There is **no** fiscal period table, no order/cart table, no returns table, and no
  `is_postable` / `normal_balance` concepts yet. ACC-02 and MKT-01 add them.

---

## 7. Known landmines

| # | Landmine | Why it bites |
| --- | --- | --- |
| L1 | `$request->user()` in admin controllers returns `null` | Default guard is `web`. Use `auth('admin')`. |
| L2 | `withoutMiddleware(Authorize::class)` / `Gate::after(fn () => true)` in existing tests | Hides authz bugs. Never use in new tests. |
| L3 | `ChartOfAccountsSeeder` is not called by `DatabaseSeeder` | Fresh installs have no accounts, so postings silently create junk accounts. |
| L4 | Two `AccountingService` classes | `App\Services\AccountingService` and `Athrift\Accounting\...` disagree. Delete one (ACC-04). |
| L5 | FIFO query uses `status = 'available'`, GRN writes `'active'` | Stock never depletes; COGS is wrong or zero. |
| L6 | Model factories may not exist for newer models | Check `database/factories` before writing tests; create one with `artisan make:factory` if needed. |
| L7 | `money` sometimes appears as `float` in services | Cast to decimal/VO. Never do arithmetic on floats for NGN. |
| L8 | Scheduler jobs use hardcoded credentials (`'Master1234'`) | Remove in SEC-16; use config/env or an internal service token. |
| L9 | PWA service worker must stay privacy-safe | Never cache navigations; only static assets. Tested in `tests/Feature/PwaTest.php`. |
| L10 | `ForcePasswordChange` runs on every web request | Its redirect must exclude the change-password routes and logout, or it loops. |

---

## 8. Conventions

From `AGENTS.md`:

- Laravel way: `php artisan make:*`, named routes, `route()` helper, Eloquent resources.
- PHP: constructor promotion, explicit return types, curly braces always, TitleCase enum
  keys, PHPDoc over inline comments.
- Pest: feature tests by default; `php artisan make:test --pest Name`.
- Inertia React: components in `resources/js/pages`; activate
  `inertia-react-development` for client work, `wayfinder-development` for route calls.
- Tailwind: activate `tailwindcss-development`; follow the `vibrant-ui` standard.
- After PHP edits: `vendor/bin/pint --dirty --format agent`.
- Do not create documentation files unless asked (this program was asked for).

### Test conventions in this repo

- Tests live in `tests/Feature`, use Pest `test('...', function () {})` syntax.
- Use factories and custom states; do not hand-insert rows unless no factory exists.
- For guard-specific tests, use `actingAs($admin, 'admin')` and assert redirects, not
  just status codes.

---

## 9. Environment facts

- Database: check `php artisan config:show database.default`; dev uses SQLite/MySQL per
  `.env`. Migrations are timestamp-ordered; never reorder existing files.
- Queue: `database` driver in dev. Upload jobs are synchronous in tests
  (`Queue::fake()` when asserting dispatch).
- Storage: KYC currently on the public disk — moving to `local`/private is SEC-05.
- PWA assets are served by the web server from `public/`, not by Laravel routes. Feature
  tests assert files exist rather than `GET` them.
