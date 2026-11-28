import { toast } from 'sonner';

interface BeforeInstallPromptEvent extends Event {
    prompt: () => Promise<void>;
    userChoice: Promise<{
        outcome: 'accepted' | 'dismissed';
        platform: string;
    }>;
}

const INSTALL_DISMISSED_KEY = 'athrift:pwa-install-dismissed';
const VAPID_STORAGE_KEY = 'athrift:vapid-public-key';
const PUSH_SUBSCRIPTION_URL = '/portal/push/subscriptions';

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

// ---------------------------------------------------------------------------
// Web Push
// ---------------------------------------------------------------------------

export function pushNotificationsSupported(): boolean {
    return (
        'serviceWorker' in navigator &&
        'PushManager' in window &&
        'Notification' in window
    );
}

export async function hasPushSubscription(): Promise<boolean> {
    if (!pushNotificationsSupported()) {
        return false;
    }

    const registration = await navigator.serviceWorker.ready;
    const subscription = await registration.pushManager.getSubscription();

    return subscription !== null;
}

/**
 * Ask for notification permission and register this browser for push.
 * Must be called from a user gesture; safe to call again (upserts by endpoint).
 */
export async function enablePushNotifications(
    publicKey: string,
): Promise<boolean> {
    if (!pushNotificationsSupported() || publicKey === '') {
        toast.error('Push notifications are not available on this device.');

        return false;
    }

    try {
        const permission = await Notification.requestPermission();

        if (permission !== 'granted') {
            toast.error('Notification permission was not granted.');

            return false;
        }

        const registration = await navigator.serviceWorker.ready;
        const existing = await registration.pushManager.getSubscription();
        const subscription =
            existing ??
            (await registration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: urlBase64ToUint8Array(publicKey),
            }));

        if (!(await savePushSubscription(subscription))) {
            return false;
        }

        rememberVapidKey(publicKey);

        toast.success('Push notifications enabled', {
            description:
                'Loan, repayment, and order updates will arrive on this device.',
        });

        return true;
    } catch (error) {
        console.error('Unable to enable push notifications', error);
        toast.error('Unable to enable push notifications on this device.');

        return false;
    }
}

export async function disablePushNotifications(): Promise<boolean> {
    if (!pushNotificationsSupported()) {
        return false;
    }

    try {
        const registration = await navigator.serviceWorker.ready;
        const subscription = await registration.pushManager.getSubscription();

        if (subscription === null) {
            return true;
        }

        const endpoint = subscription.endpoint;

        await subscription.unsubscribe();
        await fetch(PUSH_SUBSCRIPTION_URL, {
            method: 'DELETE',
            credentials: 'same-origin',
            headers: requestHeaders(),
            body: JSON.stringify({ endpoint }),
        });

        toast.success('Push notifications disabled');

        return true;
    } catch (error) {
        console.error('Unable to disable push notifications', error);
        toast.error('Unable to disable push notifications.');

        return false;
    }
}

/**
 * Browsers rotate push subscriptions; re-register the fresh one when the
 * service worker reports a change.
 */
export function registerPushResubscribe(): void {
    if (!('serviceWorker' in navigator)) {
        return;
    }

    navigator.serviceWorker.addEventListener('message', (event) => {
        const data = event.data as { type?: string } | null;

        if (data?.type !== 'PUSH_SUBSCRIPTION_CHANGED') {
            return;
        }

        const publicKey = storedVapidKey();

        if (publicKey !== null) {
            void resubscribePush(publicKey);
        }
    });
}

async function resubscribePush(publicKey: string): Promise<void> {
    try {
        const registration = await navigator.serviceWorker.ready;
        let subscription = await registration.pushManager.getSubscription();

        if (subscription === null) {
            if (Notification.permission !== 'granted') {
                return;
            }

            subscription = await registration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: urlBase64ToUint8Array(publicKey),
            });
        }

        await savePushSubscription(subscription);
    } catch (error) {
        console.error('Unable to refresh the push subscription', error);
    }
}

async function savePushSubscription(
    subscription: PushSubscription,
): Promise<boolean> {
    const response = await fetch(PUSH_SUBSCRIPTION_URL, {
        method: 'POST',
        credentials: 'same-origin',
        headers: requestHeaders(),
        body: JSON.stringify(subscription.toJSON()),
    });

    if (!response.ok) {
        toast.error('Your browser subscription could not be saved.');

        return false;
    }

    return true;
}

function requestHeaders(): Record<string, string> {
    return {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-TOKEN': csrfToken(),
    };
}

function csrfToken(): string {
    return (
        document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.content ?? ''
    );
}

function rememberVapidKey(publicKey: string): void {
    try {
        window.localStorage.setItem(VAPID_STORAGE_KEY, publicKey);
    } catch {
        // Storage can be unavailable in private browsing; re-subscribe is optional.
    }
}

function storedVapidKey(): string | null {
    try {
        return window.localStorage.getItem(VAPID_STORAGE_KEY);
    } catch {
        return null;
    }
}

function urlBase64ToUint8Array(base64String: string): Uint8Array<ArrayBuffer> {
    const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
    const base64 = (base64String + padding)
        .replace(/-/g, '+')
        .replace(/_/g, '/');
    const raw = window.atob(base64);
    const output = new Uint8Array(new ArrayBuffer(raw.length));

    for (let index = 0; index < raw.length; index += 1) {
        output[index] = raw.charCodeAt(index);
    }

    return output;
}
