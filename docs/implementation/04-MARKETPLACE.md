# 04 — Marketplace

Session tasks #5 (MKT-01..MKT-05) and #6 (MKT-06..MKT-10).

The marketplace exists in fragments: catalog, batches, GRN, POS, and sales. There is no
member storefront, no order lifecycle, no payment record, no returns, and POS can issue
loans through a broken path. This document defines the missing domain.

---

## 0. Current state

| Exists | Missing |
| --- | --- |
| `Product`, `ProductCategory`, `UnitOfMeasure`, `ProductBatch`, `Store` | Member-facing catalog and product pages |
| `Sale` (header), `SaleItem`, walk-in columns | Order lifecycle, payments, returns, delivery |
| POS checkout (`Commerce\POSController`) | Any member purchase flow |
| Admin catalog + inventory screens | Order management, fulfilment, returns |
| `InventoryTransaction`, `InventoryService` FIFO | Adjustment ledger postings |
| GRN → AP flow | GRN → inventory posting (ACC-08) |

Decisions:

- **`sales` stays the order header.** Renaming it would cascade through controllers,
  Wayfinder actions, tests, and reports for no domain gain. Add the missing columns and
  child tables (`sale_payments`, `sale_returns`, `sale_return_items`). UI language is
  "Orders"; the accounting language is "sale".
- **Two channels:** `pos` (staff-operated, walk-in or member) and `portal` (member
  self-service). Same tables, same posting path.
- **All stock movement goes through `InventoryService`**, all money through
  `LedgerService`. No controller touches `quantity_current` or journal tables directly.
- **Prices are server-authoritative.** Client-submitted prices are ignored.

---

## MKT-01 — Order schema and lifecycle

### Add to `sales`

```php
$table->string('order_no')->unique()->after('id');        // ORD-202611-0001
$table->enum('channel', ['pos', 'portal'])->default('pos');
$table->enum('payment_method', ['cash', 'transfer', 'savings', 'loan', 'card'])
      ->nullable();
$table->enum('payment_status', ['unpaid', 'partial', 'paid', 'refunded'])
      ->default('unpaid');
$table->decimal('subtotal', 15, 2)->default(0);
$table->decimal('discount_total', 15, 2)->default(0);
$table->decimal('delivery_fee', 15, 2)->default(0);
$table->enum('fulfilment_type', ['pickup', 'delivery'])->default('pickup');
$table->text('delivery_address')->nullable();
$table->timestamp('placed_at')->nullable();
$table->timestamp('fulfilled_at')->nullable();
$table->timestamp('cancelled_at')->nullable();
$table->foreignUlid('processed_by')->nullable()->constrained('users')->nullOnDelete();
```

Extend `status` to:
`draft → pending_payment → paid → processing → ready → fulfilled`, with terminal
`cancelled` and `refunded`. Define transitions in an enum/state class
(`App\Commerce\OrderStatus`), and reject invalid transitions with a domain exception.

### New tables

**`sale_payments`**

```php
$table->ulid('id')->primary();
$table->foreignUlid('sale_id')->constrained('sales')->cascadeOnDelete();
$table->enum('method', ['cash', 'transfer', 'savings', 'loan', 'card']);
$table->decimal('amount', 15, 2);
$table->enum('status', ['pending', 'confirmed', 'failed', 'refunded'])->default('pending');
$table->string('reference')->nullable()->unique();   // bank ref / internal
$table->string('idempotency_key')->unique();
$table->foreignUlid('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
$table->timestamp('confirmed_at')->nullable();
$table->foreignUlid('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
$table->timestamps();
```

**`sale_returns`**

```php
$table->ulid('id')->primary();
$table->foreignUlid('sale_id')->constrained('sales')->restrictOnDelete();
$table->string('return_no')->unique();
$table->text('reason');
$table->enum('status', ['requested', 'approved', 'rejected', 'completed'])->default('requested');
$table->enum('refund_method', ['cash', 'bank', 'savings', 'credit_note'])->nullable();
$table->decimal('refund_amount', 15, 2)->default(0);
$table->foreignUlid('requested_by')->nullable()->constrained('users')->nullOnDelete();
$table->foreignUlid('approved_by')->nullable()->constrained('users')->nullOnDelete();
$table->foreignUlid('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
$table->timestamps();
```

**`sale_return_items`**

```php
$table->ulid('id')->primary();
$table->foreignUlid('sale_return_id')->constrained('sale_returns')->cascadeOnDelete();
$table->foreignUlid('sale_item_id')->constrained('sale_items')->restrictOnDelete();
$table->unsignedInteger('quantity');
$table->decimal('unit_price', 15, 2);
$table->boolean('restock')->default(true);
$table->timestamps();
```

### Permissions to add in `RbacSeeder`

`commerce.orders.view`, `commerce.orders.manage`, `commerce.orders.approve`,
`commerce.returns.manage`, `commerce.stock.adjust`. Map to existing roles
(manager/cashier as appropriate).

**Acceptance.** New order is created with `order_no`, channel, and `pending_payment`.
Invalid transitions throw. Child tables cascade correctly.

**Test.** `OrderLifecycleTest` (state machine table test) + schema test.

---

## MKT-02 — Member storefront

**Routes (portal, `auth` + `MemberActive`).**

```
GET  /portal/shop                 → catalog (search, category, price range, in-stock)
GET  /portal/shop/{product}       → detail (images, price, stock, add to cart)
POST /portal/shop/cart            → add/update/remove lines
GET  /portal/shop/cart            → cart summary (server-validated prices)
```

**Implementation notes.**

- Cart is session-backed (`portal.shop.cart`), holding `product_id → quantity` only.
  Prices and availability are resolved server-side on every render and at checkout.
  Do not store prices in the session.
- Stock shown = `ProductBatch::where('status','active')->where('quantity_current','>',0)->sum(...)`
  (after SEC-15 normalises the status vocabulary).
- Inactive products, zero stock, and out-of-scope stores are not listed.
- Product images: reuse the media/asset convention already used by `CatalogController`.
- Components: `resources/js/pages/portal/shop/*`; follow `vibrant-ui` and
  `tailwindcss-development` skills; mobile-first because this is a PWA.

**Acceptance.** Members browse and build a cart; stock and price display are correct;
members cannot see admin catalog routes; deep link to a product survives refresh.

**Test.** `StorefrontTest` — catalog 200 for active products only; cart validation
rejects inactive/out-of-stock; price tampering in the payload is ignored.

---

## MKT-03 — Checkout and payment

**Route.** `POST /portal/shop/checkout` (`auth`, throttle).

**Flow.**

1. Re-validate cart: products active, stock sufficient, prices from DB.
2. Create `sales` row (`channel=portal`, `status=pending_payment`, `payment_status=unpaid`)
   and `sale_items` with `unit_price` and `cost_at_sale` (FIFO cost at that moment).
3. Create `sale_payments` row with the chosen method and an idempotency key
   (`checkout:{uuid}` supplied by the client; one key per checkout attempt).
4. Settle by method:
   - `savings`: call `SavingsService::debitForPurchase()` — row lock, sufficient balance
     check, `savings.withdrawal` posting with `source=sale`, then mark payment confirmed.
   - `transfer`: payment stays `pending`; member sees bank details; order is
     `pending_payment` until an admin confirms.
   - `cash` (pickup): unpaid until recorded at the counter; stock is **not** allocated
     until payment or explicit reservation.
   - `loan`: only for eligible members and only the products flagged `loan_eligible`;
     create a loan via `LoanDisbursementService` (SEC-13) and mark paid.
   - `card`: out of scope until a gateway exists; leave disabled in the UI.
5. On confirmed payment: allocate batches FIFO, post `sale.cash` / `sale.loan_funded` /
   `sale.credit_member` plus `sale.cogs` (ACC-09), transition to `processing`.
6. All steps in one DB transaction; any failure rolls back order, payment, stock, ledger.

**Reservations.** If stock must be held before payment (transfer), add
`stock_reservations` (sale_id, product_id, quantity, expires_at) and a scheduled expiry
job. Start without reservations: stock is checked at payment time and the member is told
if it changed. Document the choice in the task log.

**Acceptance.** No overselling under concurrent checkouts; savings purchase cannot
overdraw; duplicate submit with the same idempotency key creates one order; failed
payment leaves no stock or ledger movement; prices come from the DB only.

**Test.** `CheckoutTest` — each payment method happy path + insufficient savings +
concurrent last-unit purchase + duplicate idempotency key.

---

## MKT-04 — POS checkout through the ledger

**Files.** `app/Services/SaleService.php`, `Commerce\POSController`,
`app/Http/Controllers/Admin/CommerceController.php`.

**Change.**

- Rewrite `SaleService::processSale()` to build a `sales` row with the MKT-01 columns,
  `sale_items` with `cost_at_sale`, allocate batches via `InventoryService`, then call
  `LedgerService` (ACC-09). No direct `Loan`/`LoanProduct` creates (SEC-13).
- CASH methods map to `cash` / `transfer` / `card`; `wallet` is removed unless a wallet
  ledger exists.
- LOAN sales require a `loan_product_id` on the payload and an eligibility check.
- Accept a client idempotency key; replay returns the original sale.
- Admin-only (SEC-02). The receipt is a printable Inertia page.

**Acceptance.** A POS sale produces: one sale, N sale items, FIFO batch depletion,
one revenue entry, one COGS entry. LOAN sales produce a valid loan. Replays are no-ops.

**Test.** `PosFlowTest` extended with ledger assertions and replay.

---

## MKT-05 — Admin order management

**Routes (admin, gated).**

```
GET   /admin/commerce/orders                    can:commerce.orders.view
GET   /admin/commerce/orders/{sale}             can:commerce.orders.view
POST  /admin/commerce/orders/{sale}/confirm-payment  can:commerce.orders.manage
POST  /admin/commerce/orders/{sale}/cancel      can:commerce.orders.manage
POST  /admin/commerce/orders/{sale}/refund      can:commerce.orders.approve
GET   /admin/commerce/returns                   can:commerce.returns.manage
```

**Features.** Filter by channel/status/payment/date/member; search by order number;
detail with items, payments, returns, timeline; printable receipt; confirm transfer
payments (with bank reference); settle a credit sale in part by entering an amount below
the outstanding balance — each part payment becomes its own confirmed `sale_payments` row,
the remainder stays pending, and the sale moves to `payment_status = partial` until the
balance is collected; cancel (releases any reservation, no ledger impact if unpaid,
reversal if paid) — a part-paid credit sale refunds only the cash collected, with the
uncollected remainder cleared from `receivable.members` instead of paid out. A refund
after a completed return is allowed: it refunds the order total less the amounts already
credited, restocks only the units still out, and applies the same cash/receivable split.
While a return is still `requested`, refunds are refused so an approval cannot race a
refund.

**Acceptance.** Staff can move an order through its lifecycle; every transition is
audit-logged with actor; list is paginated and permission-scoped; refunding or cancelling
a part-paid credit sale returns no more cash than was collected and leaves both the
receivable register and the control account at zero for that sale.

**Test.** `AdminOrderTest` — permission matrix + transition + audit row + partial credit
payments.

**Member credit statement.** `GET /portal/credit` (`portal.credit.index`) lists the
signed-in member's credit purchases with each confirmed part payment, any returns, the
amount paid to date and the balance still owed. Outstanding comes from the sale's
`member_receivables` row, so a credit-note return immediately lowers the statement
balance. Cash and loan purchases are excluded; members never see another member's rows.
Optional `from`/`to` dates (sale date, inclusive) narrow the statement to a period; the
page echoes the applied range (`filters.from`/`filters.to`) and the totals cover only the
matching sales. `GET /portal/credit/statement` (`portal.credit.statement`) renders the same
filtered rows and totals as a downloadable PDF — `credit_statement_{member}.pdf` when
unfiltered, `credit_statement_{member}_{from}_{to}.pdf` (an omitted side becomes `start`
or `end`) for a period — for filing or printing.

---

## MKT-06 — Fulfilment and batch allocation

**Rules.**

- Allocation uses FIFO across active batches; partial fulfilment is allowed.
- `InventoryService::allocate()` returns line-level batch allocations and writes
  `inventory_transactions` (`type=out`, source=sale).
- Stock is decremented exactly once per item (idempotent on sale item id).
- Fulfilment types: `pickup` (status `ready` → `fulfilled` when collected) and `delivery`
  (`ready` → `dispatched` → `fulfilled`).
- Cancellation before allocation: no stock movement. After allocation: restock via
  `InventoryService` and reverse the ledger if payment was captured.

**Acceptance.** No negative `quantity_current`; every outbound movement is traceable to a
sale item; fulfilment is idempotent.

**Test.** `FulfilmentTest` — multi-batch FIFO, partial, cancel-before/after allocation.

---

## MKT-07 — Returns and refunds

**Flow.**

1. Member or staff creates `sale_returns` (`requested`) with line quantities.
2. Approver (`commerce.orders.approve`) validates: quantity ≤ sold − returned, order is
   `fulfilled`, within the return window (config, default 7 days).
3. On approval: restock flagged lines (new batch or restore original batch — choose
   restore-original for traceability), post `sale.return` + `sale.return.inventory`
   (ACC-09) via `LedgerService::reverse()` of the proportional original lines **or** a
   dedicated return entry — use a dedicated return entry with `source=sale_return`, since
   the original sale may have multi-batch COGS.
4. Refund by `cash`, `bank`, `savings` (credit member savings via `SavingsService`), or
   `credit_note` (no cash movement). Loan-funded orders must use `loan`: the refund
   credits `loan.receivable`, records a paid principal-only `Sale return` repayment and
   re-spreads the unpaid instalments (`LoanIssuanceService::rebuildRemainingSchedule`) so
   the schedule sums to the new balance with due dates and paid rows untouched.
   A return on an unpaid credit sale credits `receivable.members` and is allocated against
   that sale's `member_receivables` row, keeping the AR register and control account equal.
   Savings refunds are allowed for a credit sale only once it is fully paid; unpaid and
   part-paid credit returns must use `credit_note`, so approving a return never creates a
   savings deposit while also clearing debt that was not collected. Request and approval
   both enforce this rule.
   The same return lowers the sale's pending `sale_payments` amount to the remaining
   collectible balance, so a later payment confirmation settles only what is still owed
   instead of over-crediting the register. A credit return may not exceed what the sale
   still owes (register outstanding less other `requested` returns): anything above it
   would settle the member's unrelated charges, so request and approval both refuse it.
   The same cap is re-checked at approval, so a part payment confirmed after the request
   blocks approval instead of spilling. A legacy credit sale with no sale-specific
   register row must be reconciled before a credit-note return can be requested or
   approved; run `athrift:reconstruct-credit-sale-receivables` (dry run first, then
   `--apply`, optionally with `--sale=<ulid>`) to rebuild it from ledger evidence without
   double counting an existing opening balance. The service does not fall back to order
   total less payments, and return allocation never spills into another charge.
5. Mark `completed`; order becomes `refunded` if fully returned. A full loan return
   completes the loan and deletes any remaining unpaid instalments.
6. Refunding the rest of an order that has completed returns is allowed: the refund is the
   order total less the amounts already credited, only the units still out are restocked,
   and a part-paid credit sale keeps the cash/`receivable.members` split. While any return
   is still `requested`, refunds are refused so approval cannot race a refund.

**Acceptance.** Refund cannot exceed paid amount; stock returns correctly; ledger nets
to zero for a full return; partial returns are supported; a loan return leaves the
remaining instalment schedule equal to the loan balance; a credit-note return never
leaves a pending payment above the outstanding receivable and never settles another
charge.

**Test.** `ReturnsTest` — full return, partial return, over-return rejection, refund
method variants, loan balance and schedule re-spread (with and without interest);
`MemberReceivableTest` covers credit-sale settlement, return allocation and pending
payment reduction.

---

## MKT-08 — Stock adjustments and counts

**Routes.** `POST /admin/commerce/inventory/adjust` (`commerce.stock.adjust`).

**Rules.**

- Adjustment reasons: `damage`, `expiry`, `theft`, `count_correction`, `transfer`.
- Positive adjustment: `inventory.gain` (Dr inventory / Cr 4500).
- Negative adjustment: `inventory.shrinkage` (Dr 5600 / Cr inventory).
- Always write `inventory_transactions` with reason, actor, and note.
- Cycle count mode: enter counted quantities; the system posts one adjustment per SKU
  with a variance report.

**Acceptance.** Adjustments post balanced entries and are audit-logged; stock cannot go
negative; the valuation report matches `1400`.

**Test.** `StockAdjustmentTest` + reconciliation assertion.

---

## MKT-09 — Delivery and pickup

**Rules.**

- `fulfilment_type` on the order; delivery adds `delivery_fee`.
- Delivery fee income maps to a new purpose `revenue.delivery` (account `4600 Delivery
  Income`, add in ACC-01/ACC-05).
- Delivery address is required for `delivery`; validated and visible only to staff and
  the owning member.
- Optional `deliveries` table for assignment and status. Keep it minimal:
  `sale_id`, `status`, `assigned_to`, `dispatched_at`, `delivered_at`, `notes`.

**Acceptance.** Delivery orders require an address; fee posts to 4600; pickup orders
cannot carry a fee.

**Test.** `DeliveryTest`.

---

## MKT-10 — Marketplace reporting

**Reports.**

- Sales by day / channel / member / product / category (posted sales only).
- Gross margin per product = revenue − `cost_at_sale` from `sale_items`.
- Stock valuation vs `1400` (from ACC-12 reconciliation).
- Slow movers (no sales in N days) and low stock (reorder level).
- Returns rate by product and reason.
- Export CSV gated by `reports.export`.

**Acceptance.** Margin report matches ledger revenue/COGS for the period; exports respect
permissions; no draft/cancelled orders counted as sales.

**Test.** `MarketplaceReportsTest` with a seeded mixed dataset.

---

## Sequence

1. MKT-01 schema + permissions.
2. MKT-04 (POS rewrite) — proves the posting path with existing UI.
3. MKT-02 storefront.
4. MKT-03 checkout.
5. MKT-05 admin orders.
6. MKT-06 fulfilment, then MKT-07 returns.
7. MKT-08 adjustments, MKT-09 delivery.
8. MKT-10 reports.

Do not build the storefront before MKT-04 — the storefront must reuse the same service
and posting path, and MKT-04 is the cheapest place to get it right.

## Definition of done

- A member can browse, cart, pay from savings, and track an order end to end.
- A cashier can sell for cash or loan, and the books balance.
- A returned item restores stock and money with balanced entries.
- `athrift:reconcile inventory` is clean after a full test scenario.
