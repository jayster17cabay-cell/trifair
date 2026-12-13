<?php

namespace App\Helpers;

class SupabaseRealtimeAuth
{
    /**
     * Mint a short-lived Supabase-compatible JWT for the authenticated Laravel user.
     *
     * The token is used only for Realtime authorization (RLS on realtime.messages /
     * channel policies). It is NOT a service-role key and MUST NOT be exposed to
     * unauthenticated clients.
     *
     * @return array{token:string,expires_at:int}|null
     */
    public static function tokenForUser(\App\Models\User $user): ?array
    {
        $secret = (string) config('services.supabase.jwt_secret', '');
        $url = rtrim((string) config('services.supabase.url', ''), '/');
        if ($secret === '' || $url === '') {
            return null;
        }

        $ttl = max(60, min(3600, (int) config('services.supabase.realtime_jwt_ttl', 300)));
        $now = time();
        $exp = $now + $ttl;

        $payload = [
            // Supabase expects `sub` as a string (UUID for GoTrue users). We use
            // a stable app-scoped subject and also include explicit user_id claim
            // for RLS policies.
            'sub' => (string) $user->id,
            'role' => 'authenticated',
            'aud' => 'authenticated',
            'iat' => $now,
            'exp' => $exp,
            'iss' => $url . '/auth/v1',
            'app_role' => (string) $user->role,
            'user_id' => (int) $user->id,
        ];

        $header = ['alg' => 'HS256', 'typ' => 'JWT'];
        $segments = [
            self::base64UrlEncode(json_encode($header, JSON_UNESCAPED_SLASHES)),
            self::base64UrlEncode(json_encode($payload, JSON_UNESCAPED_SLASHES)),
        ];
        $signingInput = implode('.', $segments);
        $signature = hash_hmac('sha256', $signingInput, $secret, true);
        $segments[] = self::base64UrlEncode($signature);

        return [
            'token' => implode('.', $segments),
            'expires_at' => $exp,
        ];
    }

    public static function canIssue(): bool
    {
        return (string) config('services.supabase.jwt_secret', '') !== ''
            && rtrim((string) config('services.supabase.url', ''), '/') !== '';
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
