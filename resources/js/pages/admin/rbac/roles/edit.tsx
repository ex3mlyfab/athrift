import { Head, Link, useForm } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, Loader2 } from 'lucide-react';
import React from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AdminLayout from '@/layouts/AdminLayout';

interface Permission {
    id: string;
    name: string;
    label: string;
}

interface Role {
    id: string;
    name: string;
    label: string;
    guard: string;
    description: string | null;
    is_system: boolean;
    permissions: Permission[];
}

export default function EditRole({ role }: { role: Role }) {
    const { data, setData, patch, processing, errors } = useForm({
        label: role.label,
        description: role.description ?? '',
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        patch(`/admin/rbac/roles/${role.id}`);
    };

    return (
        <>
            <Head title={`Edit ${role.label} — Admin`} />

            <div className="mb-6 flex items-center justify-between">
                <Link
                    href="/admin/rbac/roles"
                    className="flex items-center text-sm text-muted-foreground hover:text-primary"
                >
                    <ArrowLeft className="mr-1 h-4 w-4" /> Back to Roles
                </Link>

                <div className="flex items-center gap-2">
                    <Badge variant="secondary" className="font-mono">
                        {role.name}
                    </Badge>
                    <Badge variant="outline">{role.guard}</Badge>
                    {role.is_system ? <Badge>System</Badge> : null}
                </div>
            </div>

            <div className="grid gap-6 lg:grid-cols-3">
                <div className="rounded-xl border border-gray-100 bg-white p-6 shadow-sm lg:col-span-2">
                    <h1 className="mb-6 text-lg font-semibold">Role details</h1>

                    {role.is_system ? (
                        <p className="mb-5 flex items-start gap-2 rounded-lg bg-amber-50 p-3 text-sm text-amber-800">
                            <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                            System roles cannot be modified. Clone the role if
                            you need a variant.
                        </p>
                    ) : null}

                    <form onSubmit={submit} className="space-y-5">
                        <div className="space-y-2">
                            <Label htmlFor="label">Display label</Label>
                            <Input
                                id="label"
                                value={data.label}
                                disabled={role.is_system}
                                onChange={(event) =>
                                    setData('label', event.target.value)
                                }
                            />
                            <InputError message={errors.label} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="description">Description</Label>
                            <Textarea
                                id="description"
                                value={data.description}
                                disabled={role.is_system}
                                onChange={(event) =>
                                    setData('description', event.target.value)
                                }
                            />
                            <InputError message={errors.description} />
                        </div>

                        <Button
                            type="submit"
                            disabled={processing || role.is_system}
                        >
                            {processing ? (
                                <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                            ) : null}
                            Save changes
                        </Button>
                    </form>
                </div>

                <div className="rounded-xl border border-gray-100 bg-white p-6 shadow-sm">
                    <h2 className="mb-4 text-sm font-semibold tracking-wide text-secondary uppercase">
                        Permissions ({role.permissions.length})
                    </h2>

                    {role.permissions.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            This role has no capabilities yet.
                        </p>
                    ) : (
                        <ul className="flex flex-wrap gap-2">
                            {role.permissions.map((permission) => (
                                <li key={permission.id}>
                                    <Badge
                                        variant="secondary"
                                        className="font-mono text-xs"
                                    >
                                        {permission.name}
                                    </Badge>
                                </li>
                            ))}
                        </ul>
                    )}

                    <p className="mt-4 text-xs text-muted-foreground">
                        Permission assignment is managed through the role sync
                        endpoint.
                    </p>
                </div>
            </div>
        </>
    );
}

EditRole.layout = (page: any) => (
    <AdminLayout title="Edit Role">{page}</AdminLayout>
);
