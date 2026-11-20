import { toast } from 'sonner';

interface BeforeInstallPromptEvent extends Event {
    prompt: () => Promise<void>;
    userChoice: Promise<{
        outcome: 'accepted' | 'dismissed';
        platform: string;
    }>;
}

const INSTALL_DISMISSED_KEY = 'athrift:pwa-install-dismissed';

function wasInstallDismissed(): boolean {
    try {
        return window.sessionStorage.getItem(INSTALL_DISMISSED_KEY) === '1';
    } catch {
        return false;
    }
}

function rememberInstallDismissed(): void {
    try {
        window.sessionStorage.setItem(INSTALL_DISMISSED_KEY, '1');
    } catch {
        // Storage can be unavailable in private browsing; the prompt is optional.
    }
}

/**
 * Registers the privacy-safe service worker in production and removes any
 * stale registration during development so HMR is never served from cache.
 */
export function registerServiceWorker(): void {
    if (!('serviceWorker' in navigator)) {
        return;
    }

    if (import.meta.env.DEV) {
        void navigator.serviceWorker
            .getRegistrations()
            .then((registrations) =>
                Promise.all(
                    registrations.map((registration) =>
                        registration.unregister(),
                    ),
                ),
            )
            .catch(() => undefined);

        return;
    }

    const hadController = navigator.serviceWorker.controller !== null;
    let refreshing = false;

    navigator.serviceWorker.addEventListener('controllerchange', () => {
        if (!hadController || refreshing) {
            return;
        }

        refreshing = true;
        window.location.reload();
    });

    window.addEventListener('load', () => {
        void navigator.serviceWorker
            .register('/sw.js', { scope: '/' })
            .catch((error: unknown) => {
                console.error('Service worker registration failed', error);
            });
    });
}

/**
 * Shows a single, session-scoped install prompt when the browser fires
 * `beforeinstallprompt`. Dismissal is remembered for the session only.
 */
export function registerInstallPrompt(): void {
    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();

        const promptEvent = event as BeforeInstallPromptEvent;

        if (wasInstallDismissed()) {
            return;
        }

        window.setTimeout(() => {
            const toastId = toast('Install Athrift', {
                description:
                    'Add Athrift to your home screen for quick, app-like access.',
                duration: 12_000,
                action: {
                    label: 'Install',
                    onClick: () => {
                        void promptEvent
                            .prompt()
                            .then(() => promptEvent.userChoice)
                            .then((choice) => {
                                if (choice.outcome === 'dismissed') {
                                    rememberInstallDismissed();
                                }

                                toast.dismiss(toastId);
                            })
                            .catch(() => undefined);
                    },
                },
                onDismiss: () => rememberInstallDismissed(),
            });
        }, 4_000);
    });

    window.addEventListener('appinstalled', () => {
        rememberInstallDismissed();
        toast.success('Athrift installed', {
            description: 'Launch it any time from your home screen.',
        });
    });
}
