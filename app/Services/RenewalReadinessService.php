<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Operator;
use App\Models\Rating;
use App\Models\SuspensionViolation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read-only oversight view used by the TFRB dashboard, renewal watchlist and
 * decision packets. It never approves or renews anything: it only assembles
 * the evidence an officer needs to decide whether an operator is ready for
 * the next franchise term.
 *
 * Risk labels are deliberately operational rather than adjudicative:
 * - Clear      valid franchise, no open complaint/violation, not suspended
 * - For review complaints, an expiring term, or a missing/inactive record
 * - Hold       suspension, expired term, violation report, or many complaints
 */
class RenewalReadinessService
{
    /** Unresolved complaints at or above this count move an operator to Hold. */
    public const MANY_UNRESOLVED_COMPLAINTS = 3;

    /** Sidebar/queue counts. Kept separate from the cached dashboard stats. */
    public function reviewCounts(): array
    {
        $complaints = Rating::isValid()->isComplaint()
            ->where('is_solved', false)
            ->whereNull('rejected_at');

        return [
            'unreviewedComplaints' => (int) (clone $complaints)->where('is_reviewed', false)->count(),
            'unreviewedViolations' => (int) SuspensionViolation::where('is_solved', false)
                ->where('is_reviewed', false)
                ->count(),
            'unreviewedRatings' => (int) Rating::isValid()->notComplaint()
                ->where('is_reviewed', false)
                ->count(),
            'unresolvedComplaints' => (int) (clone $complaints)->count(),
            'openViolations' => (int) SuspensionViolation::where('is_solved', false)->count(),
        ];
    }

    /**
     * Build the complete watchlist board plus its summary counts in one pass.
     *
     * @param  array  $filters  search, risk, toda_id
     */
    public function board(array $filters = [], bool $reconcile = true): array
    {
        if ($reconcile) {
            Operator::syncFranchiseStatuses();
            Operator::endExpiredSuspensions();
        }

        $complaintCounts = $this->unresolvedComplaintCounts();
        $violationCounts = $this->openViolationCounts();

        $operators = Operator::notArchived()
            ->whereHas('user', fn ($query) => $query->whereIn('role', ['operator', 'operator_president']))
            ->whereNotIn('status', ['pending', 'rejected'])
            ->with(['user', 'toda', 'currentTerm', 'currentSuspension'])
            ->get();

        $rows = $operators
            ->map(fn (Operator $operator) => $this->row(
                $operator,
                (int) ($complaintCounts[$operator->id]->unresolved_count ?? 0),
                (int) ($complaintCounts[$operator->id]->unreviewed_count ?? 0),
                (int) ($violationCounts[$operator->id]->open_count ?? 0)
            ))
            ->sort(function (array $a, array $b) {
                $riskOrder = ['hold' => 0, 'for-review' => 1, 'clear' => 2];
                $byRisk = $riskOrder[$a['risk']] <=> $riskOrder[$b['risk']];
                if ($byRisk !== 0) {
                    return $byRisk;
                }

                $aDays = $a['daysUntilExpiry'] ?? PHP_INT_MAX;
                $bDays = $b['daysUntilExpiry'] ?? PHP_INT_MAX;
                $byExpiry = $aDays <=> $bDays;
                if ($byExpiry !== 0) {
                    return $byExpiry;
                }

                $byCases = $b['unresolvedComplaints'] <=> $a['unresolvedComplaints'];
                if ($byCases !== 0) {
                    return $byCases;
                }

                return strcasecmp($a['name'], $b['name']);
            })
            ->values();

        $summary = [
            'totalOperators' => $rows->count(),
            'clearCount' => $rows->where('risk', 'clear')->count(),
            'forReviewCount' => $rows->where('risk', 'for-review')->count(),
            'holdCount' => $rows->where('risk', 'hold')->count(),
            'expiringSoonCount' => $rows->where('expiringSoon', true)->count(),
            'expiredCount' => $rows->where('franchiseStatus', 'expired')->count(),
            'unresolvedComplaints' => (int) $rows->sum('unresolvedComplaints'),
            'openViolations' => (int) $rows->sum('openViolations'),
        ];

        $filtered = $rows->filter(function (array $row) use ($filters) {
            $risk = (string) ($filters['risk'] ?? 'all');
            if ($risk !== '' && $risk !== 'all' && $row['risk'] !== $risk) {
                return false;
            }

            $todaId = (int) ($filters['toda_id'] ?? 0);
            if ($todaId > 0 && (int) $row['todaId'] !== $todaId) {
                return false;
            }

            $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));
            if ($search !== '') {
                $haystack = mb_strtolower(implode(' ', [
                    $row['name'],
                    $row['email'],
                    $row['todaName'],
                    $row['plateNumber'],
                    $row['bodyNumber'],
                    $row['franchiseNumber'],
                ]));

                if (!str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        })->values();

        return [
            'rows' => $filtered,
            'allRows' => $rows->values(),
            'summary' => $summary,
        ];
    }

    /**
     * Packet data for one operator: the readiness row plus the underlying
     * complaints, violation reports and review timestamps.
     */
    public function packetData(Operator $operator): array
    {
        $operator->loadMissing(['user', 'toda', 'currentTerm', 'currentSuspension']);

        $complaintCounts = $this->unresolvedComplaintCounts();
        $violationCounts = $this->openViolationCounts();

        $readiness = $this->row(
            $operator,
            (int) ($complaintCounts[$operator->id]->unresolved_count ?? 0),
            (int) ($complaintCounts[$operator->id]->unreviewed_count ?? 0),
            (int) ($violationCounts[$operator->id]->open_count ?? 0)
        );

        $complaints = Rating::isValid()->isComplaint()
            ->where('operator_id', $operator->id)
            ->with('reviewer')
            ->latest()
            ->get();

        $violations = SuspensionViolation::where('operator_id', $operator->id)
            ->with('reviewer')
            ->latest()
            ->get();

        $lastComplaintUpdate = Rating::where('operator_id', $operator->id)->max('updated_at');
        $lastViolationUpdate = SuspensionViolation::where('operator_id', $operator->id)->max('updated_at');
        $lastReviewedAt = collect([
            $complaints->max(fn (Rating $rating) => $rating->solved_at?->timestamp),
            $complaints->max(fn (Rating $rating) => $rating->rejected_at?->timestamp),
            $violations->max(fn (SuspensionViolation $violation) => $violation->solved_at?->timestamp),
        ])->filter()->max();

        $lastUpdatedAt = collect([
            $operator->updated_at?->timestamp,
            $lastComplaintUpdate ? \Carbon\Carbon::parse($lastComplaintUpdate)->timestamp : null,
            $lastViolationUpdate ? \Carbon\Carbon::parse($lastViolationUpdate)->timestamp : null,
        ])->filter()->max();

        return [
            'operator' => $operator,
            'readiness' => $readiness,
            'complaints' => $complaints,
            'violations' => $violations,
            'lastReviewedAt' => $lastReviewedAt ? \Carbon\Carbon::createFromTimestamp((int) $lastReviewedAt) : null,
            'lastUpdatedAt' => $lastUpdatedAt ? \Carbon\Carbon::createFromTimestamp((int) $lastUpdatedAt) : $operator->updated_at,
            'generatedAt' => now(),
        ];
    }

    /**
     * Small read-only review trail for the dashboard rail. This is not an
     * Activity Logs page; it only shows the latest review decisions.
     */
    public function recentReviewActivity(int $limit = 5): Collection
    {
        return ActivityLog::with('user')
            ->where('category', 'review')
            ->latest()
            ->take($limit)
            ->get();
    }

    /**
     * Export rows for a decision packet. The same shape feeds CSV, Word and
     * the print-ready HTML output.
     */
    public function packetExport(array $packet): array
    {
        $operator = $packet['operator'];
        $readiness = $packet['readiness'];

        $headers = ['Section', 'Detail', 'Status', 'Date', 'Reference'];
        $rows = [
            ['Operator', $readiness['name'], ucfirst($readiness['operatorStatus']), '', 'Operator #' . $operator->id],
            ['TODA', $readiness['todaName'], '', '', ''],
            ['Franchise', $readiness['franchiseNumber'] ?: 'No active term', $readiness['franchiseLabel'], $readiness['expiryLabel'], $readiness['franchiseNumber'] ?: '—'],
            ['Readiness', strtoupper($readiness['riskLabel']), implode('; ', $readiness['reasons']), '', ''],
            ['Review trail', 'Last reviewed', '', $this->formatDate($packet['lastReviewedAt']), ''],
            ['Review trail', 'Last updated', '', $this->formatDate($packet['lastUpdatedAt']), ''],
        ];

        foreach ($packet['complaints'] as $complaint) {
            $rows[] = [
                'Complaint',
                $complaint->complaint_type ?: 'Complaint',
                $this->complaintStatus($complaint),
                $this->formatDate($complaint->created_at),
                $complaint->reference_number,
            ];
        }

        foreach ($packet['violations'] as $violation) {
            $rows[] = [
                'Violation report',
                $violation->violation_type ?: 'Violation',
                $violation->is_solved ? 'Solved' : ($violation->is_reviewed ? 'Reviewed' : 'Pending'),
                $this->formatDate($violation->created_at),
                $violation->reference_number,
            ];
        }

        return [
            'headers' => $headers,
            'rows' => $rows,
            'context' => [
                'operator' => $readiness['name'],
                'toda' => $readiness['todaName'],
                'period' => 'As of ' . $packet['generatedAt']->format('F j, Y'),
                'summary' => 'Readiness: ' . $readiness['riskLabel'] . ' · ' . implode('; ', $readiness['reasons']),
            ],
        ];
    }

    private function unresolvedComplaintCounts(): Collection
    {
        return Rating::isValid()->isComplaint()
            ->where('is_solved', false)
            ->whereNull('rejected_at')
            ->select(
                'operator_id',
                DB::raw('COUNT(*) as unresolved_count'),
                // Keep the boolean predicate database-agnostic: PostgreSQL
                // rejects `is_reviewed = 0`, while SQLite accepts it.
                DB::raw('SUM(CASE WHEN is_reviewed THEN 0 ELSE 1 END) as unreviewed_count')
            )
            ->groupBy('operator_id')
            ->get()
            ->keyBy('operator_id');
    }

    private function openViolationCounts(): Collection
    {
        return SuspensionViolation::where('is_solved', false)
            ->select('operator_id', DB::raw('COUNT(*) as open_count'))
            ->groupBy('operator_id')
            ->get()
            ->keyBy('operator_id');
    }

    private function row(
        Operator $operator,
        int $unresolvedComplaints,
        int $unreviewedComplaints,
        int $openViolations
    ): array {
        $term = $operator->currentTerm;
        $franchiseStatus = $term === null
            ? 'none'
            : ($term->isExpired() ? 'expired' : 'valid');
        $daysUntilExpiry = $term?->daysUntilExpiry();
        $expiringSoon = $term !== null && $term->isExpiringSoon();

        $suspension = $operator->currentSuspension;
        $suspended = $operator->status === 'suspended'
            || ($suspension !== null && !$suspension->isExpired());

        $reasons = [];
        $risk = 'clear';

        if ($suspended) {
            $risk = 'hold';
            $reasons[] = 'Active suspension';
        }
        if ($franchiseStatus === 'expired') {
            $risk = 'hold';
            $reasons[] = 'Franchise expired';
        }
        if ($openViolations > 0) {
            $risk = 'hold';
            $reasons[] = $openViolations . ' open violation report' . ($openViolations === 1 ? '' : 's');
        }
        if ($unresolvedComplaints >= self::MANY_UNRESOLVED_COMPLAINTS) {
            $risk = 'hold';
            $reasons[] = $unresolvedComplaints . ' unresolved complaints';
        }

        if ($risk !== 'hold') {
            if ($franchiseStatus === 'none') {
                $risk = 'for-review';
                $reasons[] = 'No active franchise term';
            } elseif ($expiringSoon) {
                $risk = 'for-review';
                $reasons[] = 'Franchise expiring soon';
            }

            if ($operator->status === 'inactive') {
                $risk = 'for-review';
                $reasons[] = 'Account inactive';
            }

            if ($unresolvedComplaints > 0) {
                $risk = 'for-review';
                $reasons[] = $unresolvedComplaints . ' unresolved complaint' . ($unresolvedComplaints === 1 ? '' : 's');
            }
        }

        if ($reasons === []) {
            $reasons[] = 'Valid franchise · No open cases';
        }

        return [
            'operatorId' => (int) $operator->id,
            'name' => $operator->user->name ?? 'Unknown operator',
            'email' => $operator->user->email ?? '',
            'todaId' => (int) ($operator->toda_id ?? 0),
            'todaName' => $operator->toda->name ?? 'Unassigned',
            'plateNumber' => $operator->plate_number ?? '',
            'bodyNumber' => $operator->body_number ?? '',
            'operatorStatus' => (string) $operator->status,
            'franchiseNumber' => $term->franchise_no ?? '',
            'franchiseStatus' => $franchiseStatus,
            'franchiseLabel' => [
                'valid' => 'Valid',
                'expired' => 'Expired',
                'none' => 'No term',
            ][$franchiseStatus],
            'expiryDate' => $term?->valid_until,
            'daysUntilExpiry' => $daysUntilExpiry,
            'expiryLabel' => $this->expiryLabel($daysUntilExpiry, $franchiseStatus),
            'expiringSoon' => $expiringSoon,
            'unresolvedComplaints' => $unresolvedComplaints,
            'unreviewedComplaints' => $unreviewedComplaints,
            'openViolations' => $openViolations,
            'suspended' => $suspended,
            'risk' => $risk,
            'riskLabel' => [
                'clear' => 'Clear',
                'for-review' => 'For review',
                'hold' => 'Hold',
            ][$risk],
            'riskClass' => [
                'clear' => 'tw-badge-green',
                'for-review' => 'tw-badge-amber',
                'hold' => 'tw-badge-red',
            ][$risk],
            'reasons' => $reasons,
            'reviewUrl' => route('tfrb-officer.complaints', [
                'source' => 'all',
                'filter' => 'all',
                'operator_id' => $operator->id,
            ]),
            'violationUrl' => route('tfrb-officer.violations', [
                'filter' => 'all',
                'operator_id' => $operator->id,
            ]),
            'recordUrl' => route('tfrb-officer.operators.edit', $operator),
            'packetUrl' => route('tfrb-officer.operators.decision-packet', $operator),
            'hasTerm' => (bool) $term,
            'canIssueFranchise' => in_array($operator->status, ['active', 'inactive'], true),
            'issueUrl' => route('tfrb-officer.operators.franchise.issue', $operator),
            'updateUrl' => route('tfrb-officer.operators.franchise.update', $operator),
            'franchiseIssuedRaw' => ($term && $term->issued_at) ? $term->issued_at->toDateString() : null,
            'franchiseValidUntilRaw' => ($term && $term->valid_until) ? $term->valid_until->toDateString() : null,
        ];
    }

    private function expiryLabel(?int $days, string $status): string
    {
        if ($status === 'none') {
            return 'No expiry on file';
        }
        if ($status === 'expired') {
            return 'Lapsed';
        }
        if ($days === null) {
            return 'No expiry date';
        }
        if ($days === 0) {
            return 'Expires today';
        }

        return $days . ' day' . ($days === 1 ? '' : 's') . ' left';
    }

    private function complaintStatus(Rating $rating): string
    {
        if ($rating->rejected_at) {
            return 'Rejected';
        }
        if ($rating->is_solved) {
            return 'Solved';
        }

        return $rating->is_reviewed ? 'Reviewed' : 'Open';
    }

    private function formatDate($date): string
    {
        if ($date === null) {
            return '—';
        }

        return \Carbon\Carbon::parse($date)->format('M d, Y');
    }
}
