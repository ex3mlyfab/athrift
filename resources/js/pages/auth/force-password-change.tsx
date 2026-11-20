import { Head, useForm, Link } from '@inertiajs/react';
import { Lock, LogOut, ShieldCheck } from 'lucide-react';
import AuthLayout from '@/layouts/auth-layout';

export default function ForcePasswordChange({
    updateUrl = '/portal/force-password-change',
    logoutUrl = '/portal/logout',
}: {
    updateUrl?: string;
    logoutUrl?: string;
}) {
    const { data, setData, post, processing, errors } = useForm({
        password: '',
        password_confirmation: '',
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(updateUrl);
    };

    return (
        <AuthLayout
            title="Update Password"
            description="For security reasons, you must change your default password before continuing."
        >
            <Head title="Update Password" />

            <div className="mb-6 flex justify-center">
                <div className="rounded-full bg-emerald-100 p-3 text-emerald-600">
                    <ShieldCheck size={32} />
                </div>
            </div>

            <form onSubmit={submit} className="space-y-6">
                <div>
                    <label className="mb-1 block text-sm font-medium text-gray-700">
                        New Password
                    </label>
                    <div className="relative">
                        <Lock
                            className="absolute top-1/2 left-3 -translate-y-1/2 text-gray-400"
                            size={18}
                        />
                        <input
                            type="password"
                            required
                            value={data.password}
                            onChange={(e) =>
                                setData('password', e.target.value)
                            }
                            className="w-full rounded-lg border border-gray-300 py-2.5 pr-4 pl-10 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500"
                            placeholder="Enter a strong password"
                        />
                    </div>
                    {errors.password && (
                        <p className="mt-1 text-sm text-red-600">
                            {errors.password}
                        </p>
                    )}
                </div>

                <div>
                    <label className="mb-1 block text-sm font-medium text-gray-700">
                        Confirm Password
                    </label>
                    <div className="relative">
                        <Lock
                            className="absolute top-1/2 left-3 -translate-y-1/2 text-gray-400"
                            size={18}
                        />
                        <input
                            type="password"
                            required
                            value={data.password_confirmation}
                            onChange={(e) =>
                                setData('password_confirmation', e.target.value)
                            }
                            className="w-full rounded-lg border border-gray-300 py-2.5 pr-4 pl-10 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500"
                            placeholder="Confirm your new password"
                        />
                    </div>
                </div>

                <div className="flex flex-col gap-3 pt-2">
                    <button
                        type="submit"
                        disabled={processing}
                        className="flex w-full justify-center rounded-lg border border-transparent bg-emerald-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm hover:bg-emerald-700 focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2 focus:outline-none disabled:opacity-50"
                    >
                        {processing
                            ? 'Updating...'
                            : 'Update Password & Continue'}
                    </button>

                    <Link
                        href={logoutUrl}
                        method="post"
                        as="button"
                        className="flex w-full items-center justify-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 shadow-sm hover:bg-gray-50 focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2 focus:outline-none"
                    >
                        <LogOut size={16} />
                        Logout
                    </Link>
                </div>
            </form>
        </AuthLayout>
    );
}
