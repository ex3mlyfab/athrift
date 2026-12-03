# 00 — Roadmap

## Phase summary

| Phase | Session task | Document | Outcome |
| --- | --- | --- | --- |
| 0. Review | — | this file | Codebase audited, 18 P0 defects catalogued |
| 1. Lock the doors | #1 | [02-P0-SECURITY.md](02-P0-SECURITY.md) | Role-gated admin routes, correct guards, safe uploads |
| 2. Stop the bleeding | #2 | [02-P0-SECURITY.md](02-P0-SECURITY.md) (SEC-11..SEC-16) | Broken money flows fixed or disabled |
| 3. Accounting foundation | #3 | [03-ACCOUNTING-CORE.md](03-ACCOUNTING-CORE.md) | One ledger engine, periods, mappings, balances |
| 4. Accounting integration | #4 | [03-ACCOUNTING-CORE.md](03-ACCOUNTING-CORE.md) | Every financial event posts; reports tie out |
| 5. Marketplace domain | #5 | [04-MARKETPLACE.md](04-MARKETPLACE.md) | Orders, payments, member storefront |
| 6. Marketplace operations | #6 | [04-MARKETPLACE.md](04-MARKETPLACE.md) | Fulfilment, returns, stock integrity |
| 7. PWA | #7 | [05-PWA.md](05-PWA.md) | **Completed** — manifest, SW, offline, install prompt |
| 8. Release readiness | #8 | [06-QA-RELEASE.md](06-QA-RELEASE.md) | CI gates, seeded demo data, production checklist |
| 9. Completion gaps | — | [08-COMPLETION-GAPS.md](08-COMPLETION-GAPS.md) | **Completed** — upload dedupe, loan issuance, deposit confirmation, payments, push |
| 10. Procurement & payables | #10 | [11-PROCUREMENT.md](11-PROCUREMENT.md) | **In progress** — PROC-01/02/03/04/05/06 complete; supplier credits/payments, AP subledger, RBAC |

## Task IDs and dependencies

```
SEC-01 ─┬─ SEC-02 ─┬─ SEC-04 ─┬─ SEC-06
        │          ├─ SEC-05  │
        ├─ SEC-03 ─┘          │
        └─ SEC-07..SEC-10     │
                              │
FIN/SEC-11..16 (needs SEC-01..05)
                              │
ACC-01 ─ ACC-02 ─ ACC-03 ─ ACC-04 ─┬─ ACC-05 ─ ACC-06..ACC-11 ─ ACC-12
                                   │
MKT-01 ─ MKT-02 ─ MKT-03 ─ MKT-04 ─┴─ MKT-05 ─ MKT-06..MKT-09 ─ MKT-10
OPS-01..OPS-08 (parallel, but OPS-02 needs SEC + ACC)
PROC-01 → PROC-02 → PROC-03 → PROC-04 → PROC-05 → PROC-06 → PROC-07 → PROC-08 → PROC-09 → PROC-11
PROC-02 + PROC-05 + PROC-08 → PROC-10 → PROC-11
```

Rules:

- **SEC-01..SEC-05 before any accounting task.** Posting engines reachable by
  unprivileged users are worse than no posting engine.
- **ACC-01..ACC-04 before ACC-05.** Do not retrofit callers onto an unfinished ledger.
- **MKT-01..MKT-03 before MKT-04.** Sales must post to the ledger through the same
  interface, not a second engine.
- **OPS-01 can start immediately** (kill the fake dashboard numbers).
- **PROC-01 before any procurement posting.** Supplier-tagged ledger lines, mappings,
  permissions, and authorization tests underpin every later PROC task.
- **PROC-04 is the inventory/AP recognition point.** PO approval remains non-financial;
  supplier invoices must refine the GRN accrual, never duplicate it.
- **PROC-10 before production cutover.** Legacy supplier postings must be reconstructed
  and reconciled before routine supplier payments and credits are enabled.

## Task index

### Security (Phase 1–2) — see [02-P0-SECURITY.md](02-P0-SECURITY.md)

| ID | Title | Depends on |
| --- | --- | --- |
| SEC-01 | Gate every admin route with `can:` / `permission:` | — |
| SEC-02 | Remove POS/stock from the member `web` guard | SEC-01 |
| SEC-03 | Fix `ForcePasswordChange` and redirect loop | — |
| SEC-04 | Constrain impersonation (guard switch, reason, audit) | SEC-01 |
| SEC-05 | Move KYC documents to a private disk | — |
| SEC-06 | Harden TSCA/TSCC uploads (MIME, size, row limits) | SEC-04 |
| SEC-07 | Fix GRN `$request->user()` on admin guard | SEC-01 |
| SEC-08 | Replace undefined gate `confirm-grn` | SEC-01 |
| SEC-09 | Bind savings/loan statements to the owning member | — |
| SEC-10 | Rate-limit and audit auth endpoints | — |
| SEC-11 | Members cannot self-mark loan repayments paid | SEC-09 |
| SEC-12 | Savings deposit/withdraw: lock, ledger, no race | SEC-09 |
| SEC-13 | Fix broken LOAN-mode POS checkout | SEC-02 |
| SEC-14 | Fix `Sale` mass-assignment of customer fields | SEC-02 |
| SEC-15 | Fix FIFO `status` mismatch (`available` vs `active`) | — |
| SEC-16 | Remove hardcoded upload credentials / type filters | SEC-06 |

### Accounting (Phase 3–4) — see [03-ACCOUNTING-CORE.md](03-ACCOUNTING-CORE.md)

| ID | Title | Depends on |
| --- | --- | --- |
| ACC-01 | Canonical chart of accounts + seed in `DatabaseSeeder` | SEC-01..05 |
| ACC-02 | Ledger schema: periods, statuses, running balances, idempotency | ACC-01 |
| ACC-03 | Single `LedgerService` with `post()` / `reverse()` | ACC-02 |
| ACC-04 | Delete the duplicate accounting engine | ACC-03 |
| ACC-05 | Account mapping table replaces hardcoded codes | ACC-03 |
| ACC-06 | Savings events post to the ledger | ACC-05 |
| ACC-07 | Loan events post to the ledger | ACC-05 |
| ACC-08 | Inventory/GRN/bill/voucher/petty-cash post to the ledger | ACC-05 |
| ACC-09 | POS sales post revenue + COGS | ACC-05, MKT-04 |
| ACC-10 | Shares, dividends, fines, bank charges, adjustments | ACC-05 |
| ACC-11 | Posted-only reports + trial balance / BS / IS from ledger | ACC-06..10 |
| ACC-12 | Reconciliation jobs and month-end close | ACC-11 |

### Marketplace (Phase 5–6) — see [04-MARKETPLACE.md](04-MARKETPLACE.md)

| ID | Title | Depends on |
| --- | --- | --- |
| MKT-01 | Orders/order items/payments schema | ACC-03 |
| MKT-02 | Member storefront (catalog, product, cart) | MKT-01 |
| MKT-03 | Checkout with savings debit / transfer / cash | MKT-01 |
| MKT-04 | POS checkout posts through `LedgerService` | MKT-01 |
| MKT-05 | Admin order management | MKT-02, MKT-03 |
| MKT-06 | Fulfilment and batch allocation | MKT-05 |
| MKT-07 | Returns and refunds | MKT-05 |
| MKT-08 | Stock adjustments with ledger impact | ACC-08 |
| MKT-09 | Delivery/pickup options | MKT-05 |
| MKT-10 | Marketplace reports and margin analysis | MKT-06..09 |

### PWA (Phase 7) — see [05-PWA.md](05-PWA.md)

| ID | Title | Status |
| --- | --- | --- |
| PWA-01 | Manifest + icons | completed |
| PWA-02 | Privacy-safe service worker | completed |
| PWA-03 | Offline fallback page | completed |
| PWA-04 | Install prompt + SW registration | completed |
| PWA-05 | Push notifications (background sync intentionally unused) | completed |

### QA / Release (Phase 8) — see [06-QA-RELEASE.md](06-QA-RELEASE.md)

| ID | Title |
| --- | --- |
| OPS-01 | Replace fake dashboard metrics |
| OPS-02 | Authz regression suite |
| OPS-03 | Accounting invariant suite |
| OPS-04 | Fix the remaining pre-existing failing test (`RegistrationTest`) |
| OPS-05 | Fix 46 pre-existing TypeScript errors |
| OPS-06 | CI gates (Pint, PHPStan, Pest, tsc, build) |
| OPS-07 | Seeders for demo/production bootstrap |
| OPS-08 | Production checklist |
| OPS-09 | Restore missing admin pages (RBAC permissions, roles create/edit, bill show) |

### Completion gaps (Phase 9) — see [08-COMPLETION-GAPS.md](08-COMPLETION-GAPS.md)

| ID | Title | Status | Blocked by |
| --- | --- | --- | --- |
| GAP-01 | Reject intra-file duplicate IPPIS rows in TSCA/TSCC uploads | completed | — |
| GAP-02 | Loan-sale issuance integrity: approval trail + repayment schedule | completed | — |
| GAP-03 | Member deposits become declare → confirm | completed | — |
| GAP-04 | Payment provider (Paystack) adapter behind a manual default | completed | — |
| GAP-05 | PWA push notifications + in-app notification inbox | completed | — |

### Procurement & supplier payables (Phase 10) — see [11-PROCUREMENT.md](11-PROCUREMENT.md)

| ID | Title | Depends on | Status |
| --- | --- | --- | --- |
| PROC-01 | Accounting and RBAC foundation | — | completed |
| PROC-02 | Supplier master and payable register | PROC-01 | completed |
| PROC-03 | Purchase-order lifecycle | PROC-02 | completed |
| PROC-04 | PO-linked GRN and receipt accounting | PROC-03 | completed |
| PROC-05 | Supplier invoices and three-way matching | PROC-04 | completed |
| PROC-06 | Supplier advances and prepayments | PROC-05 | completed |
| PROC-07 | Supplier credit notes and returns | PROC-06 | completed |
| PROC-08 | Supplier payments and WHT | PROC-07 | completed |
| PROC-09 | Reconciliation, reports, and period close | PROC-08 | planned |
| PROC-10 | Legacy backfill and production cutover | PROC-02, PROC-05, PROC-08 | planned |
| PROC-11 | End-to-end UI and release verification | PROC-09, PROC-10 | planned |
