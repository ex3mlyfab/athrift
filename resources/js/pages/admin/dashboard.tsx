import AdminLayout from '@/layouts/AdminLayout';
import { Head } from '@inertiajs/react';
import { Activity, AlertTriangle, CreditCard, TrendingUp, Users } from 'lucide-react';

/**
 * Admin Dashboard — Precision Fiscal Design System
 *
 * Phase 0: Shell with metric card placeholders.
 * Phase 1+: Real metrics injected via CQRS queries from the backend.
 */

interface DashboardProps {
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

const ACCENT_STYLES: Record<MetricCardProps['accent'], { icon: string; badge: string }> = {
    green: { icon: 'rgba(16,185,129,0.12)', badge: '#10b981' },
    blue: { icon: 'rgba(73,75,214,0.12)', badge: '#494bd6' },
    amber: { icon: 'rgba(245,158,11,0.12)', badge: '#f59e0b' },
    red: { icon: 'rgba(186,26,26,0.12)', badge: '#ba1a1a' },
};

function MetricCard({ title, value, change, changePositive, icon: Icon, accent, mono = false }: MetricCardProps) {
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
                style={{ fontFamily: mono ? "'JetBrains Mono', monospace" : undefined }}
            >
                {value}
            </p>
            {change && (
                <p className={`metric-card__change ${changePositive ? 'metric-card__change--up' : 'metric-card__change--down'}`}>
                    <TrendingUp size={12} aria-hidden="true" />
                    {change}
                </p>
            )}
        </div>
    );
}

import DashboardLineChart from '@/components/DashboardLineChart';

export default function AdminDashboard({ admin, metrics }: DashboardProps) {
    const greeting = () => {
        const h = new Date().getHours();
        if (h < 12) return 'Good morning';
        if (h < 17) return 'Good afternoon';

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
                        <span key={role} className="role-badge">{role}</span>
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

            {/* Content area */}
            <DashboardLineChart data={metrics.revenue_over_time} />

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
    <AdminLayout title="Dashboard">
        {page}
    </AdminLayout>
);
