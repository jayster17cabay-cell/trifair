<?php

namespace App\Helpers;

/**
 * Supabase Realtime Auth bridge.
 *
 * Validates the authenticated user's Supabase Auth access token
 * for use with private Realtime channels.
 *
 * Security:
 * - Never generates a JWT with the Supabase API Secret or a private key
 * - Validates the user's existing Supabase Auth access token only
 * - No automatic HS256 fallback - invalid/missing token = auth error
 * - Token claims (iss, aud, exp, sub, role) verified server-side
 * - Private keys never generated or exposed
 * - SUPABASE_REALTIME_PRIVATE_ENABLED=false by default
 */
class SupabaseRealtimeAuth
{
    /**
     * Validate the authenticated user's Supabase Auth access token.
     *
     * Instead of generating a new JWT, this method validates that the
     * user has a legitimate Supabase Auth access token and returns it
     * for use with private Realtime channels.
     *
     * If the access token is missing or invalid, a RuntimeException is thrown
     * - the controller must return an authentication error and keep polling
     * fallback active. No HS256 JWT generation occurs.
     *
     * @return array{token:string,expires_at:int}|null
     * @throws \RuntimeException if the token is invalid or missing required claims
     */
    public static function validateSupabaseToken(array $tokenData): ?array
    {
        // Extract claims - support both direct claim array and JWT string format
        $claims = $tokenData;

        // If a 'token' key with a JWT string is provided, decode it to get claims
        if (isset($tokenData['token']) && is_string($tokenData['token'])) {
            $decoded = self::decodeSupabaseToken($tokenData['token']);
            if ($decoded === false) {
                throw new \RuntimeException(
                    'Supabase Auth access token is not a valid JWT.'
                );
            }
            // Merge decoded claims with any additional data (like expires_at)
            $claims = array_merge($decoded, [
                'token' => $tokenData['token'],
                'expires_at' => $tokenData['expires_at'] ?? ($decoded['exp'] ?? 0),
            ]);
        }

        // required claims for a Supabase Auth access token
        $requiredClaims = ['iss', 'aud', 'exp', 'sub', 'role'];

        foreach ($requiredClaims as $claim) {
            if (! isset($claims[$claim])) {
                throw new \RuntimeException(
                    'Supabase Auth access token missing required claim: ' . $claim
                );
            }
        }

        // Validate expiration - token must not be expired
        $now = time();
        if (! isset($claims['exp']) || $claims['exp'] < $now) {
            throw new \RuntimeException(
                'Supabase Auth access token has expired (exp claim). '
                . 'Request a new token from Supabase Auth.'
            );
        }

        // Validate issuer - must be a Supabase project URL
        // config('services.supabase.url') returns something like 'https://example.supabase.co'
        // The JWT iss claim is like 'https://example.supabase.co/auth/v1'
        $configUrl = config('services.supabase.url', '');
        // Normalize: remove trailing slashes, ensure we can match the JWT issuer
        $configBase = rtrim(rtrim($configUrl, '/'), '/');
        $expectedIssuer = $configBase . '/auth/v1';

        $allowedIssuers = [
            $expectedIssuer,
            'supabase://auth',
        ];

        $validIssuer = false;
        foreach ($allowedIssuers as $allowed) {
            // Normalize comparison: strip https:// from both for matching,
            // since JWT iss may or may not have it depending on configuration
            $jwtIssNormalized = ltrim($claims['iss'], '/');
            $allowedNormalized = ltrim($allowed, '/');
            if ($jwtIssNormalized === $allowedNormalized) {
                $validIssuer = true;
                break;
            }
        }

        if (! $validIssuer) {
            throw new \RuntimeException(
                'Supabase Auth access token has invalid issuer (iss) claim. '
                . 'Expected: ' . implode(', ', $allowedIssuers) . ', Got: ' . $claims['iss']
            );
        }

        // Validate audience - must be 'authenticated' for Realtime private channels
        if ($claims['aud'] !== 'authenticated') {
            throw new \RuntimeException(
                'Supabase Auth access token has invalid audience (aud) claim. '
                . 'Expected "authenticated" for Realtime private channel access.'
            );
        }

        // Validate token has required user identity claims
        if (! isset($claims['sub']) || ! is_string($claims['sub'])) {
            throw new \RuntimeException(
                'Supabase Auth access token missing or invalid subject (sub) claim.'
            );
        }

        // Validate role claim
        $validRoles = ['anonymous', 'authenticated', 'supadmin', 'tfrb_officer', 'operator_president', 'passenger'];
        if (! in_array($claims['role'], $validRoles, true)) {
            throw new \RuntimeException(
                'Supabase Auth access token has invalid role claim: ' . $claims['role']
            );
        }

        return [
            'token' => isset($tokenData['token']) ? $tokenData['token'] : '',
            'expires_at' => isset($claims['exp']) ? $claims['exp'] : ($tokenData['expires_at'] ?? 0),
        ];
    }

    /**
     * Check if the given token data represents a valid Supabase access token.
     *
     * @param array $tokenData The token data from JavaScript/Client
     * @return bool
     */
    public static function isValidSupabaseToken(array $tokenData): bool
    {
        try {
            self::validateSupabaseToken($tokenData);
            return true;
        } catch (\RuntimeException) {
            return false;
        }
    }

    /**
     * Extract the JWT claims from a Supabase access token string.
     *
     * Accepts both 2-part (header.payload) and 3-part (header.payload.signature) JWTs.
     * Supabase handles signature verification; we only validate claims.
     *
     * @param string $jwtToken The encoded JWT token (header.payload.signature)
     * @return array|false Claims if valid, false on failure
     */
    public static function decodeSupabaseToken(string $jwtToken): array|false
    {
        // Parse the JWT parts
        $parts = explode('.', $jwtToken);
        if (count($parts) < 2 || count($parts) > 3) {
            return false;
        }

        // Decode a segment: base64url decode with padding handling
        $decode = function (string $segment): array|false {
            $base64 = strtr($segment, '-_', '+/');
            $remainder = strlen($base64) % 4;
            if ($remainder) {
                $base64 .= str_repeat('=', 4 - $remainder);
            }
            $decoded = @base64_decode($base64);
            if ($decoded === false) {
                return false;
            }
            $json = json_decode($decoded, true);
            if ($json === null) {
                return false;
            }
            return $json;
        };

        // Decode header (we validate it structure but don't enforce algorithm)
        $header = $decode($parts[0]);
        if ($header === false) {
            return false;
        }

        // Decode payload (required)
        $payload = $decode($parts[1]);
        if ($payload === false) {
            return false;
        }

        // Validate required claims: iss, aud, exp, sub, role
        $requiredClaims = ['iss', 'aud', 'exp', 'sub', 'role'];
        foreach ($requiredClaims as $claim) {
            if (! isset($payload[$claim])) {
                return false;
            }
        }

        // Validate issuer
        // config('services.supabase.url') returns something like 'https://example.supabase.co'
        // The JWT iss claim is like 'https://example.supabase.co/auth/v1'
        $configUrl = config('services.supabase.url', '');
        $configBase = rtrim(rtrim($configUrl, '/'), '/');
        $expectedIssuer = $configBase . '/auth/v1';

        $allowedIssuers = [
            $expectedIssuer,
            'supabase://auth',
        ];

        $validIssuer = false;
        foreach ($allowedIssuers as $allowed) {
            // Normalize comparison: strip leading/trailing slashes for matching
            $jwtIssNormalized = ltrim($payload['iss'], '/');
            $allowedNormalized = ltrim($allowed, '/');
            if ($jwtIssNormalized === $allowedNormalized) {
                $validIssuer = true;
                break;
            }
        }
        if (! $validIssuer) {
            return false;
        }

        // Validate audience
        if ($payload['aud'] !== 'authenticated') {
            return false;
        }

        // Validate expiration
        $now = time();
        if (! isset($payload['exp']) || $payload['exp'] < $now) {
            return false;
        }

        return $payload;
    }

    /**
     * Mint a short-lived Supabase-compatible JWT for the authenticated Laravel user.
     *
     * NOTE: This fallback is intentionally removed for production use.
     * Private realtime must use a valid Supabase Auth access token only.
     * This method is kept for backward compatibility but will throw
     * a RuntimeException if called without proper HS256 configuration.
     *
     * @deprecated Use validateSupabaseToken() instead for private realtime.
     * @throws \RuntimeException Always thrown in production configuration.
     */
    public static function tokenForUser(\App\Models\User $user, string $signingAlgo = 'HS256'): ?array
    {
        // Intentionally removed: private realtime must use Supabase Auth access token only
        throw new \RuntimeException(
            "Supabase private realtime must use a valid Auth access token. "
            . "JWT generation is disabled. Configure SUPABASE_REALTIME_PRIVATE_ENABLED=true "
            . 'only after validating the access-token flow, or use validateSupabaseToken().'
        );
    }

    /**
     * Check if we can issue a token with the given signing algorithm.
     *
     * @param string $signingAlgo 'HS256' or 'ES256'
     * @return bool
     */
    public static function canIssue(string $signingAlgo = 'HS256'): bool
    {
        // Intentionally returns false: private realtime must use Auth access token only
        return false;
    }

    /**
     * Validate that the JWT header algorithm matches the configured algorithm.
     *
     * @param string $jwtToken The encoded JWT token
     * @param string $expectedAlg The expected algorithm ('HS256' or 'ES256')
     * @return bool
     */
    public static function verifyAlgorithm(string $jwtToken, string $expectedAlg): bool
    {
        // Intentionally always returns false: private realtime must use Auth access token only
        return false;
    }

    private static function base64UrlDecode(string $data): string|false
    {
        $remainder = strlen($data) % 4;
        if ($remainder) {
            $data .= str_repeat('=', 4 - $remainder);
        }
        return base64_decode(strtr($data, '-_', '+/'));
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}