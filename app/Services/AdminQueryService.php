<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Operator;
use App\Models\OperatorToda;
use App\Models\Rating;
use App\Models\SuspensionViolation;
use App\Models\Toda;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Read-side queries shared by the Superadmin and TFRB Officer dashboards.
 * Keeping them in one place guarantees the two roles see identical data and
 * removes ~150 lines of duplication between the controllers.
 */
class AdminQueryService
{
    public function complaintsData(Request $request, ?User $president = null, string $pageName = 'page'): array
    {
        $filter = (string) $request->query('filter', 'open');
        $ratingKey = $request->query('rating');
        $allowStar = ['1', '2'];
        $ratingFilter = in_array($ratingKey, $allowStar, true) ? (int) $ratingKey : null;
        $search = trim((string) $request->query('search'));
        $operatorId = (int) $request->query('operator_id', 0);

        $allowedFilters = ['', 'all', 'open', 'rejected', 'solved'];
        if (!in_array($filter, $allowedFilters, true)) {
            $filter = 'open';
        }

        // Monitoring is the complete oversight view. It must not inherit the
        // action queue's default Open filter, otherwise solved/rejected cases
        // belonging to a TODA president disappear from the monitoring list
        // and cannot be found by reference number.
        if (!$president && $pageName === 'mpage' && !$request->has('filter')) {
            $filter = 'all';
        }

        // Where a complaint came from. The superadmin/TFRB inbox is grouped
        // into actionable (forwarded + direct), forwarded by a TODA president,
        // direct to TFRB, awaiting a TODA president, or everything.
        $allowedSources = ['actionable', 'forwarded', 'against_president', 'unassigned', 'awaiting', 'all'];
        // The monitoring list is deliberately unscoped: it must include
        // complaints still assigned to a TODA president as well as complaints
        // already actionable by TFRB/superadmin. The action queue keeps its
        // source filter and permissions unchanged.
        $source = $president || $pageName === 'mpage'
            ? 'all'
            : (string) $request->query('source', 'actionable');
        if (!in_array($source, $allowedSources, true)) {
            $source = 'actionable';
        }

        // A reference-number search is an explicit request for one known
        // complaint. Do not hide it just because it is currently assigned to
        // a TODA president while the inbox is on the default actionable tab.
        // An explicitly selected source still remains respected.
        if (!$president && $search !== '' && !$request->has('source')) {
            $source = 'all';
        }

        // For an explicit reference lookup, search the ratings table directly
        // before applying complaint/status scopes. The passenger dashboard can
        // still show a complaint whose record was later marked invalid or no
        // longer has its original complaint metadata; staff must still be able
        // to locate that reference in Monitoring.
        $base = (!$president && $pageName === 'mpage' && $search !== '')
            ? Rating::query()
            : ((!$president && $pageName === 'mpage')
                ? Rating::isComplaint()->whereNotNull('routed_to')->whereNull('forwarded_at')
                : Rating::isValid()->isComplaint());
        if ($president) {
            // Presidents only see complaints routed to them (including
            // ones they have forwarded — they keep visibility to monitor).
            $base->where('routed_to', $president->id);
        }

        // Readiness deep links from the TFRB dashboard/watchlist scope the
        // queue to one operator without changing the default staff view.
        if ($operatorId > 0) {
            $base->where('operator_id', $operatorId);
        }

        $applyStatusFilter = function ($query, string $filter) {
            if ($filter === 'open') {
                $query->where('is_solved', false)->whereNull('rejected_at');
            } elseif ($filter === 'rejected') {
                $query->whereNotNull('rejected_at');
            } elseif ($filter === 'solved') {
                $query->isSolved();
            }

            return $query;
        };

        $sourceTallies = $this->sourceTallies($base, $ratingFilter, $filter);

        $sourceCounts = [
            'actionable' => (int) ($sourceTallies->actionable_count ?? 0),
            'forwarded' => (int) ($sourceTallies->forwarded_count ?? 0),
            'against_president' => (int) ($sourceTallies->against_president_count ?? 0),
            'unassigned' => (int) ($sourceTallies->unassigned_count ?? 0),
            'awaiting' => (int) ($sourceTallies->awaiting_count ?? 0),
            'all' => (int) ($sourceTallies->all_count ?? 0),
        ];

        if (!$president) {
            if ($source === 'forwarded') {
                $base->whereNotNull('forwarded_at');
            } elseif ($source === 'against_president') {
                $base->whereNull('routed_to')->whereNull('forwarded_at')
                    ->whereHas('operator.user', function ($q) {
                        $q->where('role', 'operator_president');
                    });
            } elseif ($source === 'unassigned') {
                $base->whereNull('routed_to')->whereNull('forwarded_at')
                    ->where(function ($q) {
                        $q->whereHas('operator.user', function ($u) {
                            $u->where('role', '!=', 'operator_president');
                        })->orWhereDoesntHave('operator.user');
                    });
            } elseif ($source === 'awaiting') {
                $base->whereNotNull('routed_to')->whereNull('forwarded_at');
            } elseif ($source === 'actionable') {
                $base->where(function ($q) {
                    $q->whereNotNull('forwarded_at')->orWhereNull('routed_to');
                });
            }
        }

        // One round-trip instead of seven: the status/star tallies are all
        // derived from the same base query via conditional aggregation. On a
        // remote database each avoided count() saves a full network round-trip.
        $counts = (clone $base)->selectRaw(
            'COUNT(*) as total_count'
            . ', SUM(CASE WHEN is_solved = false AND rejected_at IS NULL THEN 1 ELSE 0 END) as open_count'
            . ', SUM(CASE WHEN rejected_at IS NOT NULL THEN 1 ELSE 0 END) as rejected_count'
            . ', SUM(CASE WHEN is_solved = true THEN 1 ELSE 0 END) as solved_count'
            . ', SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) as star1_count'
            . ', SUM(CASE WHEN rating = 2 THEN 1 ELSE 0 END) as star2_count'
        )->first();

        $openCount = (int) ($counts->open_count ?? 0);
        $rejectedCount = (int) ($counts->rejected_count ?? 0);
        $solvedCount = (int) ($counts->solved_count ?? 0);
        $totalCount = (int) ($counts->total_count ?? 0);
        $star1Count = (int) ($counts->star1_count ?? 0);
        $star2Count = (int) ($counts->star2_count ?? 0);

        // Global count of proof files attached to valid complaints (not just the
        // current page) so the stats bar stays accurate across pagination.
        $proofsTotalQuery = DB::table('ratings')
            ->join('rating_proofs', 'rating_proofs.rating_id', '=', 'ratings.id')
            ->where('ratings.is_valid', true)
            ->whereNotNull('ratings.complaint_type');
        if ($president) {
            $proofsTotalQuery->where('ratings.routed_to', $president->id);
        }
        $proofsTotal = (int) $proofsTotalQuery->count();

        $this->applyStatusFilter($base, $filter);

        if ($ratingFilter) {
            $base->where('rating', $ratingFilter);
        }

        if ($search !== '') {
            $this->applyReferenceSearch($base, $search);
        }

        // Escalations from TODA presidents come first in the actionable inbox.
        if (!$president && $source === 'forwarded') {
            $base->orderByDesc('forwarded_at');
        } elseif (!$president && $source === 'actionable') {
            $base->orderByRaw('CASE WHEN forwarded_at IS NOT NULL THEN 0 ELSE 1 END')
                ->orderByDesc('forwarded_at');
        }

        // Load conversation relations for server-side role filtering. We always
        // load them here and then sanitize per viewer so Blade never lazy-loads
        // hidden data.
        $with = ['operator.user', 'proofs', 'response', 'operatorProofs', 'resolutionProofs', 'reviewer', 'passengerFollowUps.user', 'forwardedBy', 'routedToPresident'];

        $complaints = $base->with($with)
            ->latest()
            ->paginate(20, ['*'], $pageName)
            ->withQueryString();

        $viewerRole = $president ? (string) $president->role : (string) (Auth::user()->role ?? '');
        $complaints->getCollection()->transform(function ($rating) use ($viewerRole, $president) {
            if ($president) {
                $rating->redactPassengerIdentity();
            }
            $rating->sanitizeConversationFor($viewerRole);
            return $rating;
        });

        return compact('complaints', 'filter', 'ratingFilter', 'search', 'operatorId', 'openCount', 'rejectedCount', 'solvedCount', 'totalCount', 'star1Count', 'star2Count', 'proofsTotal', 'source', 'sourceCounts') + ['presidentMode' => (bool) $president];
    }

    /**
     * Maps a review status filter onto the complaint base. "Open" means
     * pending OR reviewed and not yet closed (solved/rejected are terminal).
     */
    private function applyStatusFilter($query, string $filter): void
    {
        if ($filter === 'open') {
            $query->where('is_solved', false)->whereNull('rejected_at');
        } elseif ($filter === 'pending') {
            $query->where('is_reviewed', false)->where('is_solved', false);
        } elseif ($filter === 'reviewed') {
            $query->where('is_reviewed', true)->where('is_solved', false)->whereNull('rejected_at');
        } elseif ($filter === 'rejected') {
            $query->whereNotNull('rejected_at');
        } elseif ($filter === 'solved') {
            $query->isSolved();
        }
    }

    /**
     * Conditional source tallies (forwarded / direct / awaiting / actionable /
     * all) over a status- and star-filtered complaint base. Shared by the
     * queue page (source tabs + status chips) and the live source-counts AJAX
     * endpoint so both always agree.
     */
    private function sourceTallies($base, ?int $ratingFilter, string $filter)
    {
        $sourceBase = clone $base;
        if ($ratingFilter) {
            $sourceBase->where('rating', $ratingFilter);
        }
        $this->applyStatusFilter($sourceBase, $filter);

        return $sourceBase
            ->leftJoin('operators as _src_op', '_src_op.id', '=', 'ratings.operator_id')
            ->leftJoin('users as _src_u', '_src_u.id', '=', '_src_op.user_id')
            ->selectRaw(
                'COUNT(*) as all_count'
                . ', SUM(CASE WHEN forwarded_at IS NOT NULL THEN 1 ELSE 0 END) as forwarded_count'
                . ", SUM(CASE WHEN routed_to IS NULL AND forwarded_at IS NULL AND _src_u.role = 'operator_president' THEN 1 ELSE 0 END) as against_president_count"
                . ", SUM(CASE WHEN routed_to IS NULL AND forwarded_at IS NULL AND (_src_u.role IS NULL OR _src_u.role <> 'operator_president') THEN 1 ELSE 0 END) as unassigned_count"
                . ', SUM(CASE WHEN routed_to IS NOT NULL AND forwarded_at IS NULL THEN 1 ELSE 0 END) as awaiting_count'
                . ', SUM(CASE WHEN forwarded_at IS NOT NULL OR routed_to IS NULL THEN 1 ELSE 0 END) as actionable_count'
            )->first();
    }

    /**
     * Live source-tab tallies for the complaints queue (powers the AJAX
     * refresh of the source tabs). Staff default to the actionable source and
     * an "open" status filter; presidents always see their own routed cases.
     */
    public function complaintSourceCounts(Request $request, ?User $president = null): array
    {
        $filter = (string) $request->query('filter', 'open');
        $ratingKey = $request->query('rating');
        $ratingFilter = in_array($ratingKey, ['1', '2'], true) ? (int) $ratingKey : null;

        $allowedFilters = ['', 'all', 'open', 'rejected', 'solved'];
        if (!in_array($filter, $allowedFilters, true)) {
            $filter = 'open';
        }

        $allowedSources = ['actionable', 'forwarded', 'against_president', 'unassigned', 'awaiting', 'all'];
        $source = $president ? 'all' : (string) $request->query('source', 'actionable');
        if (!in_array($source, $allowedSources, true)) {
            $source = 'actionable';
        }

        $base = Rating::isValid()->isComplaint();
        if ($president) {
            $base->where('routed_to', $president->id);
        }

        // Tallies are computed across every source so the client can render
        // (and keep fresh) all tab badges at once, not just the active one.
        $sourceTallies = $this->sourceTallies($base, $ratingFilter, $filter);

        return [
            'source' => $source,
            'sourceCounts' => [
                'actionable' => (int) ($sourceTallies->actionable_count ?? 0),
                'forwarded' => (int) ($sourceTallies->forwarded_count ?? 0),
                'against_president' => (int) ($sourceTallies->against_president_count ?? 0),
                'unassigned' => (int) ($sourceTallies->unassigned_count ?? 0),
                'awaiting' => (int) ($sourceTallies->awaiting_count ?? 0),
                'all' => (int) ($sourceTallies->all_count ?? 0),
            ],
            'filter' => $filter,
            'rating' => $ratingFilter,
        ];
    }

    /**
     * Suspension-violation reports filed by TODA presidents or by passengers
     * scanning a suspended / inactive operator's QR code. Shared by the
     * superadmin and TFRB officer queues so both roles review identical data.
     *
     * @return array{violations: LengthAwarePaginator, filter: string, search: string, pendingCount: int, reviewedCount: int, solvedCount: int, totalCount: int, proofsTotal: int}
     */
    public function violationsData(Request $request): array
    {
        $filter = $request->query('filter', 'pending');
        $search = trim((string) $request->query('search'));
        $operatorId = (int) $request->query('operator_id', 0);

        $base = SuspensionViolation::query();
        if ($operatorId > 0) {
            $base->where('operator_id', $operatorId);
        }

        $counts = (clone $base)->selectRaw(
            'COUNT(*) as total_count'
            . ', SUM(CASE WHEN is_reviewed = false AND is_solved = false THEN 1 ELSE 0 END) as pending_count'
            . ', SUM(CASE WHEN is_reviewed = true AND is_solved = false THEN 1 ELSE 0 END) as reviewed_count'
            . ', SUM(CASE WHEN is_solved = true THEN 1 ELSE 0 END) as solved_count'
        )->first();

        $pendingCount = (int) ($counts->pending_count ?? 0);
        $reviewedCount = (int) ($counts->reviewed_count ?? 0);
        $solvedCount = (int) ($counts->solved_count ?? 0);
        $totalCount = (int) ($counts->total_count ?? 0);

        $proofsTotal = (int) DB::table('suspension_violation_proofs')->count();

        if ($filter === 'pending') {
            $base->where('is_reviewed', false)->where('is_solved', false);
        } elseif ($filter === 'reviewed') {
            $base->where('is_reviewed', true)->where('is_solved', false);
        } elseif ($filter === 'solved') {
            $base->where('is_solved', true);
        } elseif (!in_array($filter, ['', 'all'], true)) {
            $filter = 'pending';
            $base->where('is_reviewed', false)->where('is_solved', false);
        }

        if ($search !== '') {
            $like = '%' . $search . '%';
            $base->where(function ($query) use ($like) {
                $query->where('violation_type', 'like', $like)
                    ->orWhere('details', 'like', $like)
                    ->orWhere('location', 'like', $like)
                    ->orWhere('reporter_name', 'like', $like)
                    ->orWhere('reporter_contact', 'like', $like)
                    ->orWhereHas('operator.user', function ($user) use ($like) {
                        $user->where('name', 'like', $like)->orWhere('email', 'like', $like);
                    });
            });
        }

        $violations = $base->with(['operator.user', 'toda', 'reporter', 'reviewer', 'proofs', 'followUps'])
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return compact('violations', 'filter', 'search', 'operatorId', 'pendingCount', 'reviewedCount', 'solvedCount', 'totalCount', 'proofsTotal');
    }

    /**
     * The reference number (TFR-2026-0042) is a computed accessor, not a real
     * column, so it cannot be searched with SQL directly. Instead the input is
     * resolved to the underlying rating id: a full reference, a bare ticket
     * number, or any string ending in a number all map to that row id.
     */
    private function applyReferenceSearch($query, string $search): void
    {
        if (preg_match('/(\d+)$/', $search, $m)) {
            $query->where('id', (int) $m[1]);
        } else {
            $query->whereRaw('1 = 0');
        }
    }

    public function ratingsData(Request $request): array
    {
        $dateFrom = $request->query('date_from');
        $dateTo = $request->query('date_to');
        $operatorId = $request->query('operator_id') ? (int) $request->query('operator_id') : null;
        $ratingKey = (string) $request->query('rating');
        $ratingFilter = in_array($ratingKey, ['1', '2', '3', '4', '5'], true) ? (int) $ratingKey : null;

        // Same base the dashboard "Ratings" KPI and the rating-distribution
        // chart use (plain feedback plus accepted complaints) so the tally on
        // this page always matches the dashboard numbers.
        $base = Rating::isValid()->countsTowardRating();
        $this->applyDateRange($base, $dateFrom, $dateTo);
        if ($operatorId) {
            $base->where('operator_id', $operatorId);
        }

        // One round-trip for every tally shown on the page: total plus the
        // per-star breakdown. Computed before the star filter is applied so the
        // counts always reflect the date/operator scope the officer can switch
        // between.
        $counts = (clone $base)->selectRaw(
            'COUNT(*) as total_count'
            . ', SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) as star1_count'
            . ', SUM(CASE WHEN rating = 2 THEN 1 ELSE 0 END) as star2_count'
            . ', SUM(CASE WHEN rating = 3 THEN 1 ELSE 0 END) as star3_count'
            . ', SUM(CASE WHEN rating = 4 THEN 1 ELSE 0 END) as star4_count'
            . ', SUM(CASE WHEN rating = 5 THEN 1 ELSE 0 END) as star5_count'
            . ', SUM(CASE WHEN rating >= 4 THEN 1 ELSE 0 END) as good_count'
            . ', SUM(CASE WHEN is_reviewed = true THEN 1 ELSE 0 END) as reviewed_count'
        )->first();

        $totalCount = (int) ($counts->total_count ?? 0);
        $starCounts = [
            1 => (int) ($counts->star1_count ?? 0),
            2 => (int) ($counts->star2_count ?? 0),
            3 => (int) ($counts->star3_count ?? 0),
            4 => (int) ($counts->star4_count ?? 0),
            5 => (int) ($counts->star5_count ?? 0),
        ];
        $goodCount = (int) ($counts->good_count ?? 0);
        $reviewedCount = (int) ($counts->reviewed_count ?? 0);
        $proofsCount = (clone $base)->has('proofs')->count();

        if ($ratingFilter) {
            $base->where('rating', $ratingFilter);
        }

        $ratings = (clone $base)
            ->with(['operator.user', 'proofs', 'response', 'operatorProofs'])
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return compact('ratings', 'goodCount', 'reviewedCount', 'proofsCount', 'dateFrom', 'dateTo', 'operatorId', 'ratingFilter', 'starCounts', 'totalCount');
    }

    public function applyDateRange($query, ?string $dateFrom, ?string $dateTo): void
    {
        if ($from = $this->parseDate($dateFrom)) {
            $query->whereDate('created_at', '>=', $from);
        }
        if ($to = $this->parseDate($dateTo)) {
            $query->whereDate('created_at', '<=', $to);
        }
    }

    /**
     * Parse a user-supplied date, returning null for blank or malformed input so
     * a hand-edited URL can never trigger a 500 from the admin filters.
     */
    private function parseDate(?string $value): ?\Illuminate\Support\Carbon
    {
        $value = $value ? trim($value) : null;
        if (! $value) {
            return null;
        }

        try {
            return \Illuminate\Support\Carbon::parse($value);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function reportsData(Request $request): array
    {
        [$query, $filters] = $this->reportsBaseQuery($request);

        $todas = Toda::orderBy('name')->get();

        $operators = $query->orderByRaw('COALESCE(vr.valid_ratings_count, 0) DESC')
            ->orderBy('operators.id')
            ->paginate(25)
            ->withQueryString();

        // Per-TODA rating tallies for the operators on this page, so a driver
        // who belongs to 2-3 TODAs shows the average/trips of each TODA (plus
        // the combined figure in the table columns).
        $todaBreakdown = $this->todaRatingBreakdown(
            $operators->getCollection(),
            $filters['dateFrom'] ?? null,
            $filters['dateTo'] ?? null
        );

        return array_merge(compact('operators', 'todas', 'todaBreakdown'), $filters);
    }

    /**
     * Average + trip count per TODA for each operator, keyed by operator id.
     * A rating is attributed to its own `ratings.toda_id`; legacy rows without
     * one fall back to the operator's home TODA so nothing is dropped from the
     * tally. Only TODAs the operator is actually a member of are listed (with
     * the home TODA used when no membership rows exist yet).
     *
     * @param  \Illuminate\Support\Collection<int, \App\Models\Operator>  $operators
     * @return array<int, \Illuminate\Support\Collection<int, array<string, mixed>>>
     */
    private function todaRatingBreakdown($operators, ?string $dateFrom, ?string $dateTo): array
    {
        $ids = $operators->pluck('id')->all();
        if (empty($ids)) {
            return [];
        }

        $todaNames = Toda::pluck('name', 'id');

        $memberships = OperatorToda::whereIn('operator_id', $ids)
            ->where('status', OperatorToda::STATUS_ACTIVE)
            ->get()
            ->groupBy(fn ($row) => (int) $row->operator_id)
            ->map(fn ($rows) => $rows->pluck('toda_id')->map(fn ($id) => (int) $id)->unique()->values()->all());

        $ratingQuery = Rating::query()
            ->join('operators', 'operators.id', '=', 'ratings.operator_id')
            ->whereIn('ratings.operator_id', $ids)
            ->where('ratings.is_valid', true)
            ->where(function ($w) {
                $w->whereNull('ratings.complaint_type')
                    ->orWhere(fn ($q) => $q->where('ratings.is_reviewed', true)->whereNull('ratings.rejected_at'));
            });

        // Mirror the period used by the headline average so the chips and the
        // row always agree.
        if ($from = $this->parseDate($dateFrom)) {
            $ratingQuery->where('ratings.created_at', '>=', $from->copy()->startOfDay());
        }
        if ($to = $this->parseDate($dateTo)) {
            $ratingQuery->where('ratings.created_at', '<=', $to->copy()->endOfDay());
        }

        $grouped = $ratingQuery
            ->select(
                'ratings.operator_id',
                DB::raw('COALESCE(ratings.toda_id, operators.toda_id) as toda_id'),
                DB::raw('avg(ratings.rating) as avg_rating'),
                DB::raw('count(*) as total')
            )
            ->groupBy('ratings.operator_id', DB::raw('COALESCE(ratings.toda_id, operators.toda_id)'))
            ->get()
            ->groupBy(fn ($row) => (int) $row->operator_id);

        $out = [];
        foreach ($operators as $operator) {
            // The home TODA is always listed (legacy accounts carry no
            // membership row) alongside every TODA the operator actually
            // joined, so the chips never hide a TODA they belong to.
            $todaIds = collect($memberships[$operator->id] ?? [])
                ->push((int) $operator->toda_id)
                ->filter()
                ->unique()
                ->values();

            $rows = ($grouped[$operator->id] ?? collect())
                ->keyBy(fn ($row) => (int) $row->toda_id);

            $breakdown = $todaIds->unique()->sort()->values()->map(function ($todaId) use ($rows, $todaNames) {
                $row = $rows[$todaId] ?? null;

                return [
                    'toda_id' => (int) $todaId,
                    'name' => $todaNames[$todaId] ?? 'TODA',
                    'avg' => $row ? round((float) $row->avg_rating, 1) : null,
                    'count' => $row ? (int) $row->total : 0,
                ];
            });

            $out[$operator->id] = $breakdown;
        }

        return $out;
    }

    /**
     * Shared operator-performance query for the Reports page and its export, so
     * the downloaded file always matches the TODA / date range / minimum rating
     * the user selected on screen.
     *
     * @return array{0: \Illuminate\Database\Eloquent\Builder, 1: array<string, mixed>}
     */
    private function reportsBaseQuery(Request $request): array
    {
        $dateFrom = $request->query('date_from');
        $dateTo = $request->query('date_to');
        $todaId = $request->query('toda_id') ? (int) $request->query('toda_id') : null;
        $operatorId = $request->query('operator_id') ? (int) $request->query('operator_id') : null;
        $minRating = ($request->query('min_rating') !== null && $request->query('min_rating') !== '')
            ? (float) $request->query('min_rating')
            : null;

        $query = Operator::with('user', 'toda')
            ->whereHas('user', function ($u) {
                // A TODA president is also a ratable operator, so they must be
                // reported alongside every other driver.
                $u->whereIn('role', ['operator', 'operator_president']);
            })
            ->whereNotIn('operators.status', ['pending', 'rejected'])
            ->whereNull('operators.archived_at')
            // A specific operator is more precise than the TODA it belongs to,
            // so the TODA filter only applies when no single operator is chosen.
            // A driver who joined a TODA (home TODA aside) must still appear
            // under it, so membership rows are matched as well.
            ->when($todaId && ! $operatorId, function ($q) use ($todaId) {
                $q->where(function ($w) use ($todaId) {
                    $w->where('operators.toda_id', $todaId)
                        ->orWhereHas('todaMemberships', function ($m) use ($todaId) {
                            $m->where('toda_id', $todaId)
                                ->where('status', OperatorToda::STATUS_ACTIVE);
                        });
                });
            })
            ->when($operatorId, fn ($q) => $q->where('operators.id', $operatorId));

        // The Period presets (All Time / This Year / This Month / This Week)
        // drive both the on-screen average and the export, so the downloaded
        // file always matches the window the user picked. All Time keeps every
        // record; a narrower period only keeps records created within it.
        $period = $this->resolvePeriod($request);
        [$from, $to] = $this->periodRange($period);

        // An explicit custom range is only honored when no preset was chosen.
        $from ??= $this->parseDate($dateFrom);
        $to ??= $this->parseDate($dateTo);

        $periodWhere = '';
        if ($from) {
            $periodWhere .= " and created_at >= " . DB::connection()->getPdo()->quote($from->copy()->startOfDay());
        }
        if ($to) {
            $periodWhere .= " and created_at <= " . DB::connection()->getPdo()->quote($to->copy()->endOfDay());
        }
        // Reviewed complaints influence an operator's average; pending
        // complaints do not. Rejected complaints never count either.
        $sub = '(select operator_id, avg(rating) as valid_ratings_avg_rating, count(*) as valid_ratings_count from ratings where is_valid = true and (complaint_type is null or (is_reviewed = true and rejected_at is null))' . $periodWhere . ' group by operator_id)';

        $query->leftJoin(DB::raw($sub . ' as vr'), 'vr.operator_id', '=', 'operators.id')
            ->select('operators.*', 'vr.valid_ratings_avg_rating', 'vr.valid_ratings_count');

        if ($minRating !== null) {
            $query->whereRaw('COALESCE(vr.valid_ratings_avg_rating, 0) >= ?', [$minRating]);
        }

        // Feed the resolved bounds back to the view so the trip-history drawer
        // and the export carry the exact same window as the table.
        $dateFrom = $from?->toDateString();
        $dateTo = $to?->toDateString();

        return [$query, compact('dateFrom', 'dateTo', 'todaId', 'operatorId', 'minRating', 'period')];
    }

    /**
     * Resolve the reports page period. One of all|year|month|week, defaulting
     * to "all" so the page shows every record until a narrower window is picked.
     */
    public function resolvePeriod(Request $request): string
    {
        $period = (string) $request->query('period', 'all');

        return in_array($period, ['all', 'year', 'month', 'week'], true) ? $period : 'all';
    }

    /**
     * Map a period preset to a [from, to] Carbon bounds pair. The upper bound
     * stays open (null) so the current period is always up to "now".
     *
     * @return array{0: \Illuminate\Support\Carbon|null, 1: \Illuminate\Support\Carbon|null}
     */
    private function periodRange(string $period): array
    {
        return match ($period) {
            'year' => [now()->startOfYear(), null],
            'month' => [now()->startOfMonth(), null],
            'week' => [now()->startOfWeek(), null],
            default => [null, null],
        };
    }

    /**
     * Human label for a period preset, used in export headers so a download is
     * self-describing ("This Year" instead of a raw "year" query string).
     */
    public function periodLabel(string $period): ?string
    {
        return match ($period) {
            'year' => 'This Year',
            'month' => 'This Month',
            'week' => 'This Week',
            default => null,
        };
    }

    /**
     * Shared base query for the operators list, honoring search + status
     * filters. Status may also be "archived" to browse archived operators.
     */
    public function operatorsBaseQuery(Request $request)
    {
        $search = $request->query('search');
        $status = $request->query('status');
        $account = $request->query('account', 'all');

        // A TODA president is also an operator (they keep their own Operator row
        // so they can carry a rating), so they still appear here by name — they
        // are additionally managed under the Presidents section. The membership
        // TODAs (plus each TODA's president) are eager-loaded so the list can
        // show every TODA a driver belongs to and offer the correct
        // assign-as-president choices without N+1 queries.
        $query = Operator::with('user', 'toda.president', 'todas.president', 'currentTerm', 'currentSuspension.suspender')
            ->whereHas('user', function ($u) {
                $u->whereIn('role', ['operator', 'operator_president']);
            });

        if ($status === 'archived') {
            $query->archived();
        } elseif ($status === 'pending') {
            // Only TODA-less registrations wait for TFRB/superadmin. An
            // operator who picked a TODA is approved by that TODA's president,
            // so they must not appear in the admin approval queue.
            $query->notArchived()
                ->where('status', 'pending')
                ->whereNull('operators.toda_id');
        } elseif ($status && in_array($status, ['active', 'inactive', 'suspended', 'rejected'])) {
            $query->notArchived()->where('status', $status);
        } else {
            $status = null;
            // Keep the general list tidy too: a TODA-linked pending account
            // belongs to the president's queue, not the admin list.
            $query->notArchived()->where(function ($q) {
                $q->where('operators.status', '!=', 'pending')
                    ->orWhereNull('operators.toda_id');
            });
        }

        if ($account && $account !== 'all') {
            $accountActive = $account === 'active';
            $query->whereHas('user', function ($u) use ($accountActive) {
                $u->where('is_active', $accountActive);
            });
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('user', function ($u) use ($search) {
                    $u->where('name', 'like', "%{$search}%");
                })->orWhere('body_number', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    /**
     * Order the operator list TODA-first (alphabetical) so everyone belonging
     * to the same TODA appears together, then alphabetically by operator name.
     * Operators without a TODA ("Unassigned") are pushed to the bottom so the
     * named TODA groups stay tidy and easy to scan.
     */
    private function orderByTodaThenName($query)
    {
        return $query
            ->leftJoin('todas', 'todas.id', '=', 'operators.toda_id')
            ->leftJoin('users as operator_users', 'operator_users.id', '=', 'operators.user_id')
            ->orderByRaw('todas.name IS NULL')
            ->orderByRaw('lower(todas.name)')
            ->orderByRaw('lower(operator_users.name)')
            ->orderBy('operators.id')
            ->select('operators.*');
    }

    public function operatorsData(Request $request, string $membershipStage = 'superadmin'): array
    {
        // Keep the visible status honest: an operator whose franchise has
        // lapsed is flipped to inactive, an operator whose franchise is still
        // valid is restored to active, and any lapsed TODA suspension is
        // closed, before the list and its tallies are read, so the admin never
        // sees a stale status.
        Operator::syncFranchiseStatuses();
        Operator::endExpiredSuspensions();

        $operators = $this->orderByTodaThenName($this->operatorsBaseQuery($request))
            ->paginate(10)
            ->withQueryString();

        $search = $request->query('search');
        $status = $request->query('status');
        $account = $request->query('account', 'all');

        $archivedCount = Operator::archived()->count();

        // One round-trip instead of three: the status tallies share the same
        // not-archived operator set, so a single join against users plus
        // conditional aggregation returns them all at once.
        $tally = Operator::notArchived()
            ->join('users', 'users.id', '=', 'operators.user_id')
            ->whereIn('users.role', ['operator', 'operator_president'])
            ->selectRaw(
                "SUM(CASE WHEN operators.status = 'pending' AND operators.toda_id IS NULL THEN 1 ELSE 0 END) as pending_count"
                . ", SUM(CASE WHEN operators.status = 'suspended' THEN 1 ELSE 0 END) as suspended_count"
                . ", SUM(CASE WHEN operators.status = 'active' THEN 1 ELSE 0 END) as active_status_count"
                . ", SUM(CASE WHEN operators.status = 'inactive' THEN 1 ELSE 0 END) as inactive_status_count"
            )
            ->first();

        $pendingCount = (int) $tally->pending_count;
        $suspendedCount = (int) $tally->suspended_count;
        $activeStatusCount = (int) $tally->active_status_count;
        $inactiveStatusCount = (int) $tally->inactive_status_count;

        return compact('operators', 'search', 'status', 'account', 'archivedCount', 'pendingCount', 'suspendedCount', 'activeStatusCount', 'inactiveStatusCount');
    }

    public function operatorsForExport(Request $request)
    {
        $query = $this->operatorsBaseQuery($request);

        $operatorId = $request->query('operator_id') ? (int) $request->query('operator_id') : null;
        $todaId = $request->query('toda_id') ? (int) $request->query('toda_id') : null;
        if ($operatorId) {
            $query->where('operators.id', $operatorId);
        } elseif ($todaId) {
            $query->where('operators.toda_id', $todaId);
        }

        return $this->orderByTodaThenName($query)->get();
    }

    public function ratingsForExport(Request $request): \Illuminate\Support\Collection
    {
        $query = Rating::isValid()->countsTowardRating()->with(['operator.user', 'response']);
        $this->applyDateRange($query, $request->query('date_from'), $request->query('date_to'));
        $operatorId = $request->query('operator_id') ? (int) $request->query('operator_id') : null;
        if ($operatorId) {
            $query->where('operator_id', $operatorId);
        }
        $ratingKey = (string) $request->query('rating');
        if (in_array($ratingKey, ['1', '2', '3', '4', '5'], true)) {
            $query->where('rating', (int) $ratingKey);
        }

        return $query->latest()
            ->get()
            ->map(function ($rating) {
                return [
                    'id' => $rating->id,
                    'operator' => $rating->operator->user->name ?? 'Unknown',
                    'rating' => $rating->rating,
                    'comment' => $rating->reason ?? '',
                    'date' => $rating->created_at?->format('Y-m-d H:i'),
                ];
            });
    }

    public function complaintsForExport(Request $request): \Illuminate\Support\Collection
    {
        // "All" is submitted as an empty string by the dropdown, which must NOT
        // fall through to the pending filter (that would export pending only).
        $filter = trim((string) $request->query('filter', 'pending'));
        $operatorId = $request->query('operator_id');
        $ratingKey = $request->query('rating');
        $search = trim((string) $request->query('search'));
        $source = trim((string) $request->query('source'));
        $base = Rating::isValid()->isComplaint();
        if (in_array($ratingKey, ['1', '2'], true)) {
            $base->where('rating', (int) $ratingKey);
        }
        if ($source === 'forwarded') {
            $base->whereNotNull('forwarded_at');
        } elseif ($source === 'against_president') {
            $base->whereNull('routed_to')->whereNull('forwarded_at')
                ->whereHas('operator.user', function ($q) {
                    $q->where('role', 'operator_president');
                });
        } elseif ($source === 'unassigned') {
            $base->whereNull('routed_to')->whereNull('forwarded_at')
                ->where(function ($q) {
                    $q->whereHas('operator.user', function ($u) {
                        $u->where('role', '!=', 'operator_president');
                    })->orWhereDoesntHave('operator.user');
                });
        } elseif ($source === 'awaiting') {
            $base->whereNotNull('routed_to')->whereNull('forwarded_at');
        } elseif ($source === 'actionable') {
            $base->where(function ($q) {
                $q->whereNotNull('forwarded_at')->orWhereNull('routed_to');
            });
        }
        if ($filter === 'open') {
            $base->where('is_solved', false)->whereNull('rejected_at');
        } elseif ($filter === 'reviewed') {
            $base->where('is_reviewed', true)->where('is_solved', false)->whereNull('rejected_at');
        } elseif ($filter === 'rejected') {
            $base->whereNotNull('rejected_at');
        } elseif ($filter === 'solved') {
            $base->isSolved();
        } elseif (!in_array($filter, ['', 'all'], true)) {
            $base->where('is_reviewed', false)->where('is_solved', false);
        }
        if ($operatorId) {
            $base->where('operator_id', $operatorId);
        }
        if ($search !== '') {
            $this->applyReferenceSearch($base, $search);
        }
        $this->applyDateRange($base, $request->query('date_from'), $request->query('date_to'));

        return $base->with(['operator.user', 'response'])
            ->latest()
            ->get()
            ->map(function ($complaint) {
                return [
                    'id' => $complaint->id,
                    'reference' => $complaint->reference_number,
                    'operator' => $complaint->operator->user->name ?? 'Unknown',
                    'body_number' => $complaint->operator->body_number ?? '',
                    'plate_number' => $complaint->operator->plate_number ?? '',
                    'rating' => $complaint->rating,
                    'type' => $complaint->complaint_type ?? '',
                    'details' => $complaint->complaint_details ?? '',
                    'status' => $complaint->status_label,
                    'date' => $complaint->created_at?->format('Y-m-d H:i'),
                ];
            });
    }

    public function reportsForExport(Request $request = null): \Illuminate\Support\Collection
    {
        $request = $request ?? request();

        [$query, $filters] = $this->reportsBaseQuery($request);

        return $query->orderByRaw('COALESCE(vr.valid_ratings_count, 0) DESC')
            ->orderBy('operators.id')
            ->get()
            ->map(function ($operator) {
                return [
                    'name' => $operator->user->name ?? 'Unknown',
                    'toda' => $operator->toda?->name ?? 'Unassigned',
                    'body_number' => $operator->body_number ?? '—',
                    'plate_number' => $operator->plate_number ?? '—',
                    'total_trips' => $operator->valid_ratings_count ?? 0,
                    'avg_rating' => number_format((float) ($operator->valid_ratings_avg_rating ?? 0), 2),
                    'status' => ucfirst($operator->status),
                ];
            });
    }

    public function activityLogsForExport(Request $request): \Illuminate\Support\Collection
    {
        $category = $request->query('category');
        $query = ActivityLog::with('user');
        if ($category && in_array($category, ['auth', 'tfrb_officer', 'operator', 'review', 'system'])) {
            $query->where('category', $category);
        }

        return $query->latestFirst()
            ->limit(5000)
            ->get()
            ->map(function ($log) {
                return [
                    'date' => $log->created_at?->format('Y-m-d H:i'),
                    'user' => $log->user->name ?? 'System',
                    'action' => $log->action,
                    'category' => $log->category,
                    'description' => $log->description ?? '',
                ];
            });
    }

    public function activeOperators(): \Illuminate\Database\Eloquent\Collection
    {
        return Operator::notArchived()
            ->where('status', 'active')
            ->with('user')
            ->orderBy('id')
            ->get();
    }

    public function activityLogsData(Request $request): array
    {
        $category = $request->query('category');

        $query = ActivityLog::with('user');

        if ($category && in_array($category, ['auth', 'tfrb_officer', 'operator', 'review', 'system'])) {
            $query->where('category', $category);
        }

        $logs = $query->latestFirst()->paginate(20)->withQueryString();

        return compact('logs', 'category');
    }

    public function todasData(?string $search = null): array
    {
        $todas = Toda::query()
            ->withMemberCounts()
            ->when($search, function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('area', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return compact('todas', 'search');
    }

    public function todaMembersData(Toda $toda): \Illuminate\Database\Eloquent\Collection
    {
        return Operator::query()
            ->belongsToToda($toda->id)
            ->with(['user', 'presidentTodas'])
            ->withCount([
                'ratings' => fn ($q) => $q->isValid(),
                'ratings as complaint_count' => fn ($q) => $q->isValid()->isComplaint(),
            ])
            ->withAvg(['ratings as valid_rating_avg' => fn ($q) => $q->isValid()], 'rating')
            // A TODA president is also a member of that TODA, so they belong in
            // this list. Edit/Remove stay disabled on their row (the account is
            // managed from the Presidents section) — see todas-member-list-item.
            ->whereHas('user', fn ($u) => $u->whereIn('role', ['operator', 'operator_president']))
            ->whereNull('archived_at')
            ->get();
    }

    /**
     * AJAX endpoint data for the reports page: trip history for a single
     * operator, capped at 200 trips so the page stays fast at scale. The trips
     * are grouped per TODA so a driver who belongs to 2-3 TODAs sees a separate
     * history for each one instead of a single merged list.
     */
    public function reportTripsData(Operator $operator, ?string $dateFrom = null, ?string $dateTo = null): array
    {
        abort_unless(
            in_array($operator->status, ['active', 'inactive'], true)
            && in_array($operator->user?->role, ['operator', 'operator_president'], true)
            && !$operator->isArchived(),
            404
        );

        // Match the reports table row exactly: a trip counts when the rating is
        // valid AND (it has no complaint OR the complaint was accepted), within
        // the same date period shown on that row (see reportsData()).
        $query = $operator->ratings()->isValid()->countsTowardRating();

        if ($from = $this->parseDate($dateFrom)) {
            $query->where('created_at', '>=', $from->copy()->startOfDay());
        }
        if ($to = $this->parseDate($dateTo)) {
            $query->where('created_at', '<=', $to->copy()->endOfDay());
        }

        $totalTrips = (clone $query)->count();
        $trips = $query->latest()->limit(200)->get();

        // Attribute each trip to the TODA it was recorded under. Legacy ratings
        // carry no toda_id, so they fall back to the operator's home TODA —
        // mirroring the per-TODA breakdown on the reports row so the drawer and
        // the row always agree.
        $homeTodaId = (int) $operator->toda_id;
        $todaNames = Toda::pluck('name', 'id');

        $todaGroups = $trips
            ->groupBy(fn ($rating) => (int) ($rating->toda_id ?: $homeTodaId))
            ->map(function ($group, $todaId) use ($todaNames, $homeTodaId) {
                $todaId = (int) $todaId;

                return [
                    'toda_id' => $todaId,
                    'name' => $todaNames[$todaId] ?? 'TODA',
                    'is_home' => $todaId === $homeTodaId,
                    'count' => $group->count(),
                    'avg' => round((float) $group->avg('rating'), 1),
                    'trips' => $group->values(),
                ];
            })
            ->sortByDesc('count')
            ->values();

        return compact('operator', 'trips', 'totalTrips', 'todaGroups');
    }
}
