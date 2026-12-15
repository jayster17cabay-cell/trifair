<?php

namespace App\Http\Controllers;

use App\Models\Rating;
use App\Models\Toda;
use App\Services\AdminQueryService;
use App\Services\ComplaintRoutingService;
use App\Services\RatingAdminService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * TODA Presidents manage passenger complaints routed to them. A president
 * can review, solve, reject or forward a complaint to TFRB/superadmin (a
 * one-way escalation). The TFRB/superadmin cases queue shows every
 * complaint too, but the acting routes re-check the assignment before
 * letting anyone act.
 */
class PresidentComplaintsController extends Controller
{
    private function toda(): Toda
    {
        $toda = Auth::user()->presidentToda();

        if (!$toda) {
            abort(403, 'Your account is not assigned to a TODA.');
        }

        return $toda;
    }

    /**
     * Complaints assigned to this president (routed_to = president, still
     * open, not yet forwarded) that the president may act on right now.
     *
     * The president dashboard, the Complaints Queue and the member-detail
     * modal all share this scope: only these cases show the Review/Solved/
     * Reject/Forward actions. Forwarded cases stay visible but locked.
     */
    public function assignableComplaintsFor(Toda $toda, int $presidentId)
    {
        $query = Rating::query()
            ->where('toda_id', $toda->id)
            ->where('routed_to', $presidentId)
            ->whereNotNull('complaint_type')
            ->where('is_valid', true)
            ->where('is_solved', false)
            ->whereNull('rejected_at')
            ->whereNull('forwarded_at');

        // Conditional eager-loading: presidents (operator_president) must NOT
        // see passenger identity data; superadmin and tfrb_officer may.
        // We apply the loading at the collection transform level below.

        return $query->latest()->limit(25)->get()
            ->map(function ($rating) use ($presidentId) {
                // We'll handle passenger redaction at the resource level;
                // just return the rating without passenger relations for presidents.
                // The operator.user relation is still loaded for staff.
                return $rating;
            });
    }

    public function index(Request $request)
    {
        $user = Auth::user();
        $toda = $this->toda();

        $data = app(AdminQueryService::class)->complaintsData($request, $user);
        $todaIds = $user->presidentTodas()->pluck('id')->map(fn ($id) => (int) $id);
        $actionableComplaints = $this->assignableComplaintsFor($toda, (int) $user->id);
        $actionableIds = $actionableComplaints->pluck('id')->map(fn ($id) => (int) $id)->all();
        // How many of this president's complaints they already escalated to
        // the TFRB — shown as a hand-off summary so the queue always answers
        // "where did my cases go".
        $forwardedForTfrb = Rating::query()
            ->where('routed_to', $user->id)
            ->whereNotNull('forwarded_at')
            ->whereNull('rejected_at')
            ->where('is_solved', false)
            ->whereNotNull('complaint_type')
            ->where('is_valid', true)
            ->count();

        return view('president.complaints', $data + [
            'toda' => $toda,
            'presidentMode' => true,
            'todaIds' => $todaIds,
            'actionableComplaintIds' => $actionableIds,
            'actionableCount' => $actionableComplaints->count(),
            'forwardedForTfrbCount' => (int) $forwardedForTfrb,
            'canForward' => $actionableComplaints->isNotEmpty(),
        ]);
    }

    public function complaint(Rating $rating)
    {
        $user = Auth::user();

        // Presidents may open only complaints assigned to their own queue.
        // Forwarded cases remain readable here, but no longer actionable.
        // Privileged staff (superadmin/tfrb_officer) may view for oversight.
        $isPrivileged = $user->canViewPassengerIdentity();
        if (! $isPrivileged && (int) $rating->routed_to !== (int) $user->id) {
            abort(403, 'This complaint is not assigned to your TODA queue.');
        }

        $ratingLoad = ['operator.user', 'proofs', 'response', 'operatorProofs', 'resolutionProofs', 'reviewer', 'forwardedBy', 'routedToPresident', 'passengerFollowUps.user'];
        $rating->load($ratingLoad);

        if (! $isPrivileged) {
            $rating->redactPassengerIdentity();
        }

        $rating->sanitizeConversationFor((string) $user->role);
        $visibleOperatorResponse = $rating->visibleOperatorResponse;
        $visiblePassengerFollowUps = $rating->visiblePassengerFollowUps;
        $visibleInternalMessages = $rating->visibleInternalMessages;
        $visibleOperatorProofs = $rating->relationLoaded('operatorProofs') ? $rating->operatorProofs : collect();

        return view('president.complaint', compact('rating', 'visibleOperatorResponse', 'visiblePassengerFollowUps', 'visibleInternalMessages', 'visibleOperatorProofs'));
    }

    public function markReviewed(Rating $rating)
    {
        return app(RatingAdminService::class)->complaintsMarkReviewed($rating);
    }

    public function markSolved(Request $request, Rating $rating)
    {
        $request->validate([
            'resolution_note' => 'nullable|string|max:2000',
            'resolution_proofs' => 'nullable|array|max:5',
            'resolution_proofs.*' => 'nullable|file|mimes:jpg,jpeg,png,webp,gif,mp4,mov,avi,pdf,doc,docx|max:10240',
            'escalation_checklist' => 'nullable|array',
            'escalation_checklist.*' => 'nullable|string|max:255',
        ]);

        return app(RatingAdminService::class)->complaintsMarkSolved(
            $rating,
            $request->input('resolution_note'),
            $request->file('resolution_proofs', []),
            $request->input('escalation_checklist')
        );
    }

    public function reject(Request $request, Rating $rating)
    {
        $request->validate([
            'resolution_note' => 'nullable|string|max:2000',
        ]);

        return app(RatingAdminService::class)->complaintsReject($rating, $request->input('resolution_note'));
    }

    public function reset(Rating $rating)
    {
        return app(RatingAdminService::class)->complaintsResetReview($rating);
    }

    public function reopen(Rating $rating)
    {
        return app(RatingAdminService::class)->complaintsReopen($rating);
    }

    public function forward(Request $request, Rating $rating)
    {
        // The panel follow-up checklist rides along on the forward (which is
        // the one-way escalation path for presidents) so the TFRB / superadmin
        // re-review sees which follow-ups were deemed warranted. The reason is
        // mandatory: the receiving team must know why the TODA handed it off.
        $request->validate([
            // `required` rejects null/empty, and `not_regex` rejects a value
            // that is only spaces/newlines so a president cannot slip through
            // an effectively blank reason.
            'forward_reason' => ['required', 'string', 'max:2000', 'not_regex:/^\s*$/'],
            'escalation_checklist' => 'nullable|array',
            'escalation_checklist.*' => 'nullable|string|max:255',
        ], [
            'forward_reason.required' => 'Please explain why you are forwarding this complaint.',
            'forward_reason.not_regex' => 'Please explain why you are forwarding this complaint.',
        ]);

        return app(RatingAdminService::class)->complaintsForward(
            $rating,
            $request->input('escalation_checklist'),
            $request->input('forward_reason')
        );
    }

    public function reply(Request $request, Rating $rating)
    {
        return app(RatingAdminService::class)->complaintsReply($request, $rating);
    }
}
