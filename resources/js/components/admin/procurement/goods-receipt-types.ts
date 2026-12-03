import type {
    ProductOption,
    PurchaseOrderActor,
    StoreOption,
    SupplierOption,
} from './purchase-order-types';

export type GoodsReceiptStatus =
    'draft' | 'received' | 'confirmed' | 'cancelled' | 'reversed';

export interface GoodsReceiptPurchaseOrderItem {
    id: string;
    product_id: string;
    quantity: number;
    unit_cost: string;
    tax_rate: string;
    product_name: string | null;
    remaining_quantity: number;
}

export interface GoodsReceiptPurchaseOrderOption {
    id: string;
    po_number: string;
    status: string;
    supplier_id: string;
    supplier_name: string | null;
    store_id: string;
    store_name: string | null;
    payment_terms_days: number;
    items: GoodsReceiptPurchaseOrderItem[];
}

export interface GoodsReceiptBatch {
    id: string;
    batch_number: string | null;
    quantity_received: number;
    quantity_current: number;
    unit_cost: string;
    unit_price: string | null;
    cost_adjustment_kobo: number;
    status: string;
    expiry_date: string | null;
}

export interface GoodsReceiptItem {
    id: string;
    purchase_order_item_id: string | null;
    product_id: string;
    ordered_quantity: number | null;
    previously_received_quantity: number;
    quantity: number;
    accepted_quantity: number;
    rejected_quantity: number;
    rejection_reason: string | null;
    unit_cost: string;
    tax_rate: string;
    tax_recoverable: boolean;
    line_subtotal: string;
    tax_amount: string;
    nonrecoverable_tax_amount: string;
    freight_amount: string;
    landed_cost: string;
    total_amount: string;
    expiry_date: string | null;
    product?: { id: string; name: string; sku: string | null } | null;
    batch?: GoodsReceiptBatch | null;
}

export interface GoodsReceiptJournalLine {
    id: string;
    type: 'debit' | 'credit';
    amount: string;
    memo: string | null;
    account?: { id: string; code: string; name: string; type: string } | null;
}

export interface GoodsReceiptJournal {
    id: string;
    reference: string;
    description: string;
    transaction_date: string;
    status: string;
    lines: GoodsReceiptJournalLine[];
}

export interface GoodsReceiptPayable {
    id: string;
    document_number: string;
    document_date: string;
    due_date: string;
    original_amount: string;
    recognized_amount: string;
    settled_amount: string;
    outstanding_amount: string;
    status: string;
    journal_entry_id: string | null;
}

export interface GoodsReceipt {
    id: string;
    grn_number: string;
    status: GoodsReceiptStatus;
    purchase_order_id: string | null;
    supplier_id: string;
    store_id: string;
    received_date: string;
    payment_terms_days: number;
    notes: string | null;
    subtotal: string;
    tax_total: string;
    freight_amount: string;
    nonrecoverable_tax_amount: string;
    additional_nonrecoverable_tax_amount: string;
    landed_cost_total: string;
    total: string;
    total_kobo: number;
    landed_cost_kobo: number;
    received_by?: PurchaseOrderActor | null;
    received_by_id: string;
    confirmed_by?: PurchaseOrderActor | null;
    confirmed_by_id: string | null;
    confirmed_at: string | null;
    cancelled_at: string | null;
    cancellation_reason: string | null;
    reversed_by_id: string | null;
    reversed_at: string | null;
    reversal_reason: string | null;
    supplier_snapshot: Record<string, unknown>;
    store_snapshot: Record<string, unknown>;
    supplier?: { id: string; name: string } | null;
    store?: { id: string; name: string } | null;
    purchase_order?: {
        id: string;
        po_number: string;
        status: string;
    } | null;
    confirmer?: PurchaseOrderActor | null;
    canceller?: PurchaseOrderActor | null;
    reverser?: PurchaseOrderActor | null;
    items: GoodsReceiptItem[];
    journal_entry?: GoodsReceiptJournal | null;
    reversal_journal_entry?: GoodsReceiptJournal | null;
    payable: GoodsReceiptPayable | null;
}

export interface GoodsReceiptActivity {
    id: string;
    action: string;
    actor_id: string | null;
    actor?: PurchaseOrderActor | null;
    occurred_at: string;
    new_values: Record<string, unknown> | null;
    old_values: Record<string, unknown> | null;
}

export interface GoodsReceiptFormOptions {
    purchaseOrders: GoodsReceiptPurchaseOrderOption[];
    suppliers: SupplierOption[];
    stores: StoreOption[];
    products: ProductOption[];
}

export interface GoodsReceiptFormLine {
    purchase_order_item_id: string | null;
    product_id: string;
    accepted_quantity: number;
    rejected_quantity: number;
    rejection_reason: string;
    unit_cost: string;
    tax_rate: string;
    tax_recoverable: boolean;
    expiry_date: string;
}

export interface GoodsReceiptFormData {
    purchase_order_id: string | null;
    supplier_id: string;
    store_id: string;
    received_date: string;
    payment_terms_days: number;
    notes: string;
    freight_amount: string;
    additional_nonrecoverable_tax_amount: string;
    items: GoodsReceiptFormLine[];
}
