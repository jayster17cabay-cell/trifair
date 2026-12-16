<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ProxySignatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_proof_url_validates_with_relative_signature()
    {
        // Evidence links are same-origin and validated as relative signatures
        // (signed:relative) so host/scheme differences behind a reverse proxy
        // cannot invalidate them. Signature must pass regardless of scheme.
        URL::forceScheme('https');

        $url = URL::signedRoute('proof.serve', ['path' => 'proofs/missing/proof.jpg'], null, false);
        $this->assertStringStartsWith('/proof/', $url);

        $response = $this->get($url);

        // 404 means the signature passed and the route attempted to serve the
        // (nonexistent) file. A redirect also means signature passed but storage fell back.
        // 403 would mean the signature was rejected.
        $this->assertNotSame(403, $response->status());
        $this->assertTrue(in_array($response->status(), [302, 404], true));
    }

    public function test_signed_proof_url_is_relative_for_same_origin_evidence()
    {
        URL::forceScheme('https');

        $url = URL::signedRoute('proof.serve', ['path' => 'proofs/test-file.png'], null, false);

        $this->assertStringStartsWith('/proof/', $url);
        $this->assertStringNotContainsString('://', $url);
    }
}
