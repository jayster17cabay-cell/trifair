<?php

namespace App\Http\Helpers;

use App\Models\RatingProof;
use App\Models\OperatorProof;
use App\Models\ResolutionProof;
use App\Models\SuspensionViolationProof;

class ProofAuthorization
{
    /**
     * Authorize access to a proof path.
     * Mirrors the original $authorizeProofPath closure in routes/web.php.
     */
    public static function authorize(string $path): void
    {
        $user = request()->user();
        if (!$user) {
            return;
        }

        if ($user->isTfrbOfficerOrSuperadmin()) {
            return;
        }

        $rating = null;
        foreach ([
            RatingProof::class,
            OperatorProof::class,
            ResolutionProof::class,
        ] as $proofModel) {
            $proof = $proofModel::where('file_path', $path)->with('rating.operator')->first();
            if ($proof) {
                $rating = $proof->rating;
                break;
            }
        }

        if ($rating) {
            $allowed = ($user->isPassenger() && (int) $rating->passenger_user_id === (int) $user->id)
                || (($user->isOperator() || $user->isOperatorPresident()) && (int) optional($rating->operator)->user_id === (int) $user->id)
                || ($user->isOperatorPresident() && $user->isPresidentOf($rating->toda_id));

            if (!$allowed) {
                abort(403);
            }

            return;
        }

        $violationProof = SuspensionViolationProof::where('file_path', $path)
            ->with('violation.operator')
            ->first();
        if ($violationProof) {
            $violation = $violationProof->violation;
            $isSubject = (int) optional($violation?->operator)->user_id === (int) $user->id;
            $allowed = $user->isTfrbOfficerOrSuperadmin()
                || (int) optional($violation)->reported_by === (int) $user->id
                || $isSubject
                || ($user->isOperatorPresident() && $user->isPresidentOf($violation?->toda_id));
            if (!$allowed) {
                abort(403);
            }
            return;
        }
    }

    /**
     * Serve a proof/storage file with path traversal protection.
     * Mirrors the original route closure file-serving logic.
     */
    public static function serve(string $path, bool $cache = false)
    {
        $baseDir = realpath(storage_path('app/public'));
        $candidates = [
            $baseDir !== false ? $baseDir . '/' . $path : null,
            $baseDir !== false ? storage_path('app/public/proofs/' . $path) : null,
        ];
        foreach ($candidates as $localPath) {
            if ($localPath === null) continue;
            $resolved = realpath($localPath);
            if ($resolved !== false && str_starts_with($resolved, $baseDir . DIRECTORY_SEPARATOR)) {
                $mime = mime_content_type($resolved) ?: 'application/octet-stream';
                $headers = ['Content-Type' => $mime];
                if ($cache) {
                    $headers['Cache-Control'] = 'public, max-age=86400';
                }
                return response()->file($resolved, $headers);
            }
        }
        if (class_exists(\App\Helpers\SupabaseStorage::class)) {
            $url = \App\Helpers\SupabaseStorage::getAccessUrl($path);
            if ($url) return redirect()->away($url);
        }
        abort(404);
    }
}
