<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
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
        $this->getJson('/realtime/auth')->assertStatus(401);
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
        Config::set('services.supabase.jwt_secret', 'test-jwt-secret');
        Config::set('services.supabase.realtime_user_channel_prefix', 'trifair-user-');
        Config::set('services.supabase.realtime_dashboard_channel', 'trifair-dashboard');

        $passengerA = $this->makeUser('passenger', 'Passenger A');
        $passengerB = $this->makeUser('passenger', 'Passenger B');

        $responseA = $this->actingAs($passengerA)->getJson('/realtime/auth');
        $responseA->assertOk();
        $responseA->assertJson(['enabled' => true]);
        $responseA->assertJsonPath('channels.0', 'trifair-user-' . $passengerA->id);
        $this->assertNotContains('trifair-user-' . $passengerB->id, $responseA->json('channels'));
        $this->assertNotContains('trifair-dashboard', $responseA->json('channels'));

        $token = $responseA->json('token');
        $this->assertIsString($token);
        $parts = explode('.', $token);
        $this->assertCount(3, $parts);
        $payload = json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);
        $this->assertSame((string) $passengerA->id, $payload['sub']);
        $this->assertSame((int) $passengerA->id, $payload['user_id']);
        $this->assertSame('passenger', $payload['app_role']);
        $this->assertSame('authenticated', $payload['role']);
    }

    public function test_staff_dashboard_channel_is_only_in_staff_token(): void
    {
        Config::set('services.supabase.realtime_private_enabled', true);
        Config::set('services.supabase.url', 'https://example.supabase.co');
        Config::set('services.supabase.jwt_secret', 'test-jwt-secret');

        $staff = $this->makeUser('superadmin', 'Staff Admin');
        $passenger = $this->makeUser('passenger', 'Passenger C');

        $staffRes = $this->actingAs($staff)->getJson('/realtime/auth');
        $staffRes->assertOk();
        $this->assertContains('trifair-dashboard', $staffRes->json('channels'));
        $this->assertContains('trifair-user-' . $staff->id, $staffRes->json('channels'));

        $passengerRes = $this->actingAs($passenger)->getJson('/realtime/auth');
        $passengerRes->assertOk();
        $this->assertNotContains('trifair-dashboard', $passengerRes->json('channels'));
    }

    public function test_realtime_auth_does_not_accept_client_supplied_identity(): void
    {
        Config::set('services.supabase.realtime_private_enabled', true);
        Config::set('services.supabase.url', 'https://example.supabase.co');
        Config::set('services.supabase.jwt_secret', 'test-jwt-secret');

        $passenger = $this->makeUser('passenger', 'Passenger D');
        $other = $this->makeUser('superadmin', 'Other Admin');

        $response = $this->actingAs($passenger)->getJson('/realtime/auth?user_id=' . $other->id . '&role=superadmin&app_role=superadmin');
        $response->assertOk();
        $payload = json_decode(base64_decode(strtr(explode('.', $response->json('token'))[1], '-_', '+/')), true);
        $this->assertSame((int) $passenger->id, $payload['user_id']);
        $this->assertSame('passenger', $payload['app_role']);
        $this->assertNotContains('trifair-dashboard', $response->json('channels'));
    }

    public function test_notification_signal_is_scoped_to_owner_channel_when_private_enabled(): void
    {
        Config::set('services.supabase.realtime_private_enabled', true);
        Config::set('services.supabase.realtime_public_enabled', false);
        Config::set('services.supabase.url', 'https://example.supabase.co');
        Config::set('services.supabase.key', 'service-role-test');
        Config::set('services.supabase.realtime_user_channel_prefix', 'trifair-user-');

        Http::fake();

        $userA = $this->makeUser('passenger', 'Passenger E');
        $userB = $this->makeUser('passenger', 'Passenger F');

        Notification::create([
            'user_id' => $userA->id,
            'type' => 'complaint_status',
            'title' => 'Update',
            'message' => 'Test',
            'is_read' => false,
        ]);

        Http::assertSent(function ($request) use ($userA, $userB) {
            $body = $request->data();
            $topic = $body['messages'][0]['topic'] ?? null;
            $payload = $body['messages'][0]['payload'] ?? [];
            return $topic === 'trifair-user-' . $userA->id
                && $topic !== 'trifair-user-' . $userB->id
                && ($payload['type'] ?? null) === 'refresh'
                && !isset($payload['message'])
                && !isset($payload['user_id']);
        });
    }

    public function test_notification_signal_not_sent_when_private_disabled(): void
    {
        Config::set('services.supabase.realtime_private_enabled', false);
        Config::set('services.supabase.url', 'https://example.supabase.co');
        Config::set('services.supabase.key', 'service-role-test');
        Http::fake();

        $user = $this->makeUser('passenger', 'Passenger G');
        Notification::create([
            'user_id' => $user->id,
            'type' => 'complaint_status',
            'title' => 'Update',
            'message' => 'Test',
            'is_read' => false,
        ]);

        Http::assertNothingSent();
    }
}
