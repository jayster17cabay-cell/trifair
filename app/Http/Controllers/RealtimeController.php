<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

/**
 * Realtime auth status endpoint.
 *
 * This application authenticates users via Laravel sessions (not Supabase Auth),
 * so browser clients do not have a Supabase access token that can be validated as
 * the same Laravel user. Private Supabase Realtime is therefore unavailable here
 * and clients must use the built-in polling fallback.
 *
 * Security:
 * - Requires an authenticated Laravel session.
 * - Never mints or exposes Supabase service-role/private signing credentials.
 * - Returns only a non-sensitive availability response.
 */
class RealtimeController extends Controller
{
    public function token(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            abort(403);
        }

        if ((bool) config('services.supabase.realtime_private_enabled', false) === false) {
            return response()->json([
                'enabled' => false,
                'reason' => 'private_realtime_disabled',
                'fallback_available' => true,
            ]);
        }

        // Private realtime requires a Supabase Auth session token tied to the same
        // authenticated identity. This app does not issue Supabase Auth sessions,
        // so do not attempt token minting or accept unverifiable client tokens.
        return response()->json([
            'enabled' => false,
            'reason' => 'supabase_session_unavailable',
            'fallback_available' => true,
        ]);
    }
}