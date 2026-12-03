# 11 — Procurement & Supplier Payables

Status: **In progress** (2026-11-30). PROC-01 through PROC-08 are complete;
PROC-09..PROC-11 remain planned.

Scope: supplier master data, purchase orders, goods received notes (GRNs), supplier
invoices, supplier credit notes and returns, supplier advances, payments and withholding
tax, the accounts-payable subledger, reconciliation, reports, admin screens, and RBAC.

Read with [01-AI-CONTEXT.md](01-AI-CONTEXT.md), [03-ACCOUNTING-CORE.md](03-ACCOUNTING-CORE.md),
[04-MARKETPLACE.md](04-MARKETPLACE.md), [06-QA-RELEASE.md](06-QA-RELEASE.md), and
[07-PRODUCTION-RUNBOOK.md](07-PRODUCTION-RUNBOOK.md).

## 1. Outcome

Procurement becomes one controlled document chain:

```text
Supplier → Purchase order → Goods received note → Supplier invoice
                                  │                    │
                                  └──── Supplier return┘
                                           │
                         Credit / advance ←─┴─→ Payment → WHT remittance
                                           │
                              AP subledger + reconciliation + reports
```

The module must satisfy six rules:

1. **One ledger.** Every financial event uses `App\Accounting\LedgerService`; no
   controller, model observer, or procurement service writes journal tables directly.
2. **One inventory writer.** Receipts and supplier returns use the existing
   `InventoryService`; no service updates batch quantities directly.
3. **PO approval is non-financial.** It creates a commitment only: no stock, AP, expense,
   or cash journal.
4. **GRN confirmation is the recognition point.** Accepted goods create inventory and a
   supplier payable in one transaction. A later supplier invoice must not create AP a
   second time.
5. **AP is a liability register.** Unapplied supplier credits, returns, and prepayments
   are assets in a separate supplier-advance account; they are not negative AP.
6. **Maker/checker is enforced in services.** Route permissions alone do not prevent
   self-approval, including by a super admin.

## 2. Current extension points

The application already contains fragments of this module. Extend them rather than
introducing a second procurement or accounting stack.

| Area            | Existing foundation                                                                                       | Required extension                                                                                                                                               |
| --------------- | --------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Suppliers       | `app/Models/Supplier.php`, supplier CRUD subset in `routes/admin.php`, `accounting.suppliers.manage`      | Supplier code, status, terms, credit limit, protected bank details, show/edit/statement, AP/advance balances                                                     |
| Purchase orders | PO headers/items/revisions, exact calculator, lifecycle service, capability-gated admin screens and print | PO-linked receiving progress, invoice matching progress, and subsequent audited lifecycle extensions                                                             |
| GRN             | GRN models/items, `GoodsReceivedNoteController`, `commerce.inventory.manage`                              | Extract `GoodsReceiptService`, route stock through `InventoryService`, add PO linkage, partial/rejected quantities, maker/checker, reversal and payable creation |
| Supplier bills  | Shared `invoices` table, `BillController`, `accounting.bills.view/manage`                                 | Three-way match, receipt allocations, duplicate-invoice guard, variance posting, due dates                                                                       |
| Payments        | `payment_vouchers`, `PaymentVoucherController`, `accounting.vouchers.manage`                              | AP allocations, prepare/approve/confirm split, atomic posting, prepayments, refunds, reversal attempts                                                           |
| Accounting      | Canonical ledger, mappings, fiscal periods, immutable postings, reconciliation                            | Supplier-tagged lines, supplier advances, input VAT, purchase variance, supplier WHT, AP reconciliation                                                          |
| RBAC/UI         | `RbacSeeder`, structural admin authorization tests, `AdminLayout`, existing tables/forms/dialogs          | Procurement capabilities and roles, permission-aware navigation, document-chain screens                                                                          |

The existing procurement posting catalogue in
[03-ACCOUNTING-CORE.md](03-ACCOUNTING-CORE.md) already defines `grn.received`,
`supplier.payment`, and `bill.received`. This plan refines those events around a real
supplier subledger and prevents duplicate AP recognition.

### 2.1 Current blockers to resolve first

These are existing defects, not future enhancements. PROC-01 must either repair them or
put a safe guard in place before new procurement callers are enabled.

- **Duplicate AP recognition:** a confirmed GRN and an inventory-purpose bill can both
  debit inventory and credit supplier AP for the same purchase. Until three-way matching
  ships, inventory-purpose bills without a GRN allocation must be blocked or explicitly
  approved as non-GRN opening purchases.
- **Split inventory writer:** GRN confirmation currently creates batches and inventory
  transactions directly in `GoodsReceivedNoteController`, while
  `InventoryService::receiveStock()` is a second path with no purchase accounting. Move
  receipt creation into one service and require an accounting context for every stock
  receipt.
- **Non-atomic vouchers:** `PaymentVoucherController` saves a voucher as `paid` before
  posting, without an outer transaction. A posting failure can leave paid status without
  a journal. Wrap state, allocations, audit, and ledger posting together.
- **Missing payment controls:** there is no outstanding-balance, supplier/GRN consistency,
  paying-account, client idempotency, or maker/checker validation. Existing “outstanding
  GRN” logic treats any voucher as full settlement and cannot represent partial payments.
- **Wrong posting date:** GRN accounting currently uses `now()` instead of
  `received_date`. Procurement postings must use the document's business date and reject
  closed periods.
- **Missing supplier dimension/reconciliation:** ledger lines have `member_id` but no
  `supplier_id`; `ReconciliationService::MODULES` has no supplier/AP, advance, or WHT
  module, so AP differences cannot block period close.
- **Unreliable AP dashboard:** it queries invoice status `pending`, which is not a current
  invoice status, and excludes GRN liabilities. Replace it with payable-register totals.
- **SoD regression to update:** `GrnFlowTest` currently permits the same actor to receive
  and confirm. Change that expectation when the new workflow is introduced.

Useful implementation anchors are `app/Accounting/LedgerService.php`,
`app/Accounting/AccountMappingResolver.php`, `app/Services/AccountingService.php`,
`app/Services/InventoryService.php`, `app/Services/ReconciliationService.php`, and the
member-receivable register/allocation pattern in `app/Services/MemberReceivableService.php`.

## 3. Decisions and defaults

| Decision                  | Default                                                                                                                                                                                                                               |
| ------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Currency                  | NGN only in this phase; no FX or multi-currency                                                                                                                                                                                       |
| Money                     | Persist document/journal totals as `decimal(20,4)` to match `ledger_lines`, `invoices`, and `payment_vouchers`; calculate and allocate in integer kobo; preserve batch unit costs as `decimal(15,4)` with an explicit rounding policy |
| Supplier credit           | Trade credit is an approved PO/GRN unpaid at terms; a credit note is a separate supplier-issued reduction                                                                                                                             |
| Prepayments               | Explicit supplier advances, applied later to named payables                                                                                                                                                                           |
| PO quantities/prices      | Editable in draft; approved values change only through an audited revision and re-approval                                                                                                                                            |
| Receiving                 | Partial receipts allowed; cumulative accepted quantity cannot exceed the approved PO quantity                                                                                                                                         |
| Over-receipt tolerance    | 0% by default; any configured tolerance requires a reason and confirmation permission                                                                                                                                                 |
| Invoice matching          | Three-way PO → GRN → invoice match; 0% price/quantity tolerance by default                                                                                                                                                            |
| Stock invoices            | Require a confirmed GRN; invoices cannot create inventory directly                                                                                                                                                                    |
| Direct expense bills      | Allowed without a GRN only with a mapped expense purpose and approval                                                                                                                                                                 |
| Invoice price differences | Post to purchase price variance; do not rewrite posted batch costs                                                                                                                                                                    |
| Supplier returns          | MVP supports on-hand stock returns; already-issued/sold units require a price credit or finance adjustment                                                                                                                            |
| Payment approval          | Creates no cash journal; cash moves only when finance confirms payment                                                                                                                                                                |
| Tax                       | VAT/input VAT and supplier WHT are opt-in, default 0; rates and amounts are snapshotted                                                                                                                                               |
| Supplier credit limit     | Optional; null means unlimited                                                                                                                                                                                                        |
| Posted documents          | Immutable line values; corrections use credit notes, returns, or reversal-only journals                                                                                                                                               |
| Dependencies              | No new package, base folder, or external payment gateway                                                                                                                                                                              |

Recommended settings in `config/procurement.php` or the existing cooperative-settings
store:

- `payment_terms_days`: 30.
- `over_receipt_tolerance_percent`: 0.
- `invoice_match_tolerance_percent`: 0.
- `vat_enabled`: false; `default_vat_rate`: 0.
- `default_supplier_wht_rate`: 0.
- `allow_direct_expense_bills`: true.

Supplier-specific terms and rates override defaults and are copied to each document.
Later supplier or setting changes never alter historical calculations.

## 4. Domain workflow

### 4.1 Supplier onboarding

1. Create a supplier with a unique supplier code, legal/trading name, contact details,
   tax identifier, payment terms, optional credit limit, and status.
2. Status is `active`, `inactive`, or `blocked`. The current database enum also contains
   `suspended`; the additive migration must map it to `inactive` unless finance explicitly
   reclassifies it as `blocked`, then remove it from the allowed enum.
    - Inactive suppliers cannot receive new POs, invoices, or advances, but existing
      approved receipts and settlements may finish.
    - Blocked suppliers require a finance-manager override with a reason before any new
      financial document.
3. Bank-account edits reset bank approval and require a different approver. Account
   numbers are encrypted, masked outside finance views, and never written unmasked to
   activity logs.
4. Supplier balances are derived from posted subledgers, never from a mutable
   `suppliers.balance` field.

### 4.2 Purchase order

```text
draft → pending_approval → approved → partially_received → received → closed
   └──────────────→ cancelled
```

- Draft creation snapshots product, unit, quantity, price, tax, discount, destination
  store, expected date, terms, and notes.
- Totals are server-calculated in kobo. Client-supplied totals are ignored.
- Submission and approval require different admin actors.
- An approved PO is immutable. Quantity, price, store, or tax changes create a revision,
  retain the prior snapshot, and require re-approval before further receipts.
- Cancellation is allowed only before a confirmed receipt. After partial receipt, close
  the unfulfilled remainder with a reason; received quantities remain valid.
- Received and invoiced progress is derived from confirmed GRN and invoice-allocation
  rows, not manually maintained counters.

### 4.3 Goods received note

```text
draft → confirmed → reversed
   └──────────→ cancelled
```

- A GRN is created from an approved PO line or, with an override permission, as a
  non-PO receipt with an approved cost.
- Each line records ordered, previously received, accepted, rejected, and remaining
  quantities plus a rejection reason.
- The receiver/preparer cannot confirm the same GRN. Both actions require distinct admin
  actors even when one person holds both capabilities.
- Confirmation locks the PO line, supplier, inventory batch, and payable rows; checks
  cumulative quantity; creates the inventory movement through `InventoryService`; posts
  the ledger journal; creates the payable and audit entry; then commits everything
  together.
- Rejected quantity never enters inventory or AP.
- Nonrecoverable tax and inbound freight are allocated to accepted lines by value using
  largest-remainder kobo rounding and become batch landed cost. Recoverable VAT is posted
  separately to input VAT.
- Round each receipt line's extended cost to kobo before posting. Preserve the resulting
  unit cost at four decimals and allocate any residual kobo deterministically to the
  final batch/line; never sum unrounded unit costs to derive the GL amount.
- A confirmed GRN can be fully reversed only when no invoice allocation, payment, stock
  issue, or supplier return depends on it. Otherwise use a supplier return/credit flow.
- Replays return the original GRN and journal; they never create stock or AP twice.

### 4.4 Supplier invoice and three-way match

```text
draft → pending_match → approved → posted → partially_paid → paid
   └──────────→ disputed / cancelled
```

- The supplier-issued invoice number is unique per supplier, case-insensitively.
- An invoice may cover several GRNs and several invoices may cover one GRN, but cumulative
  billed quantity cannot exceed accepted quantity.
- Matching validates supplier, PO, product, quantity, price, tax, freight, and total.
  Variances are shown before approval; out-of-tolerance lines are blocked unless an
  authorised override and reason are recorded.
- A matched stock invoice recognizes only the difference between the invoice and the GRN
  accrual. It does not post the full invoice value to AP again.
- A direct service/expense invoice debits its mapped expense purpose and credits AP.
- Due date is derived from the snapshotted terms and can be changed before settlement
  only with an audit entry.
- Invoice attachments live on a private disk, with MIME/size validation and an
  authorised download route.

### 4.5 Supplier credit notes and returns

```text
draft → pending_approval → approved → partially_applied → applied → refunded
   └──────────────────────────────→ cancelled
```

- A price-only credit note does not move stock. It debits supplier advances/credits and
  credits purchase price variance and, where valid, input VAT.
- A return-to-supplier links GRN lines and inventory batches, removes only available
  on-hand quantity through `InventoryService`, and creates a supplier credit.
- Credit notes are capped by the original invoice/GRN amount less earlier credits and
  returns, unless a finance override with reason is approved.
- Approval creates an available supplier-credit balance. Application is a separate,
  explicit action against named payables; it debits AP and credits the advance account.
- Refunds are limited to the unapplied available balance and debit cash while crediting
  the advance account.
- Applications and refunds are append-only. A mistake is corrected by a reversal entry,
  not by editing or deleting an allocation.

### 4.6 Supplier advances and prepayments

- A prepayment debits `advance.suppliers` and credits the selected cash account.
- It can be applied only to the same supplier's open payables.
- An application debits AP and credits the advance balance; it moves no cash.
- Available balance is derived from an append-only advance register.
- A refund debits cash and credits the advance register.
- A payment cannot silently overpay a bill. Any amount above outstanding payables must be
  explicitly recorded as a separate advance.

### 4.7 Supplier payments and withholding tax

```text
draft → pending_approval → approved → paid
   ├──────────────────→ failed
   └──────────────────→ reversed
```

- Preparation selects a supplier and one or more payables, applies available credits or
  advances explicitly, and calculates gross settlement, WHT, and net cash.
- Approval records the snapshotted WHT rate/amount but posts no cash.
- Confirmation requires an actor different from both the preparer and approver, a payment
  reference for bank transfers, and posts
  `Dr AP / Cr cash + Cr supplier WHT payable`.
- Partial and multi-bill payments are supported. Allocation rows cannot exceed payable
  outstanding under row locks.
- A failed transfer records an attempt without a journal. A paid transfer is corrected
  only by a reversal with a reason and an attempt-keyed journal.
- Payment reversal is blocked after related WHT has been remitted; that case requires a
  finance adjustment rather than silently rewriting tax history.
- WHT remittance debits the WHT liability and credits cash. Remittance items identify the
  exact withheld payment allocations.

## 5. Data model

All new primary keys follow the application's ULID convention. Document and journal
totals use `decimal(20,4)` to match the existing ledger, invoice, and voucher columns;
batch/unit costs use `decimal(15,4)`. Calculations and allocations use integer kobo, with
numeric strings at input boundaries and no float arithmetic. Use explicit `$fillable`
lists, casts, typed relationships, factories/factory states, and additive migrations only.

### 5.1 Extend existing tables

| Table                       | Additions                                                                                                                                          |
| --------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------- |
| `suppliers`                 | `code` unique, status, contact/tax fields, payment terms, optional credit limit, VAT/WHT defaults, encrypted bank fields, bank-approval actor/time |
| `goods_received_notes`      | PO link where applicable, destination store, received date, status, rejection/notes, received/confirmed/reversed actors and times, journal link    |
| `goods_received_note_items` | PO-line link, accepted/rejected quantities, snapshotted cost/tax/freight, batch link                                                               |
| `product_batches`           | Nullable `goods_received_note_item_id` for receipt traceability                                                                                    |
| `inventory_transactions`    | Unique source movement/idempotency key so receipt replay cannot duplicate stock                                                                    |
| `invoices`                  | Supplier invoice number, PO/GRN references, document/due dates, matching status, tax/freight totals, journal and attachment references             |
| `payment_vouchers`          | Supplier payment type, payment status, method/reference, gross/WHT/net totals, approval/confirmation/reversal fields, journal link                 |
| `ledger_lines`              | Nullable indexed `supplier_id`; every new supplier-related AP, advance, VAT, variance, WHT, and cash line is supplier-tagged                       |

Do not add a second supplier-payment header if `payment_vouchers` can safely represent
payee, method, approval, and settlement. Generic expense vouchers remain on their existing
expense-posting path, with authorization and paying-account validation kept separate.
Supplier deletion must become restrictive for posted procurement history; archive instead
of cascading GRNs or nulling financial references.

### 5.2 New tables

| Table                                | Purpose                                                                                                                |
| ------------------------------------ | ---------------------------------------------------------------------------------------------------------------------- |
| `purchase_orders`                    | PO header, supplier/store, dates, terms, snapshotted totals, status, approval/closure                                  |
| `purchase_order_items`               | Product/UOM snapshots, ordered quantity, unit price, tax/discount/freight, line total                                  |
| `purchase_order_revisions`           | Immutable before/after snapshot, reason, actor, approval; approved lines are never overwritten                         |
| `supplier_invoice_receipts`          | Invoice-to-GRN-line allocation with matched quantity and amount                                                        |
| `supplier_payables`                  | One recognized liability per GRN accrual or direct bill; original/current recognized amount, due date, source, journal |
| `supplier_payable_adjustments`       | Signed AP adjustments for invoice variances and corrections, linked to journal evidence                                |
| `supplier_payment_allocations`       | Payment-to-payable gross allocation, WHT, and reversal linkage                                                         |
| `supplier_credit_allocations`        | Credit-note-to-payable application and reversal linkage                                                                |
| `supplier_advance_allocations`       | Advance-to-payable application and reversal linkage                                                                    |
| `supplier_advance_entries`           | Append-only signed advance register for prepayments, credit notes, returns, applications, and refunds                  |
| `supplier_credit_notes` and items    | Supplier-issued credit header/lines, reason, tax, approval, source invoice/GRN links                                   |
| `supplier_returns` and items         | On-hand return-to-supplier header/lines, batch quantities, reason, approval, journal                                   |
| `supplier_wht_remittances` and items | Remittance header and the exact withheld payment allocations cleared                                                   |

Required constraints and indexes include:

- Unique supplier code, PO number, GRN number, internal bill number, supplier invoice
  number per supplier, credit-note number per supplier, client request/idempotency keys,
  and payment idempotency key.
- Unique allocation and inventory-movement idempotency keys; allocation reversals are new
  rows.
- Indexes on `(supplier_id, status)`, `(supplier_id, due_date)`,
  `(purchase_order_id, status)`, `(product_id, created_at)`, and invoice/payment dates.
- Restrict deletion for submitted or posted financial documents. Draft children may
  cascade; posted children may not.
- Foreign keys use `restrictOnDelete()` where financial history must survive.

### 5.3 Derived values

These are query results, not manually maintained balances:

- Payable outstanding = recognized amount + signed adjustments − settlement allocations.
- Supplier AP balance = sum of that supplier's outstanding payables.
- Supplier available credit/advance = sum of signed advance-register entries.
- PO remaining quantity = approved quantity − confirmed accepted quantity.
- PO invoiced quantity/amount = sum of confirmed invoice-receipt allocations.
- Inventory value = sum of batch quantity × batch unit cost.

## 6. Accounting integration

### 6.1 New chart accounts and mappings

Existing `payable.suppliers`, `inventory`, and `cash.bank` mappings remain unchanged.
Add the following postable accounts after checking for custom-code collisions; seeded
codes then become immutable.

| Purpose                     | Proposed code | Account                          | Normal balance |
| --------------------------- | ------------- | -------------------------------- | -------------- |
| `advance.suppliers`         | 1500          | Supplier Advances & Credits      | debit          |
| `tax.input_vat`             | 1150          | Recoverable Input VAT            | debit          |
| `tax.supplier_wht_payable`  | 2600          | Supplier Withholding Tax Payable | credit         |
| `expense.purchase_variance` | 5700          | Purchase Price Variance          | debit          |

Implementation requirements:

- Add accounts through `ChartOfAccountsSeeder` and purposes through
  `AccountMappingSeeder`; preserve idempotency and `DatabaseSeeder` order.
- Application code uses purpose keys only, never numeric account codes.
- Update `AccountMappingTest`'s hardcoded seeded-purpose count and dataset.
- New accounts flow automatically to trial balance, balance sheet, and income statement;
  add explicit assertions for supplier advances, WHT, and purchase variance.

### 6.2 Event catalogue

All events carry the document as `source`, the supplier on relevant ledger lines, an
open fiscal period, and a unique idempotency key.

| Event                                   | Debit                                              | Credit                                                  | Key                                                 |
| --------------------------------------- | -------------------------------------------------- | ------------------------------------------------------- | --------------------------------------------------- |
| PO approval                             | —                                                  | —                                                       | No journal                                          |
| `grn.received`                          | `inventory` + `tax.input_vat` when recoverable     | `payable.suppliers`                                     | `grn.received:{grnId}`                              |
| `supplier.bill.posted` (direct expense) | mapped expense + `tax.input_vat`                   | `payable.suppliers`                                     | `supplier.bill.posted:{invoiceId}`                  |
| `supplier.invoice.variance`             | `expense.purchase_variance` and/or `tax.input_vat` | `payable.suppliers`, or the reverse for a lower invoice | `supplier.invoice.variance:{invoiceId}`             |
| `supplier.credit.approved`              | `advance.suppliers`                                | `expense.purchase_variance` and/or `tax.input_vat`      | `supplier.credit.approved:{creditId}`               |
| `supplier.return.confirmed`             | `advance.suppliers`                                | `inventory` + `tax.input_vat`                           | `supplier.return.confirmed:{returnId}`              |
| `supplier.advance.paid`                 | `advance.suppliers`                                | `cash.bank` or `cash.petty`                             | `supplier.advance.paid:{advanceId}`                 |
| `supplier.credit.applied`               | `payable.suppliers`                                | `advance.suppliers`                                     | `supplier.credit.applied:{allocationId}`            |
| `supplier.advance.applied`              | `payable.suppliers`                                | `advance.suppliers`                                     | `supplier.advance.applied:{allocationId}`           |
| `supplier.payment`                      | `payable.suppliers`                                | `cash.bank`/`cash.petty` + `tax.supplier_wht_payable`   | `supplier.payment:{paymentId}[:{attempt}]`          |
| `supplier.payment.reversal`             | cash + `tax.supplier_wht_payable`                  | `payable.suppliers`                                     | `supplier.payment.reversal:{paymentId}[:{attempt}]` |
| `supplier.credit.refunded`              | cash                                               | `advance.suppliers`                                     | `supplier.credit.refunded:{refundId}`               |
| `supplier.wht.remitted`                 | `tax.supplier_wht_payable`                         | cash                                                    | `supplier.wht.remitted:{remittanceId}`              |

Additional rules:

- GRN accrual includes the best available tax/freight snapshot. The invoice true-up posts
  only the difference, so AP is never doubled.
- Price credits use purchase variance even when the original goods have sold; posted
  batch costs are not rewritten. Physical returns credit inventory at original batch cost.
- Nonrecoverable tax/freight is capitalized for goods and expensed for direct services.
- A zero cash line is omitted only when a nonzero gross settlement is fully withheld.
- Reusing an idempotency key with a different payload is a conflict, not a successful
  replay.
- Full document reversal uses `LedgerService::reverse()`. Partial corrections use a new,
  source-linked journal. Posted lines are never updated or deleted.

### 6.3 Subledger and reconciliation equations

Add supplier modules to `ReconciliationService` and the nightly `athrift:reconcile` run:

1. **AP control:** `payable.suppliers` credit balance equals total outstanding
   `supplier_payables`; also compare each supplier's ledger-tagged AP balance to their
   register.
2. **Supplier advances:** `advance.suppliers` debit balance equals the sum of signed
   `supplier_advance_entries`.
3. **Supplier WHT:** `tax.supplier_wht_payable` equals withheld payment allocations less
   remitted allocations.
4. **Inventory:** existing batch valuation versus `inventory` remains clean after GRNs and
   supplier returns.
5. **Period close:** any mismatch blocks close. Reopening remains super-admin-only and
   audited.

Reconciliation reports supplier, document, expected amount, ledger amount, difference,
and source journal. It exits nonzero on any mismatch.

## 7. Roles, permissions, and segregation of duties

### 7.1 Roles

Add these roles in `RbacSeeder` if they do not already exist:

| Role                                    | Responsibility                                                                                             |
| --------------------------------------- | ---------------------------------------------------------------------------------------------------------- |
| `procurement_officer`                   | Supplier onboarding and PO preparation                                                                     |
| `storekeeper`                           | PO visibility, GRN preparation and confirmation                                                            |
| `accountant`                            | Invoice matching, credits/advances, payment preparation and application                                    |
| `finance_manager`                       | Bank-detail approval, bill/credit/advance approval, payment approval/confirmation/reversal, WHT remittance |
| `auditor`                               | Read-only supplier/procurement/payables access and exports                                                 |
| Existing `admin`                        | Operational oversight and approvals, subject to the same no-self-approval rules                            |
| Existing `loan_officer` / cashier roles | No new procurement capability by default                                                                   |

Super admin retains all capabilities, but service-level maker/checker rules still apply.

### 7.2 Capability catalogue

Extend the existing permission namespaces rather than replacing current capabilities.

| Capability                             | Default holders                                                               |
| -------------------------------------- | ----------------------------------------------------------------------------- |
| `accounting.suppliers.view`            | admin, procurement_officer, storekeeper, accountant, finance_manager, auditor |
| `accounting.suppliers.manage`          | admin, procurement_officer                                                    |
| `accounting.suppliers.banking.view`    | admin, accountant, finance_manager                                            |
| `accounting.suppliers.banking.approve` | admin, finance_manager                                                        |
| `procurement.orders.view`              | admin, procurement_officer, storekeeper, accountant, finance_manager, auditor |
| `procurement.orders.manage`            | admin, procurement_officer                                                    |
| `procurement.orders.approve`           | admin, finance_manager                                                        |
| `procurement.orders.cancel`            | admin, finance_manager                                                        |
| `commerce.grn.view`                    | admin, procurement_officer, storekeeper, accountant, finance_manager, auditor |
| `commerce.grn.manage`                  | storekeeper                                                                   |
| `commerce.grn.confirm`                 | storekeeper                                                                   |
| `commerce.grn.reverse`                 | admin, finance_manager                                                        |
| `accounting.bills.view`                | admin, accountant, finance_manager, auditor                                   |
| `accounting.bills.manage`              | accountant                                                                    |
| `accounting.bills.approve`             | admin, finance_manager                                                        |
| `accounting.supplier-advances.view`    | admin, accountant, finance_manager, auditor                                   |
| `accounting.supplier-advances.manage`  | accountant                                                                    |
| `accounting.supplier-advances.approve` | admin, finance_manager                                                        |
| `accounting.supplier-advances.apply`   | accountant, finance_manager                                                   |
| `accounting.supplier-credits.view`     | admin, accountant, finance_manager, auditor                                   |
| `accounting.supplier-credits.manage`   | accountant                                                                    |
| `accounting.supplier-credits.approve`  | admin, finance_manager                                                        |
| `accounting.supplier-credits.apply`    | accountant, finance_manager                                                   |
| `accounting.supplier-payments.view`    | admin, accountant, finance_manager, auditor                                   |
| `accounting.supplier-payments.prepare` | accountant                                                                    |
| `accounting.supplier-payments.approve` | admin, finance_manager                                                        |
| `accounting.supplier-payments.confirm` | admin, finance_manager                                                        |
| `accounting.supplier-payments.reverse` | admin, finance_manager                                                        |
| `accounting.supplier-wht.view`         | admin, accountant, finance_manager, auditor                                   |
| `accounting.supplier-wht.remit`        | finance_manager                                                               |
| `reports.procurement.view`             | admin, procurement_officer, storekeeper, accountant, finance_manager, auditor |
| Existing `reports.export`              | Reuse for procurement CSV/PDF exports                                         |

Keep `accounting.suppliers.manage`, `accounting.bills.manage`,
`accounting.vouchers.manage`, and `commerce.inventory.manage` for their current generic
uses. Map current inventory-capable roles to the new GRN capabilities during the RBAC
seeder update, then let administrators refine custom roles. Grant new capabilities to the
existing `admin` role only through the explicit seeded mapping; never infer approval or
payment powers from the role name, and never silently broaden a custom role.

### 7.3 Mandatory service checks

- PO creator/submitter ≠ approver.
- Supplier bank-detail editor ≠ approver.
- GRN receiver/preparer ≠ confirmer.
- Invoice preparer ≠ approver; the GRN confirmer cannot approve the matched invoice.
- Credit/advance creator ≠ approver.
- Payment preparer ≠ approver; payment confirmer differs from both preparer and approver.
- A reversal actor differs from the original posting/confirmation actor where operationally
  possible; any exception requires finance-manager approval and a reason.
- Reversals require the specific reversal capability and a nonblank reason.
- No self-approval, including super admin.
- Every admin controller resolves the actor with `auth('admin')->user()` or
  `$request->user('admin')`, never the default `web` guard.
- Every admin route carries `can:`/`permission:` middleware and is covered by
  `AdminAuthorizationTest`; no member/portal route is added.

## 8. Routes and admin UI

### 8.1 Routes

Preserve existing supplier, bill, voucher, and GRN URLs/names where they are already
live. Add:

- `/admin/procurement/purchase-orders` resource and approval/revision/print actions.
- `/admin/accounting/supplier-credits` resource and approve/apply/refund actions.
- `/admin/accounting/supplier-advances` resource and approve/apply/refund actions.
- `/admin/accounting/supplier-payments` resource and approve/confirm/reverse/print actions.
- `/admin/accounting/supplier-wht` and remittance actions.
- `/admin/reports/procurement` for AP aging, supplier statements, open commitments,
  receiving/matching exceptions, and purchase analysis.

Use resource controllers, implicit/scoped bindings, Form Requests, named routes, and
Wayfinder actions. Build assets after route changes so generated helpers stay current.

### 8.2 Screens

- **Procurement hub:** pending PO approvals, unconfirmed GRNs, unmatched invoices,
  payments awaiting approval, overdue AP, and available supplier credits.
- **Supplier list/detail:** status, terms, credit limit, AP outstanding, available
  credit/advance, net exposure, and tabs for POs, receipts, invoices, credits, payments,
  and statement.
- **PO list/create/edit/show:** line editor, server-calculated totals, revision history,
  ordered/received/invoiced/remaining progress, approval, cancellation, and print.
- **GRN list/create/show:** create from PO, remaining quantities, accepted/rejected lines,
  batch/cost preview, confirmation, reversal eligibility, and print.
- **Invoice match screen:** side-by-side PO/GRN/invoice comparison, tolerance results,
  allocation editor, dispute/override reason, and attachment download.
- **Credit/advance screens:** source document, available/applied/refunded balances,
  allocation picker, approval, and refund.
- **Payment screen:** payable picker, available credit/advance application,
  gross/WHT/net summary, approval, confirmation, failed attempt, and reversal.
- **Reports:** AP aging, printable supplier statement with period filter, open PO
  commitments, receipt/invoice exceptions, spend by supplier/product/store, and purchase
  variance.

The signature interaction is a **document chain** on every detail page:
PO → GRN → invoice → credit/advance → payment, with status, actor, date, amount, and
journal reference at each step.

UI requirements:

- Reuse `AdminLayout`, existing `DataTable`, buttons, dialogs, form controls, badges, and
  print/PDF patterns; no new component library.
- Add a Procurement navigation group for POs and GRNs, keep supplier/payables under
  Accounting, and repair the existing dead supplier/voucher View links plus the dashboard,
  accounting-overview, and supplier-navigation permission mismatches.
- Use Inertia v3 `<Form>`/`useForm` and Wayfinder, not hardcoded URLs or Axios.
- Server-side pagination/filtering and eager loading; no N+1 queries.
- Permission-aware navigation and actions, with backend enforcement unchanged.
- One primary CTA per view, confirmed destructive actions, visible loading/empty/error
  states, tabular numbers, accessible status labels, and light/dark contrast per
  `vibrant-ui`.
- Financial amounts and document dates are prominent; bank details are masked by default.

## 9. Phased implementation backlog

### PROC-01 — Accounting and RBAC foundation

**Status:** completed (2026-11-29).

**Depends on:** none.

- Add procurement configuration, new account mappings, `supplier_id` on ledger lines,
  domain enums/state exceptions, permissions, roles, and structural authorization tests.
- Repair or guard the current procurement blockers: atomic voucher posting, restricted
  paying accounts, supplier/GRN consistency, client idempotency, GRN business dates,
  duplicate GRN/bill recognition, and payable-based dashboard AP.
- Keep all journal writes in `LedgerService`; inventory movement remains in
  `InventoryService`, with procurement orchestration in dedicated services rather than
  controllers.
- Update account-mapping, accounting-invariant, and admin-authorization datasets.

**Acceptance:** new purposes resolve from seeders; unmapped purposes fail closed; every
new admin route is capability-gated; a narrow-role admin and a member cannot reach the
module; a failed supplier payment cannot leave a paid voucher without a journal; no numeric
account code appears in application services.

**Tests:** `AccountMappingTest`, `AdminAuthorizationTest`, `AccountingInvariantsTest`, and
a new `ProcurementFoundationTest`.

### PROC-02 — Supplier master and payable register

**Status:** completed (2026-11-29).

**Depends on:** PROC-01.

- Extend suppliers with status, terms, credit limit, protected bank details, and bank
  approval; add supplier payable/adjustment models and query services.
- Build supplier list/detail/statement screens and encrypted legacy-bank migration.
- Derive AP and advance balances from registers; ignore any legacy mutable balance field.

**Acceptance:** duplicate supplier codes are rejected; inactive/blocked rules hold; bank
changes require a second approver and masked audit data; supplier balances tie to posted
ledger evidence.

**Tests:** `SupplierManagementTest`, supplier authorization cases, bank-change audit, and
supplier statement/balance tests.

### PROC-03 — Purchase-order lifecycle

**Status:** completed (2026-11-29).

**Depends on:** PROC-02.

- Add PO header/items/revisions, factories, state machine, `PurchaseOrderService`, Form
  Requests, controller, routes, and screens/print view.
- Enforce credit-limit exposure at approval when configured; snapshot terms/tax/prices.

**Acceptance:** totals are kobo-exact; draft edits work; approved POs require revision and
re-approval; no PO action changes stock or ledger; partial receipt/cancellation rules hold.

**Tests:** `PurchaseOrderLifecycleTest` with transition table, approval SoD, revision,
credit-limit, cancellation, and server-total tampering cases.

### PROC-04 — PO-linked GRN and receipt accounting

**Status:** completed (2026-11-29).

**Depends on:** PROC-03.

- Extract confirmation from `GoodsReceivedNoteController` into `GoodsReceiptService`;
  extend the existing GRN flow with PO lines, partial/rejected quantities, store/batch
  allocation, landed cost, maker/checker, and controlled reversal.
- Create stock through `InventoryService`, then create the payable and `grn.received`
  journal in the same outer transaction through `LedgerService`.
- Add GRN-item-to-batch traceability and a unique inventory-movement key.
- Preserve exact batch value with a kobo residual, allocate freight and additional
  nonrecoverable tax by largest remainder, and cap cumulative partial-receipt value at the
  approved PO line's rounded target.
- Keep PO supplier, store, product, cost, tax, and payment terms server-authoritative;
  snapshot document evidence and expose only capability- and state-appropriate actions.
- Backfill legacy GRN item and header totals in a separate data migration after the
  structural migration.

**Acceptance:** cumulative accepted quantity cannot exceed the PO; rejected quantity does
not post; the receiver cannot confirm, including super admins; batch value and inventory
ledger agree; duplicate confirmation is a no-op; closed periods and downstream stock,
payment, or PO dependencies block unsafe reversal.

**Tests:** `GoodsReceiptTest`, `ProcurementPostingTest`, `GrnFlowTest`,
`AdminAuthorizationTest`, `SupplierManagementTest`, `PurchaseOrderLifecycleTest`, and
`InventoryFifoTest` cover partial receipt, over-receipt, rollback, replay, period-lock,
inventory reconciliation, maker/checker, linked voucher settlement, cumulative rounding,
and the legacy totals backfill.

### PROC-05 — Supplier invoices and three-way matching

**Status:** completed (2026-11-29).

**Depends on:** PROC-04.

- Extend the existing bill/invoice model and controller; add invoice-to-GRN allocations,
  duplicate-number protection, matching workflow, variance posting, attachments, and due
  dates.
- Support direct expense bills without allowing invoices to create stock.

**Acceptance:** a matched invoice never doubles AP; partial/multi-GRN invoices work;
quantity/price/tax variances are explicit; duplicate supplier invoice numbers are refused;
attachments are private.

**Tests:** `SupplierInvoiceMatchingTest`, variance-journal assertions, duplicate invoice,
tampered quantity, private download, and direct-expense bill cases.

### PROC-06 — Supplier advances and prepayments

**Status:** completed (2026-11-29).

**Depends on:** PROC-05.

- Add advance header/register/application models, service, permissions, routes, and UI.
- Post prepayment, application, and refund events with same-supplier and balance locks.

**Acceptance:** prepayment posts no AP; application clears only named payables; available
balance cannot go negative; refunds cannot exceed unapplied balance; replay is idempotent.

**Tests:** `SupplierAdvanceTest`, cross-supplier rejection, over-application, concurrent
last-balance application, refund, and reconciliation cases.

### PROC-07 — Supplier credit notes and returns

**Status:** completed (2026-11-29).

**Depends on:** PROC-06.

- Add credit-note/return headers and items, approval, application, refund, and
  on-hand-only return-to-supplier flow.
- Post price credits to variance and physical returns to inventory/input VAT.

**Acceptance:** cumulative credits cannot exceed source value without approved override;
available credit is separate from AP; applications and refunds are append-only; returned
stock cannot be negative or already sold.

**Tests:** `SupplierCreditTest` and `SupplierReturnTest`, including partial application,
excess credit, over-return, sold-stock rejection, reversal, and ledger/inventory tie-out.

### PROC-08 — Supplier payments and WHT

**Status:** completed (2026-11-30).

**Depends on:** PROC-07.

- Extend the existing payment/voucher foundation with supplier allocations,
  prepare/approve/confirm/reverse workflow, failed attempts, WHT snapshots, remittances,
  and screens/print view.

**Acceptance:** approval moves no cash; confirmation posts gross AP settlement split into
net cash and WHT; partial/multi-bill allocation is exact; no overpayment occurs; preparer,
approver, and confirmer are distinct; reversal is attempt-keyed and blocked after WHT
remittance.

**Tests:** `SupplierPaymentTest`, SoD, failed transfer, duplicate confirmation, concurrent
last-payable allocation, WHT/remittance, zero-net withholding, and reversal cases.

### PROC-09 — Reconciliation, reports, and period close

**Depends on:** PROC-08.

- Add AP, supplier-advance, and WHT reconciliation modules and per-supplier drilldown.
- Add AP aging, supplier statement, open commitments, match exceptions, spend, variance,
  dashboard metrics, and gated exports.

**Acceptance:** register totals equal control accounts per supplier and globally; aging
uses outstanding amounts; statements tie to posted documents; drafts are excluded from
financial totals; period close fails on any supplier mismatch.

**Tests:** `SupplierReconciliationTest`, `ProcurementReportsTest`, `PeriodCloseTest`, and
existing accounting-report/invariant suites.

### PROC-10 — Legacy backfill and production cutover

**Depends on:** PROC-02, PROC-05, PROC-08.

- Add `athrift:backfill-supplier-payables` with dry-run default, `--apply`, and optional
  `--supplier=<ulid>`.
- Tag legacy supplier ledger lines from source evidence, reconstruct payable/allocation
  rows from posted journals, preserve idempotency keys, and report ambiguous or
  conflicting records without guessing.
- Update demo/production seeders and the production runbook.

**Acceptance:** dry run writes nothing; apply is idempotent and preflights all rows;
cross-supplier, reversed, duplicate, over-allocated, and unsupported evidence is refused;
closed periods are not changed; reconciliation is clean afterward.

**Tests:** `SupplierPayableBackfillTest` with legacy posted, unposted, ambiguous, replayed,
and conflict fixtures.

### PROC-11 — End-to-end UI and release verification

**Depends on:** PROC-09, PROC-10.

- Complete permission-aware navigation and consistent empty/loading/error states across
  all procurement/payables screens.
- Run the full golden path and edge cases in an authenticated browser on desktop and
  mobile widths.
- Run the complete verification gate and update all program documents/task statuses.

**Acceptance:** supplier → PO → partial GRN → invoice → credit/advance → payment → WHT
remittance works end to end; reports and reconciliation tie; every route and action is
permission-tested; no UI regression appears in accounting or commerce.

**Tests:** full Pest suite, PHPStan, TypeScript, ESLint, Prettier, Pint, production build,
and authenticated browser walkthrough.

## 10. Legacy migration and cutover runbook

1. Back up the database and record the current reconciliation baseline.
2. Deploy code and built assets in a maintenance window.
3. Run additive migrations.
4. Seed chart of accounts, account mappings, fiscal periods, and RBAC in that order.
5. Run `athrift:backfill-supplier-payables` dry run; resolve every conflict.
6. Run with `--apply`; rerun dry run to prove idempotency.
7. Run `athrift:reconcile suppliers`, `supplier_advances`, `supplier_wht`, and
   `inventory`; all must exit zero.
8. Review new role assignments and custom-role gaps before enabling routine access.
9. Smoke test PO approval, GRN confirmation, invoice match, credit application, payment
   confirmation, supplier statement, and financial reports.
10. Keep posted-document corrections reversal-only after go-live.

Evidence hierarchy for backfill:

1. Posted ledger lines and their source documents.
2. Existing posted journal links on GRNs, bills, and vouchers.
3. Finance-approved opening reconciliation only where supplier attribution is proven.

Never infer opening AP from mutable invoice status, PO totals, or payment status. Legacy
debit AP balances that should become supplier advances require an explicit, audited
reclassification in an open period; the backfill command must not invent that journal.
Unposted legacy documents remain outside the books until processed through the new
approval flow.

## 11. Verification standard per task

Run the smallest relevant Pest file/filter first, then the full suite at each phase end.
New Inertia pages require a build before component-resolution tests.

```bash
/c/Users/hp/.config/herd/bin/php85.bat artisan test --compact --filter=Procurement
/c/Users/hp/.config/herd/bin/php85.bat artisan test --compact
/c/Users/hp/.config/herd/bin/php85.bat vendor/bin/pint --dirty --format agent
/c/Users/hp/.config/herd/bin/php85.bat vendor/bin/phpstan analyse
npm run types:check
npm run lint:check
npm run format:check
npm run build
```

Do not run the full suite concurrently with `npm run build`; the build rewrites the Vite
manifest. Do not bypass middleware or use `Gate::after(fn () => true)` in new tests.
Authenticate the admin guard explicitly, use factories, assert exact journal purposes and
amounts, inject ledger failures to prove rollback, and append a TASK_LOG entry after every
completed PROC task.

## 12. Definition of done for the module

- All PROC-01..PROC-11 tasks are completed and logged; roadmap statuses match.
- One supplier can be taken from onboarding through payment with a complete document
  chain and no duplicate stock, AP, or cash movement.
- AP, supplier advances, WHT, and inventory reconcile globally and per supplier.
- Trial balance, balance sheet, income statement, aging, and supplier statements agree.
- Every admin route is capability-gated and every maker/checker rule is service-tested.
- Posted documents/lines are immutable; reversals and corrections are audited.
- Private attachments and encrypted bank details are covered by authorization tests.
- Full Pest, PHPStan, TypeScript, ESLint, Prettier, Pint, and build gates pass.
- Authenticated desktop/mobile browser verification is complete.
- Production seed, backfill, reconciliation, and rollback/incident notes are documented.

## 13. Out of scope for this phase

- Purchase requisitions, tendering, contracts, and supplier self-service portals.
- Multi-currency, FX revaluation, and foreign bank payments.
- Automated bank-transfer/payment-gateway integration.
- Tax return preparation or statutory filing.
- Serial-number, expiry, and manufacturing workflows beyond existing inventory features.
- Retroactive rewriting of historical batch costs or closed accounting periods.

## Next task

Continue with **PROC-06 — Supplier advances and prepayments**. PROC-05 now matches
supplier invoices to confirmed PO/GRN evidence, blocks cumulative overbilling, requires
independent approval and reasoned variance overrides, posts only stock variances beyond
the GRN accrual, and supports mapped direct expense bills with private attachments.
Advances must remain separate from AP until explicitly applied to named payables.
