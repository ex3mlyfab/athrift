import { router, usePage } from '@inertiajs/react';
import { ShieldAlert } from 'lucide-react';

export default function ImpersonationBanner() {
    const { impersonating } = usePage().props;

    if (!impersonating) {
        return null;
    }

    const endsAt = impersonating.expires_at
        ? new Date(impersonating.expires_at).toLocaleTimeString([], {
              hour: '2-digit',
              minute: '2-digit',
          })
        : null;

    return (
        <div
            role="status"
            className="flex flex-col gap-2 border-b border-amber-400 bg-amber-100 px-4 py-2.5 text-sm text-amber-950 md:flex-row md:items-center md:justify-between dark:border-amber-700 dark:bg-amber-950 dark:text-amber-50"
        >
            <div className="flex items-center gap-2">
                <ShieldAlert className="h-4 w-4 shrink-0" aria-hidden="true" />
                <p>
                    Viewing the portal as a member. Signed in as admin{' '}
                    <strong>{impersonating.admin_name}</strong>
                    {impersonating.admin_email
                        ? ` (${impersonating.admin_email})`
                        : ''}
                    .{endsAt ? ` Session ends at ${endsAt}.` : ''}
                </p>
            </div>

            <button
                type="button"
                onClick={() => router.post(impersonating.stop_url)}
                className="rounded-md bg-amber-950 px-3 py-1.5 text-xs font-semibold text-amber-50 transition-colors hover:bg-amber-900 focus-visible:ring-2 focus-visible:ring-amber-600 focus-visible:outline-none md:text-sm dark:bg-amber-50 dark:text-amber-950 dark:hover:bg-amber-100"
            >
                Return to admin
            </button>
        </div>
    );
}
