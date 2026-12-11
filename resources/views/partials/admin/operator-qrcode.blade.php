{{-- Shared operator QR code page body. Requires: $routePrefix, $operator, $url --}}

<style>
    .qr-print-area { display: none; }

    @media print {
        /* Browser print (Ctrl/Cmd+P or the Print QR Code button's output):
           print ONLY the QR code + operator identification, nothing else. */
        nav.tw-topbar { display: none !important; }
        aside { display: none !important; }
        #sidebarOverlay { display: none !important; }
        main > *:not(#qrPrintArea) { display: none !important; }

        html, body { height: auto !important; min-height: 0 !important; background: #fff !important; }
        body * { color-scheme: light; }

        #qrPrintArea {
            display: flex !important;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            box-sizing: border-box;
            width: 100% !important;
            max-width: none !important;
            min-height: 80vh;
            margin: 0 !important;
            padding: 12mm !important;
            border: 0 !important;
            box-shadow: none !important;
            background: #fff !important;
            color: #000 !important;
            text-align: center;
            page-break-inside: avoid;
        }

        #qrPrintArea h1 {
            margin: 0 0 4px;
            font-size: 22px;
            line-height: 1.25;
            font-weight: 800;
        }

        #qrPrintArea .qr-print-meta {
            margin: 0 0 12px;
            font-size: 13px;
            color: #333 !important;
        }

        #qrPrintArea img {
            width: 300px;
            height: 300px;
            max-width: 80vw;
            max-height: 80vw;
            margin: 12px auto;
            display: block;
        }
    }
</style>

<div id="qrPrintArea" class="qr-print-area" aria-hidden="true">
    <h1>{{ $operator->user->name }}</h1>
    @if ($operator->plate_number)
        <p class="qr-print-meta">Plate number: {{ $operator->plate_number }}</p>
    @endif
    <img src="https://api.qrserver.com/v1/create-qr-code/?size=600x600&data={{ urlencode($url) }}"
         alt="QR Code for {{ $operator->user->name }}">
</div>

<div class="tw-page-head">
    <div>
        <h1 class="tw-page-title"><i class="bi bi-qr-code mr-2 text-gold"></i>QR Code</h1>
        <p class="tw-page-sub">{{ $operator->user->name }}</p>
    </div>
    <a href="{{ route($routePrefix . '.operators') }}" class="tw-btn tw-btn-outline">
        <i class="bi bi-arrow-left"></i>Back
    </a>
</div>

<div class="mx-auto max-w-lg">
    <div class="tw-card overflow-hidden">
        <div class="bg-gradient-to-br from-navy-600 to-navy-500 px-6 py-6 text-center text-white">
            <div class="mx-auto mb-2 flex h-14 w-14 items-center justify-center rounded-2xl bg-gold/15 text-2xl text-gold">
                <i class="bi bi-person"></i>
            </div>
            <h3 id="qrPrintName" class="text-lg font-bold">{{ $operator->user->name }}</h3>
            <div id="qrPrintPlate" class="mt-0.5 text-sm text-slate-300">
                {{ $operator->plate_number ?: '—' }}
            </div>
        </div>
        <div class="px-6 py-8 text-center">
            <div class="mb-4 inline-block rounded-2xl border-2 border-slate-100 bg-white p-5">
                <img id="qrPrintImage"
                     src="https://api.qrserver.com/v1/create-qr-code/?size=300x300&data={{ urlencode($url) }}"
                     alt="QR Code for {{ $operator->user->name }}"
                     style="width: 200px; height: 200px; display: block;">
            </div>
            <p class="mb-4 text-sm text-slate-500">Passengers scan this QR code to rate the operator</p>
            <button type="button" class="tw-btn tw-btn-gold px-5" onclick="printQrCode()">
                <i class="bi bi-printer"></i>Print QR Code
            </button>
        </div>
        <div class="border-t border-slate-100 bg-slate-50 px-6 py-3 text-center text-sm text-slate-500">
            <i class="bi bi-info-circle mr-1"></i>Display this QR code on the operator's motorcycle
        </div>
    </div>
</div>

<script>
/* Print ONLY the QR code + operator identification, on a clean minimal page —
   not the whole admin screen. Rendered in a fresh print window. */
function printQrCode() {
    var qrImage = document.getElementById('qrPrintImage');
    if (!qrImage || !qrImage.src) { return; }

    var nameEl = document.getElementById('qrPrintName');
    var plateEl = document.getElementById('qrPrintPlate');

    var operatorName = nameEl ? (nameEl.textContent || '').trim() : '';
    var rawPlate = plateEl ? (plateEl.textContent || '').trim() : '';
    var plateNumber = (rawPlate && rawPlate !== '—' && rawPlate !== '-') ? rawPlate : '';

    var printWindow = window.open('', '_blank');
    if (!printWindow) {
        window.alert('Please allow pop-ups to print only the QR code.');
        return;
    }

    var doc = printWindow.document;
    doc.open();
    doc.write([
        '<!DOCTYPE html>',
        '<html>',
        '<head>',
        '<meta charset="UTF-8">',
        '<meta name="viewport" content="width=device-width, initial-scale=1.0">',
        '<title>QR Code</title>',
        '<style>',
        '@page { size: auto; margin: 12mm; }',
        '* { box-sizing: border-box; }',
        'html, body { margin: 0; padding: 0; background: #fff; color: #000; font-family: Arial, Helvetica, sans-serif; }',
        '.qr-print { width: 100%; min-height: 100vh; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 0; }',
        '.qr-print h1 { font-size: 22px; line-height: 1.25; margin: 0 0 4px; font-weight: 800; }',
        '.qr-print .qr-print-meta { font-size: 13px; color: #333; margin: 0 0 12px; }',
        '.qr-print img { width: 300px; height: 300px; max-width: 80vw; max-height: 80vw; margin: 12px auto; display: block; }',
        '@media print { .qr-print { min-height: auto; } html, body { min-height: auto; } }',
        '</style>',
        '</head>',
        '<body>',
        '<div class="qr-print">',
        '<h1 id="qrPrintTitle"></h1>',
        '<div id="qrPrintMeta" class="qr-print-meta"></div>',
        '<img id="qrPrintImageOut" class="qr-print-image" alt="">',
        '</div>',
        '</body>',
        '</html>'
    ].join('\n'));
    doc.close();

    doc.title = operatorName ? ('QR Code - ' + operatorName) : 'QR Code';
    doc.getElementById('qrPrintTitle').textContent = operatorName || 'Operator QR Code';
    doc.getElementById('qrPrintMeta').textContent = plateNumber ? ('Plate number: ' + plateNumber) : '';

    var printQrImage = doc.getElementById('qrPrintImageOut');
    printQrImage.src = qrImage.src;
    printQrImage.alt = operatorName ? ('QR Code for ' + operatorName) : 'QR Code';

    function firePrint() {
        printWindow.focus();
        printWindow.print();
    }

    if (printWindow.onafterprint !== undefined) {
        printWindow.onafterprint = function () { printWindow.close(); };
    }

    if (printQrImage.complete) {
        firePrint();
    } else {
        printQrImage.onload = firePrint;
        printQrImage.onerror = firePrint;
    }
}
</script>
