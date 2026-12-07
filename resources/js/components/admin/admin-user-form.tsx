import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { store, update } from '@/routes/admin/users';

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

type AdminUserFormData = {
    first_name: string;
    middle_name: string;
    last_name: string;
    email: string;
    phone: string;
    password: string;
    password_confirmation: string;
    status: string;
    role_ids: string[];
};

type Props =
    | { mode: 'create'; roles: RoleOption[] }
    | { mode: 'edit'; roles: RoleOption[]; user: AdminUser };

const fields = [
    { name: 'first_name', label: 'First name', required: true },
    { name: 'middle_name', label: 'Middle name', required: false },
    { name: 'last_name', label: 'Last name', required: true },
    { name: 'email', label: 'Email address', required: true, type: 'email' },
    { name: 'phone', label: 'Phone number', required: false, type: 'tel' },
] as const;

export default function AdminUserForm(props: Props) {
    const user = props.mode === 'edit' ? props.user : undefined;
    const form = useForm<AdminUserFormData>({
        first_name: user?.first_name ?? '',
        middle_name: user?.middle_name ?? '',
        last_name: user?.last_name ?? '',
        email: user?.email ?? '',
        phone: user?.phone ?? '',
        password: '',
        password_confirmation: '',
        status: user?.status ?? 'active',
        role_ids: user?.roles.map((role) => role.id) ?? [],
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (props.mode === 'create') {
            form.post(store.url());

            return;
        }

        form.put(update.url(props.user.id), { preserveScroll: true });
    }

    function toggleRole(roleId: string, checked: boolean | 'indeterminate') {
        form.setData(
            'role_ids',
            checked === true
                ? [...form.data.role_ids, roleId]
                : form.data.role_ids.filter((id) => id !== roleId),
        );
    }

    return (
        <form onSubmit={submit} className="space-y-6">
            <Card className="border-border bg-card">
                <CardHeader>
                    <CardTitle className="text-lg font-semibold">
                        Account details
                    </CardTitle>
                </CardHeader>
                <CardContent className="grid gap-5 sm:grid-cols-2">
                    {fields.map((field) => (
                        <div key={field.name} className="space-y-2">
                            <Label htmlFor={field.name}>
                                {field.label}
                                {field.required && (
                                    <span aria-hidden="true"> *</span>
                                )}
                            </Label>
                            <Input
                                id={field.name}
                                type={'type' in field ? field.type : 'text'}
                                required={field.required}
                                autoComplete={
                                    field.name === 'email'
                                        ? 'email'
                                        : field.name === 'phone'
                                          ? 'tel'
                                          : 'off'
                                }
                                value={form.data[field.name]}
                                aria-invalid={Boolean(form.errors[field.name])}
                                onChange={(event) =>
                                    form.setData(
                                        field.name,
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError message={form.errors[field.name]} />
                        </div>
                    ))}

                    {props.mode === 'edit' && (
                        <div className="space-y-2">
                            <Label htmlFor="status">Account status</Label>
                            <Select
                                value={form.data.status}
                                onValueChange={(value) =>
                                    form.setData('status', value)
                                }
                            >
                                <SelectTrigger id="status">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="active">Active</SelectItem>
                                    <SelectItem value="inactive">
                                        Inactive
                                    </SelectItem>
                                    <SelectItem value="suspended">
                                        Suspended
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.status} />
                        </div>
                    )}
                </CardContent>
            </Card>

            <Card className="border-border bg-card">
                <CardHeader>
                    <CardTitle className="text-lg font-semibold">
                        {props.mode === 'create'
                            ? 'Temporary password'
                            : 'Reset password'}
                    </CardTitle>
                    <p className="text-sm leading-relaxed text-muted-foreground">
                        {props.mode === 'create'
                            ? 'The account holder must choose a new password at first sign-in.'
                            : 'Leave blank to keep the current password. A reset requires a change at the next sign-in.'}
                    </p>
                </CardHeader>
                <CardContent className="grid gap-5 sm:grid-cols-2">
                    <div className="space-y-2">
                        <Label htmlFor="password">
                            {props.mode === 'create'
                                ? 'Temporary password'
                                : 'New password'}
                            {props.mode === 'create' && (
                                <span aria-hidden="true"> *</span>
                            )}
                        </Label>
                        <Input
                            id="password"
                            type="password"
                            autoComplete="new-password"
                            required={props.mode === 'create'}
                            value={form.data.password}
                            aria-invalid={Boolean(form.errors.password)}
                            onChange={(event) =>
                                form.setData('password', event.target.value)
                            }
                        />
                        <InputError message={form.errors.password} />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="password_confirmation">
                            Confirm password
                            {props.mode === 'create' && (
                                <span aria-hidden="true"> *</span>
                            )}
                        </Label>
                        <Input
                            id="password_confirmation"
                            type="password"
                            autoComplete="new-password"
                            required={props.mode === 'create'}
                            value={form.data.password_confirmation}
                            aria-invalid={Boolean(
                                form.errors.password_confirmation,
                            )}
                            onChange={(event) =>
                                form.setData(
                                    'password_confirmation',
                                    event.target.value,
                                )
                            }
                        />
                        <InputError
                            message={form.errors.password_confirmation}
                        />
                    </div>
                </CardContent>
            </Card>

            <Card className="border-border bg-card">
                <CardHeader>
                    <CardTitle className="text-lg font-semibold">
                        Admin roles
                    </CardTitle>
                    <p className="text-sm leading-relaxed text-muted-foreground">
                        Assign one or more roles. Super Administrator access is
                        managed separately and cannot be granted here.
                    </p>
                </CardHeader>
                <CardContent className="space-y-3">
                    {props.roles.length === 0 ? (
                        <p className="rounded-md border border-warning/40 bg-warning/10 p-4 text-sm text-foreground">
                            No assignable admin roles are available. Create an
                            admin role before adding an account.
                        </p>
                    ) : (
                        props.roles.map((role) => {
                            const checked = form.data.role_ids.includes(
                                role.id,
                            );

                            return (
                                <Label
                                    key={role.id}
                                    htmlFor={`role-${role.id}`}
                                    className="flex cursor-pointer items-start gap-3 rounded-lg border border-border p-4 transition-colors hover:bg-muted/60"
                                >
                                    <Checkbox
                                        id={`role-${role.id}`}
                                        checked={checked}
                                        disabled={!role.can_assign}
                                        onCheckedChange={(value) =>
                                            toggleRole(role.id, value)
                                        }
                                        aria-invalid={Boolean(
                                            form.errors.role_ids,
                                        )}
                                        className="mt-0.5"
                                    />
                                    <span className="space-y-1">
                                        <span className="block text-sm font-semibold text-foreground">
                                            {role.label}
                                        </span>
                                        <span className="block text-sm leading-relaxed text-muted-foreground">
                                            {role.description ??
                                                `Role: ${role.name}`}
                                        </span>
                                        {!role.can_assign && (
                                            <span className="block text-xs font-medium text-amber-800 dark:text-amber-300">
                                                Existing assignment — only an
                                                authorized role manager can
                                                change it.
                                            </span>
                                        )}
                                    </span>
                                </Label>
                            );
                        })
                    )}
                    <InputError
                        message={
                            form.errors.role_ids ??
                            form.errors['role_ids.0']
                        }
                    />
                </CardContent>
            </Card>

            <div className="flex flex-col-reverse justify-end gap-3 sm:flex-row">
                <Button
                    type="submit"
                    size="lg"
                    disabled={form.processing || props.roles.length === 0}
                >
                    {form.processing
                        ? 'Saving account…'
                        : props.mode === 'create'
                          ? 'Create admin account'
                          : 'Save changes'}
                </Button>
            </div>
        </form>
    );
}
