@extends('layouts.tfrb-officer')

@section('title', 'Dashboard')

@section('content')
@include('partials.dashboard-hero', [
    'eyebrow' => 'TFRB Officer',
    'subtitle' => 'Review queue, compliance health, and franchise renewal readiness at a glance',
    'actionHref' => route('tfrb-officer.renewal-watchlist'),
    'actionLabel' => 'Open Renewal Watchlist',
    'actionIcon' => 'bi-calendar2-week',
])

<div class="grid gap-4 xl:grid-cols-12 xl:items-start">
    <div class="space-y-4 xl:col-span-8">
        <section>
            <div class="mb-2 flex flex-wrap items-end justify-between gap-2">
                <div>
                    <h2 class="tw-section-title">Compliance Overview</h2>
                    <p class="text-xs text-slate-500">As of {{ now()->format('F j, Y') }} · read-only oversight view</p>
                </div>
                <a href="{{ route('tfrb-officer.renewal-watchlist') }}" class="tw-btn tw-btn-sm tw-btn-ghost">
                    View watchlist <i class="bi bi-arrow-right"></i>
                </a>
            </div>

            <div class="space-y-3">
                <div>
                    <p class="mb-1.5 text-[10px] font-bold uppercase tracking-[0.16em] text-slate-400">Review load</p>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3" aria-label="Review load metrics">
                        @include('partials.dashboard-kpi', ['kpi' => ['href' => route('tfrb-officer.complaints', ['source' => 'all', 'filter' => 'all']), 'icon' => 'bi-exclamation-triangle', 'value' => $reviewCounts['unreviewedComplaints'] ?? 0, 'label' => 'Unreviewed Complaints', 'live' => 'unreviewedComplaints']])
                        @include('partials.dashboard-kpi', ['kpi' => ['href' => route('tfrb-officer.violations', ['filter' => 'all']), 'icon' => 'bi-flag', 'value' => $reviewCounts['openViolations'] ?? 0, 'label' => 'Open Violations', 'live' => 'openViolations']])
                        @include('partials.dashboard-kpi', ['kpi' => ['href' => route('tfrb-officer.ratings'), 'icon' => 'bi-star-half', 'value' => $reviewCounts['unreviewedRatings'] ?? 0, 'label' => 'Unreviewed Ratings', 'live' => 'unreviewedRatings']])
                    </div>
                </div>

                <div>
                    <p class="mb-1.5 text-[10px] font-bold uppercase tracking-[0.16em] text-slate-400">Compliance health</p>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4" aria-label="Compliance health metrics">
                        @include('partials.dashboard-kpi', ['kpi' => ['href' => route('tfrb-officer.renewal-watchlist', ['risk' => 'clear']), 'icon' => 'bi-patch-check', 'value' => $readinessSummary['clearCount'], 'label' => 'Clear', 'live' => 'clearCount']])
                        @include('partials.dashboard-kpi', ['kpi' => ['href' => route('tfrb-officer.renewal-watchlist', ['risk' => 'for-review']), 'icon' => 'bi-eye', 'value' => $readinessSummary['forReviewCount'], 'label' => 'For review', 'live' => 'forReviewCount']])
                        @include('partials.dashboard-kpi', ['kpi' => ['href' => route('tfrb-officer.renewal-watchlist', ['risk' => 'hold']), 'icon' => 'bi-exclamation-octagon', 'value' => $readinessSummary['holdCount'], 'label' => 'Hold', 'live' => 'holdCount']])
                        @include('partials.dashboard-kpi', ['kpi' => ['href' => route('tfrb-officer.renewal-watchlist', ['risk' => 'for-review']), 'icon' => 'bi-hourglass-split', 'value' => $readinessSummary['expiringSoonCount'], 'label' => 'Expiring Soon', 'live' => 'expiringSoonCount']])
                    </div>
                </div>

                <div>
                    <p class="mb-1.5 text-[10px] font-bold uppercase tracking-[0.16em] text-slate-400">Service quality</p>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4" aria-label="Service quality metrics">
                        @include('partials.dashboard-kpi', ['kpi' => ['href' => route('tfrb-officer.operators'), 'icon' => 'bi-people', 'value' => $totalOperators, 'label' => 'Operators', 'live' => 'totalOperators']])
                        @include('partials.dashboard-kpi', ['kpi' => ['href' => route('tfrb-officer.complaints', ['filter' => 'all', 'source' => 'all']), 'icon' => 'bi-chat-square-text', 'value' => $totalComplaints, 'label' => 'Complaints', 'live' => 'totalComplaints']])
                        @include('partials.dashboard-kpi', ['kpi' => ['href' => route('tfrb-officer.ratings'), 'icon' => 'bi-star', 'value' => number_format($averageRating ?? 0, 1), 'label' => 'Avg Rating', 'live' => 'averageRating']])
                        @include('partials.dashboard-kpi', ['kpi' => ['href' => route('tfrb-officer.todas'), 'icon' => 'bi-diagram-3', 'value' => $totalTodas, 'label' => 'TODA', 'live' => 'totalTodas']])
                    </div>
                </div>
            </div>
        </section>

        <section>
            <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                <h2 class="tw-section-title">Renewal Readiness</h2>
                <span class="tw-badge tw-badge-gray">Top {{ $readinessRows->take(6)->count() }} by priority</span>
            </div>
            <div class="tw-card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[640px] text-left text-xs">
                        <thead class="bg-slate-50 text-[10px] font-bold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="px-4 py-2.5">Operator</th>
                                <th class="px-4 py-2.5">Franchise</th>
                                <th class="px-4 py-2.5">Open cases</th>
                                <th class="px-4 py-2.5">Readiness</th>
                                <th class="px-4 py-2.5 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($readinessRows->take(6) as $row)
                                <tr>
                                    <td class="px-4 py-2.5">
                                        <div class="font-bold text-slate-800">{{ $row['name'] }}</div>
                                        <div class="text-[11px] text-slate-500">{{ $row['todaName'] }} · {{ $row['plateNumber'] ?: 'No plate' }}</div>
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <div class="font-semibold text-slate-700">{{ $row['franchiseNumber'] ?: 'No term on file' }}</div>
                                        <div class="text-[11px] {{ $row['expiringSoon'] ? 'text-amber-600' : 'text-slate-500' }}">{{ $row['franchiseLabel'] }} · {{ $row['expiryLabel'] }}</div>
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <span class="tw-badge tw-badge-red" title="Unresolved complaints">{{ $row['unresolvedComplaints'] }} complaints</span>
                                        <span class="tw-badge tw-badge-amber" title="Open violation reports">{{ $row['openViolations'] }} violations</span>
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <span class="tw-badge {{ $row['riskClass'] }}">{{ $row['riskLabel'] }}</span>
                                        <div class="mt-1 text-[11px] text-slate-500">{{ implode(' · ', $row['reasons']) }}</div>
                                    </td>
                                    <td class="px-4 py-2.5 text-right">
                                        <a href="{{ $row['packetUrl'] }}" class="tw-btn tw-btn-sm tw-btn-ghost">View packet</a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-4 py-6 text-center text-slate-500">No operator records to review.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <section>
            <h2 class="tw-section-title">Priority Review</h2>
            <div class="grid gap-3 sm:grid-cols-2">
                @forelse ($readinessRows->where('risk', '!=', 'clear')->take(4) as $row)
                    <div class="tw-card p-4">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="truncate text-sm font-bold text-slate-800">{{ $row['name'] }}</div>
                                <div class="text-[11px] text-slate-500">{{ $row['todaName'] }}</div>
                            </div>
                            <span class="tw-badge {{ $row['riskClass'] }} shrink-0">{{ $row['riskLabel'] }}</span>
                        </div>
                        <p class="mt-2 text-xs text-slate-600">{{ implode(' · ', $row['reasons']) }}</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <a href="{{ $row['reviewUrl'] }}" class="tw-btn tw-btn-sm tw-btn-navy">Review complaints</a>
                            <a href="{{ $row['recordUrl'] }}" class="tw-btn tw-btn-sm tw-btn-ghost">View record</a>
                        </div>
                    </div>
                @empty
                    <div class="tw-card p-4 text-sm text-slate-500 sm:col-span-2">No priority cases right now. Every operator is clear.</div>
                @endforelse
            </div>
        </section>

        <section>
            <h2 class="tw-section-title">Analytics</h2>
            <div class="grid gap-3 lg:grid-cols-2">
                @include('partials.complaint-bar-chart')
                @include('partials.rating-distribution-chart')
            </div>
        </section>
    </div>

    <div class="space-y-4 xl:col-span-4">
        <section>
            @include('partials.dashboard-todas', ['membersUrl' => url('/tfrb-officer/toda'), 'addMemberUrl' => route('tfrb-officer.operators.create')])
        </section>

        <section class="tw-card p-4">
            <h2 class="tw-card-title text-sm">Quick filters</h2>
            <div class="mt-3 grid gap-2">
                <a href="{{ route('tfrb-officer.complaints') }}" class="flex items-center justify-between rounded-lg border border-slate-100 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                    <span><i class="bi bi-exclamation-triangle mr-2 text-amber-500"></i>Open complaints</span>
                    <i class="bi bi-arrow-right text-slate-400"></i>
                </a>
                <a href="{{ route('tfrb-officer.violations') }}" class="flex items-center justify-between rounded-lg border border-slate-100 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                    <span><i class="bi bi-flag mr-2 text-red-500"></i>Violation reports</span>
                    <i class="bi bi-arrow-right text-slate-400"></i>
                </a>
                <a href="{{ route('tfrb-officer.renewal-watchlist', ['risk' => 'for-review']) }}" class="flex items-center justify-between rounded-lg border border-slate-100 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                    <span><i class="bi bi-hourglass-split mr-2 text-gold"></i>Expiring soon</span>
                    <i class="bi bi-arrow-right text-slate-400"></i>
                </a>
                <a href="{{ route('tfrb-officer.renewal-watchlist', ['risk' => 'hold']) }}" class="flex items-center justify-between rounded-lg border border-slate-100 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                    <span><i class="bi bi-exclamation-octagon mr-2 text-red-500"></i>Hold cases</span>
                    <i class="bi bi-arrow-right text-slate-400"></i>
                </a>
            </div>
        </section>

        <section class="tw-card p-4">
            <h2 class="tw-card-title text-sm">Recent review activity</h2>
            <div class="mt-3 divide-y divide-slate-100">
                @forelse ($recentReviewActivity as $log)
                    <div class="py-2.5">
                        <div class="text-xs font-semibold text-slate-700">{{ $log->description ?: ucfirst(str_replace('_', ' ', $log->action)) }}</div>
                        <div class="mt-0.5 text-[11px] text-slate-400">
                            {{ $log->user->name ?? 'System' }} · {{ $log->created_at?->diffForHumans() }}
                        </div>
                    </div>
                @empty
                    <div class="py-3 text-xs text-slate-500">No reviews recorded yet.</div>
                @endforelse
            </div>
        </section>
    </div>
</div>

<section class="mt-4">
    @include('partials.dashboard-recent', [
        'complaintsRoute' => 'tfrb-officer.complaints',
        'ratingsRoute' => 'tfrb-officer.ratings',
    ])
</section>

@include('partials.complaint-breakdown-modal')
@include('partials.dashboard-live')
@endsection
