import AdminLayout from '@/layouts/AdminLayout';
import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

export default function SettingsEdit({ settings }: { settings: Record<string, string> }) {
    const { data, setData, post, processing, errors } = useForm({
        cooperative_name: settings.cooperative_name || '',
        registration_number: settings.registration_number || '',
        contact_email: settings.contact_email || '',
        contact_phone: settings.contact_phone || '',
        address: settings.address || '',
        currency: settings.currency || 'NGN',
        default_markup_percentage: settings.default_markup_percentage || '50',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post('/admin/settings', {
            preserveScroll: true,
        });
    };

    return (
        <>
            <Head title="Settings" />
            
            <div className="max-w-2xl bg-white rounded-xl border border-gray-200 p-6">
                <form onSubmit={submit} className="space-y-6">
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-6">
                        <div>
                            <label className="block text-sm font-medium text-gray-700 mb-1">Cooperative Name</label>
                            <input
                                type="text"
                                className="w-full rounded-md border-gray-300 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                                value={data.cooperative_name}
                                onChange={e => setData('cooperative_name', e.target.value)}
                            />
                            {errors.cooperative_name && <p className="text-sm text-red-600 mt-1">{errors.cooperative_name}</p>}
                        </div>

                        <div>
                            <label className="block text-sm font-medium text-gray-700 mb-1">Registration Number</label>
                            <input
                                type="text"
                                className="w-full rounded-md border-gray-300 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                                value={data.registration_number}
                                onChange={e => setData('registration_number', e.target.value)}
                            />
                            {errors.registration_number && <p className="text-sm text-red-600 mt-1">{errors.registration_number}</p>}
                        </div>

                        <div>
                            <label className="block text-sm font-medium text-gray-700 mb-1">Contact Email</label>
                            <input
                                type="email"
                                className="w-full rounded-md border-gray-300 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                                value={data.contact_email}
                                onChange={e => setData('contact_email', e.target.value)}
                            />
                            {errors.contact_email && <p className="text-sm text-red-600 mt-1">{errors.contact_email}</p>}
                        </div>

                        <div>
                            <label className="block text-sm font-medium text-gray-700 mb-1">Contact Phone</label>
                            <input
                                type="text"
                                className="w-full rounded-md border-gray-300 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                                value={data.contact_phone}
                                onChange={e => setData('contact_phone', e.target.value)}
                            />
                            {errors.contact_phone && <p className="text-sm text-red-600 mt-1">{errors.contact_phone}</p>}
                        </div>
                        
                        <div>
                            <label className="block text-sm font-medium text-gray-700 mb-1">Currency</label>
                            <select
                                className="w-full rounded-md border-gray-300 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                                value={data.currency}
                                onChange={e => setData('currency', e.target.value)}
                            >
                                <option value="NGN">NGN (Nigerian Naira)</option>
                                <option value="USD">USD (US Dollar)</option>
                            </select>
                            {errors.currency && <p className="text-sm text-red-600 mt-1">{errors.currency}</p>}
                        </div>

                        <div>
                            <label className="block text-sm font-medium text-gray-700 mb-1">Default GRN Markup (%)</label>
                            <input
                                type="number"
                                step="0.1"
                                className="w-full rounded-md border-gray-300 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                                value={data.default_markup_percentage}
                                onChange={e => setData('default_markup_percentage', e.target.value)}
                            />
                            {errors.default_markup_percentage && <p className="text-sm text-red-600 mt-1">{errors.default_markup_percentage}</p>}
                            <p className="text-xs text-gray-500 mt-1">Applied to unit cost when confirming a GRN.</p>
                        </div>
                    </div>

                    <div>
                        <label className="block text-sm font-medium text-gray-700 mb-1">Address</label>
                        <textarea
                            rows={3}
                            className="w-full rounded-md border-gray-300 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                            value={data.address}
                            onChange={e => setData('address', e.target.value)}
                        />
                        {errors.address && <p className="text-sm text-red-600 mt-1">{errors.address}</p>}
                    </div>

                    <div className="flex justify-end pt-4 border-t">
                        <button 
                            type="submit"
                            disabled={processing}
                            className="bg-emerald-600 hover:bg-emerald-700 text-white px-6 py-2 rounded-lg font-medium transition-colors"
                        >
                            Save Settings
                        </button>
                    </div>
                </form>
            </div>
        </>
    );
}


SettingsEdit.layout = (page: any) => (
    <AdminLayout title="Cooperative Settings">
        {page}
    </AdminLayout>
);
