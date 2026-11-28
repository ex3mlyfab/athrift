import { Head } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import AdminLayout from '@/layouts/AdminLayout';

interface Permission {
    id: string;
    name: string;
    module: string;
    label: string;
    description: string | null;
}

interface Props {
    permissionsByModule: Record<string, Permission[]>;
}

export default function PermissionsIndex({ permissionsByModule }: Props) {
    const modules = Object.keys(permissionsByModule);
    const total = modules.reduce(
        (sum, module) => sum + permissionsByModule[module].length,
        0,
    );

    return (
        <>
            <Head title="Permissions — Admin" />

            <div className="mb-6">
                <h1 className="text-2xl font-bold tracking-tight">
                    Permissions
                </h1>
                <p className="text-sm text-muted-foreground">
                    {total} capability{total === 1 ? '' : 'ies'} across{' '}
                    {modules.length} module
                    {modules.length === 1 ? '' : 's'}. Permissions are seeded
                    and cannot be edited here.
                </p>
            </div>

            <div className="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
                {modules.map((module) => (
                    <section
                        key={module}
                        className="rounded-xl border border-gray-100 bg-white p-5 shadow-sm"
                    >
                        <div className="mb-4 flex items-center gap-2">
                            <KeyRound className="h-4 w-4 text-primary" />
                            <h2 className="text-sm font-semibold tracking-wide text-secondary uppercase">
                                {module}
                            </h2>
                            <Badge variant="secondary" className="ml-auto">
                                {permissionsByModule[module].length}
                            </Badge>
                        </div>

                        <ul className="space-y-3">
                            {permissionsByModule[module].map((permission) => (
                                <li key={permission.id} className="space-y-0.5">
                                    <p className="text-sm font-medium">
                                        {permission.label}
                                    </p>
                                    <p className="font-mono text-xs text-muted-foreground">
                                        {permission.name}
                                    </p>
                                    {permission.description ? (
                                        <p className="text-xs text-muted-foreground">
                                            {permission.description}
                                        </p>
                                    ) : null}
                                </li>
                            ))}
                        </ul>
                    </section>
                ))}

                {modules.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        No permissions are seeded yet.
                    </p>
                ) : null}
            </div>
        </>
    );
}

PermissionsIndex.layout = (page: any) => (
    <AdminLayout title="Permissions">{page}</AdminLayout>
);
