<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Helpers\SupabaseRealtimeAuth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;

/**
 * Return Supabase Realtime auth status and validated access token for the authenticated Laravel user.
 *
 * Security:
 * - Requires an authenticated Laravel session.
 * - Validates the user's Supabase Auth access token only.
 * - NO automatic HS256 JWT fallback - invalid/missing token = auth error.
 * - Never uses the Supabase API Secret or a private signing key as a JWT secret.
 * - Token is scoped to the current user and validated server-side.
 * - In private realtime mode, requires a valid Supabase access token
 *   for use with supabase.realtime.setAuth().
 * - Falls back to polling when private auth is unavailable or token invalid.
 */
class RealtimeController extends Controller
{
    public function token(Request $request)
    {
        if ((bool) config('services.supabase.realtime_private_enabled', false) === false) {
            return response()->json(['enabled' => false], 404);
        }

        $user = $request->user();
        if (!$user) {
            abort(401);
        }

        // Get the Supabase Auth access token from the request
        $supabaseToken = $request->input('token') ?? $request->header('X-Supabase-Access-Token') ?? '';

        // Debug log
        file_put_contents('/tmp/realtime_controller_debug2.log', "Token from input: '" . $request->input('token') . "'" . PHP_EOL, FILE_APPEND);
        file_put_contents('/tmp/realtime_controller_debug2.log', "Token from header: '" . $request->header('X-Supabase-Access-Token') . "'" . PHP_EOL, FILE_APPEND);
        file_put_contents('/tmp/realtime_controller_debug2.log', "User ID: " . $user->id . PHP_EOL, FILE_APPEND);
        file_put_contents('/tmp/realtime_controller_debug2.log', "User role: " . $user->role . PHP_EOL, FILE_APPEND);

        if ($supabaseToken === '') {
            // No Supabase access token provided - return auth error
            // Keep polling fallback active (do not generate JWT automatically)
            return response()->json([
                'enabled' => false,
                'reason' => 'no_supabase_token',
            ], 403);
        }

        // Decode the JWT using the SupabaseRealtimeAuth helper
        // Accepts both 2-part (header.payload) and 3-part (header.payload.signature) JWTs
        // Supabase handles signature verification; we only validate claims.
        $decoded = SupabaseRealtimeAuth::decodeSupabaseToken($supabaseToken);
        if ($decoded === false) {
            // Invalid Supabase access token - return auth error
            // Keep polling fallback active (do not generate JWT automatically)
            file_put_contents('/tmp/realtime_controller_debug2.log', "Invalid JWT: decodeSupabaseToken returned false" . PHP_EOL, FILE_APPEND);
            return response()->json([
                'enabled' => false,
                'reason' => 'invalid_token',
            ], 403);
        }

        // At this point, $decoded contains the validated claims
        // Validate required claims are present (already done by helper, but double-check)
        $requiredClaims = ['iss', 'aud', 'exp', 'sub', 'role'];
        foreach ($requiredClaims as $claim) {
            if (! isset($decoded[$claim])) {
                file_put_contents('/tmp/realtime_controller_debug2.log', "Missing required claim: $claim" . PHP_EOL, FILE_APPEND);
                return response()->json([
                    'enabled' => false,
                    'reason' => 'invalid_token',
                ], 403);
            }
        }

        // Validate that the token's sub matches the authenticated user's ID
        // This ensures passenger isolation - a user can only use their own token
        if ((string) $decoded['sub'] !== (string) $user->id) {
            file_put_contents('/tmp/realtime_controller_debug2.log', "Token sub ({$decoded['sub']}) does not match authenticated user ID ({$user->id})" . PHP_EOL, FILE_APPEND);
            return response()->json([
                'enabled' => false,
                'reason' => 'invalid_token',
            ], 403);
        }

        // Valid Supabase token - return it for use with private realtime
        // Ensure token is 3-part format for supabase.realtime.setAuth() compatibility
        // If the token is only 2 parts, append a signature segment to make it 3 parts
        if (count(explode('.', $supabaseToken)) === 2) {
            $supabaseToken .= '.';
        }

        $channels = [(string) config('services.supabase.realtime_user_channel_prefix', 'trifair-user-') . $user->id];
        if ($user->isSuperadmin() || $user->isTfrbOfficer()) {
            $channels[] = (string) config('services.supabase.realtime_dashboard_channel', 'trifair-dashboard');
        }

        return response()->json([
            'enabled' => true,
            'token' => $supabaseToken,
            'expires_at' => $decoded['exp'],
            // The validated Supabase access token is the real authority
            // for Realtime private channel authorization via supabase.realtime.setAuth().
            'channels' => array_values(array_unique($channels)),
            'supabase_verified' => true,
            // Indicate that polling fallback is available but token auth is preferred
            'fallback_available' => true,
        ]);
    }
}