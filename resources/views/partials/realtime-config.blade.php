@php
    $rtUrl = (string) config('services.supabase.url', '');
    $rtAnon = (string) config('services.supabase.anon_key', '');
    $rtPublicEnabled = (bool) config('services.supabase.realtime_public_enabled', false);
    $rtPrivateEnabled = (bool) config('services.supabase.realtime_private_enabled', false);
    $rtDashboardChannel = (string) config('services.supabase.realtime_dashboard_channel', 'trifair-dashboard');
    $rtPublicStatsChannel = (string) config('services.supabase.realtime_public_stats_channel', 'trifair-public-stats');
    $rtUserPrefix = (string) config('services.supabase.realtime_user_channel_prefix', 'trifair-user-');
    $rtUser = auth()->user();
    $rtUserId = $rtUser?->id;
    $rtCanPrivate = $rtPrivateEnabled && $rtUser && in_array($rtUser->role, ['superadmin', 'tfrb_officer', 'operator_president', 'passenger'], true);
    $rtAuthUrl = $rtCanPrivate ? route('realtime.auth') : null;
@endphp
<script>
    window.TriFairRealtimeConfig = {
        url: @json($rtUrl),
        anonKey: @json($rtAnon),
        publicEnabled: @json($rtPublicEnabled),
        privateEnabled: @json($rtCanPrivate),
        dashboardChannel: @json($rtDashboardChannel),
        publicStatsChannel: @json($rtPublicStatsChannel),
        userChannelPrefix: @json($rtUserPrefix),
        userId: @json($rtUserId),
        role: @json($rtUser?->role),
        authUrl: @json($rtAuthUrl)
    };
</script>
<script src="{{ asset('js/realtime.js') . '?v=' . filemtime(public_path('js/realtime.js')) }}"></script>
