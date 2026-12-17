<?php

namespace Tests\Feature;

use App\Models\Operator;
use App\Models\Rating;
use App\Models\RatingProof;
use App\Models\Toda;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class EvidenceSignedUrlAccessTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = 'passenger'): User
    {
        $user = new User();
        $user->forceFill([
            'name' => 'Test ' . ucfirst($role),
            'email' => $role . '_' . Str::random(8) . '@example.com',
            'password' => Hash::make('password123'),
            'email_verified_at' => now(),
            'role' => $role,
            'is_active' => true,
            'phone' => '0917' . random_int(1000000, 9999999),
        ]);
        $user->save();
        return $user;
    }

    private function makeToda(): Toda
    {
        return Toda::create(['name' => 'Test TODA ' . Str::random(4), 'area' => 'Solano', 'is_active' => true]);
    }

    private function makeOperator(?Toda $toda = null, ?User $user = null, string $role = 'operator'): Operator
    {
        $toda = $toda ?: $this->makeToda();
        $user = $user ?: $this->makeUser($role);
        $operator = Operator::create([
            'user_id' => $user->id,
            'toda_id' => $toda->id,
            'qr_code' => Str::random(32),
            'status' => 'active',
            'contact_number' => '09171234567',
            'plate_number' => 'PLATE-' . Str::random(6),
            'body_number' => 'BODY-' . Str::random(6),
        ]);
        $operator->todaMemberships()->create([
            'toda_id' => $toda->id,
            'status' => 'active',
            'is_president' => false,
            'joined_at' => now(),
        ]);
        return $operator;
    }

    private function makePresident(Toda $toda): array
    {
        $user = $this->makeUser('operator_president');
        $operator = $this->makeOperator($toda, $user, 'operator_president');
        $operator->todaMemberships()->where('toda_id', $toda->id)->update(['is_president' => true]);
        $user->forceFill(['toda_id' => $toda->id])->save();
        return [$user->fresh(), $operator->fresh()];
    }

    private function makeRatingWithProof(array $ratingOverrides = [], string $fileName = 'evidence photo.jpg'): array
    {
        $operator = $ratingOverrides['operator'] ?? $this->makeOperator();
        unset($ratingOverrides['operator']);
        $rating = Rating::create(array_merge([
            'operator_id' => $operator->id,
            'toda_id' => $operator->toda_id,
            'passenger_user_id' => null,
            'rating' => 2,
            'comment' => 'Complaint evidence test',
            'complaint_type' => 'overcharging',
            'start_location' => 'Poblacion',
            'end_location' => 'Public Market',
            'is_valid' => true,
            'is_reviewed' => false,
            'is_auto' => false,
        ], $ratingOverrides));

        $storedName = 'proofs/test_' . Str::random(8) . '_' . $fileName;
        $absolute = storage_path('app/public/' . $storedName);
        if (!is_dir(dirname($absolute))) { mkdir(dirname($absolute), 0777, true); }
        file_put_contents($absolute, 'fake-image-content');
        $proof = RatingProof::create([
            'rating_id' => $rating->id,
            'file_path' => $storedName,
            'file_type' => 'image/jpeg',
            'original_name' => $fileName,
        ]);
        return [$rating->fresh(['operator.user']), $proof, $absolute];
    }

    private function signedPath(string $routeName, string $filePath): string
    {
        $url = URL::signedRoute($routeName, ['path' => $filePath], null, false);
        return parse_url($url, PHP_URL_PATH) . '?' . parse_url($url, PHP_URL_QUERY);
    }

    public function test_authorized_superadmin_can_open_evidence(): void
    {
        [$rating, $proof, $absolute] = $this->makeRatingWithProof();
        $admin = $this->makeUser('superadmin');
        $response = $this->actingAs($admin)->get($this->signedPath('proof.serve', $proof->file_path));
        $response->assertOk();
        $this->assertStringNotContainsString($absolute, $response->getContent());
        @unlink($absolute);
    }

    public function test_authorized_tfrb_officer_can_open_evidence(): void
    {
        [$rating, $proof, $absolute] = $this->makeRatingWithProof();
        $officer = $this->makeUser('tfrb_officer');
        $this->actingAs($officer)->get($this->signedPath('proof.serve', $proof->file_path))->assertOk();
        @unlink($absolute);
    }

    public function test_authorized_president_can_open_evidence_for_scoped_complaint(): void
    {
        $toda = $this->makeToda();
        [$presidentUser] = $this->makePresident($toda);
        $otherOperator = $this->makeOperator($toda);
        [$rating, $proof, $absolute] = $this->makeRatingWithProof(['operator' => $otherOperator, 'toda_id' => $toda->id]);
        $this->actingAs($presidentUser)->get($this->signedPath('proof.serve', $proof->file_path))->assertOk();
        @unlink($absolute);
    }

    public function test_president_outside_scope_receives_403_for_evidence(): void
    {
        $todaA = $this->makeToda();
        $todaB = $this->makeToda();
        [$presidentUser] = $this->makePresident($todaA);
        $otherOperator = $this->makeOperator($todaB);
        [$rating, $proof, $absolute] = $this->makeRatingWithProof(['operator' => $otherOperator, 'toda_id' => $todaB->id]);
        $this->actingAs($presidentUser)->get($this->signedPath('proof.serve', $proof->file_path))->assertForbidden();
        @unlink($absolute);
    }

    public function test_authorized_operator_can_open_own_evidence(): void
    {
        $operatorUser = $this->makeUser('operator');
        $operator = $this->makeOperator(null, $operatorUser, 'operator');
        [$rating, $proof, $absolute] = $this->makeRatingWithProof(['operator' => $operator]);
        $this->actingAs($operatorUser)->get($this->signedPath('proof.serve', $proof->file_path))->assertOk();
        @unlink($absolute);
    }

    public function test_passenger_can_open_only_own_complaint_evidence(): void
    {
        $owner = $this->makeUser('passenger');
        [$rating, $proof, $absolute] = $this->makeRatingWithProof(['passenger_user_id' => $owner->id]);
        $this->actingAs($owner)->get($this->signedPath('proof.serve', $proof->file_path))->assertOk();

        $otherPassenger = $this->makeUser('passenger');
        $this->actingAs($otherPassenger)->get($this->signedPath('proof.serve', $proof->file_path))->assertForbidden();
        @unlink($absolute);
    }

    public function test_unauthorized_role_receives_403_for_evidence(): void
    {
        $owner = $this->makeUser('passenger');
        [$rating, $proof, $absolute] = $this->makeRatingWithProof(['passenger_user_id' => $owner->id]);
        $otherPassenger = $this->makeUser('passenger');
        $this->actingAs($otherPassenger)->get($this->signedPath('proof.serve', $proof->file_path))->assertForbidden();
        @unlink($absolute);
    }

    public function test_tampered_evidence_url_receives_403(): void
    {
        [$rating, $proof, $absolute] = $this->makeRatingWithProof();
        $admin = $this->makeUser('superadmin');
        $url = URL::signedRoute('proof.serve', ['path' => $proof->file_path], null, false);
        $this->actingAs($admin)->get($url . 'tampered')->assertForbidden();
        @unlink($absolute);
    }

    public function test_expired_temporary_evidence_url_receives_403(): void
    {
        [$rating, $proof, $absolute] = $this->makeRatingWithProof();
        $admin = $this->makeUser('superadmin');
        $url = URL::temporarySignedRoute('proof.serve', now()->subMinute(), ['path' => $proof->file_path], false);
        $path = parse_url($url, PHP_URL_PATH) . '?' . parse_url($url, PHP_URL_QUERY);
        $this->actingAs($admin)->get($path)->assertForbidden();
        @unlink($absolute);
    }

    public function test_filenames_with_spaces_and_special_characters_work(): void
    {
        [$rating, $proof, $absolute] = $this->makeRatingWithProof([], "driver photo (front) + proof'1.jpg");
        $admin = $this->makeUser('superadmin');
        $response = $this->actingAs($admin)->get($this->signedPath('proof.serve', $proof->file_path));
        $response->assertOk();
        @unlink($absolute);
    }

    public function test_evidence_links_work_behind_https_proxy(): void
    {
        config()->set('app.url', 'https://trifair-lgu-solano.com');
        URL::forceRootUrl('https://trifair-lgu-solano.com');
        URL::forceScheme('https');

        [$rating, $proof, $absolute] = $this->makeRatingWithProof();
        $admin = $this->makeUser('superadmin');

        $url = URL::signedRoute('proof.serve', ['path' => $proof->file_path], null, false);
        $this->assertStringStartsWith('/proof/', $url);
        $this->assertStringNotContainsString('http://', $url);
        $this->assertStringNotContainsString('https://', $url);

        $response = $this->actingAs($admin)
            ->withServerVariables([
                'REMOTE_ADDR' => '127.0.0.1',
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTP_X_FORWARDED_HOST' => 'trifair-lgu-solano.com',
                'HTTPS' => 'on',
            ])
            ->get($url, [
                'Host' => 'trifair-lgu-solano.com',
            ]);

        $response->assertOk();
        @unlink($absolute);
    }

    public function test_https_same_origin_evidence_url_succeeds_for_authorized_user(): void
    {
        config()->set('app.url', 'https://trifair-lgu-solano.com');
        URL::forceRootUrl('https://trifair-lgu-solano.com');
        URL::forceScheme('https');

        [$rating, $proof, $absolute] = $this->makeRatingWithProof();
        $admin = $this->makeUser('superadmin');

        $url = URL::signedRoute('proof.serve', ['path' => $proof->file_path], null, false);
        $this->assertStringStartsWith('/proof/', $url);

        $response = $this->actingAs($admin)
            ->withServerVariables([
                'REMOTE_ADDR' => '127.0.0.1',
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTP_X_FORWARDED_HOST' => 'trifair-lgu-solano.com',
                'HTTPS' => 'on',
            ])
            ->get($url, ['Host' => 'trifair-lgu-solano.com']);

        $response->assertOk();
        @unlink($absolute);
    }

    public function test_response_does_not_expose_filesystem_paths(): void
    {
        [$rating, $proof, $absolute] = $this->makeRatingWithProof();
        $admin = $this->makeUser('superadmin');
        $response = $this->actingAs($admin)->get($this->signedPath('proof.serve', $proof->file_path));
        $response->assertOk();
        $this->assertStringNotContainsString('storage/app', $response->getContent());
        $this->assertStringNotContainsString('C:\\', $response->getContent());
        @unlink($absolute);
    }
    public function test_operator_cannot_open_other_operators_evidence(): void
    {
        $operatorUser = $this->makeUser('operator');
        $operator = $this->makeOperator(null, $operatorUser, 'operator');
        [$rating, $proof, $absolute] = $this->makeRatingWithProof(); // different operator
        $this->actingAs($operatorUser)->get($this->signedPath('proof.serve', $proof->file_path))->assertForbidden();
        @unlink($absolute);
    }

    public function test_proof_serve_route_also_serves_authorized_evidence(): void
    {
        [$rating, $proof, $absolute] = $this->makeRatingWithProof();
        $admin = $this->makeUser('superadmin');
        $this->actingAs($admin)->get($this->signedPath('proof.serve', $proof->file_path))->assertOk();
        @unlink($absolute);
    }

    public function test_production_style_evidence_url_from_view_is_valid_over_https_and_rejects_tampering(): void
    {
        // Simulate the production misconfiguration that caused 403 Invalid Signature:
        // APP_URL included /public while the app was served through public/index.php,
        // so relative signed generation used /public/... but request-path validation
        // used /file-storage/... (base URL stripped). The provider normalizes this.
        config(['app.url' => 'https://trifair-lgu-solano.com/public']);
        $root = rtrim((string) config('app.url'), '/');
        $normalized = preg_replace('#/public(?:/index\.php)?$#i', '', $root);
        \Illuminate\Support\Facades\URL::forceRootUrl(($normalized !== null && $normalized !== '') ? $normalized : $root);
        \Illuminate\Support\Facades\URL::forceScheme('https');
        $this->assertSame('https://trifair-lgu-solano.com', \Illuminate\Support\Facades\URL::to('/'));

        $fileName = 'nested/path/photo (1).JPG';
        [$rating, $proof, $absolute] = $this->makeRatingWithProof([], $fileName);

        $rating->loadMissing(['proofs', 'operator.user', 'resolutionProofs']);
        \Illuminate\Support\Facades\View::share('errors', new \Illuminate\Support\ViewErrorBag());
        $rendered = view('passenger.partials.complaint-card', ['rating' => $rating])->render();

        $expectedPath = \App\Http\Helpers\ProofAuthorization::signedUrl($proof->file_path);
        $this->assertStringContainsString($expectedPath, $rendered);

        preg_match('#(/proof/[^"\'\s]+signature=[^"\'\s]+)#', $rendered, $matches);
        $this->assertNotEmpty($matches[1] ?? null, 'Signed evidence URL was not found in rendered view.');
        $url = html_entity_decode($matches[1]);

        $this->assertStringStartsWith('/proof/', $url);
        $this->assertStringNotContainsString('/proof/proofs/', $url);
        $this->assertStringNotContainsString('/public/proof/', $url);

        $authorized = $this->makeUser('superadmin');
        $this->actingAs($authorized)
            ->withServerVariables([
                'REMOTE_ADDR' => '127.0.0.1',
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTP_X_FORWARDED_HOST' => 'trifair-lgu-solano.com',
                'HTTPS' => 'on',
                'SERVER_PORT' => 443,
            ])
            ->get($url, ['Host' => 'trifair-lgu-solano.com'])
            ->assertOk();

        $tampered = preg_replace('/signature=[^&]+/', 'signature=tampered', $url);
        $this->actingAs($authorized)
            ->withServerVariables([
                'REMOTE_ADDR' => '127.0.0.1',
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTP_X_FORWARDED_HOST' => 'trifair-lgu-solano.com',
                'HTTPS' => 'on',
                'SERVER_PORT' => 443,
            ])
            ->get($tampered, ['Host' => 'trifair-lgu-solano.com'])
            ->assertForbidden();

        $unauthorized = $this->makeUser('passenger');
        $this->actingAs($unauthorized)
            ->withServerVariables([
                'REMOTE_ADDR' => '127.0.0.1',
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTP_X_FORWARDED_HOST' => 'trifair-lgu-solano.com',
                'HTTPS' => 'on',
                'SERVER_PORT' => 443,
            ])
            ->get($url, ['Host' => 'trifair-lgu-solano.com'])
            ->assertForbidden();

        @unlink($absolute);
    }

    public function test_proof_url_normalizes_stored_path_once_and_serves_authorized_evidence(): void
    {
        config(['app.url' => 'https://trifair-lgu-solano.com']);
        \Illuminate\Support\Facades\URL::forceRootUrl('https://trifair-lgu-solano.com');
        \Illuminate\Support\Facades\URL::forceScheme('https');

        $admin = $this->makeUser('superadmin');

        // Stored path already includes proofs/ prefix (real DB shape).
        [$ratingA, $proofA, $absoluteA] = $this->makeRatingWithProof([], 'evidence photo (1).JPG');
        $this->assertSame('proofs/', substr($proofA->file_path, 0, 7));

        $urlA = \App\Http\Helpers\ProofAuthorization::signedUrl($proofA->file_path);
        $pathA = rawurldecode((string) parse_url($urlA, PHP_URL_PATH));
        $expected = '/proof/' . ltrim(substr($proofA->file_path, strlen('proofs/')), '/');
        $this->assertSame($expected, $pathA);
        $this->assertStringNotContainsString('/proof/proofs/', $urlA);
        $this->assertSame(1, substr_count($pathA, '/proof/'));

        // Stored path without proofs/ prefix should also normalize to one proof segment.
        $proofA->forceFill(['file_path' => ltrim(substr($proofA->file_path, strlen('proofs/')), '/')])->save();
        $proofA->refresh();
        $urlB = \App\Http\Helpers\ProofAuthorization::signedUrl($proofA->file_path);
        $pathB = rawurldecode((string) parse_url($urlB, PHP_URL_PATH));
        $this->assertSame($pathA, $pathB);
        $this->assertStringNotContainsString('/proof/proofs/', $urlB);
        $this->assertSame(1, substr_count($pathB, '/proof/'));

        // Authorized request returns 200 for the normalized URL.
        $this->actingAs($admin)
            ->withServerVariables([
                'REMOTE_ADDR' => '127.0.0.1',
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTP_X_FORWARDED_HOST' => 'trifair-lgu-solano.com',
                'HTTPS' => 'on',
                'SERVER_PORT' => 443,
            ])
            ->get($urlA, ['Host' => 'trifair-lgu-solano.com'])
            ->assertOk();

        // Tampered signature returns 403.
        $tampered = preg_replace('/signature=[^&]+/', 'signature=tampered', $urlA);
        $this->actingAs($admin)
            ->withServerVariables([
                'REMOTE_ADDR' => '127.0.0.1',
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTP_X_FORWARDED_HOST' => 'trifair-lgu-solano.com',
                'HTTPS' => 'on',
                'SERVER_PORT' => 443,
            ])
            ->get($tampered, ['Host' => 'trifair-lgu-solano.com'])
            ->assertForbidden();

        // Unauthorized user returns 403.
        $outsider = $this->makeUser('passenger');
        $this->actingAs($outsider)
            ->withServerVariables([
                'REMOTE_ADDR' => '127.0.0.1',
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTP_X_FORWARDED_HOST' => 'trifair-lgu-solano.com',
                'HTTPS' => 'on',
                'SERVER_PORT' => 443,
            ])
            ->get($urlA, ['Host' => 'trifair-lgu-solano.com'])
            ->assertForbidden();

        @unlink($absoluteA);
    }
}