import { Link, router, usePage } from '@inertiajs/react';
import { motion, AnimatePresence } from 'framer-motion';
import {
    Bell,
    ChevronDown,
    ClipboardList,
    LayoutDashboard,
    LogOut,
    Settings,
    Shield,
    Users,
    X,
    Wallet,
    ChevronRight,
    PiggyBank,
    ShoppingCart,
    Database,
} from 'lucide-react';
import { useState } from 'react';
import { index as auditIndex } from '@/routes/admin/audit';
import { index as adminUsersIndex } from '@/routes/admin/users';

/**
 * Admin Layout — Precision Fiscal Design System
 *
 * Layout: Fixed 260px sidebar + fluid content area.
 * Mobile: Slide-over sidebar (hamburger toggle).
 * Design: Deep Navy sidebar with Emerald active accents.
 */

interface AdminLayoutProps {
    children: React.ReactNode;
    title?: string;
}

interface SharedProps {
    auth: {
        user: {
            name: string;
            email: string;
            type: string;
            roles: string[];
            permissions: string[];
        };
    };
    [key: string]: unknown;
}

interface NavLinkItem {
    label: string;
    icon: typeof LayoutDashboard;
    url: string;
    permission: string | string[] | null;
    submenu?: undefined;
}

interface NavSubItem {
    label: string;
    url: string;
    permission: string | string[];
}

interface NavGroupItem {
    label: string;
    icon: typeof LayoutDashboard;
    submenu: NavSubItem[];
    url?: undefined;
    permission?: undefined;
}

type NavEntry = NavLinkItem | NavGroupItem;

function hasAnyPermission(
    permissions: string[],
    required: string | string[] | null,
): boolean {
    if (required === null) {
        return true;
    }

    const candidates = Array.isArray(required) ? required : [required];

    return candidates.some((permission) => permissions.includes(permission));
}

const NAV_MENU: NavEntry[] = [
    {
        label: 'Dashboard',
        icon: LayoutDashboard,
        url: '/admin/dashboard',
        permission: null,
    },
    {
        label: 'Cooperative',
        icon: Users,
        submenu: [
            {
                label: 'Member management',
                url: '/admin/members',
                permission: 'members.view',
            },
            {
                label: 'Membership Exits',
                url: '/admin/membership-exits',
                permission: 'members.exit.view',
            },
            {
                label: 'Executives',
                url: '/admin/executives',
                permission: 'executives.view',
            },
            { label: 'Loans', url: '/admin/loans', permission: 'loans.view' },
            {
                label: 'Loan Disbursements',
                url: '/admin/loans/disbursements',
                permission: 'loans.disbursements.view',
            },
        ],
    },
    {
        label: 'Data Migration',
        icon: Database,
        submenu: [
            {
                label: 'Migration overview',
                url: '/admin/migrations',
                permission: [
                    'members.create',
                    'savings.contributions.record',
                    'loans.repayments.record',
                ],
            },
            {
                label: 'Member details',
                url: '/admin/migrations/members',
                permission: 'members.create',
            },
            {
                label: 'Savings starting balances',
                url: '/admin/migrations/savings',
                permission: 'savings.contributions.record',
            },
            {
                label: 'Loan repayments',
                url: '/admin/migrations/loans',
                permission: 'loans.repayments.record',
            },
        ],
    },
    {
        label: 'Savings Core',
        icon: PiggyBank,
        submenu: [
            {
                label: 'Overview',
                url: '/admin/savings',
                permission: 'savings.plans.view',
            },
            {
                label: 'Deposit Confirmations',
                url: '/admin/savings/contributions/pending',
                permission: 'savings.contributions.approve',
            },
            {
                label: 'TSCA Uploads',
                url: '/admin/uploads/tsca',
                permission: 'uploads.tsca.manage',
            },
            {
                label: 'TSCC Uploads',
                url: '/admin/uploads/tscc',
                permission: 'uploads.tscc.manage',
            },
        ],
    },
    {
        label: 'Commerce',
        icon: ShoppingCart,
        submenu: [
            {
                label: 'Sales (POS)',
                url: '/admin/commerce/pos',
                permission: 'commerce.sales.process',
            },
            {
                label: 'Sale History',
                url: '/admin/commerce/sales',
                permission: 'commerce.sales.view',
            },
            {
                label: 'Orders',
                url: '/admin/commerce/orders',
                permission: 'commerce.orders.view',
            },
            {
                label: 'Returns',
                url: '/admin/commerce/returns',
                permission: 'commerce.returns.manage',
            },
            {
                label: 'Inventory',
                url: '/admin/commerce/inventory',
                permission: 'commerce.inventory.manage',
            },
            {
                label: 'Trade Reports',
                url: '/admin/commerce/reports',
                permission: 'reports.view',
            },
            {
                label: 'Products Catalog',
                url: '/admin/commerce/catalog/products',
                permission: 'commerce.catalog.manage',
            },
            {
                label: 'Categories',
                url: '/admin/commerce/catalog/categories',
                permission: 'commerce.catalog.manage',
            },
            {
                label: 'Units of Measure',
                url: '/admin/commerce/catalog/units',
                permission: 'commerce.catalog.manage',
            },
        ],
    },
    {
        label: 'Procurement',
        icon: ClipboardList,
        submenu: [
            {
                label: 'Purchase Orders',
                url: '/admin/procurement/orders',
                permission: 'procurement.orders.view',
            },
            {
                label: 'Goods Received Notes',
                url: '/admin/commerce/grn',
                permission: 'commerce.grn.view',
            },
            {
                label: 'Procurement Reports',
                url: '/admin/reports/procurement',
                permission: 'reports.procurement.view',
            },
        ],
    },
    {
        label: 'Administration',
        icon: Settings,
        submenu: [
            {
                label: 'User management',
                url: adminUsersIndex.url(),
                permission: 'users.admins.manage',
            },
            {
                label: 'Roles & Permissions',
                url: '/admin/rbac/roles',
                permission: 'rbac.roles.manage',
            },
            {
                label: 'Audit Log',
                url: auditIndex.url(),
                permission: 'audit.view',
            },
            {
                label: 'Reports',
                url: '/admin/reports',
                permission: 'reports.view',
            },
            {
                label: 'Landing Page',
                url: '/admin/landing',
                permission: 'settings.view',
            },
            {
                label: 'Settings',
                url: '/admin/settings',
                permission: 'settings.view',
            },
        ],
    },
    {
        label: 'Accounting',
        icon: Wallet,
        submenu: [
            {
                label: 'Overview',
                url: '/admin/accounting',
                permission: 'accounting.dashboard.view',
            },
            {
                label: 'Journals',
                url: '/admin/accounting/journals',
                permission: 'accounting.journals.view',
            },
            {
                label: 'Petty Cash',
                url: '/admin/accounting/petty-cash',
                permission: 'accounting.petty-cash.view',
            },
            {
                label: 'Bills',
                url: '/admin/accounting/bills',
                permission: 'accounting.bills.view',
            },
            {
                label: 'Supplier Advances',
                url: '/admin/accounting/supplier-advances',
                permission: 'accounting.supplier-advances.view',
            },
            {
                label: 'Supplier Credits',
                url: '/admin/accounting/supplier-credits',
                permission: 'accounting.supplier-credits.view',
            },
            {
                label: 'Supplier Payments',
                url: '/admin/accounting/supplier-payments',
                permission: 'accounting.supplier-payments.view',
            },
            {
                label: 'Supplier WHT',
                url: '/admin/accounting/supplier-payments/wht',
                permission: 'accounting.supplier-wht.view',
            },
            {
                label: 'Suppliers',
                url: '/admin/accounting/suppliers',
                permission: [
                    'accounting.suppliers.view',
                    'accounting.suppliers.manage',
                ],
            },
            {
                label: 'Chart of Accounts',
                url: '/admin/accounting/accounts',
                permission: 'accounting.accounts.manage',
            },
            {
                label: 'Expense Vouchers',
                url: '/admin/accounting/vouchers',
                permission: 'accounting.vouchers.manage',
            },
            {
                label: 'General Ledger',
                url: '/admin/accounting/ledger',
                permission: 'accounting.ledger.view',
            },
            {
                label: 'Equity',
                url: '/admin/equity',
                permission: 'equity.view',
            },
            {
                label: 'Share Register',
                url: '/admin/equity/shares',
                permission: 'equity.view',
            },
            {
                label: 'Dividends',
                url: '/admin/equity/dividends',
                permission: 'equity.view',
            },
            {
                label: 'Fines',
                url: '/admin/equity/fines',
                permission: 'equity.view',
            },
        ],
    },
];

function isCurrentUrl(currentUrl: string, targetUrl: string): boolean {
    return currentUrl === targetUrl || currentUrl.startsWith(`${targetUrl}/`);
}

function NavItem({ item, active }: { item: NavLinkItem; active: boolean }) {
    const Icon = item.icon;

    return (
        <Link
            href={item.url}
            className={`nav-item ${active ? 'nav-item--active' : ''}`}
            aria-current={active ? 'page' : undefined}
        >
            <span className="nav-item__bar" aria-hidden="true" />
            <Icon size={18} className="nav-item__icon" aria-hidden="true" />
            <span className="nav-item__label">{item.label}</span>
        </Link>
    );
}

function ExpandableMenu({
    menu,
    currentUrl,
    authUser,
}: {
    menu: NavGroupItem;
    currentUrl: string;
    authUser: SharedProps['auth']['user'];
}) {
    const visibleSubItems = menu.submenu.filter(
        (subItem: any) =>
            !subItem.permission ||
            authUser.roles.includes('super_admin') ||
            hasAnyPermission(authUser.permissions, subItem.permission),
    );

    const isActive = visibleSubItems.some((subItem: any) =>
        isCurrentUrl(currentUrl, subItem.url),
    );
    const [isOpen, setIsOpen] = useState(isActive);

    if (visibleSubItems.length === 0) {
        return null;
    }

    const Icon = menu.icon;

    return (
        <div
            className={`nav-expandable ${isOpen ? 'nav-expandable--open' : ''}`}
        >
            <button
                type="button"
                className={`nav-item nav-item--parent ${isActive ? 'nav-item--active-parent' : ''}`}
                onClick={() => setIsOpen(!isOpen)}
                aria-expanded={isOpen}
            >
                {isActive && (
                    <span className="nav-item__bar" aria-hidden="true" />
                )}
                <Icon size={18} className="nav-item__icon" aria-hidden="true" />
                <span className="nav-item__label">{menu.label}</span>
                <ChevronRight
                    size={14}
                    className="nav-item__chevron"
                    aria-hidden="true"
                />
            </button>
            <div className="nav-submenu">
                {visibleSubItems.map((subItem: any) => {
                    const isSubActive = isCurrentUrl(currentUrl, subItem.url);

                    return (
                        <Link
                            key={subItem.url}
                            href={subItem.url}
                            className={`nav-subitem ${isSubActive ? 'nav-subitem--active' : ''}`}
                            aria-current={isSubActive ? 'page' : undefined}
                        >
                            {subItem.label}
                        </Link>
                    );
                })}
            </div>
        </div>
    );
}

export default function AdminLayout({ children, title }: AdminLayoutProps) {
    const { auth } = usePage<SharedProps>().props;
    const { url } = usePage();
    const [sidebarOpen, setSidebarOpen] = useState(false);

    const handleLogout = () => {
        router.post('/admin/logout');
    };

    const sidebar = (
        <aside className="admin-sidebar" aria-label="Admin navigation">
            {/* Sidebar header */}
            <div className="sidebar-header">
                <div className="sidebar-logo">
                    <div className="sidebar-logo__icon">
                        <Shield
                            size={20}
                            className="text-emerald-400"
                            aria-hidden="true"
                        />
                    </div>
                    <span className="sidebar-logo__text">Athrift</span>
                </div>
                <button
                    type="button"
                    className="sidebar-close lg:hidden"
                    onClick={() => setSidebarOpen(false)}
                    aria-label="Close navigation"
                >
                    <X size={20} />
                </button>
            </div>

            {/* Navigation */}
            <nav className="sidebar-nav" aria-label="Main navigation">
                {NAV_MENU.map((menu) => {
                    if (menu.submenu) {
                        return (
                            <ExpandableMenu
                                key={menu.label}
                                menu={menu}
                                currentUrl={url}
                                authUser={auth.user}
                            />
                        );
                    } else {
                        // Regular item
                        if (
                            menu.permission &&
                            !auth.user.roles.includes('super_admin') &&
                            !hasAnyPermission(
                                auth.user.permissions,
                                menu.permission,
                            )
                        ) {
                            return null;
                        }

                        return (
                            <NavItem
                                key={menu.url}
                                item={menu}
                                active={isCurrentUrl(url, menu.url)}
                            />
                        );
                    }
                })}
            </nav>

            {/* User footer */}
            <div className="sidebar-footer">
                <div className="sidebar-user">
                    <div className="sidebar-user__avatar" aria-hidden="true">
                        {auth.user.name.charAt(0).toUpperCase()}
                    </div>
                    <div className="sidebar-user__info">
                        <p className="sidebar-user__name">{auth.user.name}</p>
                        <p className="sidebar-user__email">{auth.user.email}</p>
                    </div>
                </div>
                <button
                    id="admin-logout-btn"
                    type="button"
                    onClick={handleLogout}
                    className="sidebar-logout"
                    aria-label="Log out"
                >
                    <LogOut size={16} aria-hidden="true" />
                    <span>Logout</span>
                </button>
            </div>
        </aside>
    );

    return (
        <div className="admin-shell">
            {/* Mobile sidebar overlay */}
            {sidebarOpen && (
                <div
                    className="sidebar-overlay"
                    onClick={() => setSidebarOpen(false)}
                    aria-hidden="true"
                />
            )}

            {/* Desktop sidebar */}
            <div className="admin-sidebar-desktop">{sidebar}</div>

            {/* Mobile sidebar (slide-over) */}
            <div
                className={`admin-sidebar-mobile ${sidebarOpen ? 'admin-sidebar-mobile--open' : ''}`}
            >
                {sidebar}
            </div>

            {/* Main content area */}
            <div className="admin-main">
                {/* Top bar */}
                <header className="admin-topbar">
                    <div className="admin-topbar__left">
                        <button
                            type="button"
                            className="topbar-hamburger"
                            onClick={() => setSidebarOpen(true)}
                            aria-label="Open navigation menu"
                            aria-expanded={sidebarOpen}
                        >
                            <span className="hamburger-line" />
                            <span className="hamburger-line" />
                            <span className="hamburger-line" />
                        </button>
                        {title && (
                            <h1 className="admin-topbar__title">{title}</h1>
                        )}
                    </div>
                    <div className="admin-topbar__right">
                        <button
                            type="button"
                            className="topbar-action"
                            aria-label="Notifications"
                        >
                            <Bell size={18} />
                        </button>
                        <div className="topbar-user">
                            <div
                                className="topbar-user__avatar"
                                aria-hidden="true"
                            >
                                {auth.user.name.charAt(0).toUpperCase()}
                            </div>
                            <ChevronDown
                                size={14}
                                className="topbar-user__chevron"
                                aria-hidden="true"
                            />
                        </div>
                    </div>
                </header>

                {/* Page content */}
                <AnimatePresence mode="wait">
                    <motion.main
                        key={url}
                        initial={{ opacity: 0, y: 15 }}
                        animate={{ opacity: 1, y: 0 }}
                        exit={{ opacity: 0, y: -15 }}
                        transition={{ duration: 0.3, ease: 'easeOut' }}
                        className="admin-content"
                        id="main-content"
                    >
                        {children}
                    </motion.main>
                </AnimatePresence>
            </div>

            {/* Global admin styles */}
            <style>{`
                :root {
                    --primary: #006c49;
                    --primary-bright: #10b981;
                    --primary-dim: #004d34;
                    --sidebar-bg: #0b1c30;
                    --sidebar-width: 260px;
                    --surface: #f8f9ff;
                    --surface-container: #e5eeff;
                    --surface-container-low: #eff4ff;
                    --on-surface: #0b1c30;
                    --on-surface-muted: #3c4a42;
                    --outline: #6c7a71;
                    --outline-variant: #bbcabf;
                    --topbar-height: 60px;
                    --error: #ba1a1a;
                    --tertiary: #494bd6;
                }

                *, *::before, *::after { box-sizing: border-box; }

                body {
                    margin: 0;
                    font-family: 'Inter', system-ui, sans-serif;
                    background: var(--surface);
                    color: var(--on-surface);
                }

                /* ── Shell ──────────────────────────────────────────────── */
                .admin-shell {
                    display: flex;
                    min-height: 100vh;
                }

                /* ── Sidebar ────────────────────────────────────────────── */
                .admin-sidebar-desktop {
                    display: none;
                    width: var(--sidebar-width);
                    flex-shrink: 0;
                }

                @media (min-width: 1024px) {
                    .admin-sidebar-desktop { display: block; }
                }

                .admin-sidebar-mobile {
                    position: fixed;
                    inset: 0;
                    z-index: 50;
                    transform: translateX(-100%);
                    transition: transform 300ms ease;
                    width: var(--sidebar-width);
                }

                .admin-sidebar-mobile--open {
                    transform: translateX(0);
                }

                .sidebar-overlay {
                    position: fixed;
                    inset: 0;
                    z-index: 40;
                    background: rgba(0,0,0,0.5);
                }

                .admin-sidebar {
                    width: var(--sidebar-width);
                    height: 100vh;
                    background: var(--sidebar-bg);
                    display: flex;
                    flex-direction: column;
                    position: sticky;
                    top: 0;
                    overflow-y: auto;
                    border-right: 1px solid rgba(255,255,255,0.06);
                }

                /* ── Sidebar Header ─────────────────────────────────────── */
                .sidebar-header {
                    padding: 20px 20px 16px;
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    border-bottom: 1px solid rgba(255,255,255,0.06);
                }

                .sidebar-logo {
                    display: flex;
                    align-items: center;
                    gap: 10px;
                }

                .sidebar-logo__icon {
                    width: 36px;
                    height: 36px;
                    background: rgba(16,185,129,0.15);
                    border: 1px solid rgba(16,185,129,0.25);
                    border-radius: 8px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                }

                .sidebar-logo__text {
                    font-size: 18px;
                    font-weight: 700;
                    color: #ffffff;
                    letter-spacing: -0.02em;
                }

                .sidebar-close {
                    background: none;
                    border: none;
                    color: rgba(255,255,255,0.5);
                    cursor: pointer;
                    padding: 4px;
                    border-radius: 4px;
                    display: flex;
                }

                /* ── Navigation ─────────────────────────────────────────── */
                .sidebar-nav {
                    flex: 1;
                    padding: 16px 0;
                    overflow-y: auto;
                }

                .nav-group {
                    padding: 0 0 16px;
                }

                .nav-group__label {
                    font-size: 10px;
                    font-weight: 700;
                    letter-spacing: 0.1em;
                    text-transform: uppercase;
                    color: rgba(255,255,255,0.3);
                    padding: 4px 20px 8px;
                    margin: 0;
                }

                .nav-item {
                    display: flex;
                    align-items: center;
                    gap: 10px;
                    padding: 9px 20px;
                    color: rgba(255,255,255,0.55);
                    text-decoration: none;
                    font-size: 13.5px;
                    font-weight: 500;
                    transition: color 150ms, background 150ms;
                    position: relative;
                    cursor: pointer;
                }

                .nav-item:hover {
                    color: rgba(255,255,255,0.9);
                    background: rgba(255,255,255,0.04);
                }

                .nav-item__bar {
                    position: absolute;
                    left: 0;
                    top: 4px;
                    bottom: 4px;
                    width: 3px;
                    border-radius: 0 2px 2px 0;
                    background: transparent;
                    transition: background 150ms;
                }

                .nav-item__icon {
                    flex-shrink: 0;
                    opacity: 0.7;
                    transition: opacity 150ms;
                }

                .nav-item--active {
                    color: #ffffff;
                    background: rgba(16,185,129,0.1);
                }

                .nav-item--active .nav-item__bar {
                    background: var(--primary-bright);
                }

                .nav-item--active .nav-item__icon {
                    opacity: 1;
                    color: var(--primary-bright);
                }

                .nav-item__chevron {
                    margin-left: auto;
                    transition: transform 200ms;
                    opacity: 0.5;
                }

                .nav-expandable--open .nav-item__chevron {
                    transform: rotate(90deg);
                }

                .nav-submenu {
                    display: none;
                    flex-direction: column;
                    padding-left: 38px;
                    padding-top: 4px;
                    padding-bottom: 8px;
                    gap: 4px;
                }

                .nav-expandable--open .nav-submenu {
                    display: flex;
                }

                .nav-subitem {
                    display: block;
                    padding: 8px 12px;
                    color: rgba(255,255,255,0.5);
                    text-decoration: none;
                    font-size: 13px;
                    border-radius: 6px;
                    transition: color 150ms, background 150ms;
                }

                .nav-subitem:hover {
                    color: rgba(255,255,255,0.9);
                    background: rgba(255,255,255,0.04);
                }

                .nav-subitem--active {
                    color: var(--primary-bright);
                    background: rgba(16,185,129,0.08);
                    font-weight: 500;
                }

                /* ── Sidebar Footer ─────────────────────────────────────── */
                .sidebar-footer {
                    padding: 16px 20px;
                    border-top: 1px solid rgba(255,255,255,0.06);
                    display: flex;
                    flex-direction: column;
                    gap: 12px;
                }

                .sidebar-user {
                    display: flex;
                    align-items: center;
                    gap: 10px;
                }

                .sidebar-user__avatar {
                    width: 32px;
                    height: 32px;
                    border-radius: 50%;
                    background: rgba(16,185,129,0.2);
                    border: 1px solid rgba(16,185,129,0.3);
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    font-size: 13px;
                    font-weight: 600;
                    color: var(--primary-bright);
                    flex-shrink: 0;
                }

                .sidebar-user__info {
                    flex: 1;
                    min-width: 0;
                }

                .sidebar-user__name {
                    font-size: 13px;
                    font-weight: 600;
                    color: #ffffff;
                    margin: 0;
                    white-space: nowrap;
                    overflow: hidden;
                    text-overflow: ellipsis;
                }

                .sidebar-user__email {
                    font-size: 11px;
                    color: rgba(255,255,255,0.4);
                    margin: 0;
                    white-space: nowrap;
                    overflow: hidden;
                    text-overflow: ellipsis;
                    font-family: 'JetBrains Mono', monospace;
                }

                .sidebar-logout {
                    display: flex;
                    align-items: center;
                    gap: 8px;
                    padding: 8px 10px;
                    background: rgba(255,255,255,0.04);
                    border: 1px solid rgba(255,255,255,0.08);
                    border-radius: 6px;
                    color: rgba(255,255,255,0.5);
                    font-size: 13px;
                    font-family: inherit;
                    cursor: pointer;
                    transition: background 150ms, color 150ms;
                    width: 100%;
                    justify-content: center;
                }

                .sidebar-logout:hover {
                    background: rgba(186,26,26,0.15);
                    border-color: rgba(186,26,26,0.3);
                    color: #fca5a5;
                }

                /* ── Main Area ──────────────────────────────────────────── */
                .admin-main {
                    flex: 1;
                    display: flex;
                    flex-direction: column;
                    min-width: 0;
                    min-height: 100vh;
                }

                .admin-topbar {
                    height: var(--topbar-height);
                    background: #ffffff;
                    border-bottom: 1px solid var(--outline-variant);
                    padding: 0 32px;
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    position: sticky;
                    top: 0;
                    z-index: 30;
                }

                .admin-topbar__left {
                    display: flex;
                    align-items: center;
                    gap: 16px;
                }

                .admin-topbar__title {
                    font-size: 16px;
                    font-weight: 600;
                    color: var(--on-surface);
                    margin: 0;
                    letter-spacing: -0.01em;
                }

                .admin-topbar__right {
                    display: flex;
                    align-items: center;
                    gap: 12px;
                }

                .topbar-hamburger {
                    display: flex;
                    flex-direction: column;
                    gap: 4px;
                    background: none;
                    border: none;
                    cursor: pointer;
                    padding: 8px;
                    border-radius: 6px;
                }

                @media (min-width: 1024px) {
                    .topbar-hamburger { display: none; }
                }

                .hamburger-line {
                    display: block;
                    width: 20px;
                    height: 2px;
                    background: var(--on-surface);
                    border-radius: 2px;
                }

                .topbar-action {
                    width: 36px;
                    height: 36px;
                    border-radius: 8px;
                    background: var(--surface-container-low);
                    border: 1px solid var(--outline-variant);
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    cursor: pointer;
                    color: var(--on-surface-muted);
                    transition: background 150ms;
                }

                .topbar-action:hover {
                    background: var(--surface-container);
                }

                .topbar-user {
                    display: flex;
                    align-items: center;
                    gap: 6px;
                    cursor: pointer;
                    padding: 4px 8px;
                    border-radius: 8px;
                    transition: background 150ms;
                }

                .topbar-user:hover {
                    background: var(--surface-container);
                }

                .topbar-user__avatar {
                    width: 32px;
                    height: 32px;
                    border-radius: 50%;
                    background: rgba(0,108,73,0.12);
                    border: 1px solid rgba(0,108,73,0.2);
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    font-size: 13px;
                    font-weight: 600;
                    color: var(--primary);
                }

                .topbar-user__chevron {
                    color: var(--outline);
                }

                .admin-content {
                    flex: 1;
                    padding: 32px;
                }

                @media (max-width: 640px) {
                    .admin-topbar { padding: 0 16px; }
                    .admin-content { padding: 20px 16px; }
                }
            `}</style>
        </div>
    );
}
