<?php

namespace Tests\Feature;

use App\Models\Operator;
use App\Models\Toda;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeploymentHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, string $name = 'User'): User
    {
        return User::forceCreate([
            'name' => $name,
            'email' => strtolower(str_replace([' ', '.'], ['.', ''], $name)) . '-' . uniqid() . '@example.test',
            'password' => bcrypt('password'),
            'role' => $role,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    public function test_homepage_does_not_return_403_or_500(): void
    {
        $response = $this->get('/');

        $this->assertNotSame(403, $response->status());
        $this->assertNotSame(500, $response->status());
        $response->assertOk();
    }

    public function test_laravel_loads_existing_app_key_from_correct_environment(): void
    {
        $this->assertIsString(config('app.key'));
        $this->assertNotSame('', config('app.key'));

        $expected = env('APP_KEY');
        $this->assertNotEmpty($expected);
        $this->assertSame($expected, config('app.key'));
    }

    public function test_passenger_scan_route_loads_for_authenticated_passenger(): void
    {
        $passenger = $this->makeUser('passenger', 'Passenger Scan');

        $response = $this->actingAs($passenger)->get(route('passenger.scan'));

        $response->assertOk();
    }

    public function test_invalid_qr_codes_return_a_safe_error(): void
    {
        $response = $this->get(route('rate.operator', ['qrCode' => 'NOT-A-REAL-QR-CODE']));

        $response->assertNotFound();
        $response->assertDontSee('Stack trace', false);
        $response->assertDontSee('SQLSTATE', false);
    }

    public function test_unauthorized_realtime_requests_remain_403(): void
    {
        $response = $this->getJson('/realtime/auth');

        $response->assertStatus(403);
    }

    public function test_authorized_realtime_requests_succeed(): void
    {
        $user = $this->makeUser('passenger', 'Realtime Passenger');

        $response = $this->actingAs($user)->getJson('/realtime/auth');

        $response->assertOk();
        $response->assertJson([
            'enabled' => false,
            'fallback_available' => true,
        ]);
        $this->assertArrayNotHasKey('token', $response->json());
    }

    public function test_notifications_summary_route_exists_and_respects_authentication_privacy(): void
    {
        $this->assertSame(url('/notifications/summary'), route('notifications.summary'));

        $guest = $this->getJson(route('notifications.summary'));
        $this->assertContains($guest->status(), [401, 403]);

        $passenger = $this->makeUser('passenger', 'Passenger Notif');
        $forbidden = $this->actingAs($passenger)->getJson(route('notifications.summary'));
        $forbidden->assertStatus(403);

        $officer = $this->makeUser('tfrb_officer', 'Officer Notif');
        $ok = $this->actingAs($officer)->getJson(route('notifications.summary'));
        $ok->assertOk();
        $ok->assertJsonStructure(['unreadCount']);
    }

    public function test_realtime_frontend_treats_fallback_response_as_polling_not_active_subscription(): void
    {
        $js = file_get_contents(public_path('js/realtime.js'));
        $this->assertIsString($js);

        // Server fallback contract is consumed safely.
        $this->assertStringContainsString("fetch(authUrl", $js);
        $this->assertStringContainsString("if (!r.ok) return null;", $js);
        $this->assertStringContainsString("if (!data || !data.enabled) return null;", $js);

        // Private mode without valid auth falls back (no active subscription).
        $this->assertStringContainsString("if (privateMode && !authed) {", $js);
        $this->assertStringContainsString("realtimeConnected = false;", $js);
        $this->assertStringContainsString("return teardownRealtime();", $js);

        // Polling fallback remains active.
        $this->assertStringContainsString("startPolling();", $js);
        $this->assertStringContainsString("Live reconnecting - polling fallback active", $js);
    }
}