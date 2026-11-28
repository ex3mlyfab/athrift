# 08 — Completion Gaps

Phase 9. The scheduled program (SEC, ACC, MKT, PWA-01..04, OPS-01..09, PHPStan paydown)
is complete. This document plans the remaining functional gaps that the task logger
recorded as follow-ups but never scheduled, plus the one roadmap backlog item (PWA-05).

Each task below is self-contained: problem with file evidence, design, schema, routes,
tests, and acceptance. Execute in the order given unless a task says otherwise.

| ID | Title | Priority | Blocked by |
| --- | --- | --- | --- |
| GAP-01 | Reject intra-file duplicate IPPIS rows in TSCA/TSCC uploads | P0 | — |
| GAP-02 | Loan-sale issuance integrity: approval trail + repayment schedule | P0 | — |
| GAP-03 | Member deposits become declare → confirm instead of self-credited | P0 | — |
| GAP-04 | Payment provider (Paystack) adapter behind a manual default | P1 | GAP-03, provider decision |
| GAP-05 | PWA push notifications + in-app notification inbox | P1 | dependency approval |

Optional polish that is **not** scheduled: [PWA-05 backlog items](05-PWA.md#pwa-05--backlog-not-scheduled)
(update toast, app badge, background sync, manifest screenshots, share target). Do not
start them without a request.

---

## GAP-01 — Reject intra-file duplicate IPPIS rows

**Problem.** `TscaUploadController::store` and `TsccUploadController::store` read the
spreadsheet and insert every row verbatim; `ProcessTscaUpload` / `ProcessTsccUpload` then
post each row with a row-scoped idempotency key (`tsca:{upload}:{row}`,
`tscc:{upload}:{row}`). The existing protection only covers *replays of the same row*
(see `UploadProcessingTest` — "does not duplicate … when replayed"). If the file itself
lists the same `ippis_no` twice, both rows post: the member's savings is credited twice,
or their loan is repaid twice.

**Design.**

1. Add `app/Services/UploadRowGuard.php` beside `UploadMemberResolver`:
   - `assertUniqueIppis(array $rows): void` — trims `ippis_no`, ignores blank values
     (those already fail at processing with `DomainException`), collects duplicates with
     their 1-based spreadsheet positions, and throws
     `ValidationException::withMessages(['file' => 'Duplicate IPPIS numbers: …'])`.
   - Call it in both controllers immediately after `readRows()` and **before** storing the
     file or creating the `*_uploads` record, so a rejected file persists nothing.
2. Defence in depth in both jobs: before the row loop, query `pending` rows grouped by
   `ippis_no`; for any group larger than one, mark the later rows (by `created_at, id`)
   `failed` with `error_message = 'Duplicate IPPIS in file'`, and only process the first.
   This covers rows created outside the upload form (seeding, direct DB edits).
3. Row numbering: `readRows()` should keep the original spreadsheet index so error
   messages point at real rows. If it currently discards the index, extend it to return
   `['row' => int, ...]` (private method, no external callers).

**Tests** — extend `UploadProcessingTest` (or add `UploadDuplicateTest`):

- Upload a CSV with two rows for IPPIS `90020` → response has `file` error, no
  `tsca_uploads`/`tsca_upload_rows` persisted, no ledger entries.
- Valid file with distinct IPPIS still uploads (regression).
- Processing-level: two manually created rows for one IPPIS → balance credited once, one
  contribution, second row `failed` with the duplicate message.
- TSCC parity: duplicate IPPIS → one `LoanRepayment`, second row `failed`.

**Acceptance.** Duplicate files are rejected before any money can move; job-level guard
keeps the invariant even for hand-inserted rows; replay idempotency tests stay green.

---

## GAP-02 — Loan-sale issuance integrity (POS and portal)

**Problem.** `OrderService::createLoanForSale()` (`app/Commerce/OrderService.php:662`)
creates every sale-linked loan as `active` with `disbursed_at = now()` and:

- never sets `approved_at` / `approved_by_id`, so the audit trail claims no one approved
  the loan;
- never generates a repayment schedule (`LoanDisbursementService::generateRepaymentSchedule`
  is only reached through `disburse()`), so POS/portal loan sales have a `balance` and no
  installments — collections cannot be tracked and `athrift:reconcile` cannot compare them;
- is used by **both** POS (`placePosOrder`) and member self-service checkout
  (`placePortalOrder`, `payment_method=loan`), so a member can self-issue a loan by
  checking out, bypassing `LoanController::approve` entirely.

The ledger itself is correct: `AccountingService::recordSale()` already debits
`loan.receivable` and credits revenue for `sale_type = LOAN`, so a second disbursement
journal would double-count revenue. The gap is approval provenance and amortisation, not
the posting.

**Design.**

1. Extract schedule generation from `LoanDisbursementService` into
   `app/Services/LoanIssuanceService.php`:
   - `issueForSale(Loan $loan, User $approver, ?Sale $sale): Loan` — within the caller's
     transaction: require status `pending` or `approved`, set `approved_by_id`,
     `approved_at`, `status = active`, `disbursed_at = now()`, generate the repayment
     schedule, notify the member (`LoanDisbursedNotification`).
   - `LoanDisbursementService::disburse()` keeps its cash-loan ledger posting and delegates
     the state change/schedule to this service (no duplicated schedule code).
2. POS (`placePosOrder`, `sale_type = LOAN`): staff-initiated issuance keeps the
   immediate-activation behaviour the counter needs, but the acting staff member is the
   approver — pass `$actor` into `createLoanForSale` and call `issueForSale()` before the
   sale posting. No extra journal entry.
3. Portal (`placePortalOrder`, `payment_method = loan`): do **not** settle at placement.
   - Create the `Sale` in `pending_payment`, persist held items (`persistPendingItems`),
     record a `pending` payment, and create the loan as `pending` with `applied_at = now()`.
   - Leave stock un-deducted until approval, exactly like transfer/cash-at-pickup.
4. New admin action `App\Commerce\OrderService::approveLoanOrder(Sale $sale, User $admin)`:
   - lock the sale; require `pending_payment` and a linked `pending` loan;
   - `issueForSale()`; `allocateHeldItems()`; `recordPayment(..., 'confirmed')`;
     transition `Paid` → `Processing`; `accounting->recordSale()`; log `order.loan_approved`.
   - Expose it as `POST /admin/orders/{sale}/approve-loan` gated by
     `can:loans.approve`, shown on the admin order page (and the loan page) for
     `payment_method = loan` orders. Rejection path reuses `cancel()`, which already
     releases held stock and refuses when a loan is linked — extend it to mark the loan
     `rejected` instead of refusing, or add `rejectLoanOrder()` that marks the loan
     `rejected` and delegates to `cancel()`.
5. Backfill: add an idempotent command `athrift:backfill-loan-schedules` that finds
   `active` loans with zero repayments and generates the schedule; run it in the release
   runbook after migration. Test asserts re-running changes nothing.

**Tests.**

- `PosLoanSaleTest`: loan gets `approved_by_id` = acting admin, `approved_at` set, and a
  full repayment schedule; posted journals unchanged (2 entries).
- New `PortalLoanCheckoutTest`: portal loan order stays `pending_payment`, stock not
  deducted, no ledger revenue; admin approval activates the loan, deducts stock, posts
  revenue/COGS, order `processing`, schedule exists; replayed approval is a no-op;
  rejection cancels the order, releases held stock, marks the loan `rejected`.
- `LoanManagementTest`/`LoanPostingTest` regression: cash loans still require
  `pending → approve → disburse` and keep their disbursement journal.
- Backfill command test.

**Acceptance.** Every loan has an approver and a schedule; no member can obtain an active
loan without a staff decision; ledger postings for sale-linked loans remain single-counted.

---

## GAP-03 — Member deposits: declare → confirm

**Problem.** `Portal\SavingsController::deposit()` (`routes/portal.php:81`) calls
`SavingsService::deposit()` directly, which immediately credits the balance and posts the
journal. The member supplies only an amount — no evidence of funds — so a member can
inflate their balance (and, via loan scoring, their eligible loan amount) at will.
`savings_contributions` already has a `status` enum (`pending|completed|failed`) and
`savings.contributions.approve` is seeded, but nothing uses either for this flow.

**Design.**

1. Migration `add_declaration_columns_to_savings_contributions_table`:
   `channel` (string, nullable — `bank_transfer|cash_deposit|pos`), `external_reference`
   (string, nullable), `declared_at` (timestamp nullable), `confirmed_at` (timestamp
   nullable), `confirmed_by_id` (nullable foreign ULID → users), `failure_reason`
   (string nullable). No backfill needed: existing rows are `completed`.
2. `SavingsService`:
   - `declareDeposit(UserSavingsAccount $account, float $amount, string $channel, ?string $externalReference, ?string $actorId): SavingsContribution`
     — validates amount/channel, creates a `pending` contribution with `declared_at = now()`
     and a generated unique `reference`. No balance change, no journal.
   - `confirmDeposit(SavingsContribution $contribution, int|string|null $actorId): SavingsContribution`
     — transaction: lock account; require status `pending`; re-check amount > 0; add to
     balance; `postJournal(..., 'deposit', $actorId)` with the contribution as the
     idempotency anchor; set `status = completed`, `confirmed_at`, `confirmed_by_id`.
     Confirm twice → returns the existing completed row, no second posting.
   - `rejectDeposit(SavingsContribution $contribution, string $reason, int|string|null $actorId)`
     — require `pending`; set `failed` + `failure_reason`; no money moves.
   - Existing `deposit()` stays for trusted writers (recurring debits, TSCA processing,
     admin cash desk later) and sets `confirmed_at`/`declared_at` for consistency.
3. Portal:
   - `deposit()` route handler switches to `declareDeposit()`; success message
     "Deposit declared — it will be credited once finance confirms your transfer."
   - Savings page shows the member's pending declarations (amount, channel, reference,
     declared date) and the deposit form gains `channel` (default `bank_transfer`) and
     optional `external_reference`.
4. Admin:
   - Routes under `/admin/savings`: `GET contributions/pending`,
     `POST contributions/{contribution}/confirm`, `POST contributions/{contribution}/reject`,
     all gated `can:savings.contributions.approve`.
   - New page `admin/savings/pending` listing pending declarations with member, account,
     amount, channel, reference, and confirm/reject actions; add a nav entry with a count.
   - Confirm/reject write `activity_logs` entries.
5. Reporting safety: verify every consumer that sums contributions filters
   `status = completed` (portal `TransactionController` and admin `show()` already do);
   audit `DashboardMetrics`, statements, and `ReconciliationService` for any unconditional
   contribution sum and add the filter where missing.

**Tests** — new `SavingsDepositConfirmationTest`:

- Declaring does not change balance, creates one `pending` contribution, posts no journal.
- Confirming credits the balance once, posts one balanced `savings.deposit` journal, sets
  `confirmed_by_id`; a second confirm is a no-op.
- Rejecting leaves the balance untouched and records the reason.
- A member cannot call the admin confirm route; staff without
  `savings.contributions.approve` get 403.
- Pending declarations never appear in the member statement/transactions or admin totals.
- A concurrent double-confirm (two requests) credits once (lock + status guard).

**Acceptance.** Portal deposits no longer move money without a finance confirmation;
confirm/reject is idempotent, permission-gated, and audited; existing trusted deposit
callers (`ProcessRecurringDebits`, `ProcessTscaUpload`) are unchanged.

---

## GAP-04 — Payment provider adapter (Paystack) — decision-gated

**Status (2026-11-28).** Completed behind the `manual` default. `config/payments.php`
selects `manual|paystack`; the `payment_transactions` table records each attempt;
`PaystackGateway` initializes hosted checkout (kobo amounts) and verifies HMAC-SHA512
webhook signatures against the raw body. `POST /webhooks/payments/paystack` is CSRF-exempt,
rejects bad signatures with 401 (no writes), confirms via the idempotent
`SavingsService::confirmDeposit()`, records amount mismatches as failed, ignores unknown
references, and no-ops on replay. The admin pending queue now shows the provider reference
and payment status. With `PAYMENTS_DRIVER=manual` (or no keys) the GAP-03 declare →
finance-confirm flow is unchanged. Tests: `PaymentGatewayTest` (9) and `PaymentWebhookTest`
(7).

**Problem.** GAP-03 removes the self-declared credit, but members still declare transfers
manually. Automated confirmation needs a provider. This task is **blocked on a provider
decision and sandbox/production keys**; the manual confirmation flow from GAP-03 is the
default and must ship even if this is deferred.

**Design.**

1. `config/payments.php`: `driver` (`manual|paystack`, env `PAYMENTS_DRIVER`, default
   `manual`), `paystack.public_key`, `paystack.secret_key`, `paystack.base_url`,
   `paystack.currency` (NGN). Add commented keys to `.env.example`.
2. Migration `create_payment_transactions_table`: ULID id, `user_id`, nullable
   `savings_contribution_id`, `provider`, unique `reference`, `amount` decimal(15,2),
   `currency`, `status` (`pending|successful|failed`), `payload` json, `paid_at`,
   timestamps. Model `App\Models\PaymentTransaction`.
3. `App\Payments\Contracts\PaymentGateway`:
   - `initialize(SavingsContribution $contribution): array{authorization_url: string, reference: string}`
   - `verifySignature(string $rawBody, ?string $signature): bool`
   - `parseEvent(array $payload): PaymentEvent` (`reference`, `amount`, `status`, `paid_at`).
   Implementations: `ManualGateway` (never initialized — always declares) and
   `PaystackGateway` (POST `/transaction/initialize`, HMAC-SHA512 of the raw body with the
   secret key compared to `x-paystack-signature`; amounts in kobo). Bind by config in a
   service provider.
4. Portal deposit: when driver is `paystack`, `declareDeposit()` + initialize, persist the
   `payment_transactions` row, redirect the member to `authorization_url`; the manual
   channel remains for bank transfers.
5. Webhook `POST /webhooks/payments/paystack` (`routes/web.php`, no auth, CSRF-exempt in
   `bootstrap/app.php`):
   - controller verifies the signature against the **raw** body; invalid → 401, no writes;
   - find transaction by `reference`; ignore unknown references with 200;
   - amounts must match the transaction (and the contribution) exactly, else mark
     `failed` and stop;
   - on `success` → `SavingsService::confirmDeposit()` (idempotent), mark transaction
     `successful`; on `failed` → mark transaction `failed`, leave the contribution pending
     for manual review.
   - Webhook handler must be idempotent on replay (status guard on the transaction).
6. Admin pending list shows the provider reference and auto-confirmation status.

**Tests** — new `PaymentWebhookTest` + `PaymentGatewayTest`:

- Invalid/missing signature → 401, contribution still pending, no journal.
- Valid success event → contribution completed once, one journal; replayed event is a no-op.
- Amount mismatch → 422/recorded failure, no credit.
- Unknown reference → 200, nothing created.
- `manual` driver: portal deposit still declares (regression for deployments without keys).

**Acceptance.** With keys configured, transfer confirmations are automatic and verified;
without keys, the app behaves exactly as in GAP-03. No public endpoint changes state
without a valid signature.

---

## GAP-05 — PWA push notifications + notification inbox

**Status (2026-11-28).** Completed. Part 3 (member notification inbox, mark-read, shared
unread count, sidebar badge) shipped earlier; parts 1–2 (push subscriptions + delivery)
shipped after approval to add `laravel-notification-channels/webpush` 13.0 with VAPID
keys, the `push_subscriptions` table, portal subscription endpoints, a user-initiated
settings toggle, and service-worker `push`/`notificationclick` handlers.

**Problem.** Notifications already use `database` + mail + Termii SMS
(`app/Notifications/*`), and the `notifications` table exists, but:

- the service worker (`public/sw.js`) has no `push`/`notificationclick` handlers;
- there is no subscription storage, VAPID config, or permission UX;
- there is no member-facing inbox — members never see their `database` notifications.

**Dependency gate.** Web Push in PHP needs the
`laravel-notification-channels/webpush` package (wraps `minishlink/web-push`) and VAPID
keys. AGENTS.md forbids adding dependencies without approval — **ask before installing**.
If approval is refused, ship only part 3 (inbox) and defer push.

**Design.**

1. Part 1 — subscriptions and keys:
   - config `config/webpush.php` from env `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`,
     `VAPID_SUBJECT=mailto:…`; keys generated with the package's `webpush:vapid` command.
   - Publish/migrate the package's `push_subscriptions` table.
   - Routes (portal, member auth): `POST /portal/push/subscriptions` (validate the browser
     subscription JSON; upsert on endpoint) and `DELETE /portal/push/subscriptions`.
2. Part 2 — delivery:
   - Add `NotificationChannels\WebPush\WebPushChannel::class` to
     `LoanApprovedNotification`, `LoanDisbursedNotification`, `RepaymentReminderNotification`,
     and a new `OrderReadyNotification` (fired from the fulfilment transition), each with
     `toWebPush()` returning a short title/body and a deep link to the portal record.
   - Service worker: implement `push` (show notification) and `notificationclick`
     (focus/open the deep link); do **not** add any URL to the cache. Bump `VERSION` to
     `athrift-v2` and update `PwaTest`.
   - Client (`resources/js/pwa.ts`): `enablePushNotifications()` that runs only from a
     user gesture — a "Enable notifications" button in portal settings/profile; asks
     permission, subscribes with the VAPID public key, and POSTs to the API; re-subscribes
     on `pushsubscriptionchange`.
3. Part 3 — inbox:
   - `GET /portal/notifications` page listing the member's `database` notifications with
     mark-as-read (`POST /portal/notifications/{id}/read`) and a "mark all read" action.
   - Share `unread_notifications` count through `HandleInertiaRequests` and render it in
     the portal nav; add the route to Wayfinder.
4. Guardrails from [05-PWA.md](05-PWA.md): never cache `/portal`, `/admin`, `/settings`,
   `/api`, `/auth`; permission prompts must be user-initiated; never push money actions
   for background sync.

**Tests.**

- Subscription endpoint: auth required, invalid payload rejected, re-subscribe upserts one
  row per endpoint, delete removes it.
- Notification channel: `via()` includes the push channel for the wired notifications;
  `toWebPush()` payload has title/body/URL (unit test, no real delivery).
- Inbox: member sees only their own notifications; mark-read is owner-scoped; unread count
  in shared props matches.
- `PwaTest`: service worker contains `push` and `notificationclick` listeners, `VERSION`
  bumped, private paths still absent from the cache list.

**Acceptance.** Installed members can opt in and receive push for loan/order/repayment
events; every member can read notifications in-app even if they decline push; the privacy
caching rules are unchanged.

---

## Sequencing and risk notes

1. GAP-01 and GAP-02 are independent; do GAP-01 first (small, isolates upload risk).
2. GAP-03 changes member-visible behaviour — announce that deposits now require finance
   confirmation. Run it before GAP-04; the webhook auto-confirms through the same service.
3. GAP-04 needs the provider decision; do not scaffold a provider-specific table shape
   before choosing (Paystack chosen here for the Nigerian market; Flutterwave is a
   drop-in second adapter if required later).
4. GAP-05 needs dependency approval; ship the inbox regardless.
5. Existing data: active loans without repayment schedules are repaired by
   `athrift:backfill-loan-schedules` (GAP-02). Add it to the release runbook after
   `migrate --force`.

## Definition of done (per task, unchanged)

- Targeted Pest tests + the full suite pass (`artisan test --compact`).
- PHPStan level 7 reports zero errors (no baseline) and Pint passes.
- Frontend changes: `npm run types:check`, `lint:check`, `format:check` pass; UI verified
  in the browser (or explicitly reported as untested).
- `docs/implementation/TASK_LOG.md` entry appended with a verified UTC timestamp; task
  board updated; roadmap/task index updated if scope changes.
