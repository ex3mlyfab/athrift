import React from 'react';
import { Head, Link } from '@inertiajs/react';
import AdminLayout from '@/layouts/AdminLayout';

export default function SupplierCreate() {
    return (
        <>
            <Head title="Create Supplier — Accounting" />
            <div className="dashboard-body">
                <div className="flex justify-between items-center mb-6">
                    <h3 className="dashboard-placeholder__title m-0">Create Supplier</h3>
                    <Link href="/admin/accounting/suppliers" className="text-secondary hover:underline">
                        Back to Suppliers
                    </Link>
                </div>
                
                <div className="bg-white p-6 rounded-xl shadow-sm border border-gray-100">
                    <p className="text-secondary">Supplier form will go here.</p>
                </div>
            </div>
        </>
    );
}

SupplierCreate.layout = (page: any) => (
    <AdminLayout title="Suppliers">
        {page}
    </AdminLayout>
);
