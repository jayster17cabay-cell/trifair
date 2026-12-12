{{--
    Shared admin shell. Rendered by the role layouts (layouts/superadmin, layouts/tfrb-officer,
    layouts/operator). Expects a $shell array:
    - docTitle    string   page/brand suffix shown in <title>
    - roleLabel   string   human role label (e.g. 'Superadmin')
    - roleIcon    string   bootstrap icon for the brand
    - home        string   route name of the role dashboard
    - showBell    bool     whether the unread-notification bell is shown
    - groups      array    sidebar nav groups:
                           ['label' => string|null, 'links' => [
                               ['label', 'icon', 'match' (route pattern), 'route' (name),
                                'href' (optional explicit url), 'badge' (int|null),
                                'staticBadge' (bool, keeps review counts out of
                                the notification live-poll), 'active' (bool|null
                                override), 'gold' (bool)]
                           ]]
    The content section is yielded from the extending view.
--}}
@php
    $shell['roleLabel'] = $shell['roleLabel'] ?? 'Dashboard';
    $shell['roleIcon'] = $shell['roleIcon'] ?? 'bi-tools';
    $shell['home'] = $shell['home'] ?? '#';
    $shell['showBell'] = $shell['showBell'] ?? true;
    $unreadCount = isset($unreadCount) ? (int) $unreadCount : 0;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') — {{ $shell['docTitle'] }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="{{ asset('css/tailwind.css') . '?v=' . filemtime(public_path('css/tailwind.css')) }}">
    @stack('head')
</head>
<body data-notifications-summary="{{ route('notifications.summary') }}" data-realtime-page="admin">
    <nav class="tw-topbar">
        <div class="flex items-center gap-3">
            <button id="sidebarToggle" type="button" class="tw-topbar-icon-btn inline-flex items-center justify-center rounded-md bg-white/10 text-white transition-colors hover:bg-white/20" aria-label="Toggle menu">
                <i class="bi bi-list text-2xl"></i>
            </button>
            <a class="tw-topbar-brand" href="{{ route($shell['home']) }}">
                <img src="{{ asset('images/logo.svg') }}" alt="TriFair" class="h-7 w-7 rounded-md" style="background:#fff;padding:2px;">
                <span>TriFair <span class="text-gold">{{ $shell['roleLabel'] }}</span></span>
            </a>
        </div>
        <div class="flex items-center gap-2 sm:gap-3">
            @if (!request()->routeIs($shell['home']))
                <a href="{{ route($shell['home']) }}" class="tw-topbar-home" title="Home" aria-label="Home">
                    <i class="bi bi-house-door-fill text-base"></i>
                    <span class="hidden sm:inline">Home</span>
                </a>
            @endif
            <div class="hidden text-right md:block">
                <div class="text-[11px] font-bold text-white/60" data-live-clock="datetime"></div>
                <div class="text-[10px] font-semibold text-white/40" data-realtime-status aria-live="polite">Auto-refresh active</div>
            </div>
            @include('partials.toda-switcher')
            @if ($shell['showBell'])
                <a href="{{ route('notifications.index') }}" class="tw-topbar-icon-btn" title="Notifications" aria-label="Notifications">
                    <i class="bi bi-bell text-lg"></i>
                    <span id="unreadBellBadge" class="tw-topbar-badge" data-unread-badge data-live="unreadCount" style="display: {{ $unreadCount > 0 ? '' : 'none' }}">{{ $unreadCount }}</span>
                </a>
            @endif
        </div>
    </nav>

    <div class="flex">
        <div id="sidebarOverlay" class="fixed inset-0 z-40 hidden bg-slate-900/60 backdrop-blur-sm"></div>
        <aside data-tw-sidebar class="tw-sidebar fixed left-0 top-0 z-50 h-screen -translate-x-full transition-transform duration-200">
            <div class="tw-sidebar-brand">
                <img src="{{ asset('images/logo.svg') }}" alt="TriFair" class="h-10 w-10 rounded-xl" style="background:#fff;padding:2px;">
                <div class="min-w-0">
                    <div class="text-base font-extrabold leading-tight text-white">TriFair</div>
                    <div class="text-[11px] font-bold uppercase tracking-widest text-gold">{{ $shell['roleLabel'] }}</div>
                </div>
                <button id="sidebarClose" type="button" class="tw-topbar-icon-btn ml-auto lg:hidden" aria-label="Close menu">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>

            @foreach ($shell['groups'] as $group)
                @if (!empty($group['label']))
                    <div class="tw-sidebar-heading">{{ $group['label'] }}</div>
                @elseif (!$loop->first)
                    <div class="tw-sidebar-sep"></div>
                @endif
                <nav class="space-y-1">
                    @foreach ($group['links'] as $link)
                        @if (!empty($link['logout']))
                            <form action="{{ route('logout') }}" method="POST">
                                @csrf
                                <button type="submit" class="tw-sidebar-link tw-sidebar-link-danger w-full text-left">
                                    <i class="bi bi-box-arrow-right w-5 text-center"></i> Logout
                                </button>
                            </form>
                            @continue
                        @endif
                        @php
                            $isActive = array_key_exists('active', $link)
                                ? (bool) $link['active']
                                : request()->routeIs($link['match'] ?? $link['route']);
                            $href = $link['href'] ?? route($link['route']);
                        @endphp
                        <a class="tw-sidebar-link {{ $isActive ? 'active' : '' }} {{ !empty($link['gold']) && !$isActive ? 'border-l-2 border-gold' : '' }}" href="{{ $href }}" aria-current="{{ $isActive ? 'page' : 'false' }}">
                            <i class="bi {{ $link['icon'] }} w-5 text-center {{ !empty($link['gold']) ? 'text-gold' : '' }}"></i>
                            {{ $link['label'] }}
                            @if (isset($link['badge']))
                                @php $sidebarBadge = (int) $link['badge']; @endphp
                                @if (!empty($link['staticBadge']))
                                    <span data-review-badge class="tw-sidebar-badge" style="display: {{ $sidebarBadge > 0 ? '' : 'none' }}">{{ $sidebarBadge }}</span>
                                @else
                                    <span data-unread-badge class="tw-sidebar-badge" data-live="unreadCount" style="display: {{ $sidebarBadge > 0 ? '' : 'none' }}">{{ $sidebarBadge }}</span>
                                @endif
                            @endif
                        </a>
                    @endforeach
                </nav>
            @endforeach
        </aside>

        <main class="min-h-screen w-full min-w-0 flex-1 px-4 py-6 sm:px-6 lg:px-8">
            @include('partials.ui.alert', ['type' => 'success', 'message' => session('success')])
            @include('partials.ui.alert', ['type' => 'danger', 'message' => session('error')])
            @include('partials.ui.alert', ['type' => 'amber', 'message' => session('warning')])
            @include('partials.ui.alert', [
                'type' => 'danger',
                'messages' => $errors->all(),
                'heading' => 'Please fix the following errors:',
            ])

            @yield('content')
        </main>
    </div>

    @stack('scripts')
    @include('partials.realtime-config')
    <script src="{{ asset('js/app.js') . '?v=' . filemtime(public_path('js/app.js')) }}"></script>
</body>
</html>
