<?php

namespace App\Http\Controllers;

use App\Helpers\SupabaseRealtimeAuth;
use Illuminate\Http\Request;

class RealtimeController extends Controller
{
    /**
     * Return a short-lived Supabase Realtime JWT for the authenticated Laravel user.
     *
     * Security:
     * - Requires an authenticated Laravel session.
     * - Never accepts user id/role from the client.
     * - Returns no token unless private realtime is enabled and server secret is configured.
     * - Token is scoped to the current user and expires quickly.
     */
    public function token(Request $request)
    {
        if (!(bool) config('services.supabase.realtime_private_enabled', false)) {
            return response()->json(['enabled' => false], 404);
        }

        $user = $request->user();
        if (!$user) {
            abort(401);
        }

        $issued = SupabaseRealtimeAuth::tokenForUser($user);
        if (!$issued) {
            return response()->json(['enabled' => false, 'reason' => 'not_configured'], 503);
        }

        $channels = [(string) config('services.supabase.realtime_user_channel_prefix', 'trifair-user-') . $user->id];
        if ($user->isSuperadmin() || $user->isTfrbOfficer()) {
            $channels[] = (string) config('services.supabase.realtime_dashboard_channel', 'trifair-dashboard');
        }

        return response()->json([
            'enabled' => true,
            'token' => $issued['token'],
            'expires_at' => $issued['expires_at'],
            // Informational only; server-side RLS/JWT claims are the real authority.
            'channels' => array_values(array_unique($channels)),
        ]);
    }
}
