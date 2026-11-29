<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Decision Packet — {{ $packet['readiness']['name'] }} — TriFair</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Arial, Helvetica, sans-serif; color: #0f172a; background: #f1f5f9; font-size: 13px; }
        .packet { max-width: 960px; margin: 0 auto; padding: 28px 32px 36px; background: #fff; }
        .packet-header { display: flex; justify-content: space-between; gap: 24px; align-items: flex-start; border-bottom: 3px solid #0A2A5E; padding-bottom: 18px; }
        .brand { font-size: 20px; font-weight: 800; color: #0A2A5E; letter-spacing: -0.02em; }
        .brand span { color: #B88900; }
        .muted { color: #64748b; font-size: 11px; }
        .packet h1 { margin: 20px 0 6px; font-size: 24px; color: #0A2A5E; }
        .packet h2 { margin: 22px 0 9px; font-size: 13px; text-transform: uppercase; letter-spacing: 0.08em; color: #0A2A5E; border-bottom: 1px solid #e2e8f0; padding-bottom: 7px; }
        .card { border: 1px solid #e2e8f0; border-radius: 10px; padding: 15px 18px; margin-bottom: 12px; background: #fff; }
        .grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px 24px; }
        .label { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.08em; color: #94a3b8; }
        .value { margin-top: 2px; font-weight: 700; color: #0f172a; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th { background: #0A2A5E; color: #fff; font-size: 10px; text-transform: uppercase; letter-spacing: 0.06em; text-align: left; padding: 9px 12px; }
        td { border-bottom: 1px solid #e2e8f0; padding: 9px 12px; vertical-align: top; font-size: 11px; }
        tr:nth-child(even) td { background: #f8fafc; }
        .badge { display: inline-block; border-radius: 999px; padding: 3px 9px; font-size: 10px; font-weight: 800; }
        .badge-clear { background: #dcfce7; color: #166534; }
        .badge-review { background: #fef3c7; color: #92400e; }
        .badge-hold { background: #fee2e2; color: #991b1b; }
        .notes { min-height: 72px; border: 1px solid #cbd5e1; border-radius: 8px; margin-top: 8px; }
        .toolbar { max-width: 960px; margin: 0 auto 14px; padding: 10px 0; display: flex; flex-wrap: wrap; gap: 8px; }
        .button { display: inline-flex; align-items: center; gap: 6px; border: 0; border-radius: 8px; padding: 9px 14px; font-weight: 700; font-size: 12px; cursor: pointer; text-decoration: none; }
        .button-primary { background: #0A2A5E; color: #fff; }
        .button-secondary { background: #fff; color: #0A2A5E; border: 1px solid #cbd5e1; }
        .packet-footer { margin-top: 28px; padding-top: 12px; border-top: 1px solid #e2e8f0; display: flex; justify-content: space-between; gap: 16px; }
        @media print {
            body { background: #fff; font-size: 11px; }
            .toolbar { display: none; }
            .packet { max-width: none; margin: 0; padding: 0; }
            .packet h2 { break-after: avoid; }
            tr { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" class="button button-primary" onclick="window.print()">Print / Save as PDF</button>
        <a class="button button-secondary" href="{{ route('tfrb-officer.operators.decision-packet', $packet['operator']) }}?format=csv">Download CSV</a>
        <a class="button button-secondary" href="{{ route('tfrb-officer.operators.decision-packet', $packet['operator']) }}?format=word">Download Word</a>
        <a class="button button-secondary" href="{{ route('tfrb-officer.renewal-watchlist') }}">Back to watchlist</a>
    </div>

    <main class="packet">
        <header class="packet-header">
            <div>
                <div class="brand">Tri<span>Fair</span></div>
                <div class="muted">TFRB Officer · Renewal readiness review</div>
            </div>
            <div class="muted" style="text-align:right;">
                Generated {{ $packet['generatedAt']->format('F j, Y g:i A') }}<br>
                Prepared for {{ Auth::user()->name ?? 'TFRB Officer' }}
            </div>
        </header>

        <h1>Decision Packet</h1>
        <p class="muted">{{ $packet['readiness']['name'] }} · {{ $packet['readiness']['todaName'] }} · Operator #{{ $packet['operator']->id }}</p>

        <h2>1. Operator & Franchise</h2>
        <div class="card">
            <div class="grid">
                <div>
                    <div class="label">Operator</div>
                    <div class="value">{{ $packet['readiness']['name'] }}</div>
                    <div class="muted">{{ $packet['readiness']['email'] ?: 'No email on file' }}</div>
                </div>
                <div>
                    <div class="label">TODA</div>
                    <div class="value">{{ $packet['readiness']['todaName'] }}</div>
                    <div class="muted">Body #{{ $packet['readiness']['bodyNumber'] ?: '—' }} · {{ $packet['readiness']['plateNumber'] ?: 'No plate' }}</div>
                </div>
                <div>
                    <div class="label">Franchise number</div>
                    <div class="value">{{ $packet['readiness']['franchiseNumber'] ?: 'No active term' }}</div>
                    <div class="muted">{{ $packet['readiness']['franchiseLabel'] }} · {{ $packet['readiness']['expiryLabel'] }}</div>
                </div>
                <div>
                    <div class="label">Current readiness</div>
                    <div class="value">
                        @php
                            $badgeClass = [
                                'clear' => 'badge-clear',
                                'for-review' => 'badge-review',
                                'hold' => 'badge-hold',
                            ][$packet['readiness']['risk']];
                        @endphp
                        <span class="badge {{ $badgeClass }}">{{ $packet['readiness']['riskLabel'] }}</span>
                    </div>
                    <div class="muted">{{ implode('; ', $packet['readiness']['reasons']) }}</div>
                </div>
            </div>
        </div>

        <h2>2. Review Basis</h2>
        <div class="card">
            <div class="grid">
                <div>
                    <div class="label">Unresolved complaints</div>
                    <div class="value">{{ $packet['readiness']['unresolvedComplaints'] }}</div>
                    <div class="muted">{{ $packet['readiness']['unreviewedComplaints'] }} awaiting review</div>
                </div>
                <div>
                    <div class="label">Open violation reports</div>
                    <div class="value">{{ $packet['readiness']['openViolations'] }}</div>
                    <div class="muted">{{ $packet['readiness']['suspended'] ? 'Active suspension' : 'No active suspension' }}</div>
                </div>
                <div>
                    <div class="label">Last reviewed</div>
                    <div class="value">{{ $packet['lastReviewedAt']?->format('M d, Y') ?? '—' }}</div>
                </div>
                <div>
                    <div class="label">Last updated</div>
                    <div class="value">{{ $packet['lastUpdatedAt']?->format('M d, Y') ?? '—' }}</div>
                </div>
            </div>
        </div>

        <h2>3. Complaint Record</h2>
        <div class="card" style="padding:0; overflow:hidden;">
            <table>
                <thead>
                    <tr>
                        <th>Reference</th>
                        <th>Type</th>
                        <th>Status</th>
                        <th>Filed</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($packet['complaints'] as $complaint)
                        <tr>
                            <td>{{ $complaint->reference_number }}</td>
                            <td>{{ $complaint->complaint_type ?: 'Complaint' }}</td>
                            <td>
                                @if ($complaint->rejected_at)
                                    Rejected
                                @elseif ($complaint->is_solved)
                                    Solved
                                @else
                                    {{ $complaint->is_reviewed ? 'Reviewed' : 'Open' }}
                                @endif
                            </td>
                            <td>{{ $complaint->created_at?->format('M d, Y') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="muted">No complaint record on file.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <h2>4. Violation Reports</h2>
        <div class="card" style="padding:0; overflow:hidden;">
            <table>
                <thead>
                    <tr>
                        <th>Reference</th>
                        <th>Type</th>
                        <th>Status</th>
                        <th>Filed</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($packet['violations'] as $violation)
                        <tr>
                            <td>{{ $violation->reference_number }}</td>
                            <td>{{ $violation->violation_type ?: 'Violation' }}</td>
                            <td>{{ $violation->is_solved ? 'Solved' : ($violation->is_reviewed ? 'Reviewed' : 'Pending') }}</td>
                            <td>{{ $violation->created_at?->format('M d, Y') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="muted">No violation report on file.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <h2>5. Officer Notes</h2>
        <div class="notes"></div>

        <footer class="packet-footer">
            <div class="muted">TriFair · TFRB Officer decision-support packet</div>
            <div class="muted">Read-only evidence · No approval or renewal action is recorded by this document</div>
        </footer>
    </main>
</body>
</html>
