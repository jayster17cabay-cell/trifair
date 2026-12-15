<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\Operator;
use App\Models\OperatorToda;
use App\Models\Rating;
use App\Models\Toda;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PassengerPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, string $name = 'User'): User
    {
        $user = new User();
        $user->forceFill([
            'name' => $name,
            'first_name' => explode(' ', $name)[0],
            'last_name' => explode(' ', $name)[1] ?? 'Test',
            'email' => strtolower(str_replace(' ', '.', $name)) . '.' . uniqid() . '@example.com',
            'password' => bcrypt('password123'),
            'role' => $role,
            'is_active' => true,
            'email_verified_at' => now(),
            'phone' => '09170000000',
            'must_change_password' => false,
        ]);
        $user->save();

        return $user;
    }

    private function makeToda(string $name = 'Test TODA'): Toda
    {
        return Toda::create([
            'name' => $name,
            'area' => 'Test Area',
            'description' => 'Test',
            'is_active' => true,
        ]);
    }

    private function makeOperator(User $user, Toda $toda, string $status = 'active'): Operator
    {
        $operator = Operator::create([
            'user_id' => $user->id,
            'toda_id' => $toda->id,
            'status' => $status,
            'contact_number' => '09170000001',
            'plate_number' => 'ABC-1234',
            'body_number' => 'B-001',
            'motorcycle_model' => 'Honda',
            'qr_code' => 'QR-'.uniqid(),
            'qr_code_path' => null,
        ]);

        OperatorToda::create([
            'operator_id' => $operator->id,
            'toda_id' => $toda->id,
            'status' => OperatorToda::STATUS_ACTIVE,
            'is_president' => false,
            'joined_at' => now(),
        ]);

        return $operator;
    }

    private function makePresident(User $user, Toda $toda): Operator
    {
        $operator = $this->makeOperator($user, $toda, 'active');
        $operator->setTodaPresidency($toda->id, true);
        // keep users.toda_id in sync for legacy checks
        $user->forceFill(['toda_id' => $toda->id])->save();
        return $operator->fresh();
    }

    private function makeComplaint(Operator $operator, Toda $toda, User $routedToPresident): Rating
    {
        return Rating::forceCreate([
            'operator_id' => $operator->id,
            'toda_id' => $toda->id,
            'rating' => 1,
            'complaint_type' => 'Reckless driving',
            'complaint_details' => 'Almost hit me.',
            'reason' => 'Unsafe driving',
            'passenger_name' => 'Juan Dela Cruz',
            'passenger_email' => 'juan.passenger@example.com',
            'passenger_contact' => '09171234567',
            'is_reviewed' => false,
            'is_solved' => false,
            'is_auto' => false,
            'is_valid' => true,
            'routed_to' => $routedToPresident->id,
        ]);
    }

    public function test_superadmin_can_view_passenger_identity(): void
    {
        $toda = $this->makeToda();
        $superadmin = $this->makeUser('superadmin', 'Super Admin');
        $presidentUser = $this->makeUser('operator_president', 'Toda President');
        $this->makePresident($presidentUser, $toda);
        $operatorUser = $this->makeUser('operator', 'Op Erator');
        $operator = $this->makeOperator($operatorUser, $toda);
        $complaint = $this->makeComplaint($operator, $toda, $presidentUser);

        $response = $this->actingAs($superadmin)->get(route('superadmin.complaints.show', $complaint));

        $response->assertOk();
        $response->assertSee('Juan Dela Cruz');
        $response->assertSee('juan.passenger@example.com');
        $response->assertSee('09171234567');
    }

    public function test_tfrb_officer_can_view_passenger_identity(): void
    {
        $toda = $this->makeToda();
        $officer = $this->makeUser('tfrb_officer', 'Tfrb Officer');
        $presidentUser = $this->makeUser('operator_president', 'Toda President');
        $this->makePresident($presidentUser, $toda);
        $operatorUser = $this->makeUser('operator', 'Op Erator');
        $operator = $this->makeOperator($operatorUser, $toda);
        $complaint = $this->makeComplaint($operator, $toda, $presidentUser);

        $response = $this->actingAs($officer)->get(route('tfrb-officer.complaints.show', $complaint));

        $response->assertOk();
        $response->assertSee('Juan Dela Cruz');
        $response->assertSee('juan.passenger@example.com');
        $response->assertSee('09171234567');
    }

    public function test_toda_president_cannot_see_passenger_identity(): void
    {
        $toda = $this->makeToda();
        $presidentUser = $this->makeUser('operator_president', 'Toda President');
        $this->makePresident($presidentUser, $toda);
        $operatorUser = $this->makeUser('operator', 'Op Erator');
        $operator = $this->makeOperator($operatorUser, $toda);
        $complaint = $this->makeComplaint($operator, $toda, $presidentUser);

        $response = $this->actingAs($presidentUser)->get(route('president.complaints.show', $complaint));

        $response->assertOk();
        $response->assertDontSee('Juan Dela Cruz');
        $response->assertDontSee('juan.passenger@example.com');
        $response->assertDontSee('09171234567');
    }

    public function test_operator_cannot_see_passenger_identity(): void
    {
        $toda = $this->makeToda();
        $presidentUser = $this->makeUser('operator_president', 'Toda President');
        $this->makePresident($presidentUser, $toda);
        $operatorUser = $this->makeUser('operator', 'Op Erator');
        $this->makeOperator($operatorUser, $toda);
        $operatorForComplaint = $this->makeOperator($this->makeUser('operator', 'Other Operator'), $toda);
        $complaint = $this->makeComplaint($operatorForComplaint, $toda, $presidentUser);

        $response = $this->actingAs($operatorUser)->get(route('president.complaints.show', $complaint));

        $response->assertForbidden();
        $response->assertDontSee('Juan Dela Cruz');
        $response->assertDontSee('juan.passenger@example.com');
        $response->assertDontSee('09171234567');
    }

    public function test_direct_url_api_bypass_cannot_bypass_restriction(): void
    {
        $toda = $this->makeToda();
        $presidentUser = $this->makeUser('operator_president', 'Toda President');
        $this->makePresident($presidentUser, $toda);
        $otherPresident = $this->makeUser('operator_president', 'Other President');
        $this->makePresident($otherPresident, $this->makeToda('Other TODA'));
        $operatorUser = $this->makeUser('operator', 'Op Erator');
        $operator = $this->makeOperator($operatorUser, $toda);
        $complaint = $this->makeComplaint($operator, $toda, $presidentUser);

        // Another president tries direct URL access to a complaint not routed to them.
        $response = $this->actingAs($otherPresident)->get('/president/complaints/' . $complaint->id);

        $response->assertForbidden();
        $response->assertDontSee('Juan Dela Cruz');
        $response->assertDontSee('juan.passenger@example.com');
        $response->assertDontSee('09171234567');
    }

    public function test_passenger_fields_absent_from_html_response(): void
    {
        $toda = $this->makeToda();
        $presidentUser = $this->makeUser('operator_president', 'Toda President');
        $this->makePresident($presidentUser, $toda);
        $operatorUser = $this->makeUser('operator', 'Op Erator');
        $operator = $this->makeOperator($operatorUser, $toda);
        $complaint = $this->makeComplaint($operator, $toda, $presidentUser);

        $response = $this->actingAs($presidentUser)->get(route('president.complaints.show', $complaint));

        $response->assertOk();
        $content = $response->getContent();
        $this->assertStringNotContainsString('Juan Dela Cruz', $content);
        $this->assertStringNotContainsString('juan.passenger@example.com', $content);
        $this->assertStringNotContainsString('09171234567', $content);
        $this->assertStringNotContainsString('passenger_name', $content);
        $this->assertStringNotContainsString('passenger_email', $content);
        $this->assertStringNotContainsString('passenger_contact', $content);
    }

    public function test_passenger_fields_absent_from_json_response(): void
    {
        $toda = $this->makeToda();
        $presidentUser = $this->makeUser('operator_president', 'Toda President');
        $this->makePresident($presidentUser, $toda);
        $operatorUser = $this->makeUser('operator', 'Op Erator');
        $operator = $this->makeOperator($operatorUser, $toda);
        $complaint = $this->makeComplaint($operator, $toda, $presidentUser);

        // Notification payload/JSON paths must not expose passenger identity.
        $notification = Notification::forceCreate([
            'user_id' => $presidentUser->id,
            'rating_id' => $complaint->id,
            'type' => 'complaint',
            'title' => 'New Complaint',
            'message' => 'A complaint was filed. Contact: juan.passenger@example.com',
            'is_read' => false,
        ]);

        $this->assertStringNotContainsString('juan.passenger@example.com', $notification->messageFor($presidentUser));
        $this->assertStringNotContainsString('09171234567', $notification->messageFor($presidentUser));

        // Actual JSON HTTP response (notifications index returns JSON when requested).
        $jsonResponse = $this->actingAs($presidentUser)->getJson(route('notifications.index'));
        $jsonResponse->assertOk();
        $jsonResponse->assertDontSee('juan.passenger@example.com', false);
        $jsonResponse->assertDontSee('09171234567', false);
        $jsonResponse->assertDontSee('Juan Dela Cruz', false);

        // Redacted model must not leak identity in JSON serialization.
        $fresh = Rating::findOrFail($complaint->id);
        $fresh->redactPassengerIdentity();
        $json = $fresh->toJson();
        $this->assertStringNotContainsString('Juan Dela Cruz', $json);
        $this->assertStringNotContainsString('juan.passenger@example.com', $json);
        $this->assertStringNotContainsString('09171234567', $json);
    }
}
