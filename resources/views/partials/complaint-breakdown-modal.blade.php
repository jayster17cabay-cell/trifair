<script>
function showComplaintModal() {
    var el = document.getElementById('complaintModal');
    if (el) { el.classList.remove('hidden'); document.body.style.overflow = 'hidden'; }
}
function closeComplaintModal() {
    var el = document.getElementById('complaintModal');
    if (el) { el.classList.add('hidden'); document.body.style.overflow = ''; }
}
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeComplaintModal();
});
</script>

@php
    $compact = $compact ?? false;
    $complaintTotal = $complaintStats->sum('total');
@endphp
<div id="complaintModal" class="tw-modal-backdrop hidden" onclick="if(event.target===this)closeComplaintModal()">
    <div class="tw-modal" role="dialog" aria-modal="true" aria-labelledby="complaintModalTitle">
        <div class="tw-modal-head {{ $compact ? 'py-2' : 'py-3' }}">
            <h4 id="complaintModalTitle" class="{{ $compact ? 'text-sm' : 'text-base' }} font-bold text-slate-900"><i class="bi bi-flag-fill mr-2 text-gold"></i> Complaints by Type</h4>
            <button type="button" class="tw-modal-close" onclick="closeComplaintModal()" aria-label="Close">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
        <div class="tw-modal-body" id="complaintModalBody">
            @forelse ($complaintStats as $c)
                @php
                    $pct = $complaintTotal > 0 ? round(($c->total / $complaintTotal) * 100) : 0;
                    $isZero = (int) $c->total === 0;
                @endphp
                <div class="{{ $compact ? 'mb-1.5' : 'mb-3' }} {{ $isZero ? 'opacity-50' : '' }}">
                    <div class="mb-0.5 flex items-center justify-between {{ $compact ? 'text-xs' : 'text-sm' }} text-slate-700">
                        <span class="truncate font-semibold">{{ $c->complaint_type }}</span>
                        <strong class="shrink-0">{{ $c->total }}</strong>
                    </div>
                    <div class="{{ $compact ? 'h-1.5' : 'h-2' }} overflow-hidden rounded-full bg-slate-100">
                        <div class="h-full rounded-full bg-blue-600" style="width: {{ $pct }}%;"></div>
                    </div>
                </div>
            @empty
                <p class="py-4 text-center text-sm text-slate-500">No complaint categories available.</p>
            @endforelse
        </div>
    </div>
</div>
