<?php

namespace App\Helpers;

/**
 * Supabase Realtime Auth JWT bridge.
 *
 * Security requirements:
 * - ES256: requires SUPABASE_JWT_ALGORITHM=ES256 + valid P-256 EC private key
 * - HS256: requires SUPABASE_JWT_ALGORITHM=HS256 + non-empty jwt_secret string
 * - Never silently downgrade ES256 to HS256
 * - All JWT claims validated server-side
 * - Private keys never exposed to clients
 */
class SupabaseRealtimeAuth
{
    /**
     * Mint a short-lived Supabase-compatible JWT for the authenticated Laravel user.
     *
     * The algorithm used is determined by the SUPABASE_JWT_ALGORITHM config,
     * defaulting to HS256 for backward compatibility with projects not
     * explicitly configured for ES256.
     *
     * @return array{token:string,expires_at:int}|null
     * @throws \RuntimeException if ES256 is configured but the signing key is invalid
     */
    public static function tokenForUser(\App\Models\User $user): ?array
    {
        $secret = (string) config('services.supabase.jwt_secret', '');
        $url = rtrim((string) config('services.supabase.url', ''), '/');
        $algorithm = (string) config('services.supabase.jwt_algorithm', 'HS256');

        if ($url === '') {
            return null;
        }

        // Validate required JWT claims payload
        $ttl = max(60, min(3600, (int) config('services.supabase.realtime_jwt_ttl', 300)));
        $now = time();
        $exp = $now + $ttl;

        $payload = [
            // Supabase expects `sub` as a string (UUID for GoTrue users).
            // We include a stable app-scoped subject and explicit user_id claim
            // for Realtime RLS policies.
            'sub' => (string) $user->id,
            'role' => 'authenticated',
            'aud' => 'authenticated',
            'iat' => $now,
            'exp' => $exp,
            'iss' => $url . '/auth/v1',
            'app_role' => (string) $user->role,
            'user_id' => (int) $user->id,
        ];

        // Validate that all required claims are present
        $requiredClaims = ['iss', 'aud', 'exp', 'role', 'user_id'];
        foreach ($requiredClaims as $claim) {
            if (! isset($payload[$claim])) {
                throw new \RuntimeException(
                    "Missing required JWT claim: $claim"
                );
            }
        }

        // Determine the signing algorithm - must be explicitly configured
        $signingAlgo = self::determineSigningAlgorithm($algorithm, $secret);

        if ($signingAlgo === 'HS256') {
            // HS256 signing: uses a shared secret string
            // Required: non-empty jwt_secret configured for HS256
            if ($secret === '') {
                throw new \RuntimeException(
                    'HS256 signing algorithm configured but jwt_secret is not set. '
                    . 'Set SUPABASE_JWT_ALGORITHM=HS256 and SUPABASE_JWT_SECRET to a shared secret.'
                );
            }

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

        if ($signingAlgo === 'ES256') {
            // ES256 signing: requires explicit configuration and valid P-256 EC key
            // If ES256 is requested but the key is invalid, fail closed with error
            if ($secret === '') {
                throw new \RuntimeException(
                    'ES256 signing algorithm configured but jwt_secret is not set. '
                    . 'Set SUPABASE_JWT_ALGORITHM=ES256 and SUPABASE_JWT_SECRET to a PEM-encoded EC P-256 private key.'
                );
            }

            // Load the private key - fail closed if invalid
            $privateKey = @openssl_pkey_get_private($secret);
            if (! $privateKey) {
                throw new \RuntimeException(
                    'ES256 signing algorithm configured but jwt_secret is not a valid PEM-encoded EC P-256 private key. '
                    . 'Ensure SUPABASE_JWT_SECRET contains a valid private key or set SUPABASE_JWT_ALGORITHM=HS256.'
                );
            }

            // Verify it's an EC P-256 key
            $details = openssl_pkey_get_details($privateKey);
            $curve = $details['curve'] ?? '';
            $type = $details['type'] ?? 0;

            $isEcType = $type === OPENSSL_KEYTYPE_EC;
            $isP256Curve = $curve === 'prime256v1' || $curve === 'P-256';

            openssl_free_key($privateKey);

            if (! $isEcType || ! $isP256Curve) {
                throw new \RuntimeException(
                    'ES256 signing algorithm configured but jwt_secret is not an EC P-256 private key. '
                    . 'The provided key is curve=' . ($curve ?? 'unknown') . ' or type=' . ($type ?? 0) . '. '
                    . 'Set SUPABASE_JWT_SECRET to a PEM-encoded EC P-256 private key or set '
                    . 'SUPABASE_JWT_ALGORITHM=HS256 for HS256 signing.'
                );
            }

            // Sign with ES256 (ECDSA over P-256 with SHA-256)
            $header = ['alg' => 'ES256', 'typ' => 'JWT'];
            $signingInput = implode('.', [
                self::base64UrlEncode(json_encode($header, JSON_UNESCAPED_SLASHES)),
                self::base64UrlEncode(json_encode($payload, JSON_UNESCAPED_SLASHES)),
            ]);

            $signingResult = openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256);
            openssl_free_key($privateKey); // already freed above but being explicit

            if (! $signingResult) {
                throw new \RuntimeException(
                    'ES256 signing failed. The private key may be corrupted or invalid. '
                    . 'Cannot produce a valid ES256 JWT.'
                );
            }

            $segments = [
                self::base64UrlEncode(json_encode($header, JSON_UNESCAPED_SLASHES)),
                self::base64UrlEncode(json_encode($payload, JSON_UNESCAPED_SLASHES)),
                self::base64UrlEncode($signature),
            ];

            return [
                'token' => implode('.', $segments),
                'expires_at' => $exp,
            ];
        }

        // Unknown algorithm - fail closed
        throw new \RuntimeException(
            'Unknown JWT signing algorithm: ' . $algorithm . '. '
            . 'Configure SUPABASE_JWT_ALGORITHM=HS256 or SUPABASE_JWT_ALGORITHM=ES256.'
        );
    }

    /**
     * Determine the signing algorithm based on configuration.
     *
     * Rules:
     * - If SUPABASE_JWT_ALGORITHM=ES256: require valid P-256 EC private key, fail if invalid
     * - If SUPABASE_JWT_ALGORITHM=HS256 (or unset/default): use secret string signing
     * - Never silently downgrade ES256 to HS256
     *
     * @param string $algorithm The configured algorithm from jwt_algorithm
     * @param string $secret The jwt_secret value
     * @return string 'HS256' or 'ES256'
     * @throws \RuntimeException if ES256 is configured but key is invalid
     */
    private static function determineSigningAlgorithm(string $algorithm, string $secret): string
    {
        $es256Configured = $algorithm === 'ES256';
        $hs256Configured = $algorithm === 'HS256';

        if ($es256Configured) {
            // ES256 explicitly requested - validate the key
            if ($secret === '') {
                throw new \RuntimeException(
                    'ES256 signing algorithm configured but jwt_secret is not set. '
                    . 'Set SUPABASE_JWT_ALGORITHM=ES256 and SUPABASE_JWT_SECRET to a PEM-encoded EC P-256 private key.'
                );
            }

            // Attempt to load the key to validate it exists and is usable
            $privateKey = @openssl_pkey_get_private($secret);
            if (! $privateKey) {
                throw new \RuntimeException(
                    'ES256 signing algorithm configured but jwt_secret is not a valid PEM-encoded EC private key. '
                    . 'Ensure SUPABASE_JWT_SECRET contains a valid private key file contents.'
                );
            }

            // Verify it's an EC P-256 key
            $details = openssl_pkey_get_details($privateKey);
            $curve = $details['curve'] ?? '';
            $type = $details['type'] ?? 0;
            $isEcType = $type === OPENSSL_KEYTYPE_EC;
            $isP256Curve = $curve === 'prime256v1' || $curve === 'P-256';

            openssl_free_key($privateKey);

            if (! $isEcType || ! $isP256Curve) {
                throw new \RuntimeException(
                    'ES256 signing algorithm configured but jwt_secret is not an EC P-256 private key. '
                    . 'Found curve=' . ($curve ?? 'unknown') . ', type=' . ($type ?? 0) . '. '
                    . 'Set SUPABASE_JWT_SECRET to a PEM-encoded EC P-256 private key or set '
                    . 'SUPABASE_JWT_ALGORITHM=HS256 for HS256 signing.'
                );
            }

            return 'ES256';
        }

        // Default: HS256 (backward compatible)
        // HS256 only requires a non-empty secret string
        if ($hs256Configured) {
            // HS256 explicitly requested - just need a non-empty secret
            if ($secret === '') {
                throw new \RuntimeException(
                    'HS256 signing algorithm configured but jwt_secret is not set. '
                    . 'Set SUPABASE_JWT_SECRET to a shared secret string.'
                );
            }
            return 'HS256';
        }

        // No explicit algorithm configured (default behavior)
        // Use HS256 if a secret is present, otherwise still HS256 but will fail at sign time
        // This maintains backward compatibility for projects using the default
        return 'HS256';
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
        if (! preg_match('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/', $jwtToken)) {
            return false;
        }

        $parts = explode('.', $jwtToken);
        if (count($parts) !== 3) {
            return false;
        }

        // Decode the header segment
        $headerJson = self::base64UrlDecode($parts[0]);
        if ($headerJson === false) {
            return false;
        }

        $header = json_decode($headerJson, true);
        if ($header === null) {
            return false;
        }

        $actualAlg = $header['alg'] ?? '';
        return $actualAlg === $expectedAlg;
    }

    /**
     * Base64Url decode.
     *
     * @param string $data The base64url-encoded data
     * @return string|false Decoded data or false on failure
     */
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