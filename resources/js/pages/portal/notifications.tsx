import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Bell,
    BellRing,
    CheckCheck,
    ChevronLeft,
    ChevronRight,
} from 'lucide-react';
import { dashboard } from '@/routes/portal';
import {
    index as notificationsIndex,
    read as markNotificationRead,
    readAll as markAllNotificationsRead,
} from '@/routes/portal/notifications';

interface NotificationRow {
    id: string;
    title: string;
    message: string;
    url: string | null;
    read_at: string | null;
    created_at: string | null;
}

interface Paginator {
    data: NotificationRow[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
    total: number;
}

interface Props {
    notifications: Paginator;
    unread: number;
}

function formatDate(value: string | null): string {
    if (!value) {
        return '';
    }

    return new Intl.DateTimeFormat('en-NG', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}

export default function Notifications({ notifications, unread }: Props) {
    const markRead = (notification: NotificationRow) => {
        router.post(
            markNotificationRead(notification.id).url,
            {},
            { preserveScroll: true },
        );
    };

    const markAllRead = () => {
        router.post(
            markAllNotificationsRead().url,
            {},
            { preserveScroll: true },
        );
    };

    return (
        <>
            <Head title="Notifications" />

            <div className="flex h-full flex-1 flex-col gap-6 overflow-x-auto p-4 md:p-8">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div className="flex items-center gap-4">
                        <Link
                            href={dashboard()}
                            className="rounded-full p-2 transition-colors hover:bg-muted"
                        >
                            <ArrowLeft className="h-5 w-5 text-muted-foreground" />
                        </Link>
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight text-foreground">
                                Notifications
                            </h1>
                            <p className="text-sm text-muted-foreground">
                                {unread > 0
                                    ? `${unread} unread notification${unread === 1 ? '' : 's'}`
                                    : 'You are all caught up.'}
                            </p>
                        </div>
                    </div>

                    {unread > 0 && (
                        <button
                            type="button"
                            onClick={markAllRead}
                            className="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-indigo-700"
                        >
                            <CheckCheck className="size-4" />
                            Mark all as read
                        </button>
                    )}
                </div>

                <div className="overflow-hidden rounded-2xl border border-border/60 bg-card shadow-sm">
                    {notifications.data.length > 0 ? (
                        <ul className="divide-y divide-border/50">
                            {notifications.data.map((notification) => {
                                const isUnread = notification.read_at === null;

                                return (
                                    <li
                                        key={notification.id}
                                        className={`flex flex-col gap-3 p-4 transition-colors sm:flex-row sm:items-start sm:justify-between sm:p-6 ${
                                            isUnread
                                                ? 'bg-amber-50/60 dark:bg-amber-500/5'
                                                : 'hover:bg-muted/30'
                                        }`}
                                    >
                                        <div className="flex items-start gap-4">
                                            <div
                                                className={`mt-0.5 rounded-full p-3 ${
                                                    isUnread
                                                        ? 'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-400'
                                                        : 'bg-muted text-muted-foreground'
                                                }`}
                                            >
                                                {isUnread ? (
                                                    <BellRing className="h-5 w-5" />
                                                ) : (
                                                    <Bell className="h-5 w-5" />
                                                )}
                                            </div>
                                            <div>
                                                <p className="flex items-center gap-2 text-base font-semibold text-foreground">
                                                    {notification.title}
                                                    {isUnread && (
                                                        <span className="inline-flex items-center rounded-full bg-amber-500 px-2 py-0.5 text-[10px] font-bold tracking-wide text-white uppercase">
                                                            New
                                                        </span>
                                                    )}
                                                </p>
                                                <p className="mt-1 text-sm text-muted-foreground">
                                                    {notification.message}
                                                </p>
                                                <p className="mt-2 text-xs text-muted-foreground">
                                                    {formatDate(
                                                        notification.created_at,
                                                    )}
                                                </p>
                                            </div>
                                        </div>

                                        <div className="flex shrink-0 items-center gap-2 self-end sm:self-start">
                                            {notification.url && (
                                                <Link
                                                    href={notification.url}
                                                    className="rounded-lg bg-white px-3 py-2 text-sm font-semibold text-indigo-700 ring-1 ring-slate-200 hover:bg-indigo-50 dark:bg-transparent dark:ring-slate-700 dark:hover:bg-indigo-500/10"
                                                >
                                                    View
                                                </Link>
                                            )}
                                            {isUnread && (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        markRead(notification)
                                                    }
                                                    className="rounded-lg bg-slate-900 px-3 py-2 text-sm font-semibold text-white transition-colors hover:bg-slate-800"
                                                >
                                                    Mark read
                                                </button>
                                            )}
                                        </div>
                                    </li>
                                );
                            })}
                        </ul>
                    ) : (
                        <div className="flex flex-col items-center gap-3 p-16 text-center">
                            <div className="rounded-full bg-muted p-4">
                                <Bell className="h-8 w-8 text-muted-foreground" />
                            </div>
                            <p className="text-base font-semibold text-foreground">
                                No notifications yet
                            </p>
                            <p className="max-w-sm text-sm text-muted-foreground">
                                Loan approvals, disbursements, and repayment
                                reminders will appear here.
                            </p>
                        </div>
                    )}

                    {notifications.last_page > 1 && (
                        <nav
                            className="flex items-center justify-center gap-2 border-t border-border/50 p-4"
                            aria-label="Pagination"
                        >
                            {notifications.links.map((link, index) => (
                                <Link
                                    key={`${link.label}-${index}`}
                                    href={link.url ?? '#'}
                                    preserveScroll
                                    className={`flex items-center gap-1 rounded-lg px-3 py-2 text-sm font-semibold ${
                                        link.active
                                            ? 'bg-indigo-600 text-white'
                                            : link.url
                                              ? 'bg-white text-slate-600 ring-1 ring-slate-200 hover:text-indigo-700 dark:bg-transparent dark:text-slate-300 dark:ring-slate-700'
                                              : 'cursor-not-allowed bg-white text-slate-300 ring-1 ring-slate-100 dark:bg-transparent dark:text-slate-600 dark:ring-slate-800'
                                    }`}
                                >
                                    {link.label.includes('Previous') && (
                                        <ChevronLeft className="size-4" />
                                    )}
                                    {link.label
                                        .replace('&laquo;', '')
                                        .replace('&raquo;', '')
                                        .trim()}
                                    {link.label.includes('Next') && (
                                        <ChevronRight className="size-4" />
                                    )}
                                </Link>
                            ))}
                        </nav>
                    )}
                </div>
            </div>
        </>
    );
}

Notifications.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Notifications', href: notificationsIndex.url() },
    ],
};
