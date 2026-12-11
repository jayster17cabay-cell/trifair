<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Rate {{ $operator->user->name ?? 'Driver' }} - TriFair</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/leaflet-routing-machine/leaflet-routing-machine.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tailwind.css') }}">
    <style>
        :root {
            --safe-top: env(safe-area-inset-top, 0px);
            --safe-bottom: env(safe-area-inset-bottom, 0px);
        }
        [hidden] { display: none !important; }
        body {
            background:
                radial-gradient(1000px 520px at 50% -12%, rgba(15,42,74,0.10) 0%, transparent 60%),
                radial-gradient(700px 420px at 100% 105%, rgba(245,184,0,0.07) 0%, transparent 60%),
                #f8fafc;
            background-attachment: fixed;
            min-height: 100vh;
            min-height: 100dvh;
            -webkit-font-smoothing: antialiased;
        }
        .rate-header { animation: ratePageIn 0.45s ease both; }
        @keyframes ratePageIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .rate-stack { padding: 1rem 0 calc(var(--safe-bottom, 0px) + 1.5rem); }

        /* Alerts */
        .rate-alert {
            background: #fef2f2;
            color: #dc2626;
            border: 1px solid rgba(220, 38, 38, 0.2);
            border-radius: 12px;
            padding: 0.9rem 1rem;
            font-size: 0.85rem;
            display: flex;
            gap: 0.6rem;
            align-items: flex-start;
        }
        .rate-alert ul { margin: 0.25rem 0 0 1.1rem; padding: 0; }
        .rate-alert-success {
            background: #ecfdf5;
            color: #047857;
            border: 1px solid rgba(5, 150, 105, 0.28);
        }

        /* Signed-in passenger banner */
        .rate-session {
            display: flex; align-items: center; gap: 0.55rem;
            padding: 0.65rem 0.8rem; border-radius: 12px;
            background: linear-gradient(120deg, rgba(10,42,94,0.07), rgba(245,179,1,0.10));
            border: 1px solid rgba(10,42,94,0.12);
            color: #334155; font-size: 0.76rem; line-height: 1.45;
        }
        .rate-session > span { flex: 1; }
        .rate-session strong { color: #0A2A5E; }
        .rate-session a { color: #0A2A5E; font-weight: 800; text-decoration: underline; }
        .rate-session .rate-session-link { text-decoration: none; font-size: 1rem; }

        /* Already rated screen */
        .screen-center { text-align: center; padding: 0.5rem 0; }
        .screen-icon {
            width: 72px; height: 72px; border-radius: 22px;
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto 1rem; font-size: 1.8rem; color: #fff;
            background: linear-gradient(135deg, #6366f1, #4f46e5);
            box-shadow: 0 8px 30px rgba(99, 102, 241, 0.3);
        }
        .screen-center h3 { font-size: 1.15rem; font-weight: 800; color: #1e293b; margin-bottom: 0.3rem; }
        .screen-center p { font-size: 0.88rem; color: #64748b; margin-bottom: 0.75rem; }
        .screen-stars { display: flex; justify-content: center; gap: 0.35rem; margin: 0.75rem 0; }
        .screen-stars i { font-size: 1.5rem; }
        .btn-action {
            display: inline-flex; align-items: center; gap: 0.5rem;
            padding: 0.8rem 2rem; border: none; border-radius: 12px;
            font-size: 0.9rem; font-weight: 700; font-family: inherit;
            cursor: pointer; text-decoration: none; transition: all 0.2s;
            background: #f1f5f9; color: #64748b; margin-top: 1rem;
        }
        .btn-action:active { transform: scale(0.97); }

        /* Deviation warning */
        .route-deviation {
            display: none; position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%);
            background: #fff; border-radius: 16px; padding: 1.5rem 2rem; z-index: 10000;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3); text-align: center; max-width: 320px;
            animation: ratePopIn 0.3s ease;
        }
        .route-deviation.show { display: block; }
        .route-deviation .dev-icon {
            width: 56px; height: 56px; border-radius: 50%; background: #fef2f2;
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto 1rem; font-size: 1.5rem; color: #dc2626;
        }
        .route-deviation h4 { font-size: 1rem; font-weight: 800; color: #1e293b; margin-bottom: 0.3rem; }
        .route-deviation p { font-size: 0.82rem; color: #64748b; margin-bottom: 1rem; }
        .route-deviation .dev-btn {
            padding: 0.6rem 1.5rem; border: none; border-radius: 10px;
            background: #0A2A5E; color: #fff; font-weight: 700;
            font-size: 0.85rem; cursor: pointer; font-family: inherit;
        }
        .route-deviation .dev-dismiss {
            background: none; border: none; color: #64748b; font-size: 0.78rem;
            cursor: pointer; margin-top: 0.5rem; font-family: inherit;
        }
        .route-deviation-overlay {
            display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0, 0, 0, 0.4); z-index: 9999;
        }
        .route-deviation-overlay.show { display: block; }
        @keyframes ratePopIn {
            from { opacity: 0; transform: translate(-50%, -50%) scale(0.85); }
            to { opacity: 1; transform: translate(-50%, -50%) scale(1); }
        }

        /* Location overlay */
        .loc-overlay {
            display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0, 0, 0, 0.5); z-index: 10000;
            align-items: center; justify-content: center; padding: 1.5rem;
        }
        .loc-overlay.show { display: flex; }
        .loc-overlay-card {
            background: #fff; border-radius: 20px; padding: 2rem 1.5rem;
            text-align: center; max-width: 340px; width: 100%;
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.2);
            animation: ratePopIn2 0.35s cubic-bezier(0.34, 1.56, 0.64, 1);
        }
        @keyframes ratePopIn2 {
            from { opacity: 0; transform: scale(0.85); }
            to { opacity: 1; transform: scale(1); }
        }
        .loc-overlay-icon {
            width: 64px; height: 64px; border-radius: 50%;
            background: linear-gradient(135deg, #2563eb, #0A2A5E);
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto 1rem; font-size: 1.6rem; color: #fff;
        }
        .loc-overlay-card h4 { font-size: 1.1rem; font-weight: 800; color: #1e293b; margin-bottom: 0.5rem; }
        .loc-overlay-card p { font-size: 0.85rem; color: #64748b; line-height: 1.5; margin-bottom: 1.25rem; }
        .loc-overlay-btn {
            display: inline-flex; align-items: center; justify-content: center;
            padding: 0.75rem 2rem; border: none; border-radius: 12px;
            background: linear-gradient(135deg, #2563eb, #0A2A5E);
            color: #fff; font-size: 0.9rem; font-weight: 700;
            font-family: inherit; cursor: pointer; width: 100%;
            transition: all 0.2s;
        }
        .loc-overlay-btn:active { transform: scale(0.97); }
        .loc-overlay-skip {
            background: none; border: 0; padding: 0; font: inherit;
            font-size: 0.78rem; color: #64748b; cursor: pointer;
            margin-top: 0.75rem; text-decoration: underline;
        }

        /* Map marker tooltips */
        .marker-label-from, .marker-label-to {
            background: #0A2A5E; color: #fff; border: none; border-radius: 8px;
            padding: 0.2rem 0.55rem; font-size: 0.68rem; font-weight: 700;
            box-shadow: 0 2px 8px rgba(15,42,74,0.25); letter-spacing: 0.02em;
        }
        .marker-label-from::before, .marker-label-to::before {
            border-top-color: #0A2A5E;
        }
        .marker-label-to { background: #dc2626; }
        .marker-label-to::before { border-top-color: #dc2626; }
    </style>
</head>
<body>
<noscript>
    <div class="rate-alert" style="margin:1rem auto;max-width:640px;">
        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
        <div><strong>JavaScript is disabled.</strong> You need to enable JavaScript in your browser to rate. Tap the three dots and choose "Enable JavaScript", or open this page in another browser.</div>
    </div>
</noscript>

@include('partials.rate.rating-page-header')

<div class="rate-container">
    <div class="rate-stack">

        @php $linkedPassenger = auth()->check() && auth()->user()->isPassenger(); @endphp

        @if ($linkedPassenger)
            <div class="rate-session">
                @include('partials.google-g', ['class' => 'h-4 w-4 shrink-0'])
                <span>Signed in as <strong>{{ auth()->user()->email }}</strong> — your rating and its status will appear in your <a href="{{ route('passenger.dashboard') }}">Passenger Dashboard</a>.</span>
                <a href="{{ route('passenger.dashboard') }}" class="rate-session-link" aria-label="Open Passenger Dashboard"><i class="bi bi-arrow-up-right-circle" aria-hidden="true"></i></a>
            </div>
        @endif

        @if ($errors->any())
            <div class="rate-alert">
                <i class="bi bi-exclamation-triangle-fill" aria-hidden="true" style="margin-top: 0.15rem;"></i>
                <div>
                    <strong>Please check the following:</strong>
                    <ul>
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        @if (session('status'))
            {{-- "You are now connected to … continue your complaint" — shown right after
                 the Google round-trip so the passenger knows to add proof and
                 submit instead of wondering whether they went backwards. --}}
            <div class="rate-alert rate-alert-success" role="status">
                <i class="bi bi-check-circle-fill" aria-hidden="true" style="margin-top: 0.15rem;"></i>
                <div><strong>{{ session('status') }}</strong></div>
            </div>
        @endif

        @if ($staffBlocked)
            <div class="rate-alert">
                <i class="bi bi-shield-exclamation" aria-hidden="true" style="margin-top: 0.15rem;"></i>
                <div>
                    <strong>Operator/Staff account — you cannot rate.</strong>
                    <p style="margin-top: 0.35rem; margin-bottom: 0;">
                        You are signed in as <strong>{{ auth()->user()->name }}</strong>. Operators and staff
                        cannot rate as passengers — sign out first before rating, or use another device.
                    </p>
                    <form action="{{ route('logout') }}" method="POST" style="margin-top: 0.5rem;">
                        @csrf
                        <button type="submit" class="rate-connect-btn" style="padding: 0.5rem 1rem;">
                            <i class="bi bi-box-arrow-right" aria-hidden="true"></i> Sign out
                        </button>
                    </form>
                </div>
            </div>
        @endif

        <section class="rate-card">
                <h3 class="rate-heading">Rate Your Trip</h3>
                <p class="rate-subtitle" style="margin-top: 0.15rem;">How's my ride?</p>
                <div class="rate-driver-row">
                    @include('partials.rate.driver-info-pill', ['driverName' => $operator->user->name ?? 'Driver'])
                </div>
                @if(!empty($selectedToda))
                    <p class="rate-subtitle" style="margin-top: 0.5rem;">
                        <i class="bi bi-building"></i> {{ $selectedToda->name }}
                    </p>
                @endif
            </section>

            <form action="{{ route('rate.submit', $operator->qr_code) }}" method="POST" enctype="multipart/form-data" id="rateForm" class="rate-stack">
                @csrf

                @if(!empty($selectedToda))
                    <input type="hidden" name="toda_id" value="{{ $selectedToda->id }}">
                @endif

                <input type="hidden" name="rating" id="ratingValue" value="">

                @include('partials.rate.trip-route-map', [
                    'mapId' => 'rateMap',
                    'mode' => 'track',
                    'startAddress' => 'Detecting location...',
                    'endAddress' => 'Search destination...',
                    'summaryText' => 'Select destination',
                ])

                <section class="rate-card" id="starSection" style="display:none;">
                    <div class="rate-stars" id="starGrid" role="radiogroup" aria-label="Rate your ride from 1 to 5 stars">
                        @for ($i = 1; $i <= 5; $i++)
                            <button type="button" class="rate-star" data-value="{{ $i }}" role="radio" aria-label="Rate {{ $i }} star{{ $i > 1 ? 's' : '' }}" aria-pressed="false"><i class="bi bi-star" aria-hidden="true"></i></button>
                        @endfor
                    </div>
                    <div class="rate-star-labels">
                        <span>Poor</span>
                        <span>Okay</span>
                        <span>Great</span>
                    </div>
                    <div class="rate-feedback" id="feedbackMsg" aria-live="polite"></div>

                    <div id="extraFields">
                        <div class="rate-complaint" id="complaintBox">
                            <div class="rate-complaint-title">
                                <span class="icon"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i></span>
                                Report a Problem
                            </div>
                            <label for="complaintType" class="rate-label"><i class="bi bi-list-check" style="color: #dc2626;"></i> What happened?</label>
                            <select name="complaint_type" id="complaintType" class="rate-field">
                                <option value="">Select complaint type...</option>
                                @foreach (\App\Models\Rating::COMPLAINT_TYPES as $complaintOption)
                                    <option value="{{ $complaintOption }}">{{ $complaintOption }}</option>
                                @endforeach
                            </select>
                            <div id="othersBox" style="display:none;">
                                <label for="complaintDetails" class="rate-label" style="margin-top:0.6rem;"><i class="bi bi-pencil-square" style="color:#dc2626;"></i> Describe your complaint</label>
                                <textarea name="complaint_details" id="complaintDetails" class="rate-field" rows="3" placeholder="Please describe your complaint..."></textarea>
                            </div>
                            <div style="margin-top:0.6rem;">
                                <label for="passenger_email" class="rate-label"><i class="bi bi-envelope" style="color:#4f46e5;"></i> Email (for status updates)</label>
                                {{-- Signed-in passengers get their Google address
                                     locked in: the controller ignores anything typed
                                     here while they are signed in, so a read-only
                                     field tells the truth about where updates go. --}}
                                <input type="email" name="passenger_email" id="passenger_email" class="rate-field"
                                       placeholder="juan@gmail.com" autocomplete="email" inputmode="email"
                                       value="{{ $linkedPassenger ? auth()->user()->email : '' }}"
                                       @if ($linkedPassenger) readonly @endif>
                                @if ($linkedPassenger)
                                    <p class="rate-connect-note" style="margin-top:0.4rem;">
                                        <i class="bi bi-google" aria-hidden="true" style="color:#ea4335;"></i>
                                        <span>This comes from your Google account — status updates are sent here automatically, and your complaint also appears in your Passenger Dashboard.</span>
                                    </p>
                                @endif
                                @if (config('services.google.client_id') && config('services.google.client_secret'))
                                    <div class="rate-connect">
                                        @if ($linkedPassenger)
                                            <div class="rate-connect-done">
                                                <i class="bi bi-check-circle-fill" style="color:#059669;" aria-hidden="true"></i>
                                                <span>You are connected as <strong>{{ auth()->user()->email }}</strong>. You can see your complaints and their status in your <a href="{{ route('passenger.dashboard') }}" style="color:#0A2A5E;text-decoration:underline;font-weight:700;">Passenger Dashboard</a>.</span>
                                            </div>
                                            <a href="{{ route('login.google', ['intended' => request()->getRequestUri()]) }}"
                                               class="rate-connect-btn"
                                               id="googleSwitchBtn"
                                               title="Choose a different Google account">
                                                @include('partials.google-g', ['class' => 'h-4 w-4 shrink-0'])
                                                Switch Google account
                                                <i class="bi bi-arrow-left-right" aria-hidden="true"></i>
                                            </a>
                                        @else
                                            <a href="{{ route('login.google', ['intended' => request()->getRequestUri()]) }}" class="rate-connect-btn" id="googleConnectBtn">
                                                @include('partials.google-g', ['class' => 'h-4 w-4 shrink-0'])
                                                Continue with Google
                                                <i class="bi bi-arrow-right-circle" aria-hidden="true"></i>
                                            </a>
                                        @endif
                                    </div>
                                @endif
                                <p class="rate-connect-note" style="margin-top:0.55rem;">
                                    <i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
                                    <span><strong>No one can see your identity.</strong> The driver CANNOT see your name, email, or contact number — your details are used only by TriFair/TFRB for status updates and investigation. Just tap the Google button above so you do not have to type your email.</span>
                                </p>
                            </div>
                            <div class="rate-upload" id="uploadZone">
                                <i class="bi bi-cloud-arrow-up" aria-hidden="true"></i>
                                <div class="main-text">Upload evidence</div>
                                <div class="sub-text">Add as many photos, videos, or documents as needed (20MB each)</div>
                            </div>
                            <input type="file" name="proofs[]" id="proofInput" multiple accept="image/*,video/*,.pdf,.doc,.docx" style="display:none;">
                            <div class="rate-file-chips" id="fileChips"></div>
                            <div class="rate-note">
                                <i class="bi bi-info-circle" aria-hidden="true" style="margin-top:0.05rem;"></i>
                                <span>A TFRB Officer may contact you for additional information. You may receive an email once your complaint is reviewed or resolved.</span>
                            </div>
                        </div>

                        <button type="submit" class="rate-submit" id="submitBtn" disabled>
                            <i class="bi bi-send-fill" aria-hidden="true"></i> Submit Rating
                        </button>
                        <p class="rate-hint" id="submitHint">Tap a star above to rate</p>
                    </div>
                </section>
            </form>

    </div>
</div>

<div class="route-deviation-overlay" id="devOverlay"></div>
<div class="route-deviation" id="devWarning">
    <div class="dev-icon"><i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i></div>
    <h4>Off Route!</h4>
    <p>You seem to have deviated from the planned route. The route is being recalculated.</p>
    <button type="button" class="dev-btn" onclick="dismissDeviation()">Got it</button>
</div>
<div class="loc-overlay" id="locOverlay">
    <div class="loc-overlay-card">
        <div class="loc-overlay-icon"><i class="bi bi-geo-alt" aria-hidden="true"></i></div>
        <h4>Location Access Needed</h4>
        <p>Please enable your device location so we can track your trip route. You can enable it in your browser or device settings.</p>
        <button type="button" class="loc-overlay-btn" onclick="retryLocation()"><i class="bi bi-crosshair" aria-hidden="true"></i> Try Again</button>
        <button type="button" class="loc-overlay-skip" onclick="skipLocation()">Skip for now</button>
    </div>
</div>

<script src="{{ asset('vendor/leaflet/leaflet.js') }}"></script>
<script src="{{ asset('vendor/leaflet-routing-machine/leaflet-routing-machine.js') }}"></script>
<script src="{{ asset('vendor/leaflet-polylinedecorator/leaflet.polylineDecorator.js') }}"></script>
<script src="{{ asset('js/rate-map.js') . '?v=' . filemtime(public_path('js/rate-map.js')) }}"></script>
<script>
(function () {
    'use strict';

    var selectedRating = 0;
    var autoSubmitting = false;
    var emojis = ['', '😞', '😐', '🙂', '😊', '🤩'];
    var labels = ['', 'Not great', 'Below average', 'It was okay', 'Good ride!', 'Excellent ride!'];

    var map = null;
    var mapApi = null;
    var startMarker = null;
    var endMarker = null;
    var endLatLng = null;
    var tripAccepted = false;
    var routeCoords = [];
    var approxLine = null;
    var hasDestination = false;

    var deviationDismissed = false;
    var deviationCooldown = false;
    var lastRerouteLatLng = null;
    var lastRerouteTime = 0;
    var rerouteThreshold = 30;
    var REROUTE_MIN_MS = 15000;

    var trackingWatchId = null;
    var lastFromAccuracy = Infinity;
    var lastFromGeocodeTime = 0;
    var lastFromGeocodeLatLng = null;
    var mapLastInteracted = 0;
    var locationCancelled = false;

    var SOLANO_CENTER = (window.TripRouteMap && window.TripRouteMap.SOLANO_CENTER) || [16.5192, 121.1917];
    var serviceBounds = window.TripRouteMap && window.TripRouteMap.serviceBounds || null;

    var solanoPolygon = [
        [16.552472, 121.121654],
        [16.543768, 121.129026],
        [16.536739, 121.129461],
        [16.531032, 121.132792],
        [16.524894, 121.149681],
        [16.522823, 121.152811],
        [16.520146, 121.150737],
        [16.508909, 121.176208],
        [16.508053, 121.181800],
        [16.504280, 121.190442],
        [16.488542, 121.195675],
        [16.495760, 121.201254],
        [16.501945, 121.208924],
        [16.504151, 121.218838],
        [16.507540, 121.223125],
        [16.522704, 121.233863],
        [16.539266, 121.251053],
        [16.542216, 121.254779],
        [16.546993, 121.247680],
        [16.547453, 121.241192],
        [16.549846, 121.236793],
        [16.547856, 121.234772],
        [16.548533, 121.223974],
        [16.555185, 121.221456],
        [16.572587, 121.221670],
        [16.584263, 121.214689],
        [16.578469, 121.198574],
        [16.575769, 121.194501],
        [16.572420, 121.193566],
        [16.572751, 121.191424],
        [16.570236, 121.190585],
        [16.575077, 121.175274],
        [16.571506, 121.172424],
        [16.574153, 121.172616],
        [16.574807, 121.171308],
        [16.573239, 121.170237],
        [16.573585, 121.167889],
        [16.571416, 121.167780],
        [16.571580, 121.163451],
        [16.569220, 121.160299],
        [16.570759, 121.153814],
        [16.568406, 121.152179],
        [16.569147, 121.149812],
        [16.567544, 121.149389],
        [16.567524, 121.145220],
        [16.570332, 121.144245],
        [16.567497, 121.142170],
        [16.569379, 121.140489],
        [16.567169, 121.137273],
        [16.568301, 121.127347],
        [16.567321, 121.125514],
        [16.569330, 121.122047],
        [16.592330, 121.121929],
        [16.594535, 121.111555],
        [16.594452, 121.108061],
        [16.585512, 121.094233],
        [16.562177, 121.094763],
        [16.557363, 121.113903],
        [16.552472, 121.121654]
    ];
    var SOLANO_BUFFER_METERS = 250;

    function inSolano(latlng) {
        var pt = latlng.lat != null ? latlng : L.latLng(latlng[0], latlng[1]);
        var lat = pt.lat, lng = pt.lng;
        var inside = false;
        for (var i = 0, j = solanoPolygon.length - 1; i < solanoPolygon.length; j = i++) {
            var latI = solanoPolygon[i][0], lngI = solanoPolygon[i][1];
            var latJ = solanoPolygon[j][0], lngJ = solanoPolygon[j][1];
            if ((lngI > lng) !== (lngJ > lng) && lat < (lngJ - lngI) * (lng - lngI) / (lngJ - lngI) + latI) {
                inside = !inside;
            }
        }
        if (inside) return true;
        var a = { lat: solanoPolygon[0][0], lng: solanoPolygon[0][1] };
        for (var k = 1; k < solanoPolygon.length; k++) {
            var b = { lat: solanoPolygon[k][0], lng: solanoPolygon[k][1] };
            if (distToSegment(pt, a, b) <= SOLANO_BUFFER_METERS) return true;
            a = b;
        }
        return false;
    }

    function distToSegment(p, a, b) {
        var toRad = Math.PI / 180;
        var cosLat = Math.cos(p.lat * toRad);
        function toXY(latlng) {
            return { x: latlng.lng * toRad * cosLat, y: latlng.lat * toRad };
        }
        var A = toXY(a), B = toXY(b), P = toXY(p);
        var dx = B.x - A.x, dy = B.y - A.y;
        var len2 = dx * dx + dy * dy;
        var t = len2 === 0 ? 0 : Math.max(0, Math.min(1, ((P.x - A.x) * dx + (P.y - A.y) * dy) / len2));
        var ex = P.x - (A.x + t * dx), ey = P.y - (A.y + t * dy);
        return 6371000 * Math.sqrt(ex * ex + ey * ey);
    }

    /* ---- Map init ---- */

    function initMap() {
        try {
            mapApi = window.TripRouteMap.create('rateMap', {
                onRouteSelected: onRouteSelected,
                onRouteError: onRouteError
            });
            if (!mapApi) throw new Error('map init failed');
            map = mapApi.getMap();

            map.invalidateSize();
            setTimeout(function () { map.invalidateSize(); }, 300);

            map.on('click', function (e) {
                if (!serviceBounds.contains(e.latlng)) return;
                applyDestination(e.latlng);
                reverseGeocode(e.latlng, 'rateMapEnd');
            });

            var fallback = L.latLng(SOLANO_CENTER);
            setStartMarker(fallback);
            mapApi.setView(fallback, 15);
            reverseGeocode(fallback, 'rateMapStart');
            detectLocation();
        } catch (e) {
            mapNotAvailable();
        }
    }

    /* ---- Location detection + tracking ---- */

    function getPositionWithRetry(attempts, options) {
        return new Promise(function (resolve, reject) {
            var tried = 0;
            function attempt() {
                navigator.geolocation.getCurrentPosition(function (p) {
                    resolve(p);
                }, function (err) {
                    tried++;
                    if (tried < attempts) {
                        setTimeout(attempt, 1500);
                    } else {
                        reject(err);
                    }
                }, options);
            }
            attempt();
        });
    }

    function detectLocation() {
        if (!navigator.geolocation) {
            setFallbackLocation();
            return;
        }
        updateLocStatus('Detecting your location...');
        /* Get a quick fix first. Coarse (cell/WiFi) is near-instant and
           usually accurate enough to show on the map; we then let startTracking
           upgrade to high-accuracy GPS in the background as watchPosition fires. */
        getPositionWithRetry(2, { timeout: 6000, enableHighAccuracy: false, maximumAge: 15000 })
            .then(function (p) {
                if (locationCancelled) { return; }
                var latlng = L.latLng(p.coords.latitude, p.coords.longitude);
                document.getElementById('locOverlay').classList.remove('show');
                // Always show the real GPS position. Centering on the town center
                // while the marker sits elsewhere made the location look "wrong".
                setStartMarker(latlng);
                var acc = Math.round(p.coords.accuracy);
                var inSolanoNow = inSolano(latlng);
                var inService = !serviceBounds || serviceBounds.contains(latlng);
                mapApi.setView(latlng, 15);
                if (!inService) {
                    updateLocStatus('Location detected outside the usual area (accuracy ~' + acc + 'm). You can still set your destination on the map.', 'ok');
                } else {
                    updateLocStatus(inSolanoNow
                        ? 'Location detected! Accuracy: ~' + acc + 'm. Tracking movement.'
                        : 'Location detected outside Solano (nearby town). Tracking movement.', 'ok');
                }
                reverseGeocode(latlng, 'rateMapStart');
                startTracking();
            })
            .catch(function (err) {
                if (locationCancelled) { return; }
                if (err && err.code === 1) {
                    updateLocStatus('Location access denied. Enable location in your browser and try again.', 'error');
                    document.getElementById('locOverlay').classList.add('show');
                } else {
                    // Try once more with high accuracy before falling back to the
                    // town center, which is not the passenger's real location.
                    getPositionWithRetry(1, { timeout: 10000, enableHighAccuracy: true, maximumAge: 0 })
                        .then(function (p) {
                            if (locationCancelled) { return; }
                            var latlng = L.latLng(p.coords.latitude, p.coords.longitude);
                            document.getElementById('locOverlay').classList.remove('show');
                            setStartMarker(latlng);
                            var acc = Math.round(p.coords.accuracy);
                            mapApi.setView(latlng, 15);
                            updateLocStatus('Location detected! Accuracy: ~' + acc + 'm. Tracking movement.', 'ok');
                            reverseGeocode(latlng, 'rateMapStart');
                            startTracking();
                        })
                        .catch(function () {
                            if (locationCancelled) { return; }
                            setFallbackLocation();
                        });
                }
            });
    }

    function retryLocation() {
        locationCancelled = false;
        document.getElementById('locOverlay').classList.remove('show');
        updateLocStatus('Detecting your location...');
        detectLocation();
    }

    function skipLocation() {
        locationCancelled = true;
        document.getElementById('locOverlay').classList.remove('show');
        setFallbackLocation();
    }

    function setFallbackLocation() {
        var fallback = L.latLng(SOLANO_CENTER);
        setStartMarker(fallback);
        map.invalidateSize();
        mapApi.setView(fallback, 15);
        updateLocStatus('Using Solano center — search destination above.', 'ok');
        reverseGeocode(fallback, 'rateMapStart');
        startTracking();
    }

    function startTracking() {
        if (!navigator.geolocation || trackingWatchId !== null) return;
        /* Start with coarse accuracy so the update fires fast, then let the
           browser raise accuracy over time (GPS warms up in the background). */
        trackingWatchId = navigator.geolocation.watchPosition(function (p) {
            var latlng = L.latLng(p.coords.latitude, p.coords.longitude);
            if (!serviceBounds.contains(latlng)) return;
            var acc = p.coords.accuracy || 999;
            var now = Date.now();

            if (startMarker) {
                startMarker.setLatLng(latlng);
                followMarker(latlng);
            }

            var moved = lastFromGeocodeLatLng ? latlng.distanceTo(lastFromGeocodeLatLng) : Infinity;
            if (lastFromAccuracy === Infinity || now - lastFromGeocodeTime > 2500 || moved > 25 || acc < lastFromAccuracy) {
                if (lastFromAccuracy === Infinity || acc < lastFromAccuracy) lastFromAccuracy = acc;
                lastFromGeocodeTime = now;
                lastFromGeocodeLatLng = latlng;
                reverseGeocode(latlng, 'rateMapStart');
            }
            updateLocStatus('Tracking active. Accuracy: ~' + Math.round(acc) + 'm', 'ok');

            if (endMarker && endLatLng) {
                checkDeviation(latlng);
                maybeReroute(latlng);
            }
        }, function () {}, { enableHighAccuracy: true, maximumAge: 5000, timeout: 15000 });
    }

    function followMarker(latlng) {
        if (!map || !latlng || hasDestination) return;
        try {
            if (!map.__followBound) {
                map.__followBound = true;
                map.on('dragstart', function () { markMapInteraction(); hasDestination = false; });
                map.on('zoomstart', markMapInteraction);
                map.on('touchstart', markMapInteraction);
            }
            if (Date.now() - mapLastInteracted < 8000) return;
            var size = map.getSize();
            var inner = L.latLngBounds(
                map.containerPointToLatLng(L.point(size.x * 0.25, size.y * 0.3)),
                map.containerPointToLatLng(L.point(size.x * 0.75, size.y * 0.7))
            );
            if (!inner.contains(latlng)) {
                map.panTo(latlng, { animate: true, duration: 0.4 });
            }
        } catch (e) { /* map may be mid-transition during zoom */ }
    }

    function markMapInteraction() { mapLastInteracted = Date.now(); }

    function fitBothMarkers() {
        if (!map || !startMarker) return;
        var pts = [startMarker.getLatLng()];
        if (endMarker) { pts.push(endMarker.getLatLng()); }
        if (pts.length < 1) return;
        try {
            var b = L.latLngBounds(pts);
            if (!b.isValid()) return;
            if (b.getNorth() === b.getSouth() && b.getEast() === b.getWest()) {
                map.setView(b.getNorthWest(), 16, { animate: true, duration: 0.5 });
                return;
            }
            if (serviceBounds) {
                var clamped = b.intersect(serviceBounds);
                if (clamped && clamped.isValid()) { b = clamped; }
            }
            map.fitBounds(b.pad(0.4), { maxZoom: 16, animate: true, duration: 0.5 });
        } catch (e) { /* ignore mid-transition */ }
    }

    /* ---- Markers ---- */

    function setStartMarker(latlng) {
        var icon = window.TripRouteMap.pickupIcon();
        if (startMarker) {
            startMarker.setLatLng(latlng);
            return;
        }
        startMarker = L.marker(latlng, { icon: icon, zIndexOffset: 1000 })
            .addTo(map)
            .bindTooltip('From', { permanent: false, direction: 'top', offset: [0, -16], className: 'marker-label-from' });
    }

    function setEndMarker(latlng) {
        if (!startMarker || !map) return;
        var icon = window.TripRouteMap.dropoffIcon();
        if (endMarker) {
            endMarker.setLatLng(latlng);
            drawRoute();
            return;
        }
        endMarker = L.marker(latlng, { icon: icon })
            .addTo(map)
            .bindTooltip('To', { permanent: false, direction: 'top', offset: [0, -38], className: 'marker-label-to' });
        drawRoute();
    }

    function applyDestination(latlng) {
        endLatLng = latlng;
        hasDestination = true;
        lastRerouteLatLng = null;
        lastRerouteTime = 0;
        deviationCooldown = false;
        deviationDismissed = false;
        mapLastInteracted = Date.now();
        var ov = document.getElementById('devOverlay');
        var dw = document.getElementById('devWarning');
        if (ov) ov.classList.remove('show');
        if (dw) dw.classList.remove('show');
        setEndMarker(latlng);
        setTimeout(fitBothMarkers, 150);
        refreshSubmitAvailability();
    }

    /* ---- Route drawing ---- */

    function onRouteSelected(route) {
        if (!route || !route.coordinates || route.coordinates.length < 2) return;
        routeCoords = route.coordinates.slice();
        var distMeters = route.summary ? route.summary.totalDistance : 0;
        var durSeconds = route.summary ? route.summary.totalTime : 0;
        updateSummary(fmtDistance(distMeters) + ' · ' + fmtDuration(durSeconds));
        hideNote();
        revealStars();
    }

    function onRouteError() {
        if (!startMarker || !endMarker) return;
        // If a road route is already on screen, keep it instead of replacing
        // it with a misleading straight line (e.g. on a GPS re-route failure).
        if (routeCoords && routeCoords.length >= 2) {
            var note = document.getElementById('rateMapNote');
            if (note) {
                note.classList.remove('error');
                note.classList.add('info');
                note.hidden = false;
                note.textContent = 'Route kept as-is — the latest change could not be re-routed.';
                clearTimeout(onRouteError.__hideTimer);
                onRouteError.__hideTimer = setTimeout(function () { note.hidden = true; }, 3500);
            }
            return;
        }
        drawApproximateRoute(startMarker.getLatLng(), endMarker.getLatLng());
    }

    function drawRoute(fitView, skipTripCheck) {
        if (!startMarker || !endMarker) { clearRouteLayers(); return; }
        var start = startMarker.getLatLng();
        var end = endMarker.getLatLng();

        if (!skipTripCheck) {
            var validationError = tripValidationError(start, end);
            if (validationError) {
                tripAccepted = false;
                clearRouteLayers();
                blockRating();
                showNote(validationError, true);
                return;
            }
        }

        tripAccepted = true;
        clearRouteLayers();
        mapApi.route(start, end, fitView !== false);
    }

    function drawApproximateRoute(start, end) {
        if (!mapApi) return;
        clearRouteLayers();
        routeCoords = [start, end];
        approxLine = L.polyline([start, end], {
            color: '#0A2A5E', weight: 4, opacity: 0.5, dashArray: '4 6', interactive: false
        }).addTo(map);
        fitBothMarkers();

        var distMeters = start.distanceTo(end);
        updateSummary(fmtDistance(distMeters) + ' · — <span style="opacity:0.75;">(straight line)</span>');
        showNote('Showing approximate route', false);
        revealStars();
    }

    function clearRouteLayers() {
        routeCoords = [];
        if (approxLine && map) { map.removeLayer(approxLine); approxLine = null; }
        if (mapApi) mapApi.clearOverlays();
    }

    function tripValidationError(from, to) {
        if (!from || !to) return null;
        if (!serviceBounds.contains(from) || !serviceBounds.contains(to)) {
            return 'Too far from Solano. Only trips to/from nearby towns (~15 km) are accepted.';
        }
        if (!inSolano(from) && !inSolano(to)) {
            return 'Both From and To are outside Solano. At least one must be inside Solano.';
        }
        return null;
    }

    function checkDeviation(currentLatLng) {
        if (routeCoords.length < 2 || deviationDismissed || deviationCooldown) return;
        var minDist = Infinity;
        for (var i = 0; i < routeCoords.length - 1; i++) {
            var d = distToSegment(currentLatLng, routeCoords[i], routeCoords[i + 1]);
            if (d < minDist) minDist = d;
        }
        if (minDist > 100) {
            showDeviationWarning();
        }
    }

    function showDeviationWarning() {
        deviationCooldown = true;
        document.getElementById('devOverlay').classList.add('show');
        document.getElementById('devWarning').classList.add('show');
        if (navigator.vibrate) navigator.vibrate([200, 100, 200]);
        setTimeout(function () { deviationCooldown = false; }, 30000);
    }

    function maybeReroute(latlng) {
        var now = Date.now();
        var movedEnough = !lastRerouteLatLng || latlng.distanceTo(lastRerouteLatLng) > rerouteThreshold;
        var stale = now - lastRerouteTime > REROUTE_MIN_MS;
        if (tripAccepted && movedEnough && stale) {
            drawRoute(false, true);
            lastRerouteLatLng = latlng;
            lastRerouteTime = now;
        }
    }

    /* ---- Rating reveal / block ---- */

    function blockRating() {
        autoSubmitting = false;
        selectedRating = 0;
        document.getElementById('ratingValue').value = '';
        var sec = document.getElementById('starSection');
        if (sec) sec.style.display = 'none';
        document.querySelectorAll('.rate-star').forEach(function (b) {
            b.classList.remove('selected');
            b.setAttribute('aria-pressed', 'false');
            var icon = b.querySelector('i');
            icon.classList.remove('bi-star-fill');
            icon.classList.add('bi-star');
        });
        var fb = document.getElementById('feedbackMsg');
        if (fb) fb.innerHTML = '';
        var ef = document.getElementById('extraFields');
        if (ef) ef.classList.remove('show');
        var cb = document.getElementById('complaintBox');
        if (cb) cb.classList.remove('show');
        var ob = document.getElementById('othersBox');
        if (ob) ob.style.display = 'none';
        var sb = document.getElementById('submitBtn');
        if (sb) sb.disabled = true;
        var sh = document.getElementById('submitHint');
        if (sh) {
            sh.style.display = '';
            sh.textContent = 'Tap a star above to rate';
        }
    }

    function revealStars() {
        var sec = document.getElementById('starSection');
        if (!sec || sec.style.display === 'block') return;
        sec.style.display = 'block';
        setTimeout(function () {
            sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }, 250);
    }

    /* ---- Map-free fallback ---- */

    function mapNotAvailable() {
        // A broken map must never let a rating through without a trip, so the
        // passenger still has to fill in From and To by hand here.
        var shell = document.querySelector('.map-shell');
        if (shell) shell.style.display = 'none';
        var endInput = document.getElementById('rateMapEnd');
        if (endInput) {
            endInput.disabled = false;
            endInput.placeholder = 'Type your destination';
        }
        var startInput = document.getElementById('rateMapStart');
        if (startInput) {
            startInput.readOnly = false;
            startInput.value = '';
            startInput.placeholder = 'Where did you board?';
            startInput.addEventListener('input', refreshSubmitAvailability);
        }
        var note = document.getElementById('rateMapNote');
        if (note) {
            note.hidden = false;
            note.className = 'map-note';
            note.innerHTML = '<i class="bi bi-info-circle" aria-hidden="true"></i> The map could not load here — just type your From and To (trip) so you can rate.';
        }
        revealStars();
    }

    /* ---- Trip requirement (From/To) ----
       A rating must belong to an actual trip: the passenger has to have a
       From and a To before Submit becomes available. This mirrors the server
       validity rule (both route locations required), so a 3-5 star tap can
       never slip through as an empty, uncounted rating. */

    function startLocationReady() {
        var s = document.getElementById('rateMapStart');
        if (!s) return true;
        var v = (s.value || '').trim();
        return v !== '' && v !== 'Detecting location...' && v !== 'Your trip';
    }

    function endLocationReady() {
        var e = document.getElementById('rateMapEnd');
        var v = (e ? (e.value || '').trim() : '');
        return v !== '';
    }

    function tripReady() {
        return startLocationReady() && endLocationReady();
    }

    function complaintReady() {
        if (!selectedRating || selectedRating > 2) return true;
        var typeEl = document.getElementById('complaintType');
        if (!typeEl || !typeEl.value) return false;
        if (typeEl.value === 'Others') {
            var detailsEl = document.getElementById('complaintDetails');
            if (!detailsEl || !detailsEl.value.trim()) return false;
        }
        var mailEl = document.getElementById('passenger_email');
        if (!mailEl || !mailEl.value.trim()) return false;
        var filesEl = document.getElementById('proofInput');
        if (!filesEl || !filesEl.files || filesEl.files.length < 1) return false;
        return true;
    }

    function refreshSubmitAvailability() {
        var btn = document.getElementById('submitBtn');
        var hint = document.getElementById('submitHint');
        var tripOk = tripReady();
        var complaintOk = complaintReady();
        var ready = tripOk && complaintOk;
        if (btn) btn.disabled = !ready;
        if (hint) {
            if (selectedRating === 0) {
                hint.style.display = '';
                hint.textContent = 'Tap a star above to rate';
            } else if (!tripOk) {
                hint.style.display = '';
                hint.textContent = 'Choose your From and To (trip) first before submitting.';
            } else if (!complaintOk) {
                hint.style.display = '';
                hint.textContent = 'Complete the complaint form first — including the evidence (photo/video/file) — before submitting.';
            } else {
                hint.style.display = 'none';
            }
        }
    }

    /* ---- Status / summary / notes ---- */

    function updateLocStatus(msg, state) {
        var banner = document.getElementById('rateMapTracking');
        var el = document.getElementById('rateMapLocStatus');
        if (!banner || !el) return;
        banner.hidden = false;
        banner.className = 'tracking-banner' + (state === 'error' ? ' error' : state === 'warn' ? ' warn' : '');
        if (state === 'ok') {
            el.innerHTML = '<i class="bi bi-check-circle-fill" aria-hidden="true"></i><span>' + escHtml(msg) + '</span>';
        } else if (state === 'error') {
            el.innerHTML = '<i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i><span>' + escHtml(msg) + '</span>';
        } else {
            el.innerHTML = '<span class="dot-pulse" aria-hidden="true"></span><span>' + escHtml(msg) + '</span>';
        }
    }

    function updateSummary(text) {
        var el = document.getElementById('rateMapSummary');
        if (el) el.innerHTML = text;
    }

    function showNote(msg, isError) {
        var note = document.getElementById('rateMapNote');
        if (!note) return;
        if (!msg) {
            note.hidden = true;
            note.className = 'map-note';
            note.textContent = '';
            return;
        }
        note.hidden = false;
        note.className = 'map-note' + (isError ? ' error' : '');
        note.innerHTML = (isError
            ? '<i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i> '
            : '<i class="bi bi-info-circle" aria-hidden="true"></i> ') + escHtml(msg);
    }

    function hideNote() {
        var note = document.getElementById('rateMapNote');
        if (note) {
            note.hidden = true;
            note.className = 'map-note';
            note.textContent = '';
        }
    }

    function fmtDistance(m) {
        m = Number(m) || 0;
        return m >= 1000 ? (m / 1000).toFixed(1) + ' km' : Math.round(m) + ' m';
    }

    function fmtDuration(s) {
        s = Math.max(1, Math.round(Number(s) || 0));
        return s >= 3600
            ? Math.floor(s / 3600) + 'h ' + Math.floor((s % 3600) / 60) + 'm'
            : s >= 60
                ? Math.round(s / 60) + ' min'
                : s + ' sec';
    }

    function escHtml(s) {
        var d = document.createElement('div');
        d.textContent = s == null ? '' : String(s);
        return d.innerHTML;
    }

    /* ---- Destination search (Nominatim) ---- */

    var endInput = document.getElementById('rateMapEnd');
    var searchResults = document.getElementById('rateMapSearchResults');
    var searchTimeout = null;

    endInput.addEventListener('input', function () {
        refreshSubmitAvailability();
        var q = this.value.trim();
        if (q.length < 1) { searchResults.innerHTML = ''; return; }
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(function () { forwardGeocode(q); }, 200);
    });

    endInput.addEventListener('focus', function () {
        if (searchResults.children.length > 0) searchResults.style.display = 'block';
    });

    document.addEventListener('click', function (e) {
        if (!e.target.closest('.route-body')) searchResults.innerHTML = '';
    });

    function forwardGeocode(query) {

        // Pad the strict service box by ~0.003° (~300 m) for search results
        // only. Nominatim often returns coordinates a few dozen metres past
        // the polygon edge, so this keeps real places near Solano from being
        // wrongly rejected as "No matching place".
        var searchArea = serviceBounds.pad(0.003);

        function fetchResults(q) {
            return fetch('/geocode/search?q=' + encodeURIComponent(q)).then(function (r) { return r.json(); });
        }

        function render(results) {
            searchResults.innerHTML = '';
            if (!results || results.length === 0) {
                showNoMatch();
                return;
            }

            // Only destinations inside the Solano service area are accepted,
            // so show those — never unrelated far-away places.
            var inside = [];
            results.forEach(function (item) {
                var latlng = L.latLng(parseFloat(item.lat), parseFloat(item.lon));
                if (!latlng.lat || !latlng.lng || isNaN(latlng.lat) || isNaN(latlng.lng)) return;
                if (searchArea.contains(latlng)) inside.push({ item: item, latlng: latlng });
            });

            if (inside.length === 0) {
                showNoMatch();
                return;
            }

            inside.slice(0, 5).forEach(function (e) {
                var item = e.item, latlng = e.latlng;

                var div = document.createElement('div');
                div.className = 'search-item';
                div.textContent = trimAddress(item.display_name);
                div.setAttribute('data-lat', item.lat);
                div.setAttribute('data-lon', item.lon);
                div.addEventListener('click', function () {
                    endInput.value = this.textContent;
                    searchResults.innerHTML = '';
                    applyDestination(latlng);
                });
                searchResults.appendChild(div);
            });
        }

        function showNoMatch() {
            searchResults.innerHTML = '<div class="search-item search-empty">No matching place found near Solano.</div>';
        }

        function hasInside(results) {
            if (!results || results.length === 0) return false;
            return results.some(function (item) {
                var ll = L.latLng(parseFloat(item.lat), parseFloat(item.lon));
                return ll.lat && ll.lng && !isNaN(ll.lat) && !isNaN(ll.lng) && searchArea.contains(ll);
            });
        }

        fetchResults(query)
            .then(function (results) {
                if (hasInside(results)) {
                    render(results);
                    return;
                }
                return fetchResults(query + ', Nueva Vizcaya').then(render);
            }).catch(function () { searchResults.innerHTML = ''; });
    }

    function reverseGeocode(latlng, inputId) {
        var timer = setTimeout(function () { fallbackName(inputId); refreshSubmitAvailability(); }, 6000);
        fetch('/geocode/reverse?lat=' + latlng.lat + '&lng=' + latlng.lng)
            .then(function (r) { return r.json(); })
            .then(function (d) {
                clearTimeout(timer);
                if (d.display_name) {
                    document.getElementById(inputId).value = trimAddress(d.display_name);
                } else {
                    fallbackName(inputId);
                }
                refreshSubmitAvailability();
            }).catch(function () {
                clearTimeout(timer);
                fallbackName(inputId);
                refreshSubmitAvailability();
            });
    }

    function fallbackName(inputId) {
        var el = document.getElementById(inputId);
        if (!el || (el.value && el.value !== 'Detecting location...')) return;
        el.value = 'Current location, Solano';
        refreshSubmitAvailability();
    }

    function trimAddress(addr) {
        var skip = ['philippines', 'cagayan valley', 'region ii', 'luzon', 'valle de cagayan', 'isabela', 'northern luzon'];
        var parts = addr.split(',').map(function (s) { return s.trim(); }).filter(function (s) {
            if (!s) return false;
            if (/^\d{4}$/.test(s)) return false;
            if (skip.indexOf(s.toLowerCase()) !== -1) return false;
            return true;
        });
        return parts.slice(0, 5).join(', ');
    }

    /* ---- Stars ---- */

    document.querySelectorAll('.rate-star').forEach(function (btn) {
        btn.addEventListener('click', function () {
            applyStar(parseInt(this.getAttribute('data-value'), 10));
            document.getElementById('starSection').scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    });

    /* ---- Complaint "Others" ---- */

    var complaintType = document.getElementById('complaintType');
    if (complaintType) {
        complaintType.addEventListener('change', function () {
            document.getElementById('othersBox').style.display = (this.value === 'Others') ? 'block' : 'none';
            refreshSubmitAvailability();
        });
    }
    var complaintDetails = document.getElementById('complaintDetails');
    if (complaintDetails) {
        complaintDetails.addEventListener('input', refreshSubmitAvailability);
    }
    var emailInput = document.getElementById('passenger_email');
    if (emailInput) {
        emailInput.addEventListener('input', refreshSubmitAvailability);
    }

    /* ---- Draft persistence across the Google sign-in ----
       Signing in with Google reloads the page, which would wipe the
       partially-filled complaint form. Save it to localStorage before we
       leave, and restore it when we come back so the passenger can just
       press Submit and land on their complaint status list. */

    function applyStar(rating) {
        selectedRating = rating;
        document.getElementById('ratingValue').value = selectedRating;

        document.querySelectorAll('.rate-star').forEach(function (b, i) {
            var on = i < selectedRating;
            b.classList.toggle('selected', on);
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
            var icon = b.querySelector('i');
            icon.classList.toggle('bi-star-fill', on);
            icon.classList.toggle('bi-star', !on);
        });

        document.getElementById('feedbackMsg').innerHTML =
            '<span class="emoji">' + emojis[selectedRating] + '</span> ' + labels[selectedRating];

        refreshSubmitAvailability();

        var cb = document.getElementById('complaintBox');
        if (selectedRating <= 2) {
            cb.classList.add('show');
            document.getElementById('submitBtn').innerHTML = '<i class="bi bi-send-fill" aria-hidden="true"></i> Submit Rating';
            setTimeout(function () {
                cb.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }, 200);
        } else {
            cb.classList.remove('show');
            document.getElementById('submitBtn').innerHTML = '<i class="bi bi-send-fill" aria-hidden="true"></i> Submit Rating';
        }

        if (navigator.vibrate) navigator.vibrate(15);
    }

    var rateDraftKey = 'trifairRateDraft:' + window.location.pathname;

    function saveRateDraft() {
        var val = function (id) {
            var el = document.getElementById(id);
            return (el && el.value != null) ? el.value : '';
        };
        var draft = {
            rating: selectedRating,
            complaint_type: val('complaintType'),
            complaint_details: val('complaintDetails'),
            passenger_name: val('passenger_name'),
            passenger_contact: val('passenger_contact'),
            passenger_email: val('passenger_email'),
            start_location: val('rateMapStart'),
            end_location: val('rateMapEnd'),
            saved_at: Date.now()
        };
        try { localStorage.setItem(rateDraftKey, JSON.stringify(draft)); } catch (e) {}
    }

    function restoreRateDraft() {
        var raw;
        try { raw = localStorage.getItem(rateDraftKey); } catch (e) { return; }
        if (!raw) return;
        var draft;
        try { draft = JSON.parse(raw); } catch (e) { return; }
        if (!draft || typeof draft !== 'object') return;
        // Do not restore an old complaint when the passenger returns days
        // later. Keep the draft during the Google round-trip, then expire it.
        if (draft.saved_at && Date.now() - draft.saved_at > 30 * 60 * 1000) {
            try { localStorage.removeItem(rateDraftKey); } catch (e) {}
            return;
        }

        if (draft.rating && draft.rating >= 1 && draft.rating <= 5) {
            applyStar(parseInt(draft.rating, 10));
        }
        if (draft.complaint_type) {
            complaintType.value = draft.complaint_type;
            document.getElementById('othersBox').style.display = (draft.complaint_type === 'Others') ? 'block' : 'none';
        }
        ['complaintDetails', 'passenger_name', 'passenger_contact', 'rateMapStart', 'rateMapEnd']
            .forEach(function (id) {
                var el = document.getElementById(id);
                if (el && typeof draft[id] === 'string' && draft[id]) el.value = draft[id];
            });

        // The signed-in Google address always wins over whatever was typed
        // before the round-trip: the field is read-only while connected and the
        // server bills updates to the account address, not the typed one.
        var emailEl = document.getElementById('passenger_email');
        if (emailEl && !emailEl.value && typeof draft.passenger_email === 'string' && draft.passenger_email) {
            emailEl.value = draft.passenger_email;
        }

        refreshSubmitAvailability();
    }

    var connectBtn = document.getElementById('googleConnectBtn');
    if (connectBtn) {
        connectBtn.addEventListener('click', function () {
            saveRateDraft();
        });
    }
    var switchBtn = document.getElementById('googleSwitchBtn');
    if (switchBtn) {
        switchBtn.addEventListener('click', function () {
            saveRateDraft();
        });
    }

    restoreRateDraft();

    /* ---- File upload ---- */

    var uploadZone = document.getElementById('uploadZone');
    if (uploadZone) {
        uploadZone.addEventListener('click', function () {
            document.getElementById('proofInput').click();
        });
    }
    var proofInput = document.getElementById('proofInput');
    if (proofInput) {
        proofInput.addEventListener('change', function () {
            var chips = document.getElementById('fileChips');
            var files = [];
            var fl = this.files;
            for (var fi = 0; fi < fl.length; fi++) { files.push(fl[fi]); }
            var MAX_FILES = 20;
            var MAX_SIZE = 20 * 1024 * 1024;
            var oversized = files.filter(function (f) { return f.size > MAX_SIZE; });

            chips.innerHTML = '';
            if (files.length > MAX_FILES) {
                chips.innerHTML = '<span class="rate-file-chip" style="background:#fef2f2;color:#dc2626;"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> Up to 20 files can be attached — ' + files.length + ' selected</span>';
                this.value = '';
                refreshSubmitAvailability();
                return;
            }
            if (oversized.length > 0) {
                chips.innerHTML = '<span class="rate-file-chip" style="background:#fef2f2;color:#dc2626;"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> "' + escHtml(oversized[0].name) + '" is over 20MB</span>';
                this.value = '';
                refreshSubmitAvailability();
                return;
            }
            files.forEach(function (f) {
                chips.innerHTML += '<span class="rate-file-chip"><i class="bi bi-file-earmark" aria-hidden="true"></i> ' + escHtml(f.name) + '</span>';
            });
            refreshSubmitAvailability();
        });
    }

    /* ---- Global dismiss ---- */

    window.dismissDeviation = function () {
        document.getElementById('devOverlay').classList.remove('show');
        document.getElementById('devWarning').classList.remove('show');
        deviationDismissed = false;
    };
    window.retryLocation = retryLocation;
    window.skipLocation = skipLocation;

    /* ---- Double-submit guard ----
       Tap on Submit twice quickly (or slow-device retries) must not create
       two ratings. Once the first submit fires, the button is locked and
       further submits are ignored. */
    var rateFormEl = document.getElementById('rateForm');
    if (rateFormEl) {
        rateFormEl.addEventListener('submit', function (e) {
            if (autoSubmitting) {
                e.preventDefault();
                return false;
            }
            if (!selectedRating || !tripReady() || !complaintReady()) {
                e.preventDefault();
                var hint = document.getElementById('submitHint');
                if (hint) {
                    hint.style.display = '';
                    hint.textContent = !selectedRating
                        ? 'Tap a star above to rate'
                        : !tripReady()
                            ? 'Choose your From and To (trip) first before submitting.'
                            : 'Complete the complaint form first — including the evidence (photo/video/file) — before submitting.';
                }
                var tripCard = document.querySelector('.rate-card.trip-card');
                if (tripCard && tripCard.scrollIntoView) {
                    tripCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
                return false;
            }
            autoSubmitting = true;
            try { localStorage.removeItem(rateDraftKey); } catch (e) {}
            var btn = document.getElementById('submitBtn');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="bi bi-hourglass-split" aria-hidden="true"></i> Submitting...';
            }
        });
    }

    /* ---- Session keepalive (prevents 419 on long-open form) ----
       The complaint form can sit open while the map/GPS warms up. Ping a
       lightweight endpoint every minute so the session (and its CSRF token)
       does not expire into a 419 before the passenger presses Submit. */
    setInterval(function () {
        fetch('/rate/keepalive', { method: 'GET', credentials: 'same-origin' }).catch(function () {});
    }, 60000);

    setTimeout(function () { initMap(); }, 50);

    // Watchdog: if the Leaflet/map bundle never registered (blocked CDN, very
    // old webview), make sure the passenger can still rate instead of waiting
    // on a map that will never appear.
    setTimeout(function () {
        if (!window.TripRouteMap || !window.L) {
            mapNotAvailable();
        } else if (map && typeof map.invalidateSize === 'function') {
            map.invalidateSize();
        }
    }, 4500);
})();
</script>

</body>
</html>
