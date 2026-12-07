import { Head, Link, router, useForm } from '@inertiajs/react';
import { Plus, Search, ShieldCheck, UsersRound } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AdminLayout from '@/layouts/AdminLayout';
import { create, edit, index, show } from '@/routes/admin/users';

type AdminUser = {
    id: string;
    name: string;
    email: string;
    phone: string | null;
    status: string;
    is_protected: boolean;
    roles: { id: string; label: string }[];
};

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

interface Props {
    users: {
        data: AdminUser[];
        links: PaginationLink[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filters: {
        search: string;
        status: string;
    };
    summary: {
        total: number;
        active: number;
        suspended: number;
    };
}

function statusStyle(status: string): string {
    switch (status) {
        case 'active':
            return 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300';
        case 'suspended':
            return 'border-red-200 bg-red-50 text-red-800 dark:border-red-800 dark:bg-red-950/60 dark:text-red-300';
        case 'pending':
            return 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-200';
        default:
            return 'border-border bg-muted text-foreground';
    }
}

function paginationLabel(label: string): string {
    return label.replace(/&laquo;/g, '←').replace(/&raquo;/g, '→');
}

export default function AdminUsersIndex({ users, filters, summary }: Props) {
    const form = useForm({
        search: filters.search,
        status: filters.status,
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        const query: Record<string, string> = {};

        if (form.data.search.trim()) {
            query.search = form.data.search.trim();
        }

        if (form.data.status) {
            query.status = form.data.status;
        }

        router.get(index.url(), query, {
            preserveScroll: true,
            preserveState: true,
            replace: true,
        });
    }

    return (
        <>
            <Head title="User management" />
            <div className="mx-auto w-full max-w-6xl space-y-8">
                <header className="flex flex-col gap-5 border-b border-border pb-6 sm:flex-row sm:items-end sm:justify-between">
                    <div className="space-y-2">
                        <p className="flex items-center gap-2 text-xs font-semibold tracking-[0.16em] text-primary uppercase">
                            <ShieldCheck className="size-4" aria-hidden="true" />
                            Administration
                        </p>
                        <h1 className="text-2xl font-bold tracking-tight text-foreground sm:text-3xl">
                            User management
                        </h1>
                        <p className="max-w-2xl text-sm leading-relaxed text-muted-foreground">
                            Manage administrator accounts, roles, and sign-in
                            access.
                        </p>
                    </div>
                    <Button asChild size="lg">
                        <Link href={create.url()}>
                            <Plus aria-hidden="true" />
                            Add admin
                        </Link>
                    </Button>
                </header>

                <section
                    aria-label="Admin account summary"
                    className="grid gap-4 sm:grid-cols-3"
                >
                    <Card className="border-border bg-card">
                        <CardContent className="flex items-center justify-between gap-4 py-5">
                            <div className="space-y-1">
                                <p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                    Total accounts
                                </p>
                                <p className="text-2xl font-bold tabular-nums text-foreground">
                                    {summary.total}
                                </p>
                            </div>
                            <UsersRound
                                className="size-5 text-primary"
                                aria-hidden="true"
                            />
                        </CardContent>
                    </Card>
                    <Card className="border-border bg-card">
                        <CardContent className="flex items-center justify-between gap-4 py-5">
                            <div className="space-y-1">
                                <p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                    Active
                                </p>
                                <p className="text-2xl font-bold tabular-nums text-foreground">
                                    {summary.active}
                                </p>
                            </div>
                            <span
                                className="size-3 rounded-full bg-emerald-600 dark:bg-emerald-500"
                                aria-hidden="true"
                            />
                        </CardContent>
                    </Card>
                    <Card className="border-border bg-card">
                        <CardContent className="flex items-center justify-between gap-4 py-5">
                            <div className="space-y-1">
                                <p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                    Suspended
                                </p>
                                <p className="text-2xl font-bold tabular-nums text-foreground">
                                    {summary.suspended}
                                </p>
                            </div>
                            <span
                                className="size-3 rounded-full bg-red-600 dark:bg-red-500"
                                aria-hidden="true"
                            />
                        </CardContent>
                    </Card>
                </section>

                <Card className="overflow-hidden border-border bg-card">
                    <div className="border-b border-border p-5 sm:p-6">
                        <form
                            onSubmit={submit}
                            className="grid gap-4 sm:grid-cols-[minmax(0,1fr)_12rem_auto_auto] sm:items-end"
                        >
                            <div className="space-y-2">
                                <Label htmlFor="search-users">
                                    Search accounts
                                </Label>
                                <div className="relative">
                                    <Search
                                        className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    <Input
                                        id="search-users"
                                        value={form.data.search}
                                        onChange={(event) =>
                                            form.setData(
                                                'search',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="Name or email"
                                        className="pl-9"
                                    />
                                </div>
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="status-filter">Status</Label>
                                <select
                                    id="status-filter"
                                    value={form.data.status}
                                    onChange={(event) =>
                                        form.setData(
                                            'status',
                                            event.target.value,
                                        )
                                    }
                                    className="border-input bg-background text-foreground focus-visible:ring-ring h-10 w-full rounded-md border px-3 text-sm outline-none focus-visible:ring-2 focus-visible:ring-offset-2"
                                >
                                    <option value="">All statuses</option>
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                    <option value="pending">Pending</option>
                                    <option value="suspended">Suspended</option>
                                </select>
                            </div>
                            <Button
                                type="submit"
                                variant="outline"
                                className="min-h-10"
                                disabled={form.processing}
                            >
                                Apply filters
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                className="min-h-10"
                                onClick={() => {
                                    form.setData({ search: '', status: '' });
                                    router.get(index.url(), {}, {
                                        preserveScroll: true,
                                        replace: true,
                                    });
                                }}
                            >
                                Clear
                            </Button>
                        </form>
                    </div>

                    {users.data.length === 0 ? (
                        <div className="flex flex-col items-center gap-3 px-6 py-16 text-center">
                            <span className="grid size-12 place-items-center rounded-xl bg-primary/10 text-primary">
                                <UsersRound
                                    className="size-6"
                                    aria-hidden="true"
                                />
                            </span>
                            <div className="space-y-1">
                                <h2 className="text-base font-semibold text-foreground">
                                    No admin accounts found
                                </h2>
                                <p className="max-w-md text-sm leading-relaxed text-muted-foreground">
                                    {filters.search || filters.status
                                        ? 'Try another search or clear the current filters.'
                                        : 'Create the first administrator account to give your team secure access.'}
                                </p>
                            </div>
                            {!filters.search && !filters.status && (
                                <Button asChild variant="outline">
                                    <Link href={create.url()}>
                                        Add admin account
                                    </Link>
                                </Button>
                            )}
                        </div>
                    ) : (
                        <>
                            <Table>
                                <TableHeader>
                                    <TableRow className="hover:bg-transparent">
                                        <TableHead className="h-12 px-5 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                            Administrator
                                        </TableHead>
                                        <TableHead className="h-12 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                            Roles
                                        </TableHead>
                                        <TableHead className="h-12 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                            Status
                                        </TableHead>
                                        <TableHead className="h-12 pr-5 text-right text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                            Actions
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {users.data.map((user) => (
                                        <TableRow
                                            key={user.id}
                                            className="h-16"
                                        >
                                            <TableCell className="px-5">
                                                <Link
                                                    href={show.url(user.id)}
                                                    className="font-semibold text-foreground underline-offset-4 hover:text-primary hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                                >
                                                    {user.name}
                                                </Link>
                                                <p className="mt-1 text-sm text-muted-foreground">
                                                    {user.email}
                                                </p>
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex flex-wrap gap-1.5">
                                                    {user.roles.length > 0 ? (
                                                        user.roles.map(
                                                            (role) => (
                                                                <span
                                                                    key={
                                                                        role.id
                                                                    }
                                                                    className="rounded-md border border-primary/30 bg-primary/10 px-2 py-1 text-xs font-semibold text-primary"
                                                                >
                                                                    {role.label}
                                                                </span>
                                                            ),
                                                        )
                                                    ) : (
                                                        <span className="text-sm text-muted-foreground">
                                                            No roles
                                                        </span>
                                                    )}
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                <span
                                                    className={`inline-flex items-center gap-2 rounded-full border px-3 py-1 text-xs font-semibold capitalize ${statusStyle(user.status)}`}
                                                >
                                                    <span
                                                        aria-hidden="true"
                                                        className="size-2 rounded-full bg-current"
                                                    />
                                                    {user.status}
                                                </span>
                                            </TableCell>
                                            <TableCell className="pr-5 text-right">
                                                <div className="inline-flex items-center gap-1">
                                                    <Button
                                                        asChild
                                                        size="sm"
                                                        variant="ghost"
                                                        className="min-h-10"
                                                    >
                                                        <Link
                                                            href={show.url(
                                                                user.id,
                                                            )}
                                                        >
                                                            View
                                                        </Link>
                                                    </Button>
                                                    {!user.is_protected && (
                                                        <Button
                                                            asChild
                                                            size="sm"
                                                            variant="outline"
                                                            className="min-h-10"
                                                        >
                                                            <Link
                                                                href={edit.url(
                                                                    user.id,
                                                                )}
                                                            >
                                                                Edit
                                                            </Link>
                                                        </Button>
                                                    )}
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>

                            <div className="flex flex-col gap-3 border-t border-border px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                                <p className="text-sm text-muted-foreground">
                                    Showing{' '}
                                    <span className="font-semibold tabular-nums text-foreground">
                                        {users.from ?? 0}–{users.to ?? 0}
                                    </span>{' '}
                                    of{' '}
                                    <span className="font-semibold tabular-nums text-foreground">
                                        {users.total}
                                    </span>{' '}
                                    accounts
                                </p>
                                <nav
                                    aria-label="Admin user pages"
                                    className="flex flex-wrap gap-1"
                                >
                                    {users.links.map((link, position) => (
                                        <span key={`${link.label}-${position}`}>
                                            {link.url ? (
                                                <Link
                                                    href={link.url}
                                                    preserveScroll
                                                    aria-current={
                                                        link.active
                                                            ? 'page'
                                                            : undefined
                                                    }
                                                    className={`inline-flex min-h-10 min-w-10 items-center justify-center rounded-md border px-3 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none ${
                                                        link.active
                                                            ? 'border-primary bg-primary text-primary-foreground'
                                                            : 'border-border bg-background text-foreground hover:bg-muted'
                                                    }`}
                                                >
                                                    {paginationLabel(link.label)}
                                                </Link>
                                            ) : (
                                                <span
                                                    aria-disabled="true"
                                                    className="inline-flex min-h-10 min-w-10 items-center justify-center rounded-md border border-border bg-muted px-3 text-sm font-medium text-muted-foreground"
                                                >
                                                    {paginationLabel(
                                                        link.label,
                                                    )}
                                                </span>
                                            )}
                                        </span>
                                    ))}
                                </nav>
                            </div>
                        </>
                    )}
                </Card>
            </div>
        </>
    );
}

AdminUsersIndex.layout = (page: ReactNode) => (
    <AdminLayout title="User management">{page}</AdminLayout>
);
