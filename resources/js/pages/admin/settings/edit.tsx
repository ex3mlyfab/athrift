import { Head, useForm } from '@inertiajs/react';
import type { FormEventHandler } from 'react';
import AdminLayout from '@/layouts/AdminLayout';

export default function SettingsEdit({
    settings,
}: {
    settings: Record<string, string>;
}) {
    const { data, setData, post, processing, errors } = useForm({
        cooperative_name: settings.cooperative_name || '',
        registration_number: settings.registration_number || '',
        contact_email: settings.contact_email || '',
        contact_phone: settings.contact_phone || '',
        address: settings.address || '',
        currency: settings.currency || 'NGN',
        default_markup_percentage: settings.default_markup_percentage || '50',
        withdrawal_fee_percentage:
            settings['savings.withdrawal_fee_percentage'] ?? '0',
        member_interest_rate: settings['loans.member_interest_rate'] ?? '',
        executive_interest_rate:
            settings['loans.executive_interest_rate'] ?? '',
        share_par_value: settings['equity.share_par_value'] ?? '',
        dividend_wht_rate: settings['equity.dividend_wht_rate'] ?? '',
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

            <div className="max-w-2xl rounded-xl border border-gray-200 bg-white p-6">
                <form onSubmit={submit} className="space-y-6">
                    <div className="grid grid-cols-1 gap-6 sm:grid-cols-2">
                        <div>
                            <label className="mb-1 block text-sm font-medium text-gray-700">
                                Cooperative Name
                            </label>
                            <input
                                type="text"
                                className="w-full rounded-md border-gray-300 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                                value={data.cooperative_name}
                                onChange={(e) =>
                                    setData('cooperative_name', e.target.value)
                                }
                            />
                            {errors.cooperative_name && (
                                <p className="mt-1 text-sm text-red-600">
                                    {errors.cooperative_name}
                                </p>
                            )}
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-medium text-gray-700">
                                Registration Number
                            </label>
                            <input
                                type="text"
                                className="w-full rounded-md border-gray-300 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                                value={data.registration_number}
                                onChange={(e) =>
                                    setData(
                                        'registration_number',
                                        e.target.value,
                                    )
                                }
                            />
                            {errors.registration_number && (
                                <p className="mt-1 text-sm text-red-600">
                                    {errors.registration_number}
                                </p>
                            )}
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-medium text-gray-700">
                                Contact Email
                            </label>
                            <input
                                type="email"
                                className="w-full rounded-md border-gray-300 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                                value={data.contact_email}
                                onChange={(e) =>
                                    setData('contact_email', e.target.value)
                                }
                            />
                            {errors.contact_email && (
                                <p className="mt-1 text-sm text-red-600">
                                    {errors.contact_email}
                                </p>
                            )}
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-medium text-gray-700">
                                Contact Phone
                            </label>
                            <input
                                type="text"
                                className="w-full rounded-md border-gray-300 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                                value={data.contact_phone}
                                onChange={(e) =>
                                    setData('contact_phone', e.target.value)
                                }
                            />
                            {errors.contact_phone && (
                                <p className="mt-1 text-sm text-red-600">
                                    {errors.contact_phone}
                                </p>
                            )}
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-medium text-gray-700">
                                Currency
                            </label>
                            <select
                                className="w-full rounded-md border-gray-300 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                                value={data.currency}
                                onChange={(e) =>
                                    setData('currency', e.target.value)
                                }
                            >
                                <option value="NGN">
                                    NGN (Nigerian Naira)
                                </option>
                                <option value="USD">USD (US Dollar)</option>
                            </select>
                            {errors.currency && (
                                <p className="mt-1 text-sm text-red-600">
                                    {errors.currency}
                                </p>
                            )}
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-medium text-gray-700">
                                Default GRN Markup (%)
                            </label>
                            <input
                                type="number"
                                step="0.1"
                                className="w-full rounded-md border-gray-300 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                                value={data.default_markup_percentage}
                                onChange={(e) =>
                                    setData(
                                        'default_markup_percentage',
                                        e.target.value,
                                    )
                                }
                            />
                            {errors.default_markup_percentage && (
                                <p className="mt-1 text-sm text-red-600">
                                    {errors.default_markup_percentage}
                                </p>
                            )}
                            <p className="mt-1 text-xs text-gray-500">
                                Applied to unit cost when confirming a GRN.
                            </p>
                        </div>
                    </div>

                    <div className="rounded-lg border border-gray-200 p-4">
                        <h3 className="mb-1 text-base font-semibold text-gray-900">
                            Loan Interest Rates
                        </h3>
                        <p className="mb-4 text-xs text-gray-500">
                            Flat monthly rate applied to new loans. Leave blank
                            to fall back to the loan product's rate.
                        </p>
                        <div className="grid grid-cols-1 gap-6 sm:grid-cols-2">
                            <div>
                                <label className="mb-1 block text-sm font-medium text-gray-700">
                                    Member Rate (% per month)
                                </label>
                                <input
                                    type="number"
                                    min="0"
                                    max="100"
                                    step="0.01"
                                    className="w-full rounded-md border-gray-300 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                                    value={data.member_interest_rate}
                                    onChange={(e) =>
                                        setData(
                                            'member_interest_rate',
                                            e.target.value,
                                        )
                                    }
                                />
                                {errors.member_interest_rate && (
                                    <p className="mt-1 text-sm text-red-600">
                                        {errors.member_interest_rate}
                                    </p>
                                )}
                                <p className="mt-1 text-xs text-gray-500">
                                    Applied to members who are not serving
                                    executives.
                                </p>
                            </div>
                            <div>
                                <label className="mb-1 block text-sm font-medium text-gray-700">
                                    Executive Rate (% per month)
                                </label>
                                <input
                                    type="number"
                                    min="0"
                                    max="100"
                                    step="0.01"
                                    className="w-full rounded-md border-gray-300 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                                    value={data.executive_interest_rate}
                                    onChange={(e) =>
                                        setData(
                                            'executive_interest_rate',
                                            e.target.value,
                                        )
                                    }
                                />
                                {errors.executive_interest_rate && (
                                    <p className="mt-1 text-sm text-red-600">
                                        {errors.executive_interest_rate}
                                    </p>
                                )}
                                <p className="mt-1 text-xs text-gray-500">
                                    Applied to members holding an active
                                    executive term.
                                </p>
                            </div>
                        </div>
                    </div>

                    <div className="rounded-lg border border-gray-200 p-4">
                        <h3 className="mb-1 text-base font-semibold text-gray-900">
                            Equity
                        </h3>
                        <p className="mb-4 text-xs text-gray-500">
                            Members buy whole shares at this value. Changing it
                            only affects new purchases.
                        </p>
                        <div className="grid grid-cols-1 gap-6 sm:grid-cols-2">
                            <div>
                                <label className="mb-1 block text-sm font-medium text-gray-700">
                                    Share Par Value (₦)
                                </label>
                                <input
                                    type="number"
                                    min="1"
                                    step="0.01"
                                    className="w-full rounded-md border-gray-300 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                                    value={data.share_par_value}
                                    onChange={(e) =>
                                        setData(
                                            'share_par_value',
                                            e.target.value,
                                        )
                                    }
                                />
                                {errors.share_par_value && (
                                    <p className="mt-1 text-sm text-red-600">
                                        {errors.share_par_value}
                                    </p>
                                )}
                                <p className="mt-1 text-xs text-gray-500">
                                    Blank defaults to ₦100 per share.
                                </p>
                            </div>
                            <div>
                                <label className="mb-1 block text-sm font-medium text-gray-700">
                                    Dividend WHT (%)
                                </label>
                                <input
                                    type="number"
                                    min="0"
                                    max="100"
                                    step="0.01"
                                    className="w-full rounded-md border-gray-300 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                                    value={data.dividend_wht_rate}
                                    onChange={(e) =>
                                        setData(
                                            'dividend_wht_rate',
                                            e.target.value,
                                        )
                                    }
                                />
                                {errors.dividend_wht_rate && (
                                    <p className="mt-1 text-sm text-red-600">
                                        {errors.dividend_wht_rate}
                                    </p>
                                )}
                                <p className="mt-1 text-xs text-gray-500">
                                    Withheld from each dividend payout and
                                    accrued until remitted. Blank or 0 disables
                                    withholding.
                                </p>
                            </div>
                        </div>
                    </div>

                    <div className="rounded-lg border border-gray-200 p-4">
                        <h3 className="mb-4 text-base font-semibold text-gray-900">
                            Membership exit
                        </h3>
                        <div className="grid grid-cols-1 gap-6 sm:grid-cols-2">
                            <div>
                                <label className="mb-1 block text-sm font-medium text-gray-700">
                                    Withdrawal Fee (%)
                                </label>
                                <input
                                    type="number"
                                    min="0"
                                    max="100"
                                    step="0.01"
                                    className="w-full rounded-md border-gray-300 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                                    value={data.withdrawal_fee_percentage}
                                    onChange={(e) =>
                                        setData(
                                            'withdrawal_fee_percentage',
                                            e.target.value,
                                        )
                                    }
                                />
                                {errors.withdrawal_fee_percentage && (
                                    <p className="mt-1 text-sm text-red-600">
                                        {errors.withdrawal_fee_percentage}
                                    </p>
                                )}
                                <p className="mt-1 text-xs text-gray-500">
                                    Deducted from total savings when a member
                                    exits. Set 0 for no fee.
                                </p>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label className="mb-1 block text-sm font-medium text-gray-700">
                            Address
                        </label>
                        <textarea
                            rows={3}
                            className="w-full rounded-md border-gray-300 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                            value={data.address}
                            onChange={(e) => setData('address', e.target.value)}
                        />
                        {errors.address && (
                            <p className="mt-1 text-sm text-red-600">
                                {errors.address}
                            </p>
                        )}
                    </div>

                    <div className="flex justify-end border-t pt-4">
                        <button
                            type="submit"
                            disabled={processing}
                            className="rounded-lg bg-emerald-600 px-6 py-2 font-medium text-white transition-colors hover:bg-emerald-700"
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
    <AdminLayout title="Cooperative Settings">{page}</AdminLayout>
);
