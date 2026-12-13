<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $type = $request->query('type', 'all');

        $user = Auth::user();
        $base = Notification::forUser($user->id);

        // One round-trip instead of five: every tally is derived from the same
        // base query via conditional aggregation. Against the remote database
        // each avoided count() saves a full ~300ms network round-trip.
        $tally = (clone $base)->selectRaw(
            'COUNT(*) as all_count'
            . ', SUM(CASE WHEN is_read = false THEN 1 ELSE 0 END) as unread_count'
            . ", SUM(CASE WHEN type = 'complaint' THEN 1 ELSE 0 END) as complaint_count"
            . ", SUM(CASE WHEN type = 'new_rating' THEN 1 ELSE 0 END) as new_rating_count"
            . ", SUM(CASE WHEN type = 'operator_response' THEN 1 ELSE 0 END) as operator_response_count"
        )->first();

        $counts = [
            'all' => (int) $tally->all_count,
            'unread' => (int) $tally->unread_count,
            'complaint' => (int) $tally->complaint_count,
            'new_rating' => (int) $tally->new_rating_count,
            'operator_response' => (int) $tally->operator_response_count,
        ];

        $query = clone $base;

        if ($type === 'unread') {
            $query->unread();
        } elseif (in_array($type, ['complaint', 'new_rating', 'operator_response'])) {
            $query->where('type', $type);
        } else {
            $type = 'all';
        }

        $notifications = $query->with('rating.operator.user', 'rating.response')
            ->latest()
            ->paginate(20)
            ->withQueryString();

        if ($request->wantsJson()) {
            $signature = md5(
                $notifications->pluck('id')->implode(',') .
                ($notifications->hasMorePages() ? 'M' : 'E')
            );

            return response()->json([
                'html' => view('notifications.list', compact('notifications', 'type'))->render(),
                'signature' => $signature,
                'counts' => $counts,
                'unreadCount' => $counts['unread'],
                'hasItems' => $notifications->count() > 0,
            ]);
        }

        return view('notifications.index', compact('notifications', 'type', 'counts'));
    }

    public function markAsRead(Notification $notification)
    {
        if ((int) $notification->user_id !== (int) Auth::id()) {
            abort(403);
        }

        $notification->update(['is_read' => true]);

        $user = Auth::user();

        if ($user->isOperatorPresident()) {
            return redirect()->route('president.dashboard');
        }

        // Complaints — and operator responses to a complaint — both live on the
        // Complaints page. Jump straight to the exact reference number (across
        // all statuses) so the officer lands on the response they need instead
        // of scrolling the ratings list to find it.
        if (in_array($notification->type, ['complaint', 'operator_response'], true)
            && $notification->rating
            && $notification->rating->complaint_type) {
            $route = $user->isSuperadmin() ? 'superadmin.complaints' : 'tfrb-officer.complaints';
            return redirect()->route($route, [
                // Complaint notifications are actionable work for TFRB /
                // superadmin. Keep the destination explicit so a forwarded
                // case never lands in the read-only Monitoring tab.
                'view' => 'action',
                'source' => 'actionable',
                'filter' => 'all',
                'search' => $notification->rating->reference_number,
            ]);
        }

        if ($notification->rating_id) {
            $route = $user->isSuperadmin() ? 'superadmin.ratings' : 'tfrb-officer.ratings';
            return redirect()->route($route);
        }

        if ($user->isSuperadmin()) {
            return redirect()->route('superadmin.dashboard');
        }

        return redirect()->route('tfrb-officer.dashboard');
    }

    public function markReadAjax(Notification $notification)
    {
        if ((int) $notification->user_id !== (int) Auth::id()) {
            abort(403);
        }

        if (!$notification->is_read) {
            $notification->update(['is_read' => true]);
        }

        return response()->json([
            'ok' => true,
            'unread_count' => Notification::forUser(Auth::id())->unread()->count(),
        ]);
    }

    public function markAllAsRead()
    {
        Notification::forUser(Auth::id())->unread()->update(['is_read' => true]);

        // A query-builder update() bypasses model events, so the cached unread
        // badge (see NotificationComposer) must be cleared by hand here.
        Cache::forget('notif_unread:' . Auth::id());

        return back()->with('success', 'All notifications marked as read.');
    }

    public function summary()
    {
        return response()->json([
            'unreadCount' => Notification::forUser(Auth::id())->unread()->count(),
        ]);
    }

    public function refresh(Request $request)
    {
        $user = Auth::user();
        $privateEnabled = (bool) config('services.supabase.realtime_private_enabled', false);

        file_put_contents('/tmp/notif_refresh_debug.log', "User: " . ($user ? $user->id : 'null') . " Private: " . ($privateEnabled ? 'true' : 'false') . PHP_EOL, FILE_APPEND);

        if (! $privateEnabled) {
            // When private realtime is disabled, no refresh signals are sent
            return response()->json(['messages' => 0]);
        }

        // Debug: check what notifications exist for this user
        $allNotifs = Notification::forUser($user->id)->latest()->take(50)->get();
        file_put_contents('/tmp/notif_refresh_debug.log', "All notifications for user {$user->id}: " . $allNotifs->count() . PHP_EOL, FILE_APPEND);
        foreach ($allNotifs as $n) {
            file_put_contents('/tmp/notif_refresh_debug.log', "  Notif: user_id={$n->user_id} type={$n->type}" . PHP_EOL, FILE_APPEND);
        }

        $notifications = Notification::forUser($user->id)
            ->latest()
            ->take(50)
            ->get();

        file_put_contents('/tmp/notif_refresh_debug.log', "Notifications count: " . $notifications->count() . PHP_EOL, FILE_APPEND);

        $messages = [];
        foreach ($notifications as $notification) {
            $topic = 'trifair-user-' . $user->id;

            $payload = [
                'type' => 'refresh',
                'id' => $notification->id,
            ];

            if (property_exists($notification, 'rating_id') && $notification->rating_id) {
                $payload['rating_id'] = $notification->rating_id;
            }

            $messages[] = [
                'topic' => $topic,
                'payload' => $payload,
            ];
        }

        file_put_contents('/tmp/notif_refresh_debug.log', "Messages: " . json_encode($messages) . PHP_EOL, FILE_APPEND);

        return response()->json(['messages' => $messages]);
    }
}
