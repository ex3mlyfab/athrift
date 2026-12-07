import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    CalendarDays,
    Clock3,
    Mail,
    Phone,
    ShieldCheck,
    Trash2,
    UserRound,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import AdminLayout from '@/layouts/AdminLayout';
import { destroy, edit, index } from '@/routes/admin/users';

type AdminUser = {
    id: string;
    name: string;
    first_name: string;
    middle_name: string | null;
    last_name: string;
    email: string;
    phone: string | null;
    status: string;
    requires_password_change: boolean;
    is_protected: boolean;
    roles: { id: string; name: string; label: string }[];
    last_login_at: string | null;
    created_at: string | null;
    updated_at: string | null;
};

interface Props {
    user: AdminUser;
}

function formatDate(value: string | null): string {
    if (!value) {
        return 'Not recorded';
    }

    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}

function statusStyle(status: string): string {
    switch (status) {
        case 'active':
            return 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300';
        case 'suspended':
            return 'border-red-200 bg-red-50 text-red-800 dark:border-red-800 dark:bg-red-950/60 dark:text-red-300';
        default:
            return 'border-border bg-muted text-foreground';
    }
}

export default function ShowAdminUser({ user }: Props) {
    const [deleteOpen, setDeleteOpen] = useState(false);

    function deleteUser() {
        router.delete(destroy.url(user.id), {
            onFinish: () => setDeleteOpen(false),
        });
    }

    return (
        <>
            <Head title={`${user.name} — Admin account`} />
            <div className="mx-auto w-full max-w-5xl space-y-6">
                <header className="flex flex-col gap-4 border-b border-border pb-5 sm:flex-row sm:items-end sm:justify-between">
                    <div className="space-y-2">
                        <p className="flex items-center gap-2 text-xs font-semibold tracking-[0.16em] text-primary uppercase">
                            <UserRound className="size-4" aria-hidden="true" />
                            User management
                        </p>
                        <h1 className="text-2xl font-bold tracking-tight text-foreground sm:text-3xl">
                            {user.name}
                        </h1>
                        <p className="text-sm leading-relaxed text-muted-foreground">
                            Administrator account details and access.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {!user.is_protected && (
                            <Button asChild className="min-h-10">
                                <Link href={edit.url(user.id)}>Edit account</Link>
                            </Button>
                        )}
                        <Button asChild variant="outline" className="min-h-10">
                            <Link href={index.url()}>
                                <ArrowLeft aria-hidden="true" />
                                All users
                            </Link>
                        </Button>
                    </div>
                </header>

                {user.is_protected && (
                    <div
                        role="status"
                        className="flex items-start gap-3 rounded-lg border border-emerald-300 bg-emerald-50 p-4 text-sm leading-relaxed text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200"
                    >
                        <ShieldCheck
                            className="mt-0.5 size-5 shrink-0"
                            aria-hidden="true"
                        />
                        This is the protected Super Administrator account. Its
                        role and account cannot be changed here.
                    </div>
                )}

                <div className="grid gap-6 lg:grid-cols-[1.4fr_1fr]">
                    <Card className="border-border bg-card">
                        <CardHeader>
                            <CardTitle className="text-lg font-semibold">
                                Account details
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-5">
                            <div className="flex flex-wrap items-center gap-3">
                                <span
                                    className={`inline-flex items-center gap-2 rounded-full border px-3 py-1 text-xs font-semibold capitalize ${statusStyle(user.status)}`}
                                >
                                    <span
                                        aria-hidden="true"
                                        className="size-2 rounded-full bg-current"
                                    />
                                    {user.status}
                                </span>
                                {user.requires_password_change && (
                                    <span className="inline-flex items-center gap-2 rounded-full border border-amber-200 bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-900 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-200">
                                        Password change required
                                    </span>
                                )}
                            </div>

                            <dl className="grid gap-x-6 gap-y-5 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <dt className="flex items-center gap-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                        <Mail
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        Email
                                    </dt>
                                    <dd className="break-all text-sm font-medium text-foreground">
                                        {user.email}
                                    </dd>
                                </div>
                                <div className="space-y-1">
                                    <dt className="flex items-center gap-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                        <Phone
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        Phone
                                    </dt>
                                    <dd className="text-sm font-medium text-foreground">
                                        {user.phone || 'Not provided'}
                                    </dd>
                                </div>
                            </dl>

                            <div className="space-y-3 border-t border-border pt-5">
                                <h2 className="text-sm font-semibold text-foreground">
                                    Assigned roles
                                </h2>
                                <div className="flex flex-wrap gap-2">
                                    {user.roles.length > 0 ? (
                                        user.roles.map((role) => (
                                            <span
                                                key={role.id}
                                                className="rounded-md border border-primary/30 bg-primary/10 px-3 py-1.5 text-sm font-semibold text-primary"
                                            >
                                                {role.label}
                                            </span>
                                        ))
                                    ) : (
                                        <p className="text-sm text-muted-foreground">
                                            No roles assigned.
                                        </p>
                                    )}
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="border-border bg-card">
                        <CardHeader>
                            <CardTitle className="text-lg font-semibold">
                                Account activity
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-5">
                            <div className="flex items-start gap-3">
                                <CalendarDays
                                    className="mt-0.5 size-4 text-primary"
                                    aria-hidden="true"
                                />
                                <div className="space-y-1">
                                    <p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                        Created
                                    </p>
                                    <p className="text-sm font-medium text-foreground">
                                        {formatDate(user.created_at)}
                                    </p>
                                </div>
                            </div>
                            <div className="flex items-start gap-3">
                                <Clock3
                                    className="mt-0.5 size-4 text-primary"
                                    aria-hidden="true"
                                />
                                <div className="space-y-1">
                                    <p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                        Last sign-in
                                    </p>
                                    <p className="text-sm font-medium text-foreground">
                                        {formatDate(user.last_login_at)}
                                    </p>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {!user.is_protected && (
                    <div className="flex justify-end border-t border-border pt-5">
                        <Button
                            type="button"
                            variant="destructive"
                            className="min-h-10"
                            onClick={() => setDeleteOpen(true)}
                        >
                            <Trash2 aria-hidden="true" />
                            Delete account
                        </Button>
                    </div>
                )}
            </div>

            <Dialog open={deleteOpen} onOpenChange={setDeleteOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Delete this admin account?</DialogTitle>
                        <DialogDescription>
                            {user.name} will no longer be able to sign in. The
                            account will be soft-deleted so existing records and
                            audit history remain intact.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-10"
                            onClick={() => setDeleteOpen(false)}
                        >
                            Keep account
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            className="min-h-10"
                            onClick={deleteUser}
                        >
                            Delete account
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

ShowAdminUser.layout = (page: ReactNode) => (
    <AdminLayout title="Admin account">{page}</AdminLayout>
);
