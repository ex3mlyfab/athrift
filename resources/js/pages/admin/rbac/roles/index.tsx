import AdminLayout from '@/layouts/AdminLayout';
import { Head } from '@inertiajs/react';

export default function RolesIndex() {
    return (
        <>
            <Head title="Roles — Admin" />
            <div className="dashboard-body">
                <div className="dashboard-placeholder">
                    <h3 className="dashboard-placeholder__title">Roles & Permissions</h3>
                    <p className="dashboard-placeholder__text">
                        This module will be built in a future phase.
                    </p>
                </div>
            </div>
        </>
    );
}


RolesIndex.layout = (page: any) => (
    <AdminLayout title="Roles & Permissions">
        {page}
    </AdminLayout>
);
