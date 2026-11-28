import type { Auth } from '@/types/auth';

declare module 'react' {
    // eslint-disable-next-line @typescript-eslint/no-unused-vars
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            unread_notifications: number;
            vapid_public_key: string | null;
            impersonating: {
                admin_name: string;
                admin_email: string | null;
                started_at: string | null;
                expires_at: string | null;
                stop_url: string;
            } | null;
            [key: string]: unknown;
        };
    }
}
