import { Head, Link } from '@inertiajs/react';
import {
    Activity,
    AlertTriangle,
    CreditCard,
    Landmark,
    TrendingUp,
    Users,
    Wallet,
} from 'lucide-react';
import DashboardLineChart from '@/components/DashboardLineChart';
import AdminLayout from '@/layouts/AdminLayout';
import { index as auditIndex } from '@/routes/admin/audit';

/**
 * Admin Dashboard — Precision Fiscal Design System
 *
 * Phase 0: Shell with metric card placeholders.
 * Phase 1+: Real metrics injected via CQRS queries from the backend.
 */

interface DashboardProps {
    canViewAudit: boolean;
    admin: {
        name: string;
        email: string;
        roles: string[];
    };
    metrics: {
        total_members: number;
        total_contributions: string;
        active_loans: number;
        overdue_repayments: number;
        revenue_over_time: { name: string; revenue: number }[];
        total_savings: string;
        loans_outstanding: string;
        cash_position: string;
        income_month: string;
        income_ytd: string;
        pending_approvals: {
            loans: number;
            kyc: number;
            grns: number;
            orders: number;
        };
        recent_activity: {
            id: string;
            action: string;
            actor: string;
            occurred_at: string | null;
        }[];
    };
}

interface MetricCardProps {
    title: string;
    value: string;
    change?: string;
    changePositive?: boolean;
    icon: React.ElementType;
    accent: 'green' | 'blue' | 'amber' | 'red';
    mono?: boolean;
}

const ACCENT_STYLES: Record<
    MetricCardProps['accent'],
    { icon: string; badge: string }
> = {
    green: { icon: 'rgba(16,185,129,0.12)', badge: '#10b981' },
    blue: { icon: 'rgba(73,75,214,0.12)', badge: '#494bd6' },
    amber: { icon: 'rgba(245,158,11,0.12)', badge: '#f59e0b' },
    red: { icon: 'rgba(186,26,26,0.12)', badge: '#ba1a1a' },
};

function MetricCard({
    title,
    value,
    change,
    changePositive,
    icon: Icon,
    accent,
    mono = false,
}: MetricCardProps) {
    const styles = ACCENT_STYLES[accent];

    return (
        <div className="metric-card">
            <div className="metric-card__header">
                <p className="metric-card__title">{title}</p>
                <div
                    className="metric-card__icon-wrap"
                    style={{ background: styles.icon }}
                    aria-hidden="true"
                >
                    <Icon size={18} style={{ color: styles.badge }} />
                </div>
            </div>
            <p
                className="metric-card__value"
                style={{
                    fontFamily: mono
                        ? "'JetBrains Mono', monospace"
                        : undefined,
                }}
            >
                {value}
            </p>
            {change && (
                <p
                    className={`metric-card__change ${changePositive ? 'metric-card__change--up' : 'metric-card__change--down'}`}
                >
                    <TrendingUp size={12} aria-hidden="true" />
                    {change}
                </p>
            )}
        </div>
    );
}

const naira = (value: string): string =>
    `₦${Number(value).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

const formatAction = (action: string): string =>
    action
        .split('.')
        .map(
            (part) =>
                part.charAt(0).toUpperCase() +
                part.slice(1).replaceAll('_', ' '),
        )
        .join(' · ');

const APPROVAL_TONES: Record<
    'amber' | 'blue' | 'red',
    { chip: string; value: string }
> = {
    amber: {
        chip: 'bg-amber-50 text-amber-700 border-amber-200',
        value: 'text-amber-800',
    },
    blue: {
        chip: 'bg-indigo-50 text-indigo-700 border-indigo-200',
        value: 'text-indigo-800',
    },
    red: {
        chip: 'bg-rose-50 text-rose-700 border-rose-200',
        value: 'text-rose-800',
    },
};

function ApprovalTile({
    label,
    count,
    href,
    tone,
}: {
    label: string;
    count: number;
    href: string;
    tone: 'amber' | 'blue' | 'red';
}) {
    const styles = APPROVAL_TONES[tone];

    return (
        <Link
            href={href}
            className={`flex flex-col gap-1 rounded-lg border p-3 transition hover:shadow-sm focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:outline-none ${styles.chip}`}
        >
            <span className="text-2xl font-bold">{count}</span>
            <span className="text-xs font-semibold">{label}</span>
        </Link>
    );
}

export default function AdminDashboard({
    admin,
    metrics,
    canViewAudit,
}: DashboardProps) {
    const greeting = () => {
        const h = new Date().getHours();

        if (h < 12) {
            return 'Good morning';
        }

        if (h < 17) {
            return 'Good afternoon';
        }

        return 'Good evening';
    };

    return (
        <>
            <Head title="Dashboard — Athrift Admin" />

            {/* Page header */}
            <div className="page-header">
                <div>
                    <h2 className="page-header__greeting">
                        {greeting()}, {admin.name.split(' ')[0]} 👋
                    </h2>
                    <p className="page-header__subtitle">
                        Here's what's happening in the cooperative today.
                    </p>
                </div>
                <div className="page-header__badges">
                    {admin.roles.map((role) => (
                        <span key={role} className="role-badge">
                            {role}
                        </span>
                    ))}
                </div>
            </div>

            {/* Metrics grid */}
            <div className="metrics-grid">
                <MetricCard
                    title="Total Members"
                    value={metrics.total_members.toString()}
                    icon={Users}
                    accent="green"
                />
                <MetricCard
                    title="Total Contributions"
                    value={metrics.total_contributions}
                    icon={CreditCard}
                    accent="blue"
                    mono
                />
                <MetricCard
                    title="Active Loans"
                    value={metrics.active_loans.toString()}
                    icon={Activity}
                    accent="amber"
                />
                <MetricCard
                    title="Overdue Repayments"
                    value={metrics.overdue_repayments.toString()}
                    icon={AlertTriangle}
                    accent="red"
                />
            </div>

            {/* Ledger position */}
            <div className="metrics-grid">
                <MetricCard
                    title="Savings Control"
                    value={naira(metrics.total_savings)}
                    icon={Landmark}
                    accent="green"
                    mono
                />
                <MetricCard
                    title="Loans Outstanding"
                    value={naira(metrics.loans_outstanding)}
                    icon={Activity}
                    accent="amber"
                    mono
                />
                <MetricCard
                    title="Cash Position"
                    value={naira(metrics.cash_position)}
                    icon={Wallet}
                    accent="blue"
                    mono
                />
                <MetricCard
                    title="Income This Month"
                    value={metrics.income_month}
                    icon={TrendingUp}
                    accent="green"
                    mono
                />
            </div>

            {/* Content area */}
            <DashboardLineChart data={metrics.revenue_over_time} />

            <div className="mt-7 grid gap-5 lg:grid-cols-2">
                <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h3 className="text-base font-semibold text-slate-900">
                        Pending approvals
                    </h3>
                    <p className="mt-1 text-sm text-slate-500">
                        Items waiting on a staff decision.
                    </p>
                    <div className="mt-4 grid grid-cols-2 gap-3">
                        <ApprovalTile
                            label="Loan applications"
                            count={metrics.pending_approvals.loans}
                            href="/admin/loans"
                            tone="amber"
                        />
                        <ApprovalTile
                            label="KYC submissions"
                            count={metrics.pending_approvals.kyc}
                            href="/admin/members"
                            tone="blue"
                        />
                        <ApprovalTile
                            label="GRNs to confirm"
                            count={metrics.pending_approvals.grns}
                            href="/admin/commerce/grn"
                            tone="amber"
                        />
                        <ApprovalTile
                            label="Unpaid orders"
                            count={metrics.pending_approvals.orders}
                            href="/admin/commerce/orders"
                            tone="red"
                        />
                    </div>
                </section>

                {canViewAudit && (
                    <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                        <div className="flex items-start justify-between gap-4">
                            <div>
                                <h3 className="text-base font-semibold text-slate-900">
                                    Recent activity
                                </h3>
                                <p className="mt-1 text-sm text-slate-500">
                                    Last ten audited actions.
                                </p>
                            </div>
                            <Link
                                href={auditIndex.url()}
                                className="shrink-0 rounded-md font-semibold text-indigo-700 underline underline-offset-4 hover:text-indigo-800 focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 focus-visible:outline-none dark:text-indigo-400 dark:hover:text-indigo-300"
                            >
                                View audit log
                            </Link>
                        </div>
                        <ul className="mt-3 divide-y divide-slate-100">
                            {metrics.recent_activity.map((entry) => (
                                <li
                                    key={entry.id}
                                    className="flex items-center justify-between gap-3 py-2 text-sm"
                                >
                                    <span className="font-medium text-slate-700">
                                        {formatAction(entry.action)}
                                    </span>
                                    <span className="flex items-center gap-2 text-xs text-slate-500">
                                        <span className="rounded-full bg-slate-100 px-2 py-0.5 font-semibold tracking-wide uppercase">
                                            {entry.actor}
                                        </span>
                                        {entry.occurred_at
                                            ? new Date(
                                                  entry.occurred_at,
                                              ).toLocaleString('en-NG')
                                            : '—'}
                                    </span>
                                </li>
                            ))}
                            {metrics.recent_activity.length === 0 && (
                                <li className="py-6 text-center text-sm text-slate-500">
                                    No activity recorded yet.
                                </li>
                            )}
                        </ul>
                    </section>
                )}
            </div>

            <style>{`
                .page-header {
                    display: flex;
                    align-items: flex-start;
                    justify-content: space-between;
                    gap: 16px;
                    margin-bottom: 28px;
                    flex-wrap: wrap;
                }

                .page-header__greeting {
                    font-size: 22px;
                    font-weight: 700;
                    color: var(--on-surface);
                    margin: 0 0 4px;
                    letter-spacing: -0.01em;
                }

                .page-header__subtitle {
                    font-size: 13px;
                    color: var(--on-surface-muted);
                    margin: 0;
                }

                .page-header__badges {
                    display: flex;
                    flex-wrap: wrap;
                    gap: 6px;
                }

                .role-badge {
                    padding: 4px 10px;
                    background: rgba(0,108,73,0.1);
                    border: 1px solid rgba(0,108,73,0.2);
                    border-radius: 100px;
                    font-size: 11px;
                    font-weight: 600;
                    color: var(--primary);
                    text-transform: uppercase;
                    letter-spacing: 0.05em;
                }

                /* ── Metrics Grid ────────────────────────────────────────── */
                .metrics-grid {
                    display: grid;
                    grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
                    gap: 20px;
                    margin-bottom: 28px;
                }

                @media (max-width: 640px) {
                    .metrics-grid { grid-template-columns: 1fr 1fr; gap: 12px; }
                }

                @media (max-width: 400px) {
                    .metrics-grid { grid-template-columns: 1fr; }
                }

                .metric-card {
                    background: #ffffff;
                    border: 1px solid var(--outline-variant);
                    border-radius: 10px;
                    padding: 20px;
                    display: flex;
                    flex-direction: column;
                    gap: 8px;
                    transition: box-shadow 150ms;
                }

                .metric-card:hover {
                    box-shadow: 0 4px 12px rgba(0,0,0,0.06);
                }

                .metric-card__header {
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                }

                .metric-card__title {
                    font-size: 11px;
                    font-weight: 700;
                    color: var(--on-surface-muted);
                    text-transform: uppercase;
                    letter-spacing: 0.05em;
                    margin: 0;
                }

                .metric-card__icon-wrap {
                    width: 34px;
                    height: 34px;
                    border-radius: 8px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                }

                .metric-card__value {
                    font-size: 28px;
                    font-weight: 700;
                    color: var(--on-surface);
                    margin: 0;
                    letter-spacing: -0.02em;
                    line-height: 1.1;
                }

                .metric-card__change {
                    display: flex;
                    align-items: center;
                    gap: 4px;
                    font-size: 12px;
                    font-weight: 500;
                    margin: 0;
                }

                .metric-card__change--up { color: #059669; }
                .metric-card__change--down { color: var(--error); }

                /* ── Dashboard Body ──────────────────────────────────────── */
                .dashboard-body {
                    background: #ffffff;
                    border: 1px solid var(--outline-variant);
                    border-radius: 10px;
                    padding: 48px 32px;
                }

                .dashboard-placeholder {
                    text-align: center;
                    max-width: 400px;
                    margin: 0 auto;
                }

                .dashboard-placeholder__icon {
                    font-size: 40px;
                    margin-bottom: 16px;
                }

                .dashboard-placeholder__title {
                    font-size: 16px;
                    font-weight: 600;
                    color: var(--on-surface);
                    margin: 0 0 8px;
                }

                .dashboard-placeholder__text {
                    font-size: 13px;
                    color: var(--on-surface-muted);
                    line-height: 1.6;
                    margin: 0;
                }
            `}</style>
        </>
    );
}

AdminDashboard.layout = (page: any) => (
    <AdminLayout title="Dashboard">{page}</AdminLayout>
);
