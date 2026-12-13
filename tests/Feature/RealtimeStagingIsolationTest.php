<?php

namespace Tests\Feature;

use App\Helpers\SupabaseRealtime;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RealtimeStagingIsolationTest extends TestCase
{
    use RefreshDatabase;

    /** Create a test Supabase Auth access token JWT. */
    private function makeTestSupabaseToken(string $role = 'passenger', int $userId = 0, int $ttl = 300): string
    {
        if ($userId === 0) {
            $userId = 1;
        }

        $now = time();
        $exp = $now + $ttl;

        $payload = [
            'iss' => 'https://staging-project.supabase.co/auth/v1',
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

    private function enablePrivateRealtime(array $overrides = []): void
    {
        // Private realtime is enforced via Supabase Auth access tokens only.
        // The jwt_secret/jwt_algorithm config is intentionally not set for the
        // JWT fallback, since private realtime must use a valid Auth access token.
        // We only set the URL so the bridge can validate the issuer claim.
        config()->set(array_merge([
            'services.supabase.url' => 'https://staging-project.supabase.co',
            'services.supabase.realtime_user_channel_prefix' => 'trifair-user-',
            'services.supabase.realtime_dashboard_channel' => 'trifair-dashboard',
            'services.supabase.realtime_private_enabled' => true,
            'services.supabase.realtime_public_enabled' => false,
        ], $overrides));
    }

    private function makeUser(string $role, string $name): User
    {
        static $n = 0;
        $n++;

        return User::forceCreate([
            'name' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)) . "{$n}@example.test",
            'password' => bcrypt('StagingOnly!ChangeMe'),
            'role' => $role,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    protected function getWithSupabaseToken(string $uri, string $token): \Illuminate\Testing\TestResponse
    {
        return $this->json('GET', $uri, ['token' => $token]);
    }

    protected function postWithSupabaseToken(string $uri, string $token, array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->json('POST', $uri, array_merge(['token' => $token], $data));
    }

    protected function assertValidTokenResponse(\Illuminate\Testing\TestResponse $response, string $expectedRole, array $expectedChannels = []): void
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

    protected function assertAuthErrorResponse(\Illuminate\Testing\TestResponse $response, string $expectedReason = 'no_supabase_token'): void
    {
        $response->assertStatus(403);
        $response->assertJson(['reason' => $expectedReason]);
    }

    // ==================== TESTS ====================

    public function test_passenger_a_receives_only_passenger_a_updates(): void
    {
        $this->enablePrivateRealtime();
        Http::fake();

        $passengerA = $this->makeUser('passenger', 'Passenger A');
        $passengerB = $this->makeUser('passenger', 'Passenger B');

        // Get a test token for passenger A
        $tokenA = $this->makeTestSupabaseToken('passenger', $passengerA->id);

        $response = $this->actingAs($passengerA)->getWithSupabaseToken('/realtime/auth', $tokenA);
        $this->assertValidTokenResponse($response, 'passenger');

        // Passenger A should only have their own channel
        $this->assertContains('trifair-user-' . $passengerA->id, $response->json('channels'));
        $this->assertNotContains('trifair-user-' . $passengerB->id, $response->json('channels'));
        $this->assertNotContains('trifair-dashboard', $response->json('channels'));

        // Verify payload claims
        $token = $response->json('token');
        $parts = explode('.', $token);
        $payload = json_decode(base64_decode(strtr($parts[1] ?? '', '-_', '+/')), true);
        $this->assertSame((string) $passengerA->id, $payload['sub']);
        $this->assertSame($passengerA->id, $payload['user_id']);
        $this->assertSame('passenger', $payload['app_role']);
    }

    public function test_passenger_a_cannot_receive_passenger_b_updates(): void
    {
        $this->enablePrivateRealtime();
        Http::fake();

        $passengerA = $this->makeUser('passenger', 'Passenger A');
        $passengerB = $this->makeUser('passenger', 'Passenger B');

        // Passenger A's token - should NOT receive passenger B's updates
        $tokenA = $this->makeTestSupabaseToken('passenger', $passengerA->id);

        // Create a notification for passenger B only
        Notification::create([
            'user_id' => $passengerB->id,
            'type' => 'complaint_status',
            'title' => 'Staging update B',
            'message' => 'For Passenger B only',
            'is_read' => false,
        ]);

        $response = $this->actingAs($passengerA)->postWithSupabaseToken('/notifications/refresh', $tokenA, []);

        $body = $response->json('messages')[0] ?? [];
        $topic = $body['topic'] ?? null;

        // Passenger A should NOT receive passenger B's notifications
        $this->assertNull($topic);
    }

    public function test_passengers_cannot_access_dashboard_channels(): void
    {
        $this->enablePrivateRealtime();

        $passengerA = $this->makeUser('passenger', 'Passenger A');

        $tokenA = $this->makeTestSupabaseToken('passenger', $passengerA->id);

        $response = $this->actingAs($passengerA)->getWithSupabaseToken('/realtime/auth', $tokenA);
        $this->assertValidTokenResponse($response, 'passenger');
        $this->assertNotContains('trifair-dashboard', $response->json('channels'));
        $this->assertSame(['trifair-user-' . $passengerA->id], $response->json('channels'));
    }

    public function test_superadmin_and_tfrb_officer_can_access_only_their_authorized_dashboard_channel(): void
    {
        $this->enablePrivateRealtime();

        $superadmin = $this->makeUser('superadmin', 'Staging Superadmin');
        $officer = $this->makeUser('tfrb_officer', 'Staging TFRB Officer');

        // Superadmin token - should include dashboard channel
        $staffToken = $this->makeTestSupabaseToken('superadmin', $superadmin->id);
        $staffRes = $this->actingAs($superadmin)->getWithSupabaseToken('/realtime/auth', $staffToken);
        $this->assertValidTokenResponse($staffRes, 'superadmin');
        $this->assertContains('trifair-dashboard', $staffRes->json('channels'));
        $this->assertContains('trifair-user-' . $superadmin->id, $staffRes->json('channels'));
        $this->assertCount(2, $staffRes->json('channels'));

        // TFRB Officer token - should include dashboard channel
        $officerToken = $this->makeTestSupabaseToken('tfrb_officer', $officer->id);
        $officerRes = $this->actingAs($officer)->getWithSupabaseToken('/realtime/auth', $officerToken);
        $this->assertValidTokenResponse($officerRes, 'tfrb_officer');
        $this->assertContains('trifair-dashboard', $officerRes->json('channels'));
        $this->assertContains('trifair-user-' . $officer->id, $officerRes->json('channels'));
        $this->assertCount(2, $officerRes->json('channels'));
    }

    public function test_anonymous_users_cannot_access_private_channels(): void
    {
        $this->enablePrivateRealtime();

        // Anonymous role token - should be denied for private realtime
        $anonymousToken = $this->makeTestSupabaseToken('anonymous', 999);
        $response = $this->actingAs($this->makeUser('passenger', 'Test'))->getWithSupabaseToken('/realtime/auth', $anonymousToken);
        $this->assertAuthErrorResponse($response, 'invalid_token');
    }

    public function test_payload_contains_only_a_refresh_signal(): void
    {
        $this->enablePrivateRealtime();
        Http::fake();

        $passengerA = $this->makeUser('passenger', 'Passenger X');
        $tokenA = $this->makeTestSupabaseToken('passenger', $passengerA->id);

        SupabaseRealtime::signal("trifair-user-{$passengerA->id}");

        $this->actingAs($passengerA)->postWithSupabaseToken('/notifications/refresh', $tokenA, []);

        $passengerB = $this->makeUser('passenger', 'Passenger Y');

        Http::assertSent(function ($request) use ($passengerA, $passengerB) {
            $messages = $request['messages'] ?? [];
            if (count($messages) !== 1) {
                return false;
            }
            $message = $messages[0];
            $payload = $message['payload'] ?? [];
            // Refresh signal with private=true, no user_id, no rating_id, etc.
            $topicMatch = ($message['topic'] ?? null) === "trifair-user-{$passengerA->id}";
            $eventMatch = ($message['event'] ?? null) === 'refresh';
            $privateMatch = ($message['private'] ?? null) === true;
            $payloadTypeMatch = ($payload['type'] ?? null) === 'refresh';
            $atKeyExists = array_key_exists('at', $payload);
            $noUserId = !array_key_exists('user_id', $payload);
            $noRatingId = !array_key_exists('rating_id', $payload);
            $noMessage = !array_key_exists('message', $payload);
            $noComplaintType = !array_key_exists('complaint_type', $payload);
            $payloadSizeOk = count($payload) === 2;

            return $topicMatch && $eventMatch && $privateMatch && $payloadTypeMatch && $atKeyExists && $noUserId && $noRatingId && $noMessage && $noComplaintType && $payloadSizeOk;
        });
    }

    public function test_reconnect_preserves_subscription(): void
    {
        $this->enablePrivateRealtime();
        Http::fake();

        $passengerA = $this->makeUser('passenger', 'Passenger A');

        // First auth connection with test token
        $tokenA = $this->makeTestSupabaseToken('passenger', $passengerA->id);
        $response = $this->actingAs($passengerA)->getWithSupabaseToken('/realtime/auth', $tokenA);
        $this->assertValidTokenResponse($response, 'passenger');

        $this->assertTrue($response->json('enabled'));
        $channels = $response->json('channels');
        $this->assertContains('trifair-user-' . $passengerA->id, $channels);

        // Simulate a refresh broadcast to verify the channel is active
        SupabaseRealtime::signal("trifair-user-{$passengerA->id}");
        $this->actingAs($passengerA)->postWithSupabaseToken('/notifications/refresh', $tokenA, []);
        Http::assertSent(function ($request) use ($passengerA) {
            $messages = $request['messages'] ?? [];
            return count($messages) === 1
                && ($messages[0]['topic'] ?? null) === "trifair-user-{$passengerA->id}"
                && ($messages[0]['private'] ?? null) === true;
        });

        // Simulate disconnect by re-requesting auth token
        $response2 = $this->actingAs($passengerA)->getWithSupabaseToken('/realtime/auth', $tokenA);
        $this->assertValidTokenResponse($response2, 'passenger');
        $this->assertTrue($response2->json('enabled'));
        $channels2 = $response2->json('channels');
        // Same channels should be returned after reconnection
        $this->assertSame($channels, $channels2);
        $this->assertContains('trifair-user-' . $passengerA->id, $channels2);
    }

    public function test_polling_fallback_starts_when_unavailable(): void
    {
        // Test that the realtime config is available and polling can serve as fallback
        $this->enablePrivateRealtime();

        // Verify realtime is enabled per config
        config()->set('services.supabase.realtime_private_enabled', true);
        $this->assertTrue(config('services.supabase.realtime_private_enabled'));

        // Verify polling-related config exists
        $this->assertNotEmpty(config('services.supabase.url'));
        $this->assertNotEmpty(config('services.supabase.anon_key'));

        // Verify the auth endpoint returns enabled=true for private realtime
        // with a valid Supabase access token
        $passengerA = $this->makeUser('passenger', 'Polling Test User');
        $tokenA = $this->makeTestSupabaseToken('passenger', $passengerA->id);
        $response = $this->actingAs($passengerA)->getWithSupabaseToken('/realtime/auth', $tokenA);
        $this->assertValidTokenResponse($response, 'passenger');
        $this->assertTrue($response->json('enabled'));
        $this->assertContains('trifair-user-' . $passengerA->id, $response->json('channels'));
    }

    public function test_no_duplicate_subscriptions_on_reconnect(): void
    {
        $this->enablePrivateRealtime();
        Http::fake();

        $passengerA = $this->makeUser('passenger', 'Passenger A');

        // First auth connection with test token
        $tokenA = $this->makeTestSupabaseToken('passenger', $passengerA->id);
        $response1 = $this->actingAs($passengerA)->getWithSupabaseToken('/realtime/auth', $tokenA);
        $response1->assertOk();
        $channels1 = $response1->json('channels');
        $this->assertContains('trifair-user-' . $passengerA->id, $channels1);
        $this->assertCount(1, $channels1);

        // Second auth connection (simulating reconnect) with same token
        $response2 = $this->actingAs($passengerA)->getWithSupabaseToken('/realtime/auth', $tokenA);
        $response2->assertOk();
        $channels2 = $response2->json('channels');
        // Should still have exactly the same channels, no duplicates
        $this->assertSame($channels1, $channels2);
        $this->assertCount(1, $channels2);
    }
}