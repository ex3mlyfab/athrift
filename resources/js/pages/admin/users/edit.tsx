import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, ShieldCheck } from 'lucide-react';
import type { ReactNode } from 'react';
import AdminUserForm from '@/components/admin/admin-user-form';
import { Button } from '@/components/ui/button';
import AdminLayout from '@/layouts/AdminLayout';
import { index, show } from '@/routes/admin/users';

type AdminUser = {
    id: string;
    first_name: string;
    middle_name: string | null;
    last_name: string;
    email: string;
    phone: string | null;
    status: string;
    roles: { id: string; name: string; label: string }[];
};

type RoleOption = {
    id: string;
    name: string;
    label: string;
    description: string | null;
    can_assign: boolean;
};

interface Props {
    user: AdminUser;
    roles: RoleOption[];
}

export default function EditAdminUser({ user, roles }: Props) {
    return (
        <>
            <Head title={`Edit ${user.first_name} ${user.last_name}`} />
            <div className="mx-auto w-full max-w-5xl space-y-6">
                <header className="flex flex-col gap-4 border-b border-border pb-5 sm:flex-row sm:items-end sm:justify-between">
                    <div className="space-y-2">
                        <p className="flex items-center gap-2 text-xs font-semibold tracking-[0.16em] text-primary uppercase">
                            <ShieldCheck className="size-4" aria-hidden="true" />
                            Administration
                        </p>
                        <h1 className="text-2xl font-bold tracking-tight text-foreground sm:text-3xl">
                            Edit admin account
                        </h1>
                        <p className="max-w-2xl text-sm leading-relaxed text-muted-foreground">
                            Update access and account details for {user.first_name}{' '}
                            {user.last_name}.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline" className="min-h-10">
                            <Link href={show.url(user.id)}>View account</Link>
                        </Button>
                        <Button asChild variant="outline" className="min-h-10">
                            <Link href={index.url()}>
                                <ArrowLeft aria-hidden="true" />
                                All users
                            </Link>
                        </Button>
                    </div>
                </header>

                <AdminUserForm mode="edit" user={user} roles={roles} />
            </div>
        </>
    );
}

EditAdminUser.layout = (page: ReactNode) => (
    <AdminLayout title="Edit admin account">{page}</AdminLayout>
);
