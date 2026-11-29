<?php

namespace App\Http\ViewComposers;

use App\Models\User;
use App\Services\RenewalReadinessService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Feeds the TFRB sidebar's review-count badges on every staff page. Counts
 * are intentionally separate from the notification unread badge: the live
 * dashboard poll overwrites [data-unread-badge] elements, which would make a
 * "Complaints" review count display the notification total instead.
 */
class TfrbReviewComposer
{
    public function compose(View $view): void
    {
        $counts = [
            'unreviewedComplaints' => 0,
            'unreviewedViolations' => 0,
            'unreviewedRatings' => 0,
        ];

        $user = Auth::user();
        if ($user instanceof User && $user->role === 'tfrb_officer') {
            $live = app(RenewalReadinessService::class)->reviewCounts();
            $counts = array_intersect_key($live, $counts);
        }

        $view->with('reviewCounts', $counts);
    }
}
