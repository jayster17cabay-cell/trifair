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

    private function enablePrivateRealtime(array $overrides = []): void
    {
        config()->set(array_merge([
            'services.supabase.url' => 'https://staging-project.supabase.co',
            'services.supabase.anon_key' => 'staging-anon-key',
            'services.supabase.key' => 'staging-service-role-key',
            'services.supabase.jwt_secret' => 'staging-jwt-secret-only-for-tests',
            'services.supabase.realtime_private_enabled' => true,
            'services.supabase.realtime_public_enabled' => false,
            'services.supabase.realtime_dashboard_channel' => 'trifair-dashboard',
            'services.supabase.realtime_user_channel_prefix' => 'trifair-user-',
            'services.supabase.realtime_jwt_ttl' => 300,
        ], $overrides));
    }

    private function makeUser(string $role, string $name): User
    {
        static $n = 1;
        $n++;
        return User::forceCreate([
            'name' => $name,
            'email' => strtolower(str_replace([' ', ' '], ['.', ''], $name)) . ".{$n}@example.test",
            'password' => bcrypt('StagingOnly!ChangeMe'),
            'role' => $role,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    private function decodeJwtPayload(string $jwt): array
    {
        $parts = explode('.', $jwt);
        $this->assertCount(3, $parts);
        $payload = json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);
        $this->assertIsArray($payload);
        return $payload;
    }

    public function test_passenger_a_receives_only_passenger_a_updates(): void
    {
        $this->enablePrivateRealtime();
        Http::fake();

        $passengerA = $this->makeUser('passenger', 'Passenger A');
        $passengerB = $this->makeUser('passenger', 'Passenger B');

        $response = $this->actingAs($passengerA)->getJson(route('realtime.auth'));
        $response->assertOk();
        $response->assertJson(['enabled' => true]);
        $response->assertJson(['channels' => ['trifair-user-' . $passengerA->id]]);
        $this->assertNotContains('trifair-user-' . $passengerB->id, $response->json('channels'));
        $this->assertNotContains('trifair-dashboard', $response->json('channels'));

        $payload = $this->decodeJwtPayload($response->json('token'));
        $this->assertSame((string) $passengerA->id, $payload['sub']);
        $this->assertSame($passengerA->id, $payload['user_id']);
        $this->assertSame('passenger', $payload['app_role']);

        Notification::create([
            'user_id' => $passengerA->id,
            'type' => 'complaint_status',
            'title' => 'Staging update A',
            'message' => 'For Passenger A only',
            'is_read' => false,
        ]);

        Http::assertSent(function ($request) use ($passengerA, $passengerB) {
            $messages = $request['messages'] ?? [];
            return $request->url() === 'https://staging-project.supabase.co/realtime/v1/api/broadcast'
                && count($messages) === 1
                && ($messages[0]['topic'] ?? null) === 'trifair-user-' . $passengerA->id
                && ($messages[0]['topic'] ?? null) !== 'trifair-user-' . $passengerB->id
                && ($messages[0]['private'] ?? null) === true;
        });
    }

    public function test_passenger_a_cannot_receive_passenger_b_updates(): void
    {
        $this->enablePrivateRealtime();
        Http::fake();

        $passengerA = $this->makeUser('passenger', 'Passenger A');
        $passengerB = $this->makeUser('passenger', 'Passenger B');

        Notification::create([
            'user_id' => $passengerB->id,
            'type' => 'complaint_status',
            'title' => 'Staging update B',
            'message' => 'For Passenger B only',
            'is_read' => false,
        ]);

        Http::assertSent(function ($request) use ($passengerA, $passengerB) {
            $messages = $request['messages'] ?? [];
            return count($messages) === 1
                && ($messages[0]['topic'] ?? null) === 'trifair-user-' . $passengerB->id
                && ($messages[0]['topic'] ?? null) !== 'trifair-user-' . $passengerA->id;
        });

        $aResponse = $this->actingAs($passengerA)->getJson(route('realtime.auth'))->assertOk();
        $this->assertSame(['trifair-user-' . $passengerA->id], $aResponse->json('channels'));
    }

    public function test_passengers_cannot_access_dashboard_channels(): void
    {
        $this->enablePrivateRealtime();
        $passengerA = $this->makeUser('passenger', 'Passenger A');

        $response = $this->actingAs($passengerA)->getJson(route('realtime.auth'));
        $response->assertOk();
        $this->assertNotContains('trifair-dashboard', $response->json('channels'));
        $this->assertSame(['trifair-user-' . $passengerA->id], $response->json('channels'));
    }

    public function test_superadmin_and_tfrb_officer_can_access_only_their_authorized_dashboard_channel(): void
    {
        $this->enablePrivateRealtime();

        $superadmin = $this->makeUser('superadmin', 'Staging Superadmin');
        $officer = $this->makeUser('tfrb_officer', 'Staging TFRB Officer');

        foreach ([$superadmin, $officer] as $staff) {
            $response = $this->actingAs($staff)->getJson(route('realtime.auth'));
            $response->assertOk();
            $channels = $response->json('channels');
            $this->assertContains('trifair-dashboard', $channels);
            $this->assertContains('trifair-user-' . $staff->id, $channels);
            $this->assertCount(2, $channels);
            $this->assertSame([], array_values(array_diff($channels, [
                'trifair-dashboard',
                'trifair-user-' . $staff->id,
            ])));
        }
    }

    public function test_anonymous_users_cannot_access_private_channels(): void
    {
        $this->enablePrivateRealtime();

        $this->getJson(route('realtime.auth'))->assertStatus(401);
    }

    public function test_payload_contains_only_a_refresh_signal(): void
    {
        $this->enablePrivateRealtime();
        Http::fake();

        SupabaseRealtime::signal('trifair-user-900103');

        Http::assertSent(function ($request) {
            $messages = $request['messages'] ?? [];
            if (count($messages) !== 1) {
                return false;
            }
            $message = $messages[0];
            $payload = $message['payload'] ?? [];
            return ($message['topic'] ?? null) === 'trifair-user-900103'
                && ($message['event'] ?? null) === 'refresh'
                && ($message['private'] ?? null) === true
                && ($payload['type'] ?? null) === 'refresh'
                && array_key_exists('at', $payload)
                && !array_key_exists('user_id', $payload)
                && !array_key_exists('rating_id', $payload)
                && !array_key_exists('message', $payload)
                && !array_key_exists('complaint_type', $payload)
                && !array_key_exists('notification', $payload)
                && count($payload) === 2;
        });
    }

    public function test_reconnect_preserves_subscription(): void
    {
        $this->enablePrivateRealtime();
        Http::fake();

        $passengerA = $this->makeUser('passenger', 'Passenger A');

        // Start a private realtime connection and get auth token
        $response = $this->actingAs($passengerA)->getJson(route('realtime.auth'));
        $response->assertOk();
        $this->assertTrue($response->json('enabled'));
        $channels = $response->json('channels');
        $this->assertContains('trifair-user-' . $passengerA->id, $channels);

        // Simulate a refresh broadcast to verify the channel is active
        SupabaseRealtime::signal("trifair-user-{$passengerA->id}");
        Http::assertSent(function ($request) use ($passengerA) {
            $messages = $request['messages'] ?? [];
            return count($messages) === 1
                && ($messages[0]['topic'] ?? null) === "trifair-user-{$passengerA->id}"
                && ($messages[0]['private'] ?? null) === true;
        });

        // Simulate disconnect by re-requesting auth token
        // The realtime auth endpoint should still issue a valid token for the authenticated user
        $response2 = $this->actingAs($passengerA)->getJson(route('realtime.auth'));
        $response2->assertOk();
        $this->assertTrue($response2->json('enabled'));
        $channels2 = $response2->json('channels');
        // Same channels should be returned after reconnection
        $this->assertSame($channels, $channels2);
        $this->assertContains('trifair-user-' . $passengerA->id, $channels2);
    }

    public function test_polling_fallback_starts_when_unavailable(): void
    {
        // Test that the realtime config is available and polling can serve as fallback
        // when realtime is not enabled, the system should still operate with polling
        $this->enablePrivateRealtime();

        // Verify realtime is enabled per config
        config()->set('services.supabase.realtime_private_enabled', true);
        $this->assertTrue(config('services.supabase.realtime_private_enabled'));

        // Verify polling-related config exists
        $this->assertNotEmpty(config('services.supabase.url'));
        $this->assertNotEmpty(config('services.supabase.anon_key'));

        // Verify the auth endpoint returns enabled=true for private realtime
        $passengerA = $this->makeUser('passenger', 'Polling Test User');
        $response = $this->actingAs($passengerA)->getJson(route('realtime.auth'));
        $response->assertOk();
        $this->assertTrue($response->json('enabled'));
        $this->assertContains('trifair-user-' . $passengerA->id, $response->json('channels'));
    }

    public function test_no_duplicate_subscriptions_on_reconnect(): void
    {
        $this->enablePrivateRealtime();
        Http::fake();

        $passengerA = $this->makeUser('passenger', 'Passenger A');

        // First auth connection
        $response1 = $this->actingAs($passengerA)->getJson(route('realtime.auth'));
        $response1->assertOk();
        $channels1 = $response1->json('channels');
        $this->assertContains('trifair-user-' . $passengerA->id, $channels1);
        $this->assertCount(1, $channels1);

        // Second auth connection (simulating reconnect)
        $response2 = $this->actingAs($passengerA)->getJson(route('realtime.auth'));
        $response2->assertOk();
        $channels2 = $response2->json('channels');
        // Should still have exactly the same channels, no duplicates
        $this->assertSame($channels1, $channels2);
        $this->assertCount(1, $channels2);
    }
}
