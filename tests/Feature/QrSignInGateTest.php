<?php

namespace Tests\Feature;

use App\Models\Operator;
use App\Models\Toda;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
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

    public function test_gate_shows_the_reason_when_google_sign_in_fails()
    {
        $operator = $this->makeOperator();
        $url = '/rate/' . $operator->qr_code;

        $provider = \Mockery::mock();
        $provider->shouldReceive('user')->andThrow(new \Exception('google down'));
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        // The callback flashes the failure, but the passenger lands on the
        // gate again. The gate must render that reason instead of looking
        // like nothing happened.
        $this->withSession([
            'google_connect_mode' => true,
            'google_connect_intended' => $url,
        ])->get('/auth/google/callback')->assertRedirect($url);

        $this->get($url)
            ->assertOk()
            ->assertSee('Unable to sign in with Google', false)
            ->assertSee('Continue with Google', false);
    }

    public function test_callback_retries_without_session_state_when_the_state_is_stale()
    {
        $operator = $this->makeOperator();
        $url = '/rate/' . $operator->qr_code;

        $googleUser = new \Laravel\Socialite\Two\User();
        $googleUser->id = 'google-retry-id';
        $googleUser->name = 'Retry Passenger';
        $googleUser->email = 'retry-passenger@example.com';
        $googleUser->user = ['email_verified' => true];

        $stateless = \Mockery::mock();
        $stateless->shouldReceive('user')->once()->andReturn($googleUser);

        $provider = \Mockery::mock();
        $provider->shouldReceive('user')->once()->andThrow(new InvalidStateException());
        $provider->shouldReceive('stateless')->once()->andReturn($stateless);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        // A stale/missing state must not dead-end the passenger: the code is
        // still authentic, so the callback retries statelessly.
        $this->withSession([
            'google_connect_mode' => true,
            'google_connect_intended' => $url,
        ])->get('/auth/google/callback')->assertRedirect($url);

        $user = User::where('email', 'retry-passenger@example.com')->first();
        $this->assertNotNull($user, 'The passenger should be created after the stateless retry.');
        $this->assertAuthenticatedAs($user);
    }
}
