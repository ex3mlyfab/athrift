import { usePage } from '@inertiajs/react';
import { BellOff, BellRing, Loader2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import {
    disablePushNotifications,
    enablePushNotifications,
    hasPushSubscription,
    pushNotificationsSupported,
} from '@/pwa';

export default function PushNotificationsCard() {
    const { vapid_public_key: vapidPublicKey } = usePage().props;

    const [supported] = useState(() => pushNotificationsSupported());
    const [subscribed, setSubscribed] = useState(false);
    const [busy, setBusy] = useState(false);
    const [permission, setPermission] = useState<NotificationPermission>(() =>
        pushNotificationsSupported() ? Notification.permission : 'default',
    );

    useEffect(() => {
        if (!supported) {
            return;
        }

        let active = true;

        void hasPushSubscription()
            .then((isSubscribed) => {
                if (active) {
                    setSubscribed(isSubscribed);
                }
            })
            .catch(() => undefined);

        return () => {
            active = false;
        };
    }, [supported]);

    if (!supported) {
        return null;
    }

    const enable = async () => {
        setBusy(true);

        const enabled = await enablePushNotifications(vapidPublicKey ?? '');

        setSubscribed(enabled);
        setPermission(Notification.permission);
        setBusy(false);
    };

    const disable = async () => {
        setBusy(true);

        const disabled = await disablePushNotifications();

        setSubscribed(!disabled);
        setBusy(false);
    };

    return (
        <div className="space-y-4">
            <Heading
                variant="small"
                title="Push notifications"
                description="Get loan, repayment, and order updates on this device, even when Athrift is closed."
            />

            <div className="flex flex-col gap-4 rounded-xl border border-border/60 bg-card p-4 sm:flex-row sm:items-center sm:justify-between">
                <div className="flex items-start gap-3">
                    <div
                        className={`rounded-full p-2.5 ${
                            subscribed
                                ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-400'
                                : 'bg-muted text-muted-foreground'
                        }`}
                    >
                        {subscribed ? (
                            <BellRing className="h-5 w-5" />
                        ) : (
                            <BellOff className="h-5 w-5" />
                        )}
                    </div>
                    <div>
                        <p className="text-sm font-semibold text-foreground">
                            {subscribed
                                ? 'Notifications are on for this device'
                                : 'Notifications are off for this device'}
                        </p>
                        <p className="text-sm text-muted-foreground">
                            {permission === 'denied'
                                ? 'Your browser has blocked notifications. Allow them in the site settings to turn this on.'
                                : subscribed
                                  ? 'Repayment reminders and order updates will pop up here.'
                                  : 'Turn this on to be alerted about repayments and order updates.'}
                        </p>
                    </div>
                </div>

                <Button
                    type="button"
                    variant={subscribed ? 'outline' : 'default'}
                    disabled={
                        busy ||
                        (permission === 'denied' && !subscribed) ||
                        (!subscribed && !vapidPublicKey)
                    }
                    onClick={subscribed ? disable : enable}
                    data-test="toggle-push-notifications"
                >
                    {busy && <Loader2 className="h-4 w-4 animate-spin" />}
                    {subscribed ? 'Disable' : 'Enable notifications'}
                </Button>
            </div>
        </div>
    );
}
