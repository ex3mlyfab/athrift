<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Notifications\LoanApprovedNotification;
use App\Notifications\LoanDisbursedNotification;
use App\Notifications\OrderReadyNotification;
use App\Notifications\RepaymentReminderNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    /**
     * Human labels for the notification classes members can receive today.
     *
     * @var array<class-string, string>
     */
    private const TITLES = [
        LoanApprovedNotification::class => 'Loan approved',
        LoanDisbursedNotification::class => 'Loan disbursed',
        RepaymentReminderNotification::class => 'Repayment reminder',
        OrderReadyNotification::class => 'Order ready',
    ];

    public function index(Request $request): Response
    {
        $notifications = $request->user()
            ->notifications()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (DatabaseNotification $notification): array => [
                'id' => $notification->id,
                'title' => self::TITLES[$notification->type] ?? 'Notification',
                'message' => (string) ($notification->data['message'] ?? ''),
                'url' => $notification->data['url'] ?? null,
                'read_at' => $notification->read_at?->toIso8601String(),
                'created_at' => $notification->created_at?->toIso8601String(),
            ]);

        return Inertia::render('portal/notifications', [
            'notifications' => $notifications,
            'unread' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function markRead(Request $request, string $notification): RedirectResponse
    {
        $request->user()
            ->unreadNotifications()
            ->whereKey($notification)
            ->update(['read_at' => now()]);

        return back();
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('success', 'All notifications marked as read.');
    }
}
