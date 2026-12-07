import { Head, Link, useForm } from '@inertiajs/react';
import { Download, Search, ShieldCheck } from 'lucide-react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AdminLayout from '@/layouts/AdminLayout';
import { exportMethod as exportAudit, index } from '@/routes/admin/audit';

interface AuditLog {
    id: string;
    action: string;
    actor_type: 'admin' | 'member' | 'system';
    actor_name: string | null;
    subject_type: string | null;
    subject_id: string | null;
    old_values: Record<string, unknown> | null;
    new_values: Record<string, unknown> | null;
    metadata: Record<string, unknown> | null;
    occurred_at: string | null;
}

interface PaginatorLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface Filters {
    search: string;
    module: string;
    actor_type: string;
    from: string;
    to: string;
}

interface Props {
    logs: {
        data: AuditLog[];
        current_page: number;
        last_page: number;
        from: number | null;
        to: number | null;
        total: number;
        links: PaginatorLink[];
    };
    filters: Filters;
    canExport: boolean;
}

const actorStyles: Record<AuditLog['actor_type'], string> = {
    admin: 'border-indigo-200 bg-indigo-50 text-indigo-800 dark:border-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-300',
    member: 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300',
    system: 'border-slate-300 bg-slate-100 text-slate-700 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200',
};

const formatAction = (action: string) =>
    action
        .split('.')
        .map((part) =>
            part
                .replaceAll('_', ' ')
                .replace(/\b\w/g, (letter) => letter.toUpperCase()),
        )
        .join(' · ');

const formatDate = (value: string | null) =>
    value
        ? new Intl.DateTimeFormat('en-NG', {
              dateStyle: 'medium',
              timeStyle: 'short',
          }).format(new Date(value))
        : '—';

function JsonValue({ value }: { value: Record<string, unknown> | null }) {
    if (value === null || Object.keys(value).length === 0) {
        return (
            <p className="text-sm text-muted-foreground">No values recorded.</p>
        );
    }

    return (
        <pre className="max-h-64 overflow-auto rounded-md border border-border bg-muted p-3 text-xs leading-relaxed whitespace-pre-wrap text-foreground">
            {JSON.stringify(value, null, 2)}
        </pre>
    );
}

export default function AuditLogIndex({
    logs,
    filters: initialFilters,
    canExport,
}: Props) {
    const { data, setData, get, errors } = useForm<Filters>({
        ...initialFilters,
    });

    const applyFilters = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        get(index.url(), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    return (
        <>
            <Head title="Audit log — Administration" />
            <div className="space-y-6">
                <header className="flex flex-wrap items-start justify-between gap-4">
                    <div className="flex items-start gap-4">
                        <div className="mt-1 flex size-11 shrink-0 items-center justify-center rounded-lg bg-primary text-primary-foreground">
                            <ShieldCheck
                                className="size-5"
                                aria-hidden="true"
                            />
                        </div>
                        <div>
                            <p className="text-xs font-bold tracking-wide text-primary uppercase">
                                Administration · Control
                            </p>
                            <h1 className="mt-1 text-2xl font-bold tracking-tight text-foreground sm:text-3xl">
                                Audit log
                            </h1>
                            <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                                Review who changed what and when across
                                cooperative operations.
                            </p>
                        </div>
                    </div>
                    {canExport && (
                        <Button
                            asChild
                            variant="outline"
                            size="lg"
                            className="min-h-10 font-semibold"
                        >
                            <a
                                href={exportAudit.url({
                                    query: {
                                        search: data.search,
                                        module: data.module,
                                        actor_type: data.actor_type,
                                        from: data.from,
                                        to: data.to,
                                    },
                                })}
                            >
                                <Download aria-hidden="true" />
                                Export CSV
                            </a>
                        </Button>
                    )}
                </header>

                <Card>
                    <CardContent className="pt-6">
                        <form
                            onSubmit={applyFilters}
                            className="grid items-end gap-4 sm:grid-cols-2 xl:grid-cols-[minmax(220px,1.5fr)_minmax(150px,1fr)_160px_160px_160px_auto]"
                        >
                            <div className="space-y-2">
                                <Label htmlFor="audit-search">
                                    Actor, action, or record
                                </Label>
                                <div className="relative">
                                    <Search
                                        className="absolute top-3 left-3 size-4 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    <Input
                                        id="audit-search"
                                        className="pl-9"
                                        value={data.search}
                                        onChange={(event) =>
                                            setData(
                                                'search',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="Name, action, or record ID"
                                        maxLength={120}
                                    />
                                </div>
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="audit-module">Module</Label>
                                <Input
                                    id="audit-module"
                                    value={data.module}
                                    onChange={(event) =>
                                        setData('module', event.target.value)
                                    }
                                    placeholder="e.g. loans"
                                    maxLength={40}
                                />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="audit-actor-type">
                                    Actor type
                                </Label>
                                <Select
                                    value={data.actor_type || 'all'}
                                    onValueChange={(value) =>
                                        setData(
                                            'actor_type',
                                            value === 'all' ? '' : value,
                                        )
                                    }
                                >
                                    <SelectTrigger id="audit-actor-type">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All actors
                                        </SelectItem>
                                        <SelectItem value="admin">
                                            Admin
                                        </SelectItem>
                                        <SelectItem value="member">
                                            Member
                                        </SelectItem>
                                        <SelectItem value="system">
                                            System
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="audit-from">From</Label>
                                <Input
                                    id="audit-from"
                                    type="date"
                                    value={data.from}
                                    onChange={(event) =>
                                        setData('from', event.target.value)
                                    }
                                />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="audit-to">To</Label>
                                <Input
                                    id="audit-to"
                                    type="date"
                                    value={data.to}
                                    onChange={(event) =>
                                        setData('to', event.target.value)
                                    }
                                />
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    type="submit"
                                    size="lg"
                                    className="min-h-10 font-semibold"
                                >
                                    <Search aria-hidden="true" />
                                    Filter
                                </Button>
                                <Button
                                    asChild
                                    size="lg"
                                    variant="outline"
                                    className="min-h-10"
                                >
                                    <Link href={index.url()}>Clear</Link>
                                </Button>
                            </div>
                            {Object.keys(errors).length > 0 && (
                                <p
                                    role="alert"
                                    className="text-sm font-semibold text-red-700 sm:col-span-2 xl:col-span-6 dark:text-red-400"
                                >
                                    {Object.values(errors).join(' ')}
                                </p>
                            )}
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardContent className="space-y-4 pt-6">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 className="text-lg font-semibold text-foreground">
                                    Recorded activity
                                </h2>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {logs.total.toLocaleString('en-NG')} events
                                    {logs.from !== null && logs.to !== null
                                        ? ` · showing ${logs.from}–${logs.to}`
                                        : ''}
                                </p>
                            </div>
                            <span className="rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-xs font-semibold tracking-wide text-emerald-800 uppercase dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300">
                                Append-only record
                            </span>
                        </div>

                        <Table>
                            <TableHeader>
                                <TableRow className="border-b-2 border-border hover:bg-transparent">
                                    <TableHead className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                        Occurred
                                    </TableHead>
                                    <TableHead className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                        Actor
                                    </TableHead>
                                    <TableHead className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                        Action
                                    </TableHead>
                                    <TableHead className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                        Record
                                    </TableHead>
                                    <TableHead className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                        Evidence
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {logs.data.map((log) => (
                                    <TableRow
                                        key={log.id}
                                        className="h-14 border-border hover:bg-muted/50"
                                    >
                                        <TableCell className="min-w-40 align-top text-sm leading-relaxed text-foreground">
                                            {formatDate(log.occurred_at)}
                                        </TableCell>
                                        <TableCell className="min-w-40 align-top">
                                            <div className="flex flex-col items-start gap-1">
                                                <span className="font-medium text-foreground">
                                                    {log.actor_name ??
                                                        (log.actor_type ===
                                                        'system'
                                                            ? 'System'
                                                            : 'Unavailable actor')}
                                                </span>
                                                <span
                                                    className={`rounded-full border px-2 py-0.5 text-xs font-semibold tracking-wide uppercase ${actorStyles[log.actor_type]}`}
                                                >
                                                    {log.actor_type}
                                                </span>
                                            </div>
                                        </TableCell>
                                        <TableCell className="min-w-48 align-top">
                                            <span className="font-semibold text-foreground">
                                                {formatAction(log.action)}
                                            </span>
                                            <span className="mt-1 block font-mono text-xs text-muted-foreground">
                                                {log.action}
                                            </span>
                                        </TableCell>
                                        <TableCell className="min-w-44 align-top">
                                            {log.subject_type ? (
                                                <div>
                                                    <span className="font-medium text-foreground">
                                                        {log.subject_type}
                                                    </span>
                                                    {log.subject_id && (
                                                        <code className="mt-1 block text-xs break-all text-muted-foreground">
                                                            {log.subject_id}
                                                        </code>
                                                    )}
                                                </div>
                                            ) : (
                                                <span className="text-muted-foreground">
                                                    —
                                                </span>
                                            )}
                                        </TableCell>
                                        <TableCell className="min-w-36 align-top">
                                            <details className="group">
                                                <summary className="min-h-10 cursor-pointer rounded-md px-2 py-2 font-semibold text-primary underline underline-offset-4 outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 active:scale-[0.98]">
                                                    Inspect
                                                </summary>
                                                <div className="mt-2 grid gap-4 rounded-lg border border-border bg-muted p-4 text-foreground">
                                                    <p className="font-mono text-xs break-all text-muted-foreground">
                                                        Event {log.id}
                                                    </p>
                                                    <div className="grid gap-4 md:grid-cols-2">
                                                        <section className="space-y-2">
                                                            <h3 className="text-sm font-semibold">
                                                                Before
                                                            </h3>
                                                            <JsonValue
                                                                value={
                                                                    log.old_values
                                                                }
                                                            />
                                                        </section>
                                                        <section className="space-y-2">
                                                            <h3 className="text-sm font-semibold">
                                                                After
                                                            </h3>
                                                            <JsonValue
                                                                value={
                                                                    log.new_values
                                                                }
                                                            />
                                                        </section>
                                                    </div>
                                                    <section className="space-y-2">
                                                        <h3 className="text-sm font-semibold">
                                                            Request context
                                                        </h3>
                                                        <JsonValue
                                                            value={log.metadata}
                                                        />
                                                    </section>
                                                </div>
                                            </details>
                                        </TableCell>
                                    </TableRow>
                                ))}
                                {logs.data.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={5}
                                            className="h-32 text-center text-sm text-muted-foreground"
                                        >
                                            No audit events match these filters.
                                        </TableCell>
                                    </TableRow>
                                )}
                            </TableBody>
                        </Table>

                        <nav
                            aria-label="Audit log pages"
                            className="flex flex-wrap justify-end gap-2"
                        >
                            {logs.links.map((link, position) => {
                                const label = link.label
                                    .replace('&laquo; ', '')
                                    .replace(' &raquo;', '')
                                    .replace('&hellip;', '…');

                                return link.url === null ? (
                                    <span
                                        key={`${link.label}-${position}`}
                                        className="flex min-h-10 min-w-10 items-center justify-center rounded-md px-3 text-sm text-muted-foreground"
                                    >
                                        {label}
                                    </span>
                                ) : (
                                    <Link
                                        key={`${link.label}-${position}`}
                                        href={link.url}
                                        preserveScroll
                                        className={`flex min-h-10 min-w-10 items-center justify-center rounded-md border px-3 text-sm font-semibold transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.98] ${
                                            link.active
                                                ? 'border-primary bg-primary text-primary-foreground'
                                                : 'border-border bg-card text-foreground hover:bg-accent'
                                        }`}
                                        aria-current={
                                            link.active ? 'page' : undefined
                                        }
                                    >
                                        {label}
                                    </Link>
                                );
                            })}
                        </nav>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

AuditLogIndex.layout = (page: React.ReactNode) => (
    <AdminLayout title="Audit log">{page}</AdminLayout>
);
