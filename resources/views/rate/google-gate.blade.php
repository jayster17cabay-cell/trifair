<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Sign in to Rate - TriFair</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="{{ asset('css/tailwind.css') }}">
    <style>
        :root {
            --safe-bottom: env(safe-area-inset-bottom, 0px);
        }
        body {
            background:
                radial-gradient(900px 480px at 50% -10%, rgba(15,42,74,0.12) 0%, transparent 62%),
                radial-gradient(620px 380px at 100% 105%, rgba(245,179,1,0.10) 0%, transparent 60%),
                #f8fafc;
            background-attachment: fixed;
            min-height: 100vh;
            min-height: 100dvh;
            -webkit-font-smoothing: antialiased;
        }
        .gate-wrap {
            max-width: 480px;
            margin: 0 auto;
            padding: 0.75rem 1rem calc(var(--safe-bottom, 0px) + 2rem);
        }
        .gate-hero {
            text-align: center;
            padding: 1.1rem 0.5rem 1.25rem;
            animation: gateIn 0.45s ease both;
        }
        @keyframes gateIn {
            from { opacity: 0; transform: translateY(12px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .gate-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.32rem 0.8rem;
            border-radius: 999px;
            background: rgba(245, 179, 1, 0.14);
            border: 1px solid rgba(245, 179, 1, 0.32);
            color: #92610a;
            font-size: 0.68rem;
            font-weight: 800;
            letter-spacing: 0.07em;
            text-transform: uppercase;
        }
        .gate-visual {
            width: 78px;
            height: 78px;
            border-radius: 24px;
            margin: 1.1rem auto 0.85rem;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 2rem;
            background: linear-gradient(135deg, #123a6d, #0A2A5E);
            box-shadow: 0 14px 32px rgba(10, 42, 94, 0.28);
        }
        .gate-visual i { transform: rotate(-6deg); }
        .gate-title {
            font-size: 1.5rem;
            font-weight: 900;
            line-height: 1.2;
            color: #0f172a;
            margin: 0 0 0.5rem;
        }
        .gate-lead {
            font-size: 0.88rem;
            line-height: 1.6;
            color: #64748b;
            max-width: 340px;
            margin: 0 auto;
        }
        .gate-card {
            background: #fff;
            border: 1px solid rgba(15, 23, 42, 0.07);
            border-radius: 20px;
            padding: 1.2rem;
            box-shadow: 0 18px 45px rgba(15, 42, 74, 0.10);
            animation: gateIn 0.55s ease both;
        }
        .gate-driver { text-align: center; }
        .gate-driver-caption {
            margin-top: 0.55rem;
            font-size: 0.78rem;
            font-weight: 600;
            color: #94a3b8;
        }
        .gate-steps {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.5rem;
            margin: 1.2rem 0;
        }
        .gate-step {
            border: 1px solid #e2e8f0;
            background: #f8fafc;
            border-radius: 12px;
            padding: 0.7rem 0.35rem 0.6rem;
            text-align: center;
        }
        .gate-step-num {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 22px;
            height: 22px;
            border-radius: 50%;
            background: #0A2A5E;
            color: #fff;
            font-size: 0.68rem;
            font-weight: 800;
            margin-bottom: 0.4rem;
        }
        .gate-step-title {
            display: block;
            font-size: 0.72rem;
            font-weight: 800;
            color: #1e293b;
            line-height: 1.25;
        }
        .gate-step-note {
            display: block;
            margin-top: 0.15rem;
            font-size: 0.64rem;
            color: #94a3b8;
            line-height: 1.3;
        }
        .gate-google {
            display: flex;
            align-items: center;
            gap: 0.7rem;
            width: 100%;
            padding: 0.85rem 0.95rem;
            border: 1px solid #dbe3ee;
            border-radius: 13px;
            background: #fff;
            color: #1f2937;
            font-size: 0.9rem;
            font-weight: 800;
            font-family: inherit;
            text-decoration: none;
            cursor: pointer;
            transition: border-color 0.2s, box-shadow 0.2s, transform 0.15s;
        }
        .gate-google:hover {
            border-color: #0A2A5E;
            box-shadow: 0 0 0 4px rgba(10, 42, 94, 0.09);
            transform: translateY(-1px);
        }
        .gate-google:active { transform: scale(0.985); }
        .gate-google span { flex: 1; text-align: left; }
        .gate-google > i { color: #0A2A5E; font-size: 1rem; }
        .gate-unavailable {
            margin: 0;
            padding: 0.85rem;
            border-radius: 12px;
            background: #fef2f2;
            color: #b91c1c;
            font-size: 0.82rem;
            font-weight: 700;
            text-align: center;
        }
        .gate-alert {
            display: flex;
            align-items: flex-start;
            gap: 0.55rem;
            margin: 0 0 1rem;
            padding: 0.8rem 0.9rem;
            border-radius: 12px;
            background: #fef2f2;
            border: 1px solid rgba(185, 28, 28, 0.18);
            color: #991b1b;
            font-size: 0.79rem;
            font-weight: 600;
            line-height: 1.5;
        }
        .gate-alert > i { margin-top: 0.1rem; font-size: 0.95rem; }
        .gate-alert p { margin: 0; }
        .gate-alert p + p { margin-top: 0.35rem; }
        .gate-alert-success {
            background: #ecfdf5;
            border-color: rgba(5, 150, 105, 0.18);
            color: #065f46;
        }
        .gate-privacy {
            display: flex;
            align-items: flex-start;
            gap: 0.5rem;
            margin-top: 1rem;
            padding: 0.75rem 0.85rem;
            border-radius: 12px;
            background: #ecfdf5;
            border: 1px solid rgba(5, 150, 105, 0.18);
            color: #065f46;
            font-size: 0.76rem;
            line-height: 1.5;
        }
        .gate-privacy i { margin-top: 0.1rem; font-size: 0.9rem; }
        .gate-foot {
            margin-top: 0.9rem;
            text-align: center;
            font-size: 0.7rem;
            color: #94a3b8;
            line-height: 1.5;
        }
        @media (max-width: 380px) {
            .gate-step-note { display: none; }
            .gate-steps { gap: 0.35rem; }
        }
    </style>
</head>
<body>
<noscript>
    <div class="rate-alert" style="margin:1rem auto;max-width:480px;">
        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
        <div><strong>JavaScript is disabled.</strong> Please enable JavaScript to continue with Google sign-in and rating.</div>
    </div>
</noscript>

@include('partials.rate.rating-page-header')

<div class="gate-wrap">
    <div class="gate-hero">
        <span class="gate-badge"><i class="bi bi-shield-check" aria-hidden="true"></i> Secure passenger sign-in</span>
        <div class="gate-visual" aria-hidden="true"><i class="bi bi-qr-code-scan"></i></div>
        <h1 class="gate-title">Sign in to rate your ride</h1>
        <p class="gate-lead">One quick Google sign-in keeps your rating under your account so you can follow its status in your Passenger Dashboard.</p>
    </div>

    <div class="gate-card">
        <div class="gate-driver">
            @include('partials.rate.driver-info-pill', ['driverName' => $operator->user->name ?? 'Driver'])
            <p class="gate-driver-caption">You scanned this driver's QR code</p>
        </div>

        @if (session('status'))
            <div class="gate-alert gate-alert-success" role="status">
                <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                <p>{{ session('status') }}</p>
            </div>
        @endif

        {{-- A failed Google round-trip comes back here with a flashed error.
             Without this block the passenger silently landed on the same gate
             and had no idea whether Google worked. --}}
        @if ($errors->any())
            <div class="gate-alert" role="alert">
                <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                <div>
                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="gate-steps" aria-label="How it works">
            <div class="gate-step">
                <span class="gate-step-num">1</span>
                <span class="gate-step-title">Sign in</span>
                <span class="gate-step-note">Your Google account</span>
            </div>
            <div class="gate-step">
                <span class="gate-step-num">2</span>
                <span class="gate-step-title">Rate your trip</span>
                <span class="gate-step-note">Stars, route, proof</span>
            </div>
            <div class="gate-step">
                <span class="gate-step-num">3</span>
                <span class="gate-step-title">Track status</span>
                <span class="gate-step-note">In your dashboard</span>
            </div>
        </div>

        @if (config('services.google.client_id') && config('services.google.client_secret'))
            <a href="{{ route('login.google', ['intended' => $intended]) }}" class="gate-google" id="googleGateBtn">
                @include('partials.google-g', ['class' => 'h-5 w-5 shrink-0'])
                <span>Continue with Google</span>
                <i class="bi bi-arrow-right-circle" aria-hidden="true"></i>
            </a>
        @else
            <p class="gate-unavailable"><i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i> Google sign-in is temporarily unavailable. Please try again later.</p>
        @endif

        <div class="gate-privacy">
            <i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
            <span><strong>No one can see your identity.</strong> The driver cannot see your name, email, or contact number — your details are used only by TriFair/TFRB for status updates and investigation.</span>
        </div>

        <p class="gate-foot">After signing in you'll return here automatically to finish rating.</p>
    </div>
</div>
</body>
</html>
