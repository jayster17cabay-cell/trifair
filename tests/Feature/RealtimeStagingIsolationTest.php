<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RealtimeStagingIsolationTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_authenticated_users_receive_safe_realtime_fallback_response(): void
    {
        config()->set('services.supabase.realtime_private_enabled', true);

        $passengerA = $this->makeUser('passenger', 'Passenger A');
        $response = $this->actingAs($passengerA)->getJson('/realtime/auth');

        $response->assertOk();
        $response->assertJson(['enabled' => false, 'fallback_available' => true]);
        $this->assertArrayNotHasKey('token', $response->json());
    }

    public function test_unauthenticated_realtime_auth_is_forbidden(): void
    {
        config()->set('services.supabase.realtime_private_enabled', true);

        $this->getJson('/realtime/auth')->assertStatus(403);
    }

    public function test_passenger_a_cannot_receive_passenger_b_updates(): void
    {
        config()->set('services.supabase.realtime_private_enabled', true);

        $passengerA = $this->makeUser('passenger', 'Passenger A');
        $passengerB = $this->makeUser('passenger', 'Passenger B');

        Notification::create([
            'user_id' => $passengerB->id,
            'type' => 'complaint_status',
            'title' => 'Staging update B',
            'message' => 'For Passenger B only',
            'is_read' => false,
        ]);

        $response = $this->actingAs($passengerA)->postJson('/notifications/refresh', []);

        $messages = $response->json('messages') ?? [];
        $this->assertIsArray($messages);
        $this->assertCount(0, $messages);
    }

    public function test_passenger_receives_only_own_refresh_signal_when_private_enabled(): void
    {
        config()->set('services.supabase.realtime_private_enabled', true);
        config()->set('services.supabase.realtime_user_channel_prefix', 'trifair-user-');

        $passengerA = $this->makeUser('passenger', 'Passenger A');
        $passengerB = $this->makeUser('passenger', 'Passenger B');

        Notification::create([
            'user_id' => $passengerA->id,
            'type' => 'complaint_status',
            'title' => 'A only',
            'message' => 'For Passenger A only',
            'is_read' => false,
        ]);
        Notification::create([
            'user_id' => $passengerB->id,
            'type' => 'complaint_status',
            'title' => 'B only',
            'message' => 'For Passenger B only',
            'is_read' => false,
        ]);

        $response = $this->actingAs($passengerA)->postJson('/notifications/refresh', []);
        $response->assertOk();

        $messages = $response->json('messages');
        $this->assertCount(1, $messages);
        $this->assertSame('trifair-user-' . $passengerA->id, $messages[0]['topic']);
        $this->assertSame('refresh', $messages[0]['payload']['type']);
        $this->assertArrayNotHasKey('message', $messages[0]['payload']);
    }

    public function test_no_token_or_channels_are_issued_for_staff_or_passenger(): void
    {
        config()->set('services.supabase.realtime_private_enabled', true);

        $superadmin = $this->makeUser('superadmin', 'Staging Superadmin');
        $officer = $this->makeUser('tfrb_officer', 'Staging TFRB Officer');
        $passenger = $this->makeUser('passenger', 'Staging Passenger');

        foreach ([$superadmin, $officer, $passenger] as $user) {
            $response = $this->actingAs($user)->getJson('/realtime/auth');
            $response->assertOk();
            $response->assertJson(['enabled' => false, 'fallback_available' => true]);
            $this->assertArrayNotHasKey('token', $response->json());
            $this->assertArrayNotHasKey('channels', $response->json());
        }
    }

    public function test_payload_contains_only_a_refresh_signal(): void
    {
        config()->set('services.supabase.realtime_private_enabled', true);
        config()->set('services.supabase.realtime_user_channel_prefix', 'trifair-user-');

        $passengerA = $this->makeUser('passenger', 'Passenger X');
        Notification::create([
            'user_id' => $passengerA->id,
            'type' => 'complaint_status',
            'title' => 'Sensitive title',
            'message' => 'Sensitive message body',
            'is_read' => false,
        ]);

        $response = $this->actingAs($passengerA)->postJson('/notifications/refresh', []);
        $response->assertOk();

        $message = $response->json('messages.0');
        $this->assertIsArray($message);
        $this->assertSame('trifair-user-' . $passengerA->id, $message['topic']);
        $this->assertSame('refresh', $message['payload']['type']);
        $this->assertArrayNotHasKey('user_id', $message['payload']);
        $this->assertArrayNotHasKey('message', $message['payload']);
        $this->assertArrayNotHasKey('title', $message['payload']);
        $this->assertArrayNotHasKey('complaint_type', $message['payload']);
    }

    public function test_polling_fallback_contract_is_returned_when_realtime_unavailable(): void
    {
        config()->set('services.supabase.realtime_private_enabled', true);

        $passengerA = $this->makeUser('passenger', 'Polling Test User');
        $response = $this->actingAs($passengerA)->getJson('/realtime/auth');

        $response->assertOk();
        $response->assertJson([
            'enabled' => false,
            'fallback_available' => true,
            'reason' => 'supabase_session_unavailable',
        ]);
        $this->assertArrayNotHasKey('token', $response->json());
    }

    public function test_notifications_refresh_returns_no_private_messages_when_private_disabled(): void
    {
        config()->set('services.supabase.realtime_private_enabled', false);
        config()->set('services.supabase.realtime_public_enabled', false);

        $passengerA = $this->makeUser('passenger', 'Passenger A');
        Notification::create([
            'user_id' => $passengerA->id,
            'type' => 'complaint_status',
            'title' => 'Staging update A',
            'message' => 'For Passenger A only',
            'is_read' => false,
        ]);

        $response = $this->actingAs($passengerA)->postJson('/notifications/refresh', []);

        $response->assertOk();
        $this->assertSame(['messages' => 0], $response->json());
    }

    public function test_no_external_realtime_broadcast_occurs_during_refresh_poll(): void
    {
        config()->set('services.supabase.realtime_private_enabled', false);
        Http::fake();

        $passengerA = $this->makeUser('passenger', 'Passenger A');
        $this->actingAs($passengerA)->postJson('/notifications/refresh', [])->assertOk();

        Http::assertNothingSent();
    }
}