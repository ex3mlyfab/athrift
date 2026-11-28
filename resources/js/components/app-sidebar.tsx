import { Link, usePage } from '@inertiajs/react';
import {
    Bell,
    BookOpen,
    Briefcase,
    CreditCard,
    DoorOpen,
    FolderGit2,
    LayoutGrid,
    PiggyBank,
    Receipt,
    Store,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes/portal';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: '/portal/dashboard',
        icon: LayoutGrid,
    },
    {
        title: 'My Savings',
        href: '/portal/savings',
        icon: PiggyBank,
    },
    {
        title: 'My Loans',
        href: '/portal/loans',
        icon: Briefcase,
    },
    {
        title: 'Shop',
        href: '/portal/shop',
        icon: Store,
    },
    {
        title: 'My Orders',
        href: '/portal/orders',
        icon: Receipt,
    },
    {
        title: 'My Credit',
        href: '/portal/credit',
        icon: CreditCard,
    },
    {
        title: 'End Membership',
        href: '/portal/membership/exit',
        icon: DoorOpen,
    },
];

const footerNavItems: NavItem[] = [
    {
        title: 'Repository',
        href: 'https://github.com/laravel/react-starter-kit',
        icon: FolderGit2,
    },
    {
        title: 'Documentation',
        href: 'https://laravel.com/docs/starter-kits#react',
        icon: BookOpen,
    },
];

export function AppSidebar() {
    const { unread_notifications: unreadNotifications } = usePage().props;

    const navItems: NavItem[] = [
        ...mainNavItems,
        {
            title: 'Notifications',
            href: '/portal/notifications',
            icon: Bell,
            badge: unreadNotifications,
        },
    ];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={navItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
