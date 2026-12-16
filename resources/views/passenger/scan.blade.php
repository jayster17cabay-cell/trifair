<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Scan QR Code - TriFair</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="{{ asset('css/tailwind.css') }}">
</head>
<body class="bg-slate-50 text-slate-800 antialiased">
    <header class="bg-navy-600 text-white">
        <div class="mx-auto flex max-w-3xl items-center justify-between px-4 py-3 sm:px-6">
            <div class="flex items-center gap-2 text-lg font-bold">Tri<span class="text-gold">Fair</span><span class="rounded bg-white/15 px-2 py-0.5 text-[0.65rem] font-semibold uppercase tracking-widest">Passenger</span></div>
            <a href="{{ route('passenger.dashboard') }}" class="rounded-lg bg-white/10 px-3 py-1.5 text-xs font-semibold hover:bg-white/20"><i class="bi bi-arrow-left mr-1"></i>Dashboard</a>
        </div>
    </header>

    <main class="mx-auto max-w-2xl px-4 py-6 sm:px-6 sm:py-10">
        <div class="mb-5">
            <p class="text-xs font-bold uppercase tracking-widest text-slate-400">Passenger tool</p>
            <h1 class="mt-1 text-xl font-extrabold text-slate-900 sm:text-2xl">Scan operator QR code</h1>
            <p class="mt-1 text-sm text-slate-500">Point your camera at the operator's TriFair QR code. You will be taken to that operator's rating page.</p>
        </div>

        <div class="tw-card p-4 sm:p-5">
            <div id="scanStatus" class="tw-alert tw-alert-info mb-4">
                <i class="bi bi-camera-video tw-alert-icon"></i>
                <span id="scanStatusText">Starting camera...</span>
            </div>

            <div class="relative overflow-hidden rounded-2xl border border-slate-200 bg-slate-900">
                <video id="scanVideo" class="aspect-[4/3] w-full object-cover" autoplay playsinline muted></video>
                <canvas id="scanCanvas" class="hidden"></canvas>
                <div class="pointer-events-none absolute inset-0 flex items-center justify-center">
                    <div class="h-48 w-48 rounded-2xl border-2 border-white/80 shadow-[0_0_0_9999px_rgba(15,23,42,0.35)] sm:h-56 sm:w-56"></div>
                </div>
            </div>

            <div class="mt-4 flex flex-wrap gap-2">
                <button type="button" id="scanStart" class="tw-btn tw-btn-sm tw-btn-navy"><i class="bi bi-camera-video"></i> Start camera</button>
                <button type="button" id="scanStop" class="tw-btn tw-btn-sm tw-btn-outline" disabled><i class="bi bi-stop-circle"></i> Stop</button>
            </div>

            <div class="mt-5 border-t border-slate-100 pt-4">
                <label for="manualQr" class="tw-label">Or paste QR code/link</label>
                <p class="mb-2 text-xs text-slate-500">If camera access is unavailable, paste the QR link or code value.</p>
                <div class="flex flex-col gap-2 sm:flex-row">
                    <input id="manualQr" type="text" class="tw-input flex-1" placeholder="https://.../rate/... or QR code value">
                    <button type="button" id="manualGo" class="tw-btn tw-btn-sm tw-btn-navy"><i class="bi bi-arrow-right-circle"></i> Open</button>
                </div>
                <p id="manualError" class="mt-2 hidden text-xs font-medium text-red-600"></p>
            </div>
        </div>

        <p class="mt-4 text-xs leading-relaxed text-slate-400">
            Camera is used only to read the QR code in your browser. If you deny permission, you can still paste the QR link/code above.
        </p>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.min.js"></script>
    <script>
    (function () {
        var video = document.getElementById('scanVideo');
        var canvas = document.getElementById('scanCanvas');
        var ctx = canvas.getContext('2d', { willReadFrequently: true });
        var status = document.getElementById('scanStatus');
        var statusText = document.getElementById('scanStatusText');
        var startBtn = document.getElementById('scanStart');
        var stopBtn = document.getElementById('scanStop');
        var manual = document.getElementById('manualQr');
        var manualGo = document.getElementById('manualGo');
        var manualError = document.getElementById('manualError');
        var stream = null;
        var timer = null;
        var busy = false;
        var lastValue = '';

        function setStatus(type, message) {
            status.className = 'tw-alert mb-4 ' + (type === 'error' ? 'tw-alert-danger' : (type === 'success' ? 'tw-alert-success' : 'tw-alert-info'));
            statusText.textContent = message;
        }

        function showManualError(message) {
            manualError.textContent = message;
            manualError.classList.toggle('hidden', !message);
        }

        function extractRatePath(raw) {
            var value = String(raw || '').trim();
            if (!value) return null;
            try {
                var url = new URL(value, window.location.origin);
                if (url.origin !== window.location.origin) return null;
                var match = url.pathname.match(/^\/rate\/([^\/?#]+)(?:\/toda\/([^\/?#]+))?\/?$/);
                if (match) return url.pathname;
                return null;
            } catch (e) {
                // not a URL, maybe raw code
            }
            if (/^[A-Za-z0-9\-]{10,128}$/.test(value)) {
                return '/rate/' + encodeURIComponent(value);
            }
            return null;
        }

        function handleValue(raw) {
            var path = extractRatePath(raw);
            if (!path) {
                setStatus('error', 'Invalid QR code. Please scan a valid TriFair operator QR code.');
                showManualError('Invalid QR code or link. Use a TriFair operator QR code.');
                busy = false;
                return;
            }
            showManualError('');
            setStatus('success', 'QR code detected. Opening rating page...');
            stopCamera();
            window.location.assign(path);
        }

        function scanFrame() {
            if (!stream || busy || !video.videoWidth) return;
            canvas.width = video.videoWidth;
            canvas.height = video.videoHeight;
            ctx.drawImage(video, 0, 0, canvas.width, canvas.height);

            if ('BarcodeDetector' in window) {
                var detector = new BarcodeDetector({ formats: ['qr_code'] });
                detector.detect(canvas).then(function (codes) {
                    if (busy || !codes || !codes.length || !codes[0].rawValue) return;
                    var value = String(codes[0].rawValue).trim();
                    if (!value || value === lastValue) return;
                    lastValue = value;
                    busy = true;
                    handleValue(value);
                }).catch(function () {
                    // fall back to jsQR below on next frame
                });
            }

            if (window.jsQR) {
                var image = ctx.getImageData(0, 0, canvas.width, canvas.height);
                var code = window.jsQR(image.data, image.width, image.height, { inversionAttempts: 'dontInvert' });
                if (code && code.data && !busy) {
                    var value = String(code.data).trim();
                    if (value && value !== lastValue) {
                        lastValue = value;
                        busy = true;
                        handleValue(value);
                    }
                }
            }
        }

        async function startCamera() {
            showManualError('');
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                setStatus('error', 'Camera is not available in this browser. Paste the QR link/code below instead.');
                return;
            }
            try {
                stopCamera();
                setStatus('info', 'Requesting camera permission...');
                stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
                video.srcObject = stream;
                await video.play();
                startBtn.disabled = true;
                stopBtn.disabled = false;
                busy = false;
                lastValue = '';
                setStatus('info', 'Camera ready. Point it at the operator QR code.');
                timer = setInterval(scanFrame, 250);
            } catch (e) {
                var msg = 'Camera permission was denied or unavailable.';
                if (e && e.name === 'NotAllowedError') msg = 'Camera permission was denied. You can allow camera access in browser settings, or paste the QR link/code below.';
                if (e && e.name === 'NotFoundError') msg = 'No camera was found on this device. Paste the QR link/code below instead.';
                setStatus('error', msg);
                stopCamera();
            }
        }

        function stopCamera() {
            if (timer) { clearInterval(timer); timer = null; }
            if (stream) {
                stream.getTracks().forEach(function (t) { t.stop(); });
                stream = null;
            }
            video.srcObject = null;
            startBtn.disabled = false;
            stopBtn.disabled = true;
        }

        startBtn.addEventListener('click', startCamera);
        stopBtn.addEventListener('click', function () { stopCamera(); setStatus('info', 'Camera stopped.'); });
        manualGo.addEventListener('click', function () { handleValue(manual.value); });
        manual.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); handleValue(manual.value); } });

        startCamera();
        window.addEventListener('beforeunload', stopCamera);
    })();
    </script>
</body>
</html>
