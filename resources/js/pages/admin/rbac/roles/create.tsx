import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Loader2 } from 'lucide-react';
import React from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import AdminLayout from '@/layouts/AdminLayout';

export default function CreateRole() {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        label: '',
        guard: 'admin',
        description: '',
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        post('/admin/rbac/roles');
    };

    return (
        <>
            <Head title="Create Role — Admin" />

            <div className="mb-6">
                <Link
                    href="/admin/rbac/roles"
                    className="flex items-center text-sm text-muted-foreground hover:text-primary"
                >
                    <ArrowLeft className="mr-1 h-4 w-4" /> Back to Roles
                </Link>
            </div>

            <div className="mx-auto max-w-2xl rounded-xl border border-gray-100 bg-white p-6 shadow-sm">
                <h1 className="mb-6 text-lg font-semibold">Create Role</h1>

                <form onSubmit={submit} className="space-y-5">
                    <div className="space-y-2">
                        <Label htmlFor="name">Machine name</Label>
                        <Input
                            id="name"
                            value={data.name}
                            onChange={(event) =>
                                setData('name', event.target.value)
                            }
                            placeholder="loan_officer"
                        />
                        <p className="text-xs text-muted-foreground">
                            Lowercase letters and underscores only.
                        </p>
                        <InputError message={errors.name} />
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="label">Display label</Label>
                        <Input
                            id="label"
                            value={data.label}
                            onChange={(event) =>
                                setData('label', event.target.value)
                            }
                            placeholder="Loan Officer"
                        />
                        <InputError message={errors.label} />
                    </div>

                    <div className="space-y-2">
                        <Label>Guard</Label>
                        <Select
                            value={data.guard}
                            onValueChange={(value) => setData('guard', value)}
                        >
                            <SelectTrigger>
                                <SelectValue placeholder="Select guard" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="admin">Admin</SelectItem>
                                <SelectItem value="portal">Portal</SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError message={errors.guard} />
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="description">Description</Label>
                        <Textarea
                            id="description"
                            value={data.description}
                            onChange={(event) =>
                                setData('description', event.target.value)
                            }
                            placeholder="What this role is allowed to do."
                        />
                        <InputError message={errors.description} />
                    </div>

                    <Button type="submit" disabled={processing}>
                        {processing ? (
                            <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                        ) : null}
                        Create Role
                    </Button>
                </form>
            </div>
        </>
    );
}

CreateRole.layout = (page: any) => (
    <AdminLayout title="Create Role">{page}</AdminLayout>
);
