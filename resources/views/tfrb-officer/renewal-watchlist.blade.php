@extends('layouts.tfrb-officer')

@section('title', 'Renewal Watchlist')

@section('content')
<div class="tw-page-head">
    <div>
        <h1 class="tw-page-title"><i class="bi bi-calendar2-week mr-2 text-gold"></i>Renewal Watchlist</h1>
        <p class="tw-page-sub">Review renewal readiness and update franchise terms from one queue</p>
    </div>
</div>

<div class="sticky top-[70px] z-20 -mx-4 mb-4 border-b border-slate-100 bg-white/95 px-4 pb-3 pt-2.5 shadow-[0_10px_30px_-20px_rgba(15,23,42,0.25)] backdrop-blur-sm sm:-mx-6 sm:px-6 lg:-mx-8 lg:px-8">
    <div class="grid grid-cols-2 gap-2 sm:gap-2.5 md:grid-cols-6">
        @php
            $statItems = [
                ['num' => $summary['totalOperators'], 'label' => 'In scope', 'icon' => 'bi-people', 'chip' => 'bg-blue-50 text-blue-600'],
                ['num' => $summary['clearCount'], 'label' => 'Clear', 'icon' => 'bi-patch-check', 'chip' => 'bg-emerald-50 text-emerald-600'],
                ['num' => $summary['forReviewCount'], 'label' => 'For review', 'icon' => 'bi-eye', 'chip' => 'bg-amber-50 text-amber-600'],
                ['num' => $summary['holdCount'], 'label' => 'Hold', 'icon' => 'bi-exclamation-octagon', 'chip' => 'bg-red-50 text-red-600'],
                ['num' => $summary['expiringSoonCount'], 'label' => 'Expiring', 'icon' => 'bi-hourglass-split', 'chip' => 'bg-slate-100 text-slate-600'],
                ['num' => $summary['openViolations'], 'label' => 'Violations', 'icon' => 'bi-flag', 'chip' => 'bg-red-50 text-red-600'],
            ];
        @endphp
        @foreach ($statItems as $stat)
            <div class="flex min-w-0 items-center gap-1.5 rounded-lg bg-slate-50 px-2 py-1.5">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg {{ $stat['chip'] }}"><i class="bi {{ $stat['icon'] }}"></i></span>
                <div class="min-w-0">
                    <div class="text-[15px] font-extrabold leading-none text-slate-800">{{ $stat['num'] }}</div>
                    <div class="mt-0.5 truncate text-[10px] font-semibold text-slate-500">{{ $stat['label'] }}</div>
                </div>
            </div>
        @endforeach
    </div>

    <form method="GET" action="{{ route('tfrb-officer.renewal-watchlist') }}" class="mt-3 flex flex-col gap-2.5 sm:flex-row sm:flex-wrap sm:items-end sm:gap-3">
        <div class="min-w-0 sm:w-44">
            <label for="watchlist_risk" class="sr-only">Readiness</label>
            <select name="risk" id="watchlist_risk" class="tw-select py-2 text-xs" onchange="this.form.submit()" aria-label="Filter by readiness">
                <option value="all" {{ $risk === 'all' ? 'selected' : '' }}>All readiness ({{ $summary['totalOperators'] }})</option>
                <option value="clear" {{ $risk === 'clear' ? 'selected' : '' }}>Clear ({{ $summary['clearCount'] }})</option>
                <option value="for-review" {{ $risk === 'for-review' ? 'selected' : '' }}>For review ({{ $summary['forReviewCount'] }})</option>
                <option value="hold" {{ $risk === 'hold' ? 'selected' : '' }}>Hold ({{ $summary['holdCount'] }})</option>
            </select>
        </div>
        <div class="min-w-0 sm:w-52">
            <label for="watchlist_toda" class="sr-only">TODA</label>
            <select name="toda_id" id="watchlist_toda" class="tw-select py-2 text-xs" onchange="this.form.submit()" aria-label="Filter by TODA">
                <option value="0">All TODAs</option>
                @foreach ($todas as $toda)
                    <option value="{{ $toda->id }}" {{ (int) $toda_id === (int) $toda->id ? 'selected' : '' }}>{{ $toda->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex w-full flex-wrap items-center gap-2 sm:ml-auto sm:w-auto">
            <div class="tw-input-group min-w-0 flex-1 sm:w-72 sm:flex-none">
                <span class="tw-input-group-icon"><i class="bi bi-search"></i></span>
                <input type="text" name="search" value="{{ $search }}" placeholder="Search operator, TODA, plate, franchise no." class="tw-input w-full py-2" aria-label="Search renewal watchlist">
            </div>
            <button type="submit" class="tw-btn tw-btn-sm tw-btn-navy"><i class="bi bi-search"></i><span class="hidden sm:inline">Search</span></button>
            @if ($search !== '' || $toda_id > 0 || $risk !== 'all')
                <a href="{{ route('tfrb-officer.renewal-watchlist') }}" class="tw-btn tw-btn-sm tw-btn-ghost" title="Clear filters">
                    <i class="bi bi-x-lg"></i><span class="hidden sm:inline">Clear</span>
                </a>
            @endif
        </div>
    </form>
</div>

@forelse ($rows as $row)
    <div class="tw-card mb-2 p-3 sm:p-3.5" data-renewal-row>
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div class="flex min-w-0 items-start gap-2.5">
                <div class="tw-avatar tw-avatar-sm bg-navy-700">{{ strtoupper(substr($row['name'], 0, 1)) }}</div>
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="truncate text-sm font-bold text-slate-900">{{ $row['name'] }}</span>
                        <span class="tw-badge {{ $row['riskClass'] }}">{{ $row['riskLabel'] }}</span>
                    </div>
                    <div class="mt-0.5 text-[11px] text-slate-500">
                        {{ $row['todaName'] }} · Body #{{ $row['bodyNumber'] ?: '—' }} · {{ $row['plateNumber'] ?: 'No plate' }}
                    </div>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                @if ($row['canIssueFranchise'])
                    @php
                        $franchiseData = [
                            'name' => $row['name'],
                            'hasTerm' => $row['hasTerm'],
                            'franchiseNo' => $row['franchiseNumber'],
                            'franchiseIssuedRaw' => $row['franchiseIssuedRaw'],
                            'franchiseValidUntilRaw' => $row['franchiseValidUntilRaw'],
                            'issueUrl' => $row['issueUrl'],
                            'updateUrl' => $row['updateUrl'],
                        ];
                    @endphp
                    <button type="button" class="tw-btn tw-btn-sm tw-btn-outline-gold"
                            title="{{ $row['hasTerm'] ? 'Edit franchise' : 'Issue franchise' }}"
                            aria-label="{{ $row['hasTerm'] ? 'Edit franchise for ' : 'Issue franchise for ' }}{{ $row['name'] }}"
                            data-franchise-open='@json($franchiseData)'
                            data-franchise-mode="{{ $row['hasTerm'] ? 'edit' : 'issue' }}">
                        <i class="bi {{ $row['hasTerm'] ? 'bi-pencil-square' : 'bi-patch-check' }}"></i>
                    </button>
                @endif
                <a href="{{ $row['reviewUrl'] }}" class="tw-btn tw-btn-sm tw-btn-ghost">Review</a>
                <a href="{{ $row['recordUrl'] }}" class="tw-btn tw-btn-sm tw-btn-ghost">View record</a>
                <a href="{{ $row['packetUrl'] }}" class="tw-btn tw-btn-sm tw-btn-navy">View packet</a>
            </div>
        </div>

        <div class="mt-2 grid gap-2 text-[11px] sm:grid-cols-3">
            <div class="rounded-lg bg-slate-50 p-2">
                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Franchise</div>
                <div class="mt-0.5 font-bold text-slate-800">{{ $row['franchiseNumber'] ?: 'No term on file' }}</div>
                <div class="mt-0.5 {{ $row['expiringSoon'] ? 'text-amber-600' : 'text-slate-500' }}">{{ $row['franchiseLabel'] }} · {{ $row['expiryLabel'] }}</div>
            </div>
            <div class="rounded-lg bg-slate-50 p-2">
                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Complaints</div>
                <div class="mt-0.5 font-bold text-slate-800">{{ $row['unresolvedComplaints'] }} unresolved</div>
                <div class="mt-0.5 text-slate-500">{{ $row['unreviewedComplaints'] }} awaiting review</div>
            </div>
            <div class="rounded-lg bg-slate-50 p-2">
                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Violations & status</div>
                <div class="mt-0.5 font-bold text-slate-800">{{ $row['openViolations'] }} open report(s)</div>
                <div class="mt-0.5 text-slate-500">{{ $row['suspended'] ? 'Suspended' : ucfirst($row['operatorStatus']) }}</div>
            </div>
        </div>

        <div class="mt-1.5 truncate text-[10px] text-slate-500" title="{{ implode('; ', $row['reasons']) }}">
            <span class="font-bold uppercase tracking-wide text-slate-400">Basis:</span>
            {{ implode(' · ', $row['reasons']) }}
        </div>
    </div>
@empty
    <div class="tw-card p-8 text-center">
        <i class="bi bi-inbox text-3xl text-slate-300"></i>
        <p class="mt-3 text-sm font-semibold text-slate-600">No operators match these filters.</p>
        <a href="{{ route('tfrb-officer.renewal-watchlist') }}" class="tw-btn tw-btn-sm tw-btn-ghost mt-3">Clear filters</a>
    </div>
@endforelse
@include('partials.admin.operator-franchise-modal')
@endsection
