<?php

namespace App\Http\Helpers;

use App\Models\RatingProof;
use App\Models\OperatorProof;
use App\Models\ResolutionProof;
use App\Models\SuspensionViolationProof;
use Illuminate\Support\Facades\URL;

class ProofAuthorization
{
    /**
     * Normalize a stored/URL proof path to a single canonical relative path.
     * Strips duplicated leading proof/proofs segments so URL generation produces
     * /proof/{normalized-path} without /proof/proofs/... duplication.
     */
    public static function normalizePath(string $path): string
    {
        $path = ltrim(str_replace('\\', '/', $path), '/');
        while (preg_match('#^(?:proofs?)/+#i', $path)) {
            $path = preg_replace('#^(?:proofs?)/+#i', '', $path, 1);
        }
        return $path;
    }

    /**
     * Candidate stored paths for DB lookup (supports legacy stored values).
     */
    public static function lookupPaths(string $path): array
    {
        $normalized = self::normalizePath($path);
        $candidates = [];
        foreach ([$path, $normalized, 'proofs/' . $normalized] as $candidate) {
            $candidate = ltrim(str_replace('\\', '/', (string) $candidate), '/');
            if ($candidate !== '' && !in_array($candidate, $candidates, true)) {
                $candidates[] = $candidate;
            }
        }
        return $candidates;
    }

    /**
     * Generate a signed relative evidence URL with a normalized path.
     */
    public static function signedUrl(string $path): string
    {
        return URL::signedRoute('proof.serve', ['path' => self::normalizePath($path)], null, false);
    }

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

        $paths = self::lookupPaths($path);
        $rating = null;
        foreach ([
            RatingProof::class,
            OperatorProof::class,
            ResolutionProof::class,
        ] as $proofModel) {
            $proof = $proofModel::whereIn('file_path', $paths)->with('rating.operator')->first();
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

        $violationProof = SuspensionViolationProof::whereIn('file_path', $paths)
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
        $normalized = self::normalizePath($path);
        $relativeCandidates = [];
        foreach ([$path, $normalized, 'proofs/' . $normalized] as $relative) {
            $relative = ltrim(str_replace('\\', '/', (string) $relative), '/');
            if ($relative !== '' && !in_array($relative, $relativeCandidates, true)) {
                $relativeCandidates[] = $relative;
            }
        }

        if ($baseDir !== false) {
            foreach ($relativeCandidates as $relative) {
                $localPath = $baseDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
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
        }

        if (class_exists(\App\Helpers\SupabaseStorage::class)) {
            foreach ($relativeCandidates as $relative) {
                $url = \App\Helpers\SupabaseStorage::getAccessUrl($relative);
                if ($url) {
                    return redirect()->away($url);
                }
            }
        }
        abort(404);
    }
}
