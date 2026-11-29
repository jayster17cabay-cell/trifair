<?php

namespace Tests\Feature;

use App\Models\Operator;
use App\Models\Toda;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A scanned QR now opens with the Google sign-in gate. Once the passenger is
 * signed in, the same URL renders the rating screen directly.
 */
class QrSignInGateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.google.client_id', 'test-client-id');
        config()->set('services.google.client_secret', 'test-client-secret');
    }

    private function makeUser(string $role): User
    {
        $user = new User();
        $user->forceFill([
            'name' => 'Test ' . ucfirst($role),
            'email' => $role . '_' . Str::random(6) . '@example.com',
            'password' => Hash::make('password123'),
            'email_verified_at' => now(),
            'role' => $role,
            'is_active' => true,
            'phone' => '09171234567',
        ]);
        $user->save();

        return $user;
    }

    private function makeOperator(string $status = 'active'): Operator
    {
        $toda = Toda::create([
            'name' => 'TODA ' . Str::random(4),
            'area' => 'Solano, Nueva Vizcaya',
            'is_active' => true,
        ]);

        return Operator::create([
            'user_id' => $this->makeUser('operator')->id,
            'toda_id' => $toda->id,
            'qr_code' => Str::random(32),
            'status' => $status,
            'contact_number' => '09171234567',
            'plate_number' => 'PLATE-' . Str::random(6),
            'body_number' => 'BODY-' . Str::random(6),
        ]);
    }

    public function test_guest_scan_sees_the_google_gate_before_the_rating_form()
    {
        $operator = $this->makeOperator();
        $url = '/rate/' . $operator->qr_code;

        $this->get($url)
            ->assertOk()
            ->assertSee('Sign in to rate your ride', false)
            ->assertSee('Secure passenger sign-in', false)
            ->assertSee('Continue with Google', false)
            ->assertSee(route('login.google', ['intended' => $url]), false)
            // The gate replaces the rating form until Google proves the account.
            ->assertDontSee("How's my ride?", false)
            ->assertDontSee('id="ratingValue"', false);
    }

    public function test_signed_in_passenger_scan_goes_straight_to_the_rating_form()
    {
        $operator = $this->makeOperator();

        $this->actingAs($this->makeUser('passenger'))
            ->get('/rate/' . $operator->qr_code)
            ->assertOk()
            ->assertSee("How's my ride?", false)
            ->assertSee('Passenger Dashboard', false)
            ->assertDontSee('Sign in to rate your ride', false);
    }

    public function test_gate_keeps_the_exact_toda_scanned_url_for_the_return_trip()
    {
        $operator = $this->makeOperator();
        $url = '/rate/' . $operator->qr_code . '/toda/' . $operator->toda_id;

        $this->get($url)
            ->assertOk()
            ->assertSee(route('login.google', ['intended' => $url]), false);
    }

    public function test_every_scan_is_gated_even_for_a_blocked_operator()
    {
        $operator = $this->makeOperator('inactive');

        $this->get('/rate/' . $operator->qr_code)
            ->assertOk()
            ->assertSee('Sign in to rate your ride', false)
            ->assertDontSee('Ratings Unavailable', false);
    }

    public function test_guest_form_stays_available_when_google_oauth_is_not_configured()
    {
        config()->set('services.google.client_id', '');
        config()->set('services.google.client_secret', '');
        $operator = $this->makeOperator();

        $this->get('/rate/' . $operator->qr_code)
            ->assertOk()
            ->assertSee("How's my ride?", false)
            ->assertDontSee('Sign in to rate your ride', false);
    }
}
