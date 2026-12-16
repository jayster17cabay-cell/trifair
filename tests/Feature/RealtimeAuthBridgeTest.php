<?php

namespace Tests\Feature;

use App\Models\Notification;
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

    public function test_realtime_auth_requires_authentication(): void
    {
        $response = $this->getJson('/realtime/auth');
        $response->assertStatus(403);
    }

    public function test_realtime_auth_is_disabled_by_default(): void
    {
        $user = $this->makeUser('passenger', 'Passenger A');

        $response = $this->actingAs($user)->getJson('/realtime/auth');
        $response->assertOk();
        $response->assertJson(['enabled' => false, 'fallback_available' => true]);
        $this->assertArrayNotHasKey('token', $response->json());
    }

    public function test_realtime_auth_returns_safe_authorized_response_for_authenticated_user(): void
    {
        Config::set('services.supabase.realtime_private_enabled', true);

        $user = $this->makeUser('passenger', 'Passenger A');
        $response = $this->actingAs($user)->getJson('/realtime/auth');

        $response->assertOk();
        $response->assertJson(['enabled' => false, 'fallback_available' => true]);
        $this->assertArrayNotHasKey('token', $response->json());
        $this->assertArrayNotHasKey('channels', $response->json());
    }

    public function test_realtime_auth_does_not_return_token_or_channels_for_any_role(): void
    {
        Config::set('services.supabase.realtime_private_enabled', true);
        Config::set('services.supabase.realtime_dashboard_channel', 'trifair-dashboard');

        $passenger = $this->makeUser('passenger', 'Passenger A');
        $staff = $this->makeUser('superadmin', 'Staff Admin');

        foreach ([$passenger, $staff] as $user) {
            $response = $this->actingAs($user)->getJson('/realtime/auth');
            $response->assertOk();
            $response->assertJson(['enabled' => false]);
            $this->assertArrayNotHasKey('token', $response->json());
            $this->assertArrayNotHasKey('channels', $response->json());
        }
    }

    public function test_realtime_auth_does_not_accept_client_supplied_identity(): void
    {
        Config::set('services.supabase.realtime_private_enabled', true);

        $passenger = $this->makeUser('passenger', 'Passenger D');
        $other = $this->makeUser('superadmin', 'Other Admin');

        $response = $this->actingAs($passenger)->getJson('/realtime/auth?user_id=' . $other->id . '&role=superadmin');

        $response->assertOk();
        $response->assertJson(['enabled' => false]);
        $this->assertArrayNotHasKey('token', $response->json());
        $this->assertStringNotContainsString('trifair-dashboard', (string) $response->getContent());
    }

    public function test_notification_signal_is_scoped_to_owner_channel_when_private_enabled(): void
    {
        Config::set('services.supabase.realtime_private_enabled', true);
        Config::set('services.supabase.realtime_public_enabled', false);
        Config::set('services.supabase.realtime_user_channel_prefix', 'trifair-user-');

        $passengerA = $this->makeUser('passenger', 'Passenger E');
        $passengerB = $this->makeUser('passenger', 'Passenger F');

        $notification = new Notification([
            'user_id' => $passengerA->id,
            'type' => 'complaint_status',
            'title' => 'Update',
            'message' => 'Test',
            'is_read' => false,
        ]);
        $notification->save();

        $refreshResponse = $this->actingAs($passengerA)->postJson('/notifications/refresh', []);

        $body = $refreshResponse->json('messages.0') ?? [];
        $topic = $body['topic'] ?? null;
        $payload = $body['payload'] ?? [];

        $this->assertNotNull($topic);
        $this->assertStringContainsString('trifair-user-' . $passengerA->id, $topic);
        $this->assertStringNotContainsString('trifair-user-' . $passengerB->id, $topic);
        $this->assertSame('refresh', $payload['type'] ?? null);
        $this->assertNull($payload['message'] ?? null);
        $this->assertNull($payload['user_id'] ?? null);
    }

    public function test_notification_signal_not_sent_when_private_disabled(): void
    {
        Config::set('services.supabase.realtime_private_enabled', false);

        $user = $this->makeUser('passenger', 'Passenger G');
        Notification::create([
            'user_id' => $user->id,
            'type' => 'complaint_status',
            'title' => 'Update',
            'message' => 'Test',
            'is_read' => false,
        ]);

        $response = $this->actingAs($user)->postJson('/notifications/refresh', []);
        $response->assertOk();
        $this->assertSame(['messages' => 0], $response->json());
    }

    public function test_invalid_supabase_token_does_not_enable_private_realtime(): void
    {
        Config::set('services.supabase.realtime_private_enabled', true);

        $user = $this->makeUser('passenger', 'Passenger H');
        $response = $this->actingAs($user)
            ->withHeaders(['X-Supabase-Access-Token' => 'not-a-real-token'])
            ->getJson('/realtime/auth');

        $response->assertOk();
        $response->assertJson(['enabled' => false, 'fallback_available' => true]);
        $this->assertArrayNotHasKey('token', $response->json());
    }

    public function test_missing_supabase_token_returns_safe_fallback_not_403(): void
    {
        Config::set('services.supabase.realtime_private_enabled', true);

        $user = $this->makeUser('passenger', 'Passenger I');
        $response = $this->actingAs($user)->getJson('/realtime/auth');

        $response->assertOk();
        $response->assertJson(['enabled' => false, 'fallback_available' => true]);
    }

    public function test_anonymous_denial_when_not_authenticated(): void
    {
        Config::set('services.supabase.realtime_private_enabled', true);

        $this->getJson('/realtime/auth')->assertStatus(403);
        $this->postJson('/notifications/refresh', [])->assertStatus(401);
    }

    public function test_refresh_only_payloads_when_private_enabled(): void
    {
        Config::set('services.supabase.realtime_private_enabled', true);
        Config::set('services.supabase.realtime_user_channel_prefix', 'trifair-user-');

        $user = $this->makeUser('passenger', 'Passenger J');
        Notification::create([
            'user_id' => $user->id,
            'type' => 'complaint_status',
            'title' => 'Sensitive title',
            'message' => 'Sensitive message body',
            'is_read' => false,
        ]);

        $response = $this->actingAs($user)->postJson('/notifications/refresh', []);
        $response->assertOk();

        $messages = $response->json('messages');
        $this->assertIsArray($messages);
        $this->assertNotEmpty($messages);

        $message = $messages[0];
        $this->assertSame('trifair-user-' . $user->id, $message['topic']);
        $this->assertSame('refresh', $message['payload']['type']);
        $this->assertArrayNotHasKey('message', $message['payload']);
        $this->assertArrayNotHasKey('title', $message['payload']);
        $this->assertArrayNotHasKey('user_id', $message['payload']);
        $this->assertArrayNotHasKey('complaint_type', $message['payload']);
    }
}