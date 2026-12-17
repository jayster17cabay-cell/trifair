<?php

namespace App\Http\Controllers;

use App\Http\Helpers\ProofAuthorization;

class EvidenceController extends Controller
{
    public function serveStorage(string $path)
    {
        ProofAuthorization::authorize($path);
        return ProofAuthorization::serve($path, false);
    }

    public function serveProof(string $path)
    {
        ProofAuthorization::authorize($path);
        return ProofAuthorization::serve($path, true);
    }
}
