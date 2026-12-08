<div class="tw-card transition-shadow duration-200 hover:shadow-md">
    <div class="flex items-center justify-between border-b border-slate-100 px-4 py-2.5">
        <h3 class="tw-card-title flex items-center gap-2 text-sm">
            <span class="flex h-6 w-6 items-center justify-center rounded-lg bg-amber-50 text-gold text-xs"><i class="bi bi-flag-fill"></i></span>
            Complaints by Type
        </h3>
        @if ($complaintStats->isNotEmpty())
            <button type="button" class="tw-btn tw-btn-sm tw-btn-ghost" onclick="showComplaintModal()">
                Show all <i class="bi bi-arrow-right"></i>
            </button>
        @endif
    </div>
    @php
        $complaintMax = $complaintStats->max('total');
        // Every category stays visible, including zero counts, so the card is
        // never replaced by an empty state when there is no complaint data yet.
    @endphp
    <div id="complaintChartBody" class="max-h-[120px] space-y-1.5 overflow-y-auto px-4 py-2.5">
        @foreach ($complaintStats as $c)
            @php $isZero = (int) $c->total === 0; @endphp
            <div class="{{ $isZero ? 'opacity-50' : '' }}">
                <div class="mb-0.5 flex items-center justify-between gap-2 text-[10px]">
                    <span class="truncate font-semibold text-slate-600">{{ $c->complaint_type }}</span>
                    <span class="shrink-0 font-bold text-slate-900">{{ $c->total }}</span>
                </div>
                <div class="h-1.5 overflow-hidden rounded-full bg-slate-100">
                    <div class="h-full rounded-full bg-gradient-to-r from-navy-500 to-navy-700" style="width: {{ $complaintMax ? round(($c->total / $complaintMax) * 100) : 0 }}%;"></div>
                </div>
            </div>
        @endforeach
    </div>
</div>

@if ($complaintStats->isNotEmpty())
<script>
    window.__lastComplaintStats = @json($complaintStats->map(fn ($c) => ['complaint_type' => $c->complaint_type, 'total' => (int) $c->total])->values());
</script>
@endif
