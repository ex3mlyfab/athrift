import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    BadgeCheck,
    Ban,
    Building2,
    CalendarDays,
    Check,
    CheckCircle2,
    CircleDollarSign,
    Download,
    FileClock,
    FileLock2,
    FileText,
    History,
    LockKeyhole,
    PackageCheck,
    Paperclip,
    Pencil,
    Send,
    ShieldCheck,
    Upload,
    XCircle,
} from 'lucide-react';
import { Fragment, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import {
    approve,
    attach,
    cancel,
    changeDueDate,
    dispute,
    edit,
    index,
    post,
    submit,
} from '@/actions/App/Http/Controllers/Admin/Accounting/BillController';
import { PurchaseOrderActionButton } from '@/components/admin/procurement/purchase-order-action-button';
import InputError from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AdminLayout from '@/layouts/AdminLayout';

type BillStatus =
    | 'draft'
    | 'pending_match'
    | 'approved'
    | 'posted'
    | 'partially_paid'
    | 'paid'
    | 'disputed'
    | 'cancelled'
    | 'overdue'
    | 'sent';

interface VarianceDetails {
    matched_kobo?: number;
    freight_kobo?: number;
    price_matches?: boolean;
    tax_matches?: boolean;
    recoverability_matches?: boolean;
    invoice_total_kobo?: number;
    variance_kobo?: number;
    requires_override?: boolean;
}

interface BillAllocation {
    id: string;
    goods_received_note_item_id: string;
    goods_received_note_id: string;
    grn_number: string | null;
    received_date: string | null;
    confirmed_by_id: string | null;
    purchase_order_id: string | null;
    po_number: string | null;
    allocated_quantity: number;
    unit_cost: string;
    tax_rate: string;
    allocated_subtotal: string;
    allocated_tax: string;
    allocated_nonrecoverable_tax: string;
    allocated_freight: string;
    matched_amount: string;
}

interface BillItem {
    id: string;
    product_id: string | null;
    product_name: string;
    description: string;
    sku: string | null;
    uom: string | null;
    quantity: number;
    unit_cost: string;
    tax_rate: string;
    tax_recoverable: boolean;
    line_subtotal: string;
    tax_amount: string;
    nonrecoverable_tax_amount: string;
    freight_amount: string;
    landed_cost: string;
    total_amount: string;
    match_status: 'matched' | 'variance' | null;
    variance_amount: string;
    variance_details: VarianceDetails | null;
    allocations: BillAllocation[];
}

interface PayableAllocation {
    id: string;
    matched_amount: string;
    allocated_amount: string;
    variance_amount: string;
    payable: {
        id: string;
        document_number: string;
        due_date: string | null;
        original_amount: string;
        recognized_amount: string;
        settled_amount: string;
        outstanding_amount: string;
        status: string;
    } | null;
}

interface Attachment {
    id: string;
    original_name: string;
    mime_type: string;
    size: number;
    uploaded_at: string;
    uploaded_by: string | null;
    uploader_name: string | null;
    download_url: string;
}

interface Bill {
    id: string;
    reference: string;
    supplier_id: string;
    supplier_name: string | null;
    supplier_snapshot: Record<string, unknown> | null;
    supplier_invoice_number: string | null;
    bill_type: 'direct' | 'stock';
    issue_date: string | null;
    due_date: string | null;
    payment_terms_days: number;
    purpose: string;
    notes: string | null;
    status: BillStatus;
    amount: string;
    subtotal: string;
    tax_total: string;
    nonrecoverable_tax_amount: string;
    freight_amount: string;
    landed_cost_total: string;
    matched_grn_amount: string;
    variance_amount: string;
    variance_status: 'not_required' | 'within_tolerance' | 'variance' | null;
    variance_override_reason: string | null;
    dispute_reason: string | null;
    cancellation_reason: string | null;
    prepared_by: string | null;
    submitted_by: string | null;
    approved_by: string | null;
    posted_by: string | null;
    disputed_by: string | null;
    cancelled_by: string | null;
    variance_override_by: string | null;
    submitted_at: string | null;
    approved_at: string | null;
    posted_at: string | null;
    disputed_at: string | null;
    cancelled_at: string | null;
    journal_entry_id: string | null;
    items: BillItem[];
    payable_allocations: PayableAllocation[];
    attachments: Attachment[];
}

interface Activity {
    id: string;
    action: string;
    actor_id: string | null;
    actor?: { id: string; first_name: string; last_name: string } | null;
    occurred_at: string;
    new_values: Record<string, unknown> | null;
}

interface Props {
    bill: Bill;
    activities: Activity[];
    actors: Record<string, string>;
    authId: string;
    canManage: boolean;
    canApprove: boolean;
    matchTolerancePercent: string;
    attachmentLimits: {
        max_kb: number;
        mimes: string[];
        mimetypes: string[];
    };
}

interface SharedProps {
    flash?: { success?: string };
    errors: Record<string, string | undefined>;
    [key: string]: unknown;
}

const STATUS_LABELS: Record<BillStatus, string> = {
    draft: 'Draft',
    pending_match: 'Pending match',
    approved: 'Approved',
    posted: 'Posted',
    partially_paid: 'Part-paid',
    paid: 'Paid',
    disputed: 'Disputed',
    cancelled: 'Cancelled',
    overdue: 'Overdue',
    sent: 'Sent',
};

const STATUS_STYLES: Record<BillStatus, string> = {
    draft: 'border-slate-300 bg-slate-100 text-slate-700 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200',
    pending_match:
        'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-700 dark:bg-amber-950/60 dark:text-amber-300',
    approved:
        'border-indigo-300 bg-indigo-50 text-indigo-800 dark:border-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300',
    posted: 'border-blue-300 bg-blue-50 text-blue-800 dark:border-blue-700 dark:bg-blue-950/60 dark:text-blue-300',
    partially_paid:
        'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-700 dark:bg-amber-950/60 dark:text-amber-300',
    paid: 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300',
    disputed:
        'border-red-300 bg-red-50 text-red-800 dark:border-red-700 dark:bg-red-950/60 dark:text-red-300',
    cancelled:
        'border-slate-300 bg-slate-100 text-slate-600 line-through dark:border-slate-600 dark:bg-slate-800 dark:text-slate-400',
    overdue:
        'border-red-300 bg-red-50 text-red-800 dark:border-red-700 dark:bg-red-950/60 dark:text-red-300',
    sent: 'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-700 dark:bg-amber-950/60 dark:text-amber-300',
};

const ACTION_LABELS: Record<string, string> = {
    'supplier_invoice.created': 'Draft bill created',
    'supplier_invoice.updated': 'Draft bill updated',
    'supplier_invoice.submitted': 'Submitted for matching',
    'supplier_invoice.approved': 'Bill approved',
    'supplier_invoice.posted': 'Posted to accounting',
    'supplier_invoice.disputed': 'Bill disputed',
    'supplier_invoice.cancelled': 'Bill cancelled',
    'supplier_invoice.due_date_changed': 'Due date changed',
    'supplier_invoice.attachment_added': 'Private attachment added',
};

const FLOW_STAGES: Array<{
    label: string;
    statuses: BillStatus[];
}> = [
    { label: 'Draft', statuses: ['draft'] },
    { label: 'Pending match', statuses: ['pending_match', 'disputed'] },
    { label: 'Approved', statuses: ['approved'] },
    { label: 'Posted', statuses: ['posted', 'overdue'] },
    { label: 'Part-paid', statuses: ['partially_paid'] },
    { label: 'Paid', statuses: ['paid'] },
];

function formatCurrency(value: string | null, fractionDigits = 2): string {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
        minimumFractionDigits: fractionDigits,
        maximumFractionDigits: fractionDigits,
    }).format(Number(value ?? 0));
}

function formatDate(value: string | null): string {
    if (!value) {
        return '—';
    }

    return new Intl.DateTimeFormat('en-NG', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(`${value.slice(0, 10)}T00:00:00Z`));
}

function formatDateTime(value: string): string {
    return new Intl.DateTimeFormat('en-NG', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(value));
}

function formatFileSize(kilobytes: number): string {
    return kilobytes >= 1024
        ? `${(kilobytes / 1024).toFixed(1)} MB`
        : `${kilobytes} KB`;
}

function StatusBadge({ status }: { status: BillStatus }) {
    const Icon =
        status === 'paid'
            ? CheckCircle2
            : status === 'disputed' || status === 'overdue'
              ? AlertTriangle
              : status === 'draft'
                ? FileText
                : FileClock;

    return (
        <span
            className={`inline-flex items-center gap-2 rounded-full border px-3 py-1 text-xs font-bold ${STATUS_STYLES[status]}`}
        >
            <Icon className="size-4" />
            {STATUS_LABELS[status]}
        </span>
    );
}

function LifecycleStrip({ status }: { status: BillStatus }) {
    if (status === 'cancelled' || status === 'sent') {
        return (
            <div className="flex flex-wrap items-center gap-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 dark:border-red-800 dark:bg-red-950/40">
                <XCircle className="size-5 text-red-700 dark:text-red-300" />
                <p className="text-sm font-semibold text-red-800 dark:text-red-200">
                    Workflow stopped — this bill is{' '}
                    {STATUS_LABELS[status].toLowerCase()}.
                </p>
            </div>
        );
    }

    const currentIndex = FLOW_STAGES.findIndex((stage) =>
        stage.statuses.includes(status),
    );

    return (
        <ol
            className="grid grid-cols-3 gap-3 sm:grid-cols-6"
            aria-label="Bill lifecycle"
        >
            {FLOW_STAGES.map((stage, stageIndex) => {
                const complete = stageIndex < currentIndex;
                const active = stageIndex === currentIndex;

                return (
                    <li key={stage.label}>
                        <div className="flex items-center gap-2">
                            <span
                                className={`flex size-7 shrink-0 items-center justify-center rounded-full border text-xs font-bold ${complete ? 'border-emerald-600 bg-emerald-600 text-white' : active ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-slate-300 bg-white text-slate-600 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-300'}`}
                                aria-current={active ? 'step' : undefined}
                            >
                                {complete ? (
                                    <Check className="size-4" />
                                ) : (
                                    stageIndex + 1
                                )}
                            </span>
                            {stageIndex < FLOW_STAGES.length - 1 && (
                                <span
                                    className={`hidden h-0.5 flex-1 sm:block ${complete ? 'bg-emerald-500' : 'bg-slate-200 dark:bg-slate-700'}`}
                                    aria-hidden="true"
                                />
                            )}
                        </div>
                        <p
                            className={`mt-2 text-xs font-bold ${active ? 'text-indigo-700 dark:text-indigo-300' : 'text-slate-600 dark:text-slate-300'}`}
                        >
                            {stage.label}
                        </p>
                    </li>
                );
            })}
        </ol>
    );
}

function ApproveButton({
    billId,
    tolerancePercent,
    requiresOverride,
}: {
    billId: string;
    tolerancePercent: string;
    requiresOverride: boolean;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({ variance_override_reason: '' });

    const submitApproval = (event: FormEvent) => {
        event.preventDefault();
        form.post(approve.url(billId), {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(nextOpen) => {
                setOpen(nextOpen);

                if (nextOpen) {
                    form.reset('variance_override_reason');
                    form.clearErrors();
                }
            }}
        >
            <DialogTrigger asChild>
                <Button>
                    <BadgeCheck className="size-4" /> Approve bill
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Approve supplier bill</DialogTitle>
                    <DialogDescription>
                        Approval confirms the document and match result. Posting
                        is still required before accounting or payables change.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submitApproval} className="space-y-4">
                    {(form.errors as Record<string, string | undefined>)
                        .error && (
                        <Alert variant="destructive">
                            <AlertTriangle />
                            <AlertTitle>Approval not completed</AlertTitle>
                            <AlertDescription>
                                {
                                    (
                                        form.errors as Record<
                                            string,
                                            string | undefined
                                        >
                                    ).error
                                }
                            </AlertDescription>
                        </Alert>
                    )}
                    {requiresOverride && (
                        <Alert className="border-amber-300 bg-amber-50 text-amber-950 dark:border-amber-700 dark:bg-amber-950/50 dark:text-amber-100">
                            <AlertTriangle />
                            <AlertTitle>
                                Authorised variance override required
                            </AlertTitle>
                            <AlertDescription>
                                One or more lines exceed the configured{' '}
                                {tolerancePercent}% match tolerance or differ in
                                VAT or freight. Record why the variance is
                                accepted.
                            </AlertDescription>
                        </Alert>
                    )}
                    {requiresOverride && (
                        <div className="space-y-2">
                            <Label htmlFor="variance-override-reason">
                                Override reason *
                            </Label>
                            <Textarea
                                id="variance-override-reason"
                                value={form.data.variance_override_reason}
                                onChange={(event) =>
                                    form.setData(
                                        'variance_override_reason',
                                        event.target.value,
                                    )
                                }
                                rows={4}
                                maxLength={5000}
                                required
                                placeholder="Document the commercial basis for accepting this variance…"
                            />
                            <InputError
                                message={form.errors.variance_override_reason}
                            />
                        </div>
                    )}
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button type="button" variant="outline">
                                Cancel
                            </Button>
                        </DialogClose>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing
                                ? 'Approving…'
                                : 'Confirm approval'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function DueDateButton({ bill }: { bill: Bill }) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        due_date: bill.due_date ?? '',
        reason: '',
    });

    const saveDueDate = (event: FormEvent) => {
        event.preventDefault();
        form.patch(changeDueDate.url(bill.id), {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(nextOpen) => {
                setOpen(nextOpen);

                if (nextOpen) {
                    form.setData({
                        due_date: bill.due_date ?? '',
                        reason: '',
                    });
                    form.clearErrors();
                }
            }}
        >
            <DialogTrigger asChild>
                <Button variant="outline">
                    <CalendarDays className="size-4" /> Change due date
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Change due date</DialogTitle>
                    <DialogDescription>
                        This override is audited and cannot move the due date
                        before the bill issue date.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={saveDueDate} className="space-y-4">
                    {(form.errors as Record<string, string | undefined>)
                        .error && (
                        <Alert variant="destructive">
                            <AlertTriangle />
                            <AlertDescription>
                                {
                                    (
                                        form.errors as Record<
                                            string,
                                            string | undefined
                                        >
                                    ).error
                                }
                            </AlertDescription>
                        </Alert>
                    )}
                    <div className="space-y-2">
                        <Label htmlFor="bill-due-date">New due date *</Label>
                        <Input
                            id="bill-due-date"
                            type="date"
                            min={bill.issue_date ?? undefined}
                            value={form.data.due_date}
                            onChange={(event) =>
                                form.setData('due_date', event.target.value)
                            }
                            required
                        />
                        <InputError message={form.errors.due_date} />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="due-date-reason">Reason *</Label>
                        <Textarea
                            id="due-date-reason"
                            value={form.data.reason}
                            onChange={(event) =>
                                form.setData('reason', event.target.value)
                            }
                            rows={3}
                            maxLength={5000}
                            required
                        />
                        <InputError message={form.errors.reason} />
                    </div>
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button type="button" variant="outline">
                                Cancel
                            </Button>
                        </DialogClose>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing ? 'Saving…' : 'Save due date'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function AttachmentUpload({
    url,
    maxKb,
    mimes,
}: {
    url: string;
    maxKb: number;
    mimes: string[];
}) {
    const form = useForm<{ file: File | null }>({ file: null });
    const inputRef = useRef<HTMLInputElement>(null);

    const upload = (event: FormEvent) => {
        event.preventDefault();
        form.post(url, {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                form.reset();

                if (inputRef.current) {
                    inputRef.current.value = '';
                }
            },
        });
    };

    return (
        <form onSubmit={upload} className="space-y-3">
            {(form.errors as Record<string, string | undefined>).error && (
                <Alert variant="destructive">
                    <AlertTriangle />
                    <AlertDescription>
                        {
                            (form.errors as Record<string, string | undefined>)
                                .error
                        }
                    </AlertDescription>
                </Alert>
            )}
            <div className="flex flex-col gap-3 sm:flex-row sm:items-end">
                <div className="flex-1 space-y-2">
                    <Label htmlFor="bill-attachment">
                        Add private document
                    </Label>
                    <Input
                        ref={inputRef}
                        id="bill-attachment"
                        type="file"
                        accept={mimes.join(',')}
                        onChange={(event) =>
                            form.setData(
                                'file',
                                event.target.files?.[0] ?? null,
                            )
                        }
                        required
                    />
                    <InputError message={form.errors.file} />
                    <p className="text-xs text-slate-600 dark:text-slate-300">
                        PDF, JPG or PNG · maximum {Math.ceil(maxKb / 1024)} MB
                    </p>
                </div>
                <Button
                    type="submit"
                    disabled={form.processing || !form.data.file}
                >
                    <Upload className="size-4" />
                    {form.processing ? 'Uploading…' : 'Upload'}
                </Button>
            </div>
            {form.progress && (
                <progress
                    value={form.progress.percentage}
                    max={100}
                    className="h-2 w-full"
                    aria-label="Attachment upload progress"
                />
            )}
        </form>
    );
}

export default function ShowBill({
    bill,
    activities,
    actors,
    authId,
    canManage,
    canApprove,
    matchTolerancePercent,
    attachmentLimits,
}: Props) {
    const page = usePage<SharedProps>();
    const isPreparer =
        bill.prepared_by === authId || bill.submitted_by === authId;
    const confirmedReceipt = bill.items.some((item) =>
        item.allocations.some(
            (allocation) => allocation.confirmed_by_id === authId,
        ),
    );
    const approvalBlocked = isPreparer || confirmedReceipt;
    const canDecide =
        canApprove && bill.status === 'pending_match' && !approvalBlocked;
    const canSubmit = canManage && ['draft', 'disputed'].includes(bill.status);
    const canPost = canManage && bill.status === 'approved';
    const canDispute =
        canManage && ['pending_match', 'approved'].includes(bill.status);
    const canCancel =
        canManage &&
        ['draft', 'pending_match', 'approved', 'disputed'].includes(
            bill.status,
        );
    const canChangeDueDate = canCancel;
    const terminalReason = bill.dispute_reason ?? bill.cancellation_reason;
    const actorName = (id: string | null) =>
        id ? (actors[id] ?? `Administrator ${id.slice(0, 8)}`) : 'System';

    return (
        <>
            <Head title={`${bill.reference} — Supplier Bill`} />
            <div className="space-y-6">
                <div>
                    <Link
                        href={index.url()}
                        className="mb-4 inline-flex items-center gap-2 text-sm font-semibold text-indigo-700 hover:underline dark:text-indigo-300"
                    >
                        <ArrowLeft className="size-4" /> Supplier bills
                    </Link>
                    <div className="flex flex-wrap items-start justify-between gap-5">
                        <div>
                            <div className="flex flex-wrap items-center gap-3">
                                <p className="text-xs font-bold tracking-widest text-indigo-700 uppercase dark:text-indigo-300">
                                    Supplier bill
                                </p>
                                <StatusBadge status={bill.status} />
                                <span className="inline-flex items-center gap-1.5 rounded-full border border-slate-300 bg-white px-3 py-1 text-xs font-bold text-slate-700 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-200">
                                    {bill.bill_type === 'stock' ? (
                                        <PackageCheck className="size-4" />
                                    ) : (
                                        <FileText className="size-4" />
                                    )}
                                    {bill.bill_type === 'stock'
                                        ? 'Stock / GRN'
                                        : 'Direct expense'}
                                </span>
                            </div>
                            <h1 className="mt-3 font-mono text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-slate-100">
                                {bill.supplier_invoice_number || bill.reference}
                            </h1>
                            <div className="mt-3 flex flex-wrap gap-x-5 gap-y-2 text-sm text-slate-600 dark:text-slate-300">
                                <span className="inline-flex items-center gap-2 font-semibold text-slate-800 dark:text-slate-100">
                                    <Building2 className="size-4" />
                                    {bill.supplier_name ??
                                        'Supplier unavailable'}
                                </span>
                                <span>{bill.reference}</span>
                                <span className="inline-flex items-center gap-2">
                                    <CalendarDays className="size-4" />
                                    Issued {formatDate(bill.issue_date)} · Due{' '}
                                    {formatDate(bill.due_date)}
                                </span>
                            </div>
                        </div>
                        <div className="text-left sm:text-right">
                            <p className="text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                                Document total
                            </p>
                            <p className="mt-1 text-3xl font-bold text-indigo-700 tabular-nums dark:text-indigo-300">
                                {formatCurrency(bill.amount)}
                            </p>
                            <p className="mt-1 text-xs text-slate-600 dark:text-slate-300">
                                NGN · {bill.payment_terms_days} day terms
                            </p>
                        </div>
                    </div>
                </div>

                {page.props.flash?.success && (
                    <Alert className="border-emerald-300 bg-emerald-50 text-emerald-950 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-100">
                        <CheckCircle2 />
                        <AlertTitle>Success</AlertTitle>
                        <AlertDescription>
                            {page.props.flash.success}
                        </AlertDescription>
                    </Alert>
                )}
                {page.props.errors.error && (
                    <Alert variant="destructive">
                        <AlertTriangle />
                        <AlertTitle>Action not completed</AlertTitle>
                        <AlertDescription>
                            {page.props.errors.error}
                        </AlertDescription>
                    </Alert>
                )}
                {terminalReason && (
                    <Alert
                        variant={
                            bill.status === 'disputed'
                                ? 'destructive'
                                : 'default'
                        }
                    >
                        <FileText />
                        <AlertTitle>
                            {bill.status === 'disputed'
                                ? 'Dispute reason'
                                : 'Cancellation reason'}
                        </AlertTitle>
                        <AlertDescription>{terminalReason}</AlertDescription>
                    </Alert>
                )}

                <Card>
                    <CardContent className="space-y-5">
                        <LifecycleStrip status={bill.status} />
                        <div className="flex flex-wrap items-center gap-2 border-t border-slate-200 pt-4 dark:border-slate-700">
                            {bill.status === 'draft' && canManage && (
                                <Link href={edit.url(bill.id)}>
                                    <Button variant="outline">
                                        <Pencil className="size-4" /> Edit draft
                                    </Button>
                                </Link>
                            )}
                            {canSubmit && (
                                <PurchaseOrderActionButton
                                    url={submit.url(bill.id)}
                                    label={
                                        bill.status === 'disputed'
                                            ? 'Resubmit bill'
                                            : 'Submit for matching'
                                    }
                                    confirmLabel={
                                        bill.status === 'disputed'
                                            ? 'Resubmit bill'
                                            : 'Submit bill'
                                    }
                                    description="The line values become read-only. Stock bills are checked against confirmed PO-linked goods receipts before approval."
                                    variant="default"
                                    icon={Send}
                                />
                            )}
                            {canDecide && (
                                <ApproveButton
                                    billId={bill.id}
                                    tolerancePercent={matchTolerancePercent}
                                    requiresOverride={
                                        bill.variance_status === 'variance'
                                    }
                                />
                            )}
                            {canPost && (
                                <PurchaseOrderActionButton
                                    url={post.url(bill.id)}
                                    label="Post bill"
                                    confirmLabel="Post to accounting"
                                    description="Stock bills post only the variance from the GRN accrual and reuse its payables. Direct bills debit the mapped expense and VAT, then credit accounts payable."
                                    variant="default"
                                    icon={CircleDollarSign}
                                />
                            )}
                            {canDispute && (
                                <PurchaseOrderActionButton
                                    url={dispute.url(bill.id)}
                                    label="Dispute"
                                    confirmLabel="Mark as disputed"
                                    description="Record why the supplier document or match is being challenged. The maker can resubmit it after review."
                                    reasonRequired
                                    variant="destructive"
                                    icon={AlertTriangle}
                                />
                            )}
                            {canCancel && (
                                <PurchaseOrderActionButton
                                    url={cancel.url(bill.id)}
                                    label="Cancel bill"
                                    confirmLabel="Cancel supplier bill"
                                    description="Cancellation stops this unposted bill and releases its receipt allocation references. A reason is required."
                                    reasonRequired
                                    variant="destructive"
                                    icon={Ban}
                                />
                            )}
                            {canChangeDueDate && <DueDateButton bill={bill} />}
                        </div>

                        {bill.status === 'pending_match' &&
                            canApprove &&
                            approvalBlocked && (
                                <Alert className="border-amber-300 bg-amber-50 text-amber-950 dark:border-amber-700 dark:bg-amber-950/50 dark:text-amber-100">
                                    <LockKeyhole />
                                    <AlertTitle>
                                        Independent approval required
                                    </AlertTitle>
                                    <AlertDescription>
                                        {isPreparer
                                            ? 'You prepared or submitted this bill. Another administrator must approve it, even if you hold approval permission.'
                                            : 'You confirmed a goods receipt allocated to this bill. Another administrator must approve the matched invoice, including super admins.'}
                                    </AlertDescription>
                                </Alert>
                            )}
                    </CardContent>
                </Card>

                <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_340px]">
                    <div className="space-y-6">
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <ShieldCheck className="size-5 text-indigo-600 dark:text-indigo-400" />
                                    Match and amount summary
                                </CardTitle>
                                <CardDescription>
                                    {bill.bill_type === 'stock'
                                        ? 'Invoice values compared with the confirmed goods receipt accrual.'
                                        : 'Expense and VAT amounts that will be recognised on posting.'}
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                    {[
                                        ['Net subtotal', bill.subtotal],
                                        ['Recoverable VAT', bill.tax_total],
                                        [
                                            'Non-recoverable tax',
                                            bill.nonrecoverable_tax_amount,
                                        ],
                                        ['Freight', bill.freight_amount],
                                        ['Landed cost', bill.landed_cost_total],
                                        [
                                            bill.bill_type === 'stock'
                                                ? 'Matched GRN value'
                                                : 'Mapped expense purpose',
                                            bill.bill_type === 'stock'
                                                ? bill.matched_grn_amount
                                                : bill.purpose,
                                        ],
                                    ].map(([label, value]) => (
                                        <div
                                            key={label}
                                            className="rounded-lg border border-slate-200 bg-muted/40 p-4 dark:border-slate-700"
                                        >
                                            <dt className="text-xs font-bold tracking-wide text-slate-600 uppercase dark:text-slate-300">
                                                {label}
                                            </dt>
                                            <dd className="mt-2 text-base font-bold break-words text-slate-900 tabular-nums dark:text-slate-100">
                                                {label ===
                                                'Mapped expense purpose'
                                                    ? value
                                                    : formatCurrency(value)}
                                            </dd>
                                        </div>
                                    ))}
                                </dl>

                                {bill.bill_type === 'stock' && (
                                    <div className="mt-5 grid gap-3 sm:grid-cols-2">
                                        <div
                                            className={`rounded-lg border p-4 ${bill.variance_status === 'variance' ? 'border-amber-300 bg-amber-50 dark:border-amber-700 dark:bg-amber-950/40' : 'border-emerald-300 bg-emerald-50 dark:border-emerald-700 dark:bg-emerald-950/40'}`}
                                        >
                                            <p className="text-xs font-bold tracking-wide text-slate-700 uppercase dark:text-slate-200">
                                                Invoice variance
                                            </p>
                                            <p className="mt-2 text-xl font-bold text-slate-900 tabular-nums dark:text-slate-100">
                                                {formatCurrency(
                                                    bill.variance_amount,
                                                )}
                                            </p>
                                            <p className="mt-1 text-xs font-semibold text-slate-700 dark:text-slate-200">
                                                {bill.variance_status ===
                                                'variance'
                                                    ? 'Override and reason required'
                                                    : bill.variance_status ===
                                                        'within_tolerance'
                                                      ? `Within ${matchTolerancePercent}% configured tolerance`
                                                      : 'Matching not yet submitted'}
                                            </p>
                                        </div>
                                        <div className="rounded-lg border border-indigo-200 bg-indigo-50 p-4 dark:border-indigo-800 dark:bg-indigo-950/40">
                                            <p className="text-xs font-bold tracking-wide text-indigo-800 uppercase dark:text-indigo-200">
                                                Posting treatment
                                            </p>
                                            <p className="mt-2 text-sm leading-relaxed font-semibold text-indigo-950 dark:text-indigo-100">
                                                Only the invoice difference is
                                                posted. Inventory and the
                                                original GRN payable are never
                                                duplicated.
                                            </p>
                                        </div>
                                    </div>
                                )}

                                {bill.variance_override_reason && (
                                    <Alert className="mt-5 border-amber-300 bg-amber-50 text-amber-950 dark:border-amber-700 dark:bg-amber-950/50 dark:text-amber-100">
                                        <ShieldCheck />
                                        <AlertTitle>
                                            Variance override by{' '}
                                            {actorName(
                                                bill.variance_override_by,
                                            )}
                                        </AlertTitle>
                                        <AlertDescription>
                                            {bill.variance_override_reason}
                                        </AlertDescription>
                                    </Alert>
                                )}
                            </CardContent>
                        </Card>

                        <Card className="overflow-hidden">
                            <CardHeader>
                                <CardTitle>Invoice lines</CardTitle>
                                <CardDescription>
                                    Supplier values, receipt allocations and
                                    line-level match decisions.
                                </CardDescription>
                            </CardHeader>
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[880px] text-sm">
                                    <thead className="border-b-2 border-slate-200 bg-muted/60 dark:border-slate-700">
                                        <tr className="text-left text-xs font-bold tracking-wide text-slate-700 uppercase dark:text-slate-200">
                                            <th className="px-5 py-3">
                                                Description
                                            </th>
                                            <th className="px-5 py-3 text-right">
                                                Qty
                                            </th>
                                            <th className="px-5 py-3 text-right">
                                                Unit cost
                                            </th>
                                            <th className="px-5 py-3 text-right">
                                                Subtotal
                                            </th>
                                            <th className="px-5 py-3 text-right">
                                                VAT
                                            </th>
                                            <th className="px-5 py-3 text-right">
                                                Freight
                                            </th>
                                            <th className="px-5 py-3 text-right">
                                                Total
                                            </th>
                                            <th className="px-5 py-3">Match</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-200 dark:divide-slate-700">
                                        {bill.items.map((item) => {
                                            const details =
                                                item.variance_details;

                                            return (
                                                <Fragment key={item.id}>
                                                    <tr className="align-top">
                                                        <td className="px-5 py-4">
                                                            <p className="font-bold text-slate-900 dark:text-slate-100">
                                                                {
                                                                    item.description
                                                                }
                                                            </p>
                                                            <p className="mt-1 text-xs text-slate-600 dark:text-slate-300">
                                                                {item.sku ??
                                                                    item.product_name}
                                                                {item.uom
                                                                    ? ` · ${item.uom}`
                                                                    : ''}
                                                            </p>
                                                            {item.tax_rate !==
                                                                '0.0000' && (
                                                                <p className="mt-1 text-xs font-medium text-slate-600 dark:text-slate-300">
                                                                    VAT{' '}
                                                                    {
                                                                        item.tax_rate
                                                                    }
                                                                    % ·{' '}
                                                                    {item.tax_recoverable
                                                                        ? 'Recoverable'
                                                                        : 'Non-recoverable'}
                                                                </p>
                                                            )}
                                                        </td>
                                                        <td className="px-5 py-4 text-right font-semibold tabular-nums">
                                                            {item.quantity}
                                                        </td>
                                                        <td className="px-5 py-4 text-right tabular-nums">
                                                            {formatCurrency(
                                                                item.unit_cost,
                                                                4,
                                                            )}
                                                        </td>
                                                        <td className="px-5 py-4 text-right tabular-nums">
                                                            {formatCurrency(
                                                                item.line_subtotal,
                                                            )}
                                                        </td>
                                                        <td className="px-5 py-4 text-right tabular-nums">
                                                            {formatCurrency(
                                                                item.tax_amount,
                                                            )}
                                                        </td>
                                                        <td className="px-5 py-4 text-right tabular-nums">
                                                            {formatCurrency(
                                                                item.freight_amount,
                                                            )}
                                                        </td>
                                                        <td className="px-5 py-4 text-right font-bold text-slate-900 tabular-nums dark:text-slate-100">
                                                            {formatCurrency(
                                                                item.total_amount,
                                                            )}
                                                        </td>
                                                        <td className="px-5 py-4">
                                                            {item.match_status ===
                                                            null ? (
                                                                <span className="text-xs font-semibold text-slate-600 dark:text-slate-300">
                                                                    Not matched
                                                                </span>
                                                            ) : item.match_status ===
                                                              'matched' ? (
                                                                <span className="inline-flex items-center gap-1 rounded-full border border-emerald-300 bg-emerald-50 px-2 py-1 text-xs font-bold text-emerald-800 dark:border-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300">
                                                                    <CheckCircle2 className="size-3.5" />
                                                                    Matched
                                                                </span>
                                                            ) : (
                                                                <span className="inline-flex items-center gap-1 rounded-full border border-amber-300 bg-amber-50 px-2 py-1 text-xs font-bold text-amber-800 dark:border-amber-700 dark:bg-amber-950/50 dark:text-amber-300">
                                                                    <AlertTriangle className="size-3.5" />
                                                                    Variance
                                                                </span>
                                                            )}
                                                        </td>
                                                    </tr>
                                                    {item.allocations.length >
                                                        0 && (
                                                        <tr
                                                            key={`${item.id}-allocations`}
                                                            className="bg-indigo-50/40 dark:bg-indigo-950/20"
                                                        >
                                                            <td
                                                                colSpan={8}
                                                                className="px-5 py-4"
                                                            >
                                                                <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                                                                    <h3 className="text-xs font-bold tracking-wide text-indigo-800 uppercase dark:text-indigo-200">
                                                                        Goods
                                                                        receipt
                                                                        allocations
                                                                    </h3>
                                                                    {details && (
                                                                        <div className="flex flex-wrap gap-2 text-xs font-semibold">
                                                                            {[
                                                                                [
                                                                                    'Price',
                                                                                    details.price_matches,
                                                                                ],
                                                                                [
                                                                                    'VAT rate',
                                                                                    details.tax_matches,
                                                                                ],
                                                                                [
                                                                                    'VAT treatment',
                                                                                    details.recoverability_matches,
                                                                                ],
                                                                            ].map(
                                                                                ([
                                                                                    label,
                                                                                    matches,
                                                                                ]) => (
                                                                                    <span
                                                                                        key={String(
                                                                                            label,
                                                                                        )}
                                                                                        className={
                                                                                            matches
                                                                                                ? 'text-emerald-700 dark:text-emerald-400'
                                                                                                : 'text-amber-800 dark:text-amber-300'
                                                                                        }
                                                                                    >
                                                                                        {matches
                                                                                            ? '✓'
                                                                                            : '!'}{' '}
                                                                                        {
                                                                                            label
                                                                                        }
                                                                                    </span>
                                                                                ),
                                                                            )}
                                                                        </div>
                                                                    )}
                                                                </div>
                                                                <div className="overflow-x-auto rounded-lg border border-indigo-200 bg-white dark:border-indigo-800 dark:bg-slate-950">
                                                                    <table className="w-full min-w-[760px] text-xs">
                                                                        <thead className="border-b border-indigo-200 bg-indigo-50 dark:border-indigo-800 dark:bg-indigo-950/60">
                                                                            <tr className="text-left font-bold text-indigo-900 dark:text-indigo-100">
                                                                                <th className="px-3 py-2">
                                                                                    GRN
                                                                                    /
                                                                                    PO
                                                                                </th>
                                                                                <th className="px-3 py-2">
                                                                                    Received
                                                                                </th>
                                                                                <th className="px-3 py-2">
                                                                                    Confirmed
                                                                                    by
                                                                                </th>
                                                                                <th className="px-3 py-2 text-right">
                                                                                    Qty
                                                                                </th>
                                                                                <th className="px-3 py-2 text-right">
                                                                                    GRN
                                                                                    unit
                                                                                    cost
                                                                                </th>
                                                                                <th className="px-3 py-2 text-right">
                                                                                    Matched
                                                                                    value
                                                                                </th>
                                                                            </tr>
                                                                        </thead>
                                                                        <tbody className="divide-y divide-indigo-100 dark:divide-indigo-900">
                                                                            {item.allocations.map(
                                                                                (
                                                                                    allocation,
                                                                                ) => (
                                                                                    <tr
                                                                                        key={
                                                                                            allocation.id
                                                                                        }
                                                                                    >
                                                                                        <td className="px-3 py-2">
                                                                                            <span className="font-bold">
                                                                                                {
                                                                                                    allocation.grn_number
                                                                                                }
                                                                                            </span>
                                                                                            <span className="ml-2 text-slate-600 dark:text-slate-300">
                                                                                                {allocation.po_number ??
                                                                                                    'No PO'}
                                                                                            </span>
                                                                                        </td>
                                                                                        <td className="px-3 py-2">
                                                                                            {formatDate(
                                                                                                allocation.received_date,
                                                                                            )}
                                                                                        </td>
                                                                                        <td className="px-3 py-2">
                                                                                            {actorName(
                                                                                                allocation.confirmed_by_id,
                                                                                            )}
                                                                                        </td>
                                                                                        <td className="px-3 py-2 text-right font-semibold tabular-nums">
                                                                                            {
                                                                                                allocation.allocated_quantity
                                                                                            }
                                                                                        </td>
                                                                                        <td className="px-3 py-2 text-right tabular-nums">
                                                                                            {formatCurrency(
                                                                                                allocation.unit_cost,
                                                                                                4,
                                                                                            )}
                                                                                        </td>
                                                                                        <td className="px-3 py-2 text-right font-semibold tabular-nums">
                                                                                            {formatCurrency(
                                                                                                allocation.matched_amount,
                                                                                            )}
                                                                                        </td>
                                                                                    </tr>
                                                                                ),
                                                                            )}
                                                                        </tbody>
                                                                    </table>
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    )}
                                                </Fragment>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                        </Card>
                    </div>

                    <div className="space-y-6">
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <FileLock2 className="size-5 text-indigo-600 dark:text-indigo-400" />
                                    Private attachments
                                </CardTitle>
                                <CardDescription>
                                    Access is restricted to authorised
                                    accounting users.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-5">
                                {canManage &&
                                    bill.status !== 'paid' &&
                                    bill.status !== 'cancelled' && (
                                        <AttachmentUpload
                                            url={attach.url(bill.id)}
                                            maxKb={attachmentLimits.max_kb}
                                            mimes={attachmentLimits.mimes}
                                        />
                                    )}
                                {bill.attachments.length === 0 ? (
                                    <div className="rounded-lg border border-dashed border-slate-300 px-4 py-6 text-center dark:border-slate-600">
                                        <Paperclip className="mx-auto size-5 text-slate-500 dark:text-slate-400" />
                                        <p className="mt-2 text-sm font-semibold text-slate-700 dark:text-slate-200">
                                            No documents attached
                                        </p>
                                    </div>
                                ) : (
                                    <ul className="space-y-2">
                                        {bill.attachments.map((attachment) => (
                                            <li
                                                key={attachment.id}
                                                className="flex items-center gap-3 rounded-lg border border-slate-200 p-3 dark:border-slate-700"
                                            >
                                                <div className="rounded-md bg-indigo-50 p-2 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300">
                                                    <FileText className="size-4" />
                                                </div>
                                                <div className="min-w-0 flex-1">
                                                    <a
                                                        href={
                                                            attachment.download_url
                                                        }
                                                        className="block truncate text-sm font-bold text-indigo-700 hover:underline dark:text-indigo-300"
                                                    >
                                                        {
                                                            attachment.original_name
                                                        }
                                                    </a>
                                                    <p className="mt-1 text-xs text-slate-600 dark:text-slate-300">
                                                        {formatFileSize(
                                                            attachment.size,
                                                        )}{' '}
                                                        ·{' '}
                                                        {attachment.uploader_name ??
                                                            'Uploader unavailable'}
                                                    </p>
                                                </div>
                                                <a
                                                    href={
                                                        attachment.download_url
                                                    }
                                                    aria-label={`Download ${attachment.original_name}`}
                                                    className="rounded-md p-2 text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800"
                                                >
                                                    <Download className="size-4" />
                                                </a>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Approval record</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <dl className="space-y-4 text-sm">
                                    {[
                                        [
                                            'Prepared by',
                                            actorName(bill.prepared_by),
                                        ],
                                        [
                                            'Submitted by',
                                            actorName(bill.submitted_by),
                                        ],
                                        [
                                            'Approved by',
                                            actorName(bill.approved_by),
                                        ],
                                        [
                                            'Posted by',
                                            actorName(bill.posted_by),
                                        ],
                                    ].map(([label, value]) => (
                                        <div
                                            key={label}
                                            className="flex items-start justify-between gap-4"
                                        >
                                            <dt className="text-slate-600 dark:text-slate-300">
                                                {label}
                                            </dt>
                                            <dd className="text-right font-semibold text-slate-900 dark:text-slate-100">
                                                {value}
                                            </dd>
                                        </div>
                                    ))}
                                </dl>
                                <div className="mt-4 rounded-lg border border-slate-200 bg-muted/50 p-3 text-xs leading-relaxed text-slate-700 dark:border-slate-700 dark:text-slate-200">
                                    The preparer cannot approve. A goods receipt
                                    confirmer cannot approve a matched stock
                                    invoice, including super administrators.
                                </div>
                            </CardContent>
                        </Card>

                        {bill.payable_allocations.length > 0 && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>Payable allocations</CardTitle>
                                    <CardDescription>
                                        Existing GRN payables reused for stock
                                        bills.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-3">
                                    {bill.payable_allocations.map(
                                        (allocation) => (
                                            <div
                                                key={allocation.id}
                                                className="rounded-lg border border-slate-200 p-3 dark:border-slate-700"
                                            >
                                                <div className="flex items-center justify-between gap-3">
                                                    <p className="font-mono text-sm font-bold text-slate-900 dark:text-slate-100">
                                                        {allocation.payable
                                                            ?.document_number ??
                                                            'Payable'}
                                                    </p>
                                                    <span className="rounded-full bg-muted px-2 py-1 text-xs font-bold text-slate-700 dark:text-slate-200">
                                                        {allocation.payable
                                                            ?.status ?? '—'}
                                                    </span>
                                                </div>
                                                <dl className="mt-3 space-y-2 text-xs">
                                                    {[
                                                        [
                                                            'Matched',
                                                            allocation.matched_amount,
                                                        ],
                                                        [
                                                            'Invoice share',
                                                            allocation.allocated_amount,
                                                        ],
                                                        [
                                                            'Adjustment',
                                                            allocation.variance_amount,
                                                        ],
                                                        [
                                                            'Outstanding',
                                                            allocation.payable
                                                                ?.outstanding_amount ??
                                                                null,
                                                        ],
                                                    ].map(([label, value]) => (
                                                        <div
                                                            key={label}
                                                            className="flex justify-between gap-3"
                                                        >
                                                            <dt className="text-slate-600 dark:text-slate-300">
                                                                {label}
                                                            </dt>
                                                            <dd className="font-semibold text-slate-900 tabular-nums dark:text-slate-100">
                                                                {value === null
                                                                    ? '—'
                                                                    : formatCurrency(
                                                                          value,
                                                                      )}
                                                            </dd>
                                                        </div>
                                                    ))}
                                                </dl>
                                            </div>
                                        ),
                                    )}
                                </CardContent>
                            </Card>
                        )}

                        {bill.notes && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>Document notes</CardTitle>
                                </CardHeader>
                                <CardContent className="text-sm leading-relaxed whitespace-pre-wrap text-slate-700 dark:text-slate-200">
                                    {bill.notes}
                                </CardContent>
                            </Card>
                        )}
                    </div>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <History className="size-5 text-indigo-600 dark:text-indigo-400" />
                            Audit history
                        </CardTitle>
                        <CardDescription>
                            Bill creation, matching, decisions and document
                            changes.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {activities.length === 0 ? (
                            <p className="text-sm text-slate-600 dark:text-slate-300">
                                No activity recorded yet.
                            </p>
                        ) : (
                            <ol className="space-y-5">
                                {activities.map((activity) => {
                                    const reason =
                                        typeof activity.new_values?.reason ===
                                        'string'
                                            ? activity.new_values.reason
                                            : null;

                                    return (
                                        <li
                                            key={activity.id}
                                            className="relative flex gap-4"
                                        >
                                            <div className="flex flex-col items-center">
                                                <span className="flex size-8 shrink-0 items-center justify-center rounded-full border border-indigo-200 bg-indigo-50 text-indigo-700 dark:border-indigo-800 dark:bg-indigo-950/50 dark:text-indigo-300">
                                                    <History className="size-4" />
                                                </span>
                                                <span className="mt-1 w-px flex-1 bg-slate-200 last:hidden dark:bg-slate-700" />
                                            </div>
                                            <div className="pb-2">
                                                <p className="text-sm font-bold text-slate-900 dark:text-slate-100">
                                                    {ACTION_LABELS[
                                                        activity.action
                                                    ] ?? activity.action}
                                                </p>
                                                <p className="mt-1 text-xs text-slate-600 dark:text-slate-300">
                                                    {activity.actor
                                                        ? `${activity.actor.first_name} ${activity.actor.last_name}`
                                                        : actorName(
                                                              activity.actor_id,
                                                          )}{' '}
                                                    ·{' '}
                                                    {formatDateTime(
                                                        activity.occurred_at,
                                                    )}
                                                </p>
                                                {reason && (
                                                    <p className="mt-2 rounded-lg bg-muted px-3 py-2 text-sm text-slate-700 dark:text-slate-200">
                                                        {reason}
                                                    </p>
                                                )}
                                            </div>
                                        </li>
                                    );
                                })}
                            </ol>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

ShowBill.layout = (page: any) => (
    <AdminLayout title="Supplier Bill">{page}</AdminLayout>
);
