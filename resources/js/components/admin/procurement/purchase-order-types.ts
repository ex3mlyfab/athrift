export type PurchaseOrderStatus =
    | 'draft'
    | 'pending_approval'
    | 'approved'
    | 'partially_received'
    | 'received'
    | 'closed'
    | 'cancelled'
    | 'rejected';

export interface PurchaseOrderActor {
    id: string;
    first_name: string;
    last_name: string;
}

export interface PurchaseOrderLine {
    id: string;
    product_id: string;
    line_number: number;
    description: string;
    sku: string | null;
    uom: string | null;
    product_snapshot: Record<string, unknown>;
    quantity: number;
    unit_cost: string;
    tax_rate: string;
    line_subtotal: string;
    line_tax: string;
    line_total: string;
}

export interface PurchaseOrderHeader {
    supplier_id: string;
    store_id: string;
    order_date: string;
    expected_date: string | null;
    payment_terms_days: number;
    currency: string;
    supplier_snapshot: Record<string, unknown>;
    store_snapshot: Record<string, unknown>;
    subtotal: string;
    tax_total: string;
    total: string;
    notes: string | null;
}

export interface PurchaseOrderSnapshot extends PurchaseOrderHeader {
    lines: PurchaseOrderLine[];
}

export interface PurchaseOrder extends PurchaseOrderHeader {
    id: string;
    po_number: string;
    status: PurchaseOrderStatus;
    revision_number: number;
    pending_revision_id: string | null;
    created_at: string;
    total_kobo: number;
    created_by: string;
    submitted_by: string | null;
    approved_by: string | null;
    rejected_by: string | null;
    cancelled_by: string | null;
    closed_by: string | null;
    submitted_at: string | null;
    approved_at: string | null;
    rejected_at: string | null;
    cancelled_at: string | null;
    closed_at: string | null;
    rejection_reason: string | null;
    cancellation_reason: string | null;
    closure_reason: string | null;
    supplier: { id: string; name: string } | null;
    store: { id: string; name: string } | null;
    items: PurchaseOrderLine[];
    revisions?: PurchaseOrderRevision[];
    pending_revision?: PurchaseOrderRevision | null;
    goods_received_notes?: PurchaseOrderGrn[];
    creator?: PurchaseOrderActor | null;
    submitter?: PurchaseOrderActor | null;
    approver?: PurchaseOrderActor | null;
    rejector?: PurchaseOrderActor | null;
    canceller?: PurchaseOrderActor | null;
    closer?: PurchaseOrderActor | null;
}

export interface PurchaseOrderRevision {
    id: string;
    revision_number: number;
    status: 'pending' | 'approved' | 'rejected';
    reason: string;
    before_snapshot: PurchaseOrderSnapshot;
    after_snapshot: PurchaseOrderSnapshot;
    created_by: string;
    decided_by: string | null;
    decided_at: string | null;
    decision_reason: string | null;
    created_at: string;
    creator?: PurchaseOrderActor | null;
    decider?: PurchaseOrderActor | null;
}

export interface PurchaseOrderGrn {
    id: string;
    grn_number: string;
    status: string;
    received_date: string;
}

export interface ReceiptProgressItem {
    id: string;
    ordered_quantity: number;
    received_quantity: number;
    remaining_quantity: number;
    percentage: number;
}

export interface ReceiptProgress {
    ordered_quantity: number;
    received_quantity: number;
    remaining_quantity: number;
    percentage: number;
    items: ReceiptProgressItem[];
}

export interface CreditExposure {
    payables_kobo: number;
    commitments_kobo: number;
    proposed_kobo: number;
    exposure_kobo: number;
    limit_kobo: number | null;
    remaining_kobo: number | null;
}

export interface PurchaseOrderActivity {
    id: string;
    action: string;
    actor_id: string | null;
    actor?: PurchaseOrderActor | null;
    occurred_at: string;
    new_values: Record<string, unknown> | null;
}

export interface SupplierOption {
    id: string;
    code: string;
    name: string;
    payment_terms_days: number;
    credit_limit: string | null;
    default_vat_rate: string;
}

export interface StoreOption {
    id: string;
    name: string;
    location: string | null;
}

export interface ProductOption {
    id: string;
    name: string;
    description: string | null;
    sku: string | null;
    type: string;
    category_id: string | null;
    unit_of_measure_id: string | null;
    is_inventory_tracked: boolean;
    category: { id: string; name: string } | null;
    unit_of_measure: {
        id: string;
        name: string;
        abbreviation: string | null;
    } | null;
}

export interface PurchaseOrderFormLine {
    id: string | null;
    product_id: string;
    description: string;
    uom: string;
    quantity: number;
    unit_cost: string;
    tax_rate: string;
}

export interface PurchaseOrderFormData {
    supplier_id: string;
    store_id: string;
    order_date: string;
    expected_date: string;
    payment_terms_days: number;
    currency: string;
    notes: string;
    reason: string;
    lines: PurchaseOrderFormLine[];
}

export interface PurchaseOrderFormProps {
    mode: 'create' | 'edit' | 'revision';
    suppliers: SupplierOption[];
    stores: StoreOption[];
    products: ProductOption[];
    defaultVatRate: string;
    order?: PurchaseOrder;
    progress?: ReceiptProgress;
}

export type PurchaseOrderStatusOption =
    PurchaseOrderStatus | { value: PurchaseOrderStatus; label?: string };

const STATUS_LABELS: Record<PurchaseOrderStatus, string> = {
    draft: 'Draft',
    pending_approval: 'Pending approval',
    approved: 'Approved',
    partially_received: 'Partially received',
    received: 'Received',
    closed: 'Closed',
    cancelled: 'Cancelled',
    rejected: 'Rejected',
};

export function statusValue(
    status: PurchaseOrderStatusOption,
): PurchaseOrderStatus {
    return typeof status === 'string' ? status : status.value;
}

export function statusLabel(status: PurchaseOrderStatusOption): string {
    const value = statusValue(status);

    return typeof status === 'string'
        ? STATUS_LABELS[value]
        : (status.label ?? STATUS_LABELS[value]);
}

export function formatKobo(kobo: number | bigint): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(Number(kobo) / 100);
}

export function decimalToScaled(value: string): bigint | null {
    const match = /^(\d{1,14})(?:\.(\d{1,4}))?$/.exec(value.trim());

    if (!match) {
        return null;
    }

    const whole = BigInt(match[1]);
    const fraction = BigInt((match[2] ?? '').padEnd(4, '0'));

    return whole * 10_000n + fraction;
}

export function decimalToKobo(value: string): bigint | null {
    const scaled = decimalToScaled(value);

    return scaled === null ? null : (scaled + 50n) / 100n;
}

export function formatAmount(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    const kobo = decimalToKobo(value);

    return kobo === null ? '—' : formatKobo(kobo);
}

export function formatRate(value: string): string {
    return `${value.replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '')}%`;
}

export function formatDate(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    const date = new Date(`${value.slice(0, 10)}T00:00:00Z`);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return new Intl.DateTimeFormat('en-NG', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(date);
}

export function formatDateTime(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return new Intl.DateTimeFormat('en-NG', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        timeZone: 'UTC',
    }).format(date);
}

export function actorName(
    actor: PurchaseOrderActor | null | undefined,
): string {
    return actor ? `${actor.first_name} ${actor.last_name}`.trim() : 'System';
}
