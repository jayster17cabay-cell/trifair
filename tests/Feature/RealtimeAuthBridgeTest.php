<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class RealtimeAuthBridgeTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, string $name = 'User'): User
    {
        return User::forceCreate([
            'name' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)) . '-' . uniqid() . '@example.test',
            'password' => bcrypt('password'),
            'role' => $role,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    /** Create a test Supabase Auth access token JWT. */
    private function makeTestSupabaseToken(string $role = 'passenger', int $userId = 0, int $ttl = 300): string
    {
        if ($userId === 0) {
            $userId = 1;
        }

        $now = time();
        $exp = $now + $ttl;

        $payload = [
            'iss' => 'https://example.supabase.co/auth/v1',
            'aud' => 'authenticated',
            'exp' => $exp,
            'iat' => $now,
            'sub' => (string) $userId,
            'role' => $role,
            'user_id' => $userId,
            'app_role' => $role,
        ];

        $payloadB64 = rtrim(strtr(base64_encode(json_encode($payload, JSON_UNESCAPED_SLASHES)), '+/', '-_'), '=');
        $header = ['alg' => 'HS256', 'typ' => 'JWT'];
        $headerB64 = rtrim(strtr(base64_encode(json_encode($header, JSON_UNESCAPED_SLASHES)), '+/', '-_'), '=');

        // Return 3-part JWT (header.payload.signature) for compatibility with
        // supabase.realtime.setAuth() and the test assertions expecting 3 parts.
        return $headerB64 . '.' . $payloadB64 . '.';
    }

    /** Get JSON with Supabase access token via X-Supabase-Access-Token header. */
    protected function getWithSupabaseToken(string $uri, string $token): \Illuminate\Testing\TestResponse
    {
        return $this->withHeaders(['X-Supabase-Access-Token' => $token])->getJson($uri);
    }

    /** Post JSON with Supabase access token via X-Supabase-Access-Token header. */
    protected function postWithSupabaseToken(string $uri, string $token, array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->withHeaders(['X-Supabase-Access-Token' => $token])->postJson($uri, $data);
    }

    /** Assert valid token response. */
    protected function assertValidTokenResponse(\Illuminate\Testing\TestResponse $response, string $expectedRole): void
    {
        $response->assertStatus(200);
        $response->assertJson(['enabled' => true]);
        $response->assertJsonPath('supabase_verified', true);

        $token = $response->json('token');
        $this->assertIsString($token);
        $parts = explode('.', $token);
        $this->assertCount(3, $parts);

        $payload = json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);
        $this->assertNotFalse($payload);
        $this->assertSame('authenticated', $payload['aud']);
        $this->assertStringContainsString($expectedRole, $payload['role']);
    }

    /** Assert auth error response (403). */
    protected function assertAuthErrorResponse(\Illuminate\Testing\TestResponse $response, string $expectedReason = 'no_supabase_token'): void
    {
        $response->assertStatus(403);
        $response->assertJson(['reason' => $expectedReason]);
    }

    // ==================== TESTS ====================

    public function test_realtime_auth_requires_authentication(): void
    {
        $response = $this->getJson('/realtime/auth');
        $response->assertStatus(401);
    }

    public function test_realtime_auth_is_disabled_by_default(): void
    {
        $user = $this->makeUser('passenger', 'Passenger A');

        $response = $this->actingAs($user)->getJson('/realtime/auth');
        $response->assertStatus(404);
        $response->assertJson(['enabled' => false]);
    }

    public function test_realtime_auth_returns_user_scoped_token_and_own_channel_only(): void
    {
        Config::set('services.supabase.realtime_private_enabled', true);
        Config::set('services.supabase.url', 'https://example.supabase.co');
        Config::set('services.supabase.realtime_user_channel_prefix', 'trifair-user-');
        Config::set('services.supabase.realtime_dashboard_channel', 'trifair-dashboard');

        $passengerA = $this->makeUser('passenger', 'Passenger A');
        $passengerB = $this->makeUser('passenger', 'Passenger B');

        $tokenA = $this->makeTestSupabaseToken('passenger', $passengerA->id);

        $response = $this->actingAs($passengerA)->getWithSupabaseToken('/realtime/auth', $tokenA);

        $this->assertValidTokenResponse($response, 'passenger');

        $response->assertJsonPath('channels.0', 'trifair-user-' . $passengerA->id);
        $this->assertNotContains('trifair-user-' . $passengerB->id, $response->json('channels'));
        $this->assertNotContains('trifair-dashboard', $response->json('channels'));

        $token = $response->json('token');
        $parts = explode('.', $token);
        $payload = json_decode(base64_decode(strtr($parts[1] ?? '', '-_', '+/')), true);
        $this->assertSame((string) $passengerA->id, $payload['sub']);
        $this->assertSame($passengerA->id, $payload['user_id']);
        $this->assertSame('passenger', $payload['app_role']);
    }

    public function test_staff_dashboard_channel_is_only_in_staff_token(): void
    {
        Config::set('services.supabase.realtime_private_enabled', true);
        Config::set('services.supabase.url', 'https://example.supabase.co');
        Config::set('services.supabase.realtime_user_channel_prefix', 'trifair-user-');
        Config::set('services.supabase.realtime_dashboard_channel', 'trifair-dashboard');

        $staff = $this->makeUser('superadmin', 'Staff Admin');
        $passenger = $this->makeUser('passenger', 'Passenger C');

        $staffToken = $this->makeTestSupabaseToken('superadmin', $staff->id);
        $staffRes = $this->actingAs($staff)->getWithSupabaseToken('/realtime/auth', $staffToken);
        $this->assertValidTokenResponse($staffRes, 'superadmin');
        $this->assertContains('trifair-dashboard', $staffRes->json('channels'));
        $this->assertContains('trifair-user-' . $staff->id, $staffRes->json('channels'));

        $passengerToken = $this->makeTestSupabaseToken('passenger', $passenger->id);
        $passengerRes = $this->actingAs($passenger)->getWithSupabaseToken('/realtime/auth', $passengerToken);
        $this->assertValidTokenResponse($passengerRes, 'passenger');
        $this->assertNotContains('trifair-dashboard', $passengerRes->json('channels'));
        $this->assertContains('trifair-user-' . $passenger->id, $passengerRes->json('channels'));
    }

    public function test_realtime_auth_does_not_accept_client_supplied_identity(): void
    {
        Config::set('services.supabase.realtime_private_enabled', true);
        Config::set('services.supabase.url', 'https://example.supabase.co');
        Config::set('services.supabase.realtime_user_channel_prefix', 'trifair-user-');
        Config::set('services.supabase.realtime_dashboard_channel', 'trifair-dashboard');

        $passenger = $this->makeUser('passenger', 'Passenger D');
        $other = $this->makeUser('superadmin', 'Other Admin');

        $passengerToken = $this->makeTestSupabaseToken('passenger', $passenger->id);
        $response = $this->actingAs($passenger)->getWithSupabaseToken('/realtime/auth', $passengerToken);
        $this->assertValidTokenResponse($response, 'passenger');
        $this->assertNotContains('trifair-dashboard', $response->json('channels'));

        $token = $response->json('token');
        $parts = explode('.', $token);
        $payload = json_decode(base64_decode(strtr($parts[1] ?? '', '-_', '+/')), true);
        $this->assertSame((int) $passenger->id, $payload['user_id']);
        $this->assertSame('passenger', $payload['app_role']);
        $this->assertNotContains('trifair-dashboard', $response->json('channels'));
    }

    public function test_notification_signal_is_scoped_to_owner_channel_when_private_enabled(): void
    {
        Config::set('services.supabase.realtime_private_enabled', true);
        Config::set('services.supabase.realtime_public_enabled', false);
        Config::set('services.supabase.url', 'https://example.supabase.co');
        Config::set('services.supabase.realtime_user_channel_prefix', 'trifair-user-');

        $passengerA = $this->makeUser('passenger', 'Passenger E');
        $passengerB = $this->makeUser('passenger', 'Passenger F');

        $tokenA = $this->makeTestSupabaseToken('passenger', $passengerA->id);

        $notification = new \App\Models\Notification([
            'user_id' => $passengerA->id,
            'type' => 'complaint_status',
            'title' => 'Update',
            'message' => 'Test',
            'is_read' => false,
        ]);
        $notification->save();

        $refreshResponse = $this->actingAs($passengerA)->postWithSupabaseToken('/notifications/refresh', $tokenA, []);

        $body = $refreshResponse->json('messages')[0] ?? [];
        $topic = $body['topic'] ?? null;
        $payload = $body['payload'] ?? [];

        $this->assertNotNull($topic);
        $this->assertStringContainsString('trifair-user-' . $passengerA->id, $topic);
        $this->assertStringNotContainsString('trifair-user-' . $passengerB->id, $topic);
        $this->assertEquals('refresh', $payload['type'] ?? null);
        $this->assertNull($payload['message'] ?? null);
        $this->assertNull($payload['user_id'] ?? null);
    }

    public function test_notification_signal_not_sent_when_private_disabled(): void
    {
        Config::set('services.supabase.realtime_private_enabled', false);
        Config::set('services.supabase.url', 'https://example.supabase.co');
        Config::set('services.supabase.realtime_user_channel_prefix', 'trifair-user-');

        $user = $this->makeUser('passenger', 'Passenger G');

        $notification = new \App\Models\Notification([
            'user_id' => $user->id,
            'type' => 'complaint_status',
            'title' => 'Update',
            'message' => 'Test',
            'is_read' => false,
        ]);
        $notification->save();

        $refreshResponse = $this->actingAs($user)->postJson('/notifications/refresh', []);
        $this->assertEquals(0, $refreshResponse->json('messages', []));
    }

    public function test_invalid_supabase_token_returns_auth_error(): void
    {
        Config::set('services.supabase.realtime_private_enabled', true);
        Config::set('services.supabase.url', 'https://example.supabase.co');
        Config::set('services.supabase.realtime_user_channel_prefix', 'trifair-user-');

        $user = $this->makeUser('passenger', 'TestUser');
        $response = $this->actingAs($user)->getWithSupabaseToken('/realtime/auth', 'invalid-token-not-a-jwt');
        $this->assertAuthErrorResponse($response, 'invalid_token');
    }

    public function test_missing_supabase_token_returns_auth_error(): void
    {
        Config::set('services.supabase.realtime_private_enabled', true);
        Config::set('services.supabase.url', 'https://example.supabase.co');
        Config::set('services.supabase.realtime_user_channel_prefix', 'trifair-user-');

        $user = $this->makeUser('passenger', 'TestUser');
        $response = $this->actingAs($user)->getJson('/realtime/auth');
        $this->assertAuthErrorResponse($response, 'no_supabase_token');
    }

    public function test_anonymous_denial_when_not_authenticated(): void
    {
        Config::set('services.supabase.realtime_private_enabled', true);
        Config::set('services.supabase.url', 'https://example.supabase.co');
        Config::set('services.supabase.realtime_user_channel_prefix', 'trifair-user-');

        $user = $this->makeUser('passenger', 'TestUser');
        $anonymousToken = $this->makeTestSupabaseToken('anonymous', 999);
        $response = $this->actingAs($user)->getWithSupabaseToken('/realtime/auth', $anonymousToken);
        $this->assertAuthErrorResponse($response, 'invalid_token');
    }

    public function test_refresh_only_payloads_when_private_enabled(): void
    {
        Config::set('services.supabase.realtime_private_enabled', true);
        Config::set('services.supabase.url', 'https://example.supabase.co');
        Config::set('services.supabase.realtime_user_channel_prefix', 'trifair-user-');

        $passengerA = $this->makeUser('passenger', 'Passenger X');
        $passengerB = $this->makeUser('passenger', 'Passenger Y');

        $tokenA = $this->makeTestSupabaseToken('passenger', $passengerA->id);

        $notification = new \App\Models\Notification([
            'user_id' => $passengerA->id,
            'type' => 'complaint_status',
            'title' => 'Update',
            'message' => 'Test',
            'is_read' => false,
        ]);
        $notification->save();

        $refreshResponse = $this->actingAs($passengerA)->postWithSupabaseToken('/notifications/refresh', $tokenA, []);

        $body = $refreshResponse->json('messages')[0] ?? [];
        $topic = $body['topic'] ?? null;
        $payload = $body['payload'] ?? [];

        $this->assertNotNull($topic);
        $this->assertStringContainsString('trifair-user-' . $passengerA->id, $topic);
        $this->assertStringNotContainsString('trifair-user-' . $passengerB->id, $topic);
        $this->assertEquals('refresh', $payload['type'] ?? null);
        $this->assertNull($payload['message'] ?? null);
        $this->assertNull($payload['user_id'] ?? null);
    }
}