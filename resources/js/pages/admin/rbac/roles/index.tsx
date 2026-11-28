import { Head, Link } from '@inertiajs/react';
import { Pencil, Plus } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AdminLayout from '@/layouts/AdminLayout';

interface Role {
    id: string;
    name: string;
    label: string;
    guard: string;
    description: string | null;
    is_system: boolean;
    users_count: number;
    permissions: { id: string; name: string }[];
}

export default function RolesIndex({ roles }: { roles: Role[] }) {
    return (
        <>
            <Head title="Roles — Admin" />

            <div className="mb-6 flex items-center justify-between">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Roles</h1>
                    <p className="text-sm text-muted-foreground">
                        Roles bundle capabilities for admin and portal guards.
                    </p>
                </div>
                <Link href="/admin/rbac/roles/create">
                    <Button>
                        <Plus className="mr-2 h-4 w-4" /> New Role
                    </Button>
                </Link>
            </div>

            <div className="overflow-hidden rounded-xl border border-gray-100 bg-white shadow-sm">
                <table className="w-full border-collapse text-left">
                    <thead className="bg-surface-container border-b text-sm text-secondary">
                        <tr>
                            <th className="p-4">Role</th>
                            <th className="p-4">Guard</th>
                            <th className="p-4">Capabilities</th>
                            <th className="p-4">Members</th>
                            <th className="p-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        {roles.length === 0 ? (
                            <tr>
                                <td
                                    colSpan={5}
                                    className="p-6 text-center text-secondary"
                                >
                                    No roles defined yet.
                                </td>
                            </tr>
                        ) : (
                            roles.map((role) => (
                                <tr
                                    key={role.id}
                                    className="hover:bg-surface-container/50 border-b"
                                >
                                    <td className="p-4">
                                        <div className="flex items-center gap-2">
                                            <span className="font-medium">
                                                {role.label}
                                            </span>
                                            {role.is_system ? (
                                                <Badge>System</Badge>
                                            ) : null}
                                        </div>
                                        <p className="font-mono text-xs text-muted-foreground">
                                            {role.name}
                                        </p>
                                    </td>
                                    <td className="p-4 text-sm capitalize">
                                        {role.guard}
                                    </td>
                                    <td className="p-4 text-sm">
                                        {role.permissions.length}
                                    </td>
                                    <td className="p-4 text-sm">
                                        {role.users_count}
                                    </td>
                                    <td className="p-4 text-right">
                                        <Link
                                            href={`/admin/rbac/roles/${role.id}/edit`}
                                            className="inline-flex items-center text-sm font-medium text-primary hover:underline"
                                        >
                                            <Pencil className="mr-1 h-3.5 w-3.5" />{' '}
                                            Edit
                                        </Link>
                                    </td>
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </div>
        </>
    );
}

RolesIndex.layout = (page: any) => (
    <AdminLayout title="Roles & Permissions">{page}</AdminLayout>
);
