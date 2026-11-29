@php
    $unreadCount = isset($unreadCount) ? (int) $unreadCount : 0;
    $reviewCounts = isset($reviewCounts) ? array_map('intval', $reviewCounts) : [
        'unreviewedComplaints' => 0,
        'unreviewedViolations' => 0,
        'unreviewedRatings' => 0,
    ];
    $shell = [
        'docTitle' => 'TFRB Officer',
        'roleLabel' => 'TFRB Officer',
        'roleIcon' => 'bi-shield-check',
        'home' => 'tfrb-officer.dashboard',
        'showBell' => true,
        'groups' => [
            [
                'label' => 'Overview',
                'links' => [
                    ['label' => 'Dashboard', 'icon' => 'bi-grid-1x2', 'route' => 'tfrb-officer.dashboard', 'match' => 'tfrb-officer.dashboard'],
                ],
            ],
            [
                'label' => 'Review Queue',
                'links' => [
                    [
                        'label' => 'Complaints',
                        'icon' => 'bi-exclamation-triangle',
                        'route' => 'tfrb-officer.complaints',
                        'match' => 'tfrb-officer.complaints*',
                        'badge' => $reviewCounts['unreviewedComplaints'] ?? 0,
                        'staticBadge' => true,
                    ],
                    [
                        'label' => 'Violation Reports',
                        'icon' => 'bi-flag',
                        'route' => 'tfrb-officer.violations',
                        'match' => 'tfrb-officer.violations*',
                        'badge' => $reviewCounts['unreviewedViolations'] ?? 0,
                        'staticBadge' => true,
                    ],
                    [
                        'label' => 'Ratings',
                        'icon' => 'bi-star-half',
                        'route' => 'tfrb-officer.ratings',
                        'match' => 'tfrb-officer.ratings*',
                        'badge' => $reviewCounts['unreviewedRatings'] ?? 0,
                        'staticBadge' => true,
                    ],
                ],
            ],
            [
                'label' => 'Operator Records',
                'links' => [
                    ['label' => 'Operators', 'icon' => 'bi-people', 'route' => 'tfrb-officer.operators', 'match' => 'tfrb-officer.operators*'],
                    ['label' => 'Presidents', 'icon' => 'bi-award', 'route' => 'tfrb-officer.presidents', 'match' => 'tfrb-officer.presidents*'],
                    ['label' => 'TODA', 'icon' => 'bi-diagram-3', 'route' => 'tfrb-officer.todas', 'match' => 'tfrb-officer.todas*'],
                ],
            ],
            [
                'label' => 'Insights',
                'links' => [
                    ['label' => 'Reports', 'icon' => 'bi-bar-chart-line', 'route' => 'tfrb-officer.reports', 'match' => 'tfrb-officer.reports*'],
                    ['label' => 'Renewal Watchlist', 'icon' => 'bi-calendar2-week', 'route' => 'tfrb-officer.renewal-watchlist', 'match' => 'tfrb-officer.renewal-watchlist*'],
                ],
            ],
            [
                'label' => 'System',
                'links' => [
                    ['label' => 'Notifications', 'icon' => 'bi-bell', 'route' => 'notifications.index', 'match' => 'notifications*', 'badge' => $unreadCount],
                    ['label' => 'Settings', 'icon' => 'bi-gear', 'route' => 'tfrb-officer.settings', 'match' => 'tfrb-officer.settings'],
                    ['label' => 'Logout', 'icon' => 'bi-box-arrow-right', 'logout' => true, 'inMenu' => false],
                ],
            ],
        ],
    ];
@endphp
@include('partials.admin-shell')
