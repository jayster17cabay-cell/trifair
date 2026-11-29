{{--
    TODA President table <tbody>. Requires:
    - $presidents  LengthAwarePaginator of App\Models\User (role = operator_president) with 'toda'.
    - $routePrefix string  'superadmin' | 'tfrb-officer'
--}}
<tbody>
    @forelse ($presidents as $president)
        @php
            $avatarColors = ['bg-navy-700', 'bg-purple-600', 'bg-cyan-600', 'bg-emerald-600', 'bg-amber-600', 'bg-red-600'];
            $avBg = $avatarColors[$president->id % count($avatarColors)];

            $verified = !empty($president->email_verified_at);
            $toda = $president->toda;
            $hasToda = $toda ? true : false;

            // Presidents keep an Operator row, so an admin can suspend one here
            // (they cannot suspend themselves from the president dashboard).
            $presidentOperator = $president->operator;
            $activeSuspension = $presidentOperator ? $presidentOperator->currentSuspension : null;
            $presIsSuspended = $presidentOperator
                && $presidentOperator->status === 'suspended'
                && $activeSuspension
                && !$activeSuspension->isExpired();
            $presCanSuspend = $presidentOperator
                && !$presidentOperator->isArchived()
                && !in_array($presidentOperator->status, ['pending', 'rejected'], true);
            $suspendData = $presidentOperator ? [
                'id' => $presidentOperator->id,
                'name' => $president->name,
                'toda' => $toda->name ?? null,
                'isSuspended' => $presIsSuspended,
                'canSuspend' => $presCanSuspend,
                'suspendUrl' => route($routePrefix . '.operators.suspend', $presidentOperator),
                'endSuspensionUrl' => route($routePrefix . '.operators.suspend.end', $presidentOperator),
            ] : null;
        @endphp
        <tr class="tw-tr-hover even:bg-slate-50/60">
            <td class="tw-td">
                <div class="flex items-center gap-2.5">
                    <div class="tw-avatar tw-avatar-sm {{ $avBg }}">{{ strtoupper(substr($president->name, 0, 1)) }}</div>
                    <div class="min-w-0">
                        <div class="truncate text-sm font-bold text-slate-800">{{ $president->name }}</div>
                        <div class="truncate text-xs text-slate-500">{{ $president->email }}</div>
                    </div>
                </div>
            </td>
            <td class="tw-td">
                @if ($hasToda)
                    <span class="tw-badge tw-badge-navy"><i class="bi bi-diagram-3 mr-1"></i>{{ $toda->name }}</span>
                @else
                    <span class="tw-badge tw-badge-amber"><i class="bi bi-exclamation-triangle mr-1"></i>No TODA</span>
                @endif
            </td>
            <td class="tw-td">
                @if ($presIsSuspended)
                    <span class="tw-badge tw-badge-amber"><i class="bi bi-slash-circle-fill mr-1"></i>Suspended</span>
                @elseif ($president->is_active)
                    <span class="tw-badge tw-badge-green"><i class="bi bi-check-circle-fill mr-1"></i>Active</span>
                @else
                    <span class="tw-badge tw-badge-gray">Disabled</span>
                @endif
            </td>
            <td class="tw-td hidden text-sm text-slate-500 md:table-cell">{{ $president->created_at?->format('M d, Y') ?? '—' }}</td>
            <td class="tw-td text-right">
                <div class="inline-flex gap-1.5">
                    @if ($hasToda)
                        <button type="button" onclick="showTodaMembers({{ $toda->id }}, @js($toda->name))" class="tw-btn tw-btn-sm tw-btn-outline" title="View members" aria-label="View {{ $toda->name }} members">
                            <i class="bi bi-people"></i>
                        </button>
                    @endif
                    @if ($presidentOperator)
                        @if ($presIsSuspended)
                            <form action="{{ route($routePrefix . '.operators.suspend.end', $presidentOperator) }}" method="POST" onsubmit="return confirm(@js('End ' . $president->name . '\'s suspension early?'))">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="tw-btn tw-btn-sm tw-btn-success" title="End suspension" aria-label="End {{ $president->name }}'s suspension">
                                    <i class="bi bi-play-circle"></i>
                                </button>
                            </form>
                        @elseif ($presCanSuspend)
                            <button type="button" class="tw-btn tw-btn-sm tw-btn-danger" title="Suspend president" aria-label="Suspend {{ $president->name }}" data-suspend-open='@json($suspendData)'>
                                <i class="bi bi-slash-circle"></i>
                            </button>
                        @endif
                    @endif
                    @if ($routePrefix !== 'tfrb-officer')
                    <form action="{{ route($routePrefix . '.presidents.destroy', $president) }}" method="POST" onsubmit="return confirm('Remove ' . @js($president->name) . ' as TODA President? Their account will go back to being a regular operator.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="tw-btn tw-btn-sm tw-btn-outline-danger" title="Remove as President" aria-label="Remove {{ $president->name }} as President">
                            <i class="bi bi-person-x"></i>
                        </button>
                    </form>
                    @endif
                </div>
            </td>
        </tr>
    @empty
        <tr>
            <td colspan="5" class="px-4 py-10 text-center">
                <div class="tw-empty">
                    <div class="tw-empty-icon"><i class="bi bi-award"></i></div>
                    <h3 class="tw-empty-title">No Presidents Found</h3>
                    <p class="text-sm text-slate-500">Assign an operator as president of a TODA — use the Assign button in the Operators list.</p>
                </div>
            </td>
        </tr>
    @endforelse
</tbody>
