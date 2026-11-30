<?php

namespace Tests\Feature;

use App\Models\FranchiseTerm;
use App\Models\MemberSuspension;
use App\Models\Operator;
use App\Models\Rating;
use App\Models\SuspensionViolation;
use App\Models\Toda;
use App\Models\User;
use App\Services\AdminDashboardService;
use App\Services\RenewalReadinessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * TFRB oversight redesign: review-first sidebar, compliance overview and
 * read-only renewal readiness decision support.
 */
class TfrbOversightRedesignTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role): User
    {
        $user = new User();
        $user->forceFill([
            'name' => ucfirst(str_replace('_', ' ', $role)) . ' ' . Str::random(4),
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

    private function makeToda(string $name = 'Test TODA'): Toda
    {
        return Toda::create([
            'name' => $name . ' ' . Str::random(4),
            'area' => 'Quezon City',
            'is_active' => true,
        ]);
    }

    private function makeOperator(Toda $toda, string $name, string $status = 'active'): Operator
    {
        $user = $this->makeUser('operator');
        $user->forceFill(['name' => $name])->save();

        return Operator::create([
            'user_id' => $user->id,
            'toda_id' => $toda->id,
            'qr_code' => Str::random(32),
            'status' => $status,
            'contact_number' => '09171234567',
            'plate_number' => 'PLATE-' . Str::random(6),
            'body_number' => 'BODY-' . Str::random(6),
        ]);
    }

    private function makeTerm(Operator $operator, int $daysUntilExpiry, string $number): FranchiseTerm
    {
        return FranchiseTerm::create([
            'operator_id' => $operator->id,
            'toda_id' => $operator->toda_id,
            'franchise_no' => $number,
            'issued_at' => now()->subYear(),
            'valid_until' => now()->addDays($daysUntilExpiry),
            'status' => FranchiseTerm::STATUS_ACTIVE,
        ]);
    }

    private function makeComplaint(Operator $operator, bool $reviewed = false): Rating
    {
        return Rating::create([
            'operator_id' => $operator->id,
            'toda_id' => $operator->toda_id,
            'rating' => 2,
            'start_location' => 'Novaliches, Quezon City',
            'end_location' => 'SM Fairview, Quezon City',
            'is_valid' => true,
            'is_reviewed' => $reviewed,
            'is_auto' => false,
            'complaint_type' => 'Overcharging',
            'complaint_details' => 'Fare was higher than the posted rate.',
        ]);
    }

    private function makeViolation(Operator $operator, User $reporter): SuspensionViolation
    {
        return SuspensionViolation::create([
            'operator_id' => $operator->id,
            'toda_id' => $operator->toda_id,
            'reported_by' => $reporter->id,
            'violation_type' => 'Reckless driving',
            'details' => 'Driver ignored traffic signals.',
            'incident_at' => now()->subDays(2),
            'status' => 'pending',
        ]);
    }

    public function test_dashboard_uses_review_first_layout_and_static_review_badges(): void
    {
        $officer = $this->makeUser('tfrb_officer');
        $toda = $this->makeToda();
        $operator = $this->makeOperator($toda, 'Clear Driver');
        $this->makeTerm($operator, 90, 'FR-CLEAR-001');
        $this->makeComplaint($this->makeOperator($toda, 'Unreviewed Driver'));
        $this->makeViolation($this->makeOperator($toda, 'Flagged Driver'), $officer);

        app(AdminDashboardService::class)->flush();

        $response = $this->actingAs($officer)->get('/tfrb-officer/dashboard')->assertOk();
        $html = $response->getContent();

        foreach (['Compliance Overview', 'Open Renewal Watchlist',
            'Review Queue', 'Operator Records', 'Insights', 'System', 'Unreviewed Complaints',
            'Open Violations', 'For review', 'Hold'] as $needle) {
            $this->assertStringContainsString($needle, $html, 'Missing dashboard content: ' . $needle);
        }

        foreach (['Renewal Readiness', 'Priority Review', 'Quick filters', 'Recent review activity'] as $needle) {
            $this->assertStringNotContainsString($needle, $html, 'Removed dashboard section returned: ' . $needle);
        }

        foreach (['Main Menu', 'Management', 'Pending Approvals', 'Activity Logs'] as $needle) {
            $this->assertStringNotContainsString($needle, $html, 'Removed sidebar label returned: ' . $needle);
        }

        $operators = $this->actingAs($officer)->get('/tfrb-officer/operators')->assertOk();
        $operators->assertDontSee('data-franchise-open', false);

        $this->assertStringContainsString('data-live="unreviewedComplaints"', $html);
        $this->assertStringContainsString('data-live="openViolations"', $html);

        preg_match_all('/<span\s+data-review-badge[^>]*>(.*?)<\/span>/s', $html, $matches);
        $this->assertGreaterThanOrEqual(2, count($matches[0]));
        foreach ($matches[0] as $badge) {
            $this->assertStringNotContainsString('data-unread-badge', $badge);
            $this->assertStringNotContainsString('data-live="unreadCount"', $badge);
        }

        $this->actingAs($officer)->getJson('/tfrb-officer/dashboard')->assertOk()
            ->assertJsonPath('unreviewedComplaints', 1)
            ->assertJsonPath('openViolations', 1)
            ->assertJsonPath('unreviewedRatings', 0);
    }

    public function test_readiness_queries_do_not_compare_boolean_columns_to_integer_literals(): void
    {
        $toda = $this->makeToda();
        $this->makeComplaint($this->makeOperator($toda, 'Complaint Driver'));

        DB::flushQueryLog();
        DB::enableQueryLog();
        app(RenewalReadinessService::class)->board([], false);
        $sql = collect(DB::getQueryLog())->pluck('query')->implode(' ');
        DB::disableQueryLog();

        // SQLite tolerates `is_reviewed = 0`, but PostgreSQL treats the column
        // as a boolean and throws SQLSTATE 42883. Keep the SQL portable.
        $this->assertStringNotContainsString('is_reviewed = 0', $sql);
        $this->assertStringNotContainsString('is_reviewed = 1', $sql);
    }

    public function test_watchlist_filters_operators_by_readiness_risk(): void
    {
        $officer = $this->makeUser('tfrb_officer');
        $toda = $this->makeToda();

        $clear = $this->makeOperator($toda, 'Clear Operator');
        $this->makeTerm($clear, 90, 'FR-CLEAR-002');

        $review = $this->makeOperator($toda, 'Expiring Operator');
        $this->makeTerm($review, 10, 'FR-SOON-002');

        $hold = $this->makeOperator($toda, 'Hold Operator');
        $this->makeTerm($hold, -5, 'FR-EXPIRED-002');

        app(AdminDashboardService::class)->flush();

        $all = $this->actingAs($officer)->get('/tfrb-officer/renewal-watchlist')->assertOk();
        $all->assertSee('Clear Operator')->assertSee('Expiring Operator')->assertSee('Hold Operator');
        $all->assertSee('Clear', false)->assertSee('For review', false)->assertSee('Hold', false);
        $all->assertSee('data-franchise-open', false)->assertSee('operatorFranchiseModal', false);

        $this->actingAs($officer)->get('/tfrb-officer/renewal-watchlist?risk=hold')
            ->assertOk()
            ->assertSee('Hold Operator')
            ->assertDontSee('Clear Operator')
            ->assertDontSee('Expiring Operator');

        $this->actingAs($officer)->get('/tfrb-officer/renewal-watchlist?risk=clear')
            ->assertOk()
            ->assertSee('Clear Operator')
            ->assertDontSee('Hold Operator');
    }

    public function test_decision_packet_renders_and_exports(): void
    {
        $officer = $this->makeUser('tfrb_officer');
        $toda = $this->makeToda();
        $operator = $this->makeOperator($toda, 'Packet Driver');
        $this->makeTerm($operator, 14, 'FR-PACKET-003');
        $complaint = $this->makeComplaint($operator, true);
        $this->makeViolation($operator, $officer);

        app(AdminDashboardService::class)->flush();

        $url = '/tfrb-officer/operators/' . $operator->id . '/decision-packet';

        $this->actingAs($officer)->get($url)->assertOk()
            ->assertSee('Decision Packet')
            ->assertSee('Packet Driver')
            ->assertSee('FR-PACKET-003')
            ->assertSee('Last reviewed')
            ->assertSee('Read-only evidence');

        $this->actingAs($officer)->get($url . '?format=csv')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertSee('Packet Driver');

        $this->actingAs($officer)->get($url . '?format=word')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/msword')
            ->assertSee($complaint->reference_number);

        $this->actingAs($officer)->get($url . '?format=pdf')
            ->assertOk()
            ->assertSee('window.print()', false)
            ->assertSee('FR-PACKET-003');
    }

    public function test_watchlist_and_packet_html_have_balanced_structure_and_unique_ids(): void
    {
        $officer = $this->makeUser('tfrb_officer');
        $toda = $this->makeToda();
        $operator = $this->makeOperator($toda, 'Structure Driver');
        $this->makeTerm($operator, 45, 'FR-STRUCT-004');
        $this->makeComplaint($operator);

        app(AdminDashboardService::class)->flush();

        foreach (['/tfrb-officer/renewal-watchlist', '/tfrb-officer/operators/' . $operator->id . '/decision-packet'] as $path) {
            $html = $this->actingAs($officer)->get($path)->assertOk()->getContent();
            $html = preg_replace('/<script\b[^>]*>.*?<\/script>/s', '', $html);

            foreach ([['<div', '</div>'], ['<table', '</table>'], ['<tbody', '</tbody>'], ['<thead', '</thead>']] as [$open, $close]) {
                $this->assertSame(substr_count($html, $open), substr_count($html, $close), "Unbalanced {$open} on {$path}");
            }

            preg_match_all('/\bid="([^"]+)"/', $html, $ids);
            $duplicates = array_keys(array_filter(array_count_values($ids[1]), fn ($count) => $count > 1));
            $this->assertSame([], $duplicates, 'Duplicate ids on ' . $path . ': ' . implode(', ', $duplicates));
        }
    }

    public function test_suspended_operator_is_flagged_as_hold(): void
    {
        $officer = $this->makeUser('tfrb_officer');
        $toda = $this->makeToda();
        $operator = $this->makeOperator($toda, 'Suspended Driver');
        $this->makeTerm($operator, 120, 'FR-SUSPEND-005');

        MemberSuspension::create([
            'operator_id' => $operator->id,
            'toda_id' => $toda->id,
            'suspended_by' => $officer->id,
            'reason' => 'Repeated passenger complaints',
            'suspended_at' => now()->subDays(1),
            'suspended_until' => now()->addDays(30),
        ]);

        app(AdminDashboardService::class)->flush();

        $this->actingAs($officer)->get('/tfrb-officer/renewal-watchlist?risk=hold')
            ->assertOk()
            ->assertSee('Suspended Driver')
            ->assertSee('Active suspension');
    }
}
