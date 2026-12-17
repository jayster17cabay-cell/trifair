<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\Operator;
use App\Models\OperatorResponse;
use App\Models\PassengerFollowUp;
use App\Models\Rating;
use App\Models\Toda;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class ComplaintConversationPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, string $name = 'Test User'): User
    {
        $user = new User();
        $user->forceFill([
            'name' => $name,
            'email' => $role . '_' . Str::random(8) . '@example.com',
            'password' => Hash::make('password123'),
            'email_verified_at' => now(),
            'role' => $role,
            'is_active' => true,
            'phone' => '09171234567',
        ]);
        $user->save();

        return $user;
    }

    private function makeToda(): Toda
    {
        return Toda::create([
            'name' => 'Test TODA ' . Str::random(4),
            'area' => 'Quezon City',
            'is_active' => true,
        ]);
    }

    private function makeOperator(User $user, Toda $toda, string $status = 'active'): Operator
    {
        $operator = Operator::create([
            'user_id' => $user->id,
            'toda_id' => $toda->id,
            'body_number' => 'BODY-' . Str::upper(Str::random(5)),
            'status' => $status,
            'contact_number' => '09170000001',
            'plate_number' => 'ABC-' . Str::upper(Str::random(4)),
            'motorcycle_model' => 'Honda',
            'qr_code' => (string) Str::uuid(),
        ]);

        \App\Models\OperatorToda::create([
            'operator_id' => $operator->id,
            'toda_id' => $toda->id,
            'status' => \App\Models\OperatorToda::STATUS_ACTIVE,
            'is_president' => false,
            'joined_at' => now(),
        ]);

        return $operator;
    }

    private function makePresident(User $user, Toda $toda): Operator
    {
        $operator = $this->makeOperator($user, $toda, 'active');
        $user->forceFill(['role' => 'toda_president', 'toda_id' => $toda->id])->save();
        $operator->setTodaPresidency($toda->id, true);
        return $operator->fresh();
    }

    private function makeComplaint(Operator $operator, Toda $toda, User $president, User $passenger): Rating
    {
        return Rating::create([
            'operator_id' => $operator->id,
            'toda_id' => $toda->id,
            'routed_to' => $president->id,
            'rating' => 1,
            'complaint_type' => 'Reckless driving',
            'complaint_details' => 'Driver was speeding.',
            'passenger_name' => 'Juan Dela Cruz',
            'passenger_email' => 'juan.passenger@example.com',
            'passenger_contact' => '09171234567',
            'passenger_user_id' => $passenger->id,
            'is_valid' => true,
            'is_reviewed' => false,
            'is_solved' => false,
        ]);
    }

    private function seedConversation(Rating $complaint, User $passenger, User $president, User $officer, User $admin): array
    {
        $operatorResponse = OperatorResponse::create([
            'rating_id' => $complaint->id,
            'message' => 'OPERATOR_RESPONSE_SECRET',
        ]);

        $passengerFollowUp = PassengerFollowUp::create([
            'rating_id' => $complaint->id,
            'user_id' => $passenger->id,
            'message' => 'PASSENGER_FOLLOWUP_SECRET',
            'sender_role' => 'passenger',
        ]);

        $presidentFollowUp = PassengerFollowUp::create([
            'rating_id' => $complaint->id,
            'user_id' => $president->id,
            'message' => 'PRESIDENT_INTERNAL_SECRET',
            'sender_role' => 'staff',
        ]);

        $officerFollowUp = PassengerFollowUp::create([
            'rating_id' => $complaint->id,
            'user_id' => $officer->id,
            'message' => 'OFFICER_INTERNAL_SECRET',
            'sender_role' => 'staff',
        ]);

        $adminFollowUp = PassengerFollowUp::create([
            'rating_id' => $complaint->id,
            'user_id' => $admin->id,
            'message' => 'ADMIN_INTERNAL_SECRET',
            'sender_role' => 'staff',
        ]);

        return compact('operatorResponse', 'passengerFollowUp', 'presidentFollowUp', 'officerFollowUp', 'adminFollowUp');
    }

    private function makeScenario(): array
    {
        $toda = $this->makeToda();
        $passenger = $this->makeUser('passenger', 'Passenger User');
        $presidentUser = $this->makeUser('toda_president', 'Toda President');
        $this->makePresident($presidentUser, $toda);
        $operatorUser = $this->makeUser('operator', 'Op Erator');
        $operator = $this->makeOperator($operatorUser, $toda);
        $officer = $this->makeUser('tfrb_officer', 'Tfrb Officer');
        $admin = $this->makeUser('superadmin', 'Super Admin');
        $complaint = $this->makeComplaint($operator, $toda, $presidentUser, $passenger);
        $conversation = $this->seedConversation($complaint, $passenger, $presidentUser, $officer, $admin);

        return compact('toda', 'passenger', 'presidentUser', 'operatorUser', 'operator', 'officer', 'admin', 'complaint', 'conversation');
    }

    public function test_passenger_cannot_see_operator_response_or_staff_followups(): void
    {
        extract($this->makeScenario());

        $response = $this->actingAs($passenger)->get(route('passenger.complaints.show', $complaint));

        $response->assertOk();
        $response->assertDontSee('OPERATOR_RESPONSE_SECRET');
        $response->assertDontSee('PRESIDENT_INTERNAL_SECRET');
        $response->assertDontSee('OFFICER_INTERNAL_SECRET');
        $response->assertDontSee('ADMIN_INTERNAL_SECRET');
        $response->assertSee('PASSENGER_FOLLOWUP_SECRET');
        $response->assertSee('Driver was speeding.');
    }

    public function test_operator_cannot_see_passenger_or_staff_followups_but_can_see_own_response(): void
    {
        extract($this->makeScenario());

        $response = $this->actingAs($operatorUser)->get(route('operator.ratings.show', $complaint));

        $response->assertOk();
        $response->assertSee('OPERATOR_RESPONSE_SECRET');
        $response->assertDontSee('PASSENGER_FOLLOWUP_SECRET');
        $response->assertDontSee('PRESIDENT_INTERNAL_SECRET');
        $response->assertDontSee('OFFICER_INTERNAL_SECRET');
        $response->assertDontSee('ADMIN_INTERNAL_SECRET');
    }

    public function test_toda_president_can_see_operator_response_and_passenger_followups(): void
    {
        extract($this->makeScenario());

        $response = $this->actingAs($presidentUser)->get(route('president.complaints.show', $complaint));

        $response->assertOk();
        file_put_contents('C:/Users/User/AppData/Local/Temp/opencode/president_page2.html', $response->getContent());
        $response->assertSee('OPERATOR_RESPONSE_SECRET');
        $response->assertSee('PASSENGER_FOLLOWUP_SECRET');
        $response->assertDontSee('Juan Dela Cruz');
        $response->assertDontSee('juan.passenger@example.com');
        $response->assertDontSee('09171234567');
    }

    public function test_superadmin_can_see_operator_response_and_passenger_followups(): void
    {
        extract($this->makeScenario());

        $response = $this->actingAs($admin)->get(route('superadmin.complaints.show', $complaint));

        $response->assertOk();
        $response->assertSee('OPERATOR_RESPONSE_SECRET');
        $response->assertSee('PASSENGER_FOLLOWUP_SECRET');
    }

    public function test_tfrb_officer_can_see_operator_response_and_passenger_followups(): void
    {
        extract($this->makeScenario());

        $response = $this->actingAs($officer)->get(route('tfrb-officer.complaints.show', $complaint));

        $response->assertOk();
        $response->assertSee('OPERATOR_RESPONSE_SECRET');
        $response->assertSee('PASSENGER_FOLLOWUP_SECRET');
    }

    public function test_direct_url_access_cannot_bypass_conversation_visibility(): void
    {
        extract($this->makeScenario());
        $otherPassenger = $this->makeUser('passenger', 'Other Passenger');

        $this->actingAs($otherPassenger)->get(route('passenger.complaints.show', $complaint))->assertNotFound();
        $this->actingAs($operatorUser)->get(route('president.complaints.show', $complaint))->assertForbidden();
        $this->actingAs($passenger)->get(route('tfrb-officer.complaints.show', $complaint))->assertForbidden();
    }

    public function test_hidden_messages_are_absent_from_html_and_json_responses(): void
    {
        extract($this->makeScenario());

        $html = $this->actingAs($passenger)->get(route('passenger.complaints.show', $complaint));
        $html->assertOk();
        $html->assertDontSee('OPERATOR_RESPONSE_SECRET');
        $html->assertDontSee('PRESIDENT_INTERNAL_SECRET');
        $html->assertDontSee('OFFICER_INTERNAL_SECRET');
        $html->assertDontSee('ADMIN_INTERNAL_SECRET');

        $json = $this->actingAs($officer)->getJson(route('tfrb-officer.complaints.sourceCounts', ['source' => 'all', 'filter' => 'all']));
        $json->assertOk();
        $json->assertDontSee('OPERATOR_RESPONSE_SECRET');
        $json->assertDontSee('PASSENGER_FOLLOWUP_SECRET');
        $json->assertDontSee('PRESIDENT_INTERNAL_SECRET');
        $json->assertDontSee('OFFICER_INTERNAL_SECRET');
        $json->assertDontSee('ADMIN_INTERNAL_SECRET');
    }

    public function test_existing_complaint_and_evidence_access_still_works_for_passenger(): void
    {
        extract($this->makeScenario());
        $proof = $complaint->proofs()->create([
            'file_path' => 'proofs/test-evidence.jpg',
            'file_type' => 'image/jpeg',
            'original_name' => 'test-evidence.jpg',
        ]);

        $response = $this->actingAs($passenger)->get(route('passenger.complaints.show', $complaint));
        $response->assertOk();
        $response->assertSee('Driver was speeding.');
        $response->assertSee('test-evidence.jpg');
        $response->assertSee(\App\Http\Helpers\ProofAuthorization::signedUrl($proof->file_path));
    }
}
