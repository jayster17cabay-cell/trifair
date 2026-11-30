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
            <h2 class="tw-section-title">Compliance Overview</h2>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4" aria-label="TFRB compliance overview metrics">
                @include('partials.dashboard-kpi', ['kpi' => ['href' => route('tfrb-officer.complaints', ['source' => 'all', 'filter' => 'all']), 'icon' => 'bi-exclamation-triangle', 'value' => $reviewCounts['unreviewedComplaints'] ?? 0, 'label' => 'Unreviewed Complaints', 'live' => 'unreviewedComplaints']])
                @include('partials.dashboard-kpi', ['kpi' => ['href' => route('tfrb-officer.violations', ['filter' => 'all']), 'icon' => 'bi-flag', 'value' => $reviewCounts['openViolations'] ?? 0, 'label' => 'Open Violations', 'live' => 'openViolations']])
                @include('partials.dashboard-kpi', ['kpi' => ['href' => route('tfrb-officer.ratings'), 'icon' => 'bi-star-half', 'value' => $reviewCounts['unreviewedRatings'] ?? 0, 'label' => 'Unreviewed Ratings', 'live' => 'unreviewedRatings']])
                @include('partials.dashboard-kpi', ['kpi' => ['href' => route('tfrb-officer.renewal-watchlist', ['risk' => 'clear']), 'icon' => 'bi-patch-check', 'value' => $readinessSummary['clearCount'], 'label' => 'Clear', 'live' => 'clearCount']])
                @include('partials.dashboard-kpi', ['kpi' => ['href' => route('tfrb-officer.renewal-watchlist', ['risk' => 'for-review']), 'icon' => 'bi-eye', 'value' => $readinessSummary['forReviewCount'], 'label' => 'For review', 'live' => 'forReviewCount']])
                @include('partials.dashboard-kpi', ['kpi' => ['href' => route('tfrb-officer.renewal-watchlist', ['risk' => 'hold']), 'icon' => 'bi-exclamation-octagon', 'value' => $readinessSummary['holdCount'], 'label' => 'Hold', 'live' => 'holdCount']])
                @include('partials.dashboard-kpi', ['kpi' => ['href' => route('tfrb-officer.renewal-watchlist', ['risk' => 'for-review']), 'icon' => 'bi-hourglass-split', 'value' => $readinessSummary['expiringSoonCount'], 'label' => 'Expiring Soon', 'live' => 'expiringSoonCount']])
                @include('partials.dashboard-kpi', ['kpi' => ['href' => route('tfrb-officer.operators'), 'icon' => 'bi-people', 'value' => $totalOperators, 'label' => 'Operators', 'live' => 'totalOperators']])
                @include('partials.dashboard-kpi', ['kpi' => ['href' => route('tfrb-officer.complaints', ['filter' => 'all', 'source' => 'all']), 'icon' => 'bi-chat-square-text', 'value' => $totalComplaints, 'label' => 'Complaints', 'live' => 'totalComplaints']])
                @include('partials.dashboard-kpi', ['kpi' => ['href' => route('tfrb-officer.ratings'), 'icon' => 'bi-star', 'value' => number_format($averageRating ?? 0, 1), 'label' => 'Avg Rating', 'live' => 'averageRating']])
                @include('partials.dashboard-kpi', ['kpi' => ['href' => route('tfrb-officer.todas'), 'icon' => 'bi-diagram-3', 'value' => $totalTodas, 'label' => 'TODA', 'live' => 'totalTodas']])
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

    <div class="xl:col-span-4">
        <section>
            @include('partials.dashboard-todas', ['membersUrl' => url('/tfrb-officer/toda'), 'addMemberUrl' => route('tfrb-officer.operators.create')])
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
