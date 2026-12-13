{{-- Live clock + realtime-aware dashboard refresh (shared across roles) --}}
<script>
(function () {
    window.__trifairDashboardLive = true;
    function pad(n) { return n < 10 ? '0' + n : '' + n; }
    function escHtml(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }

    var days = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
    var months = ['January','February','March','April','May','June','July','August','September','October','November','December'];

    function fmt12(h) {
        var ampm = h >= 12 ? 'PM' : 'AM';
        var h12 = h % 12;
        if (h12 === 0) h12 = 12;
        return { h: h12, ampm: ampm };
    }

    function updateClock() {
        var now = new Date();
        var dtEl = document.querySelector('[data-live-clock="datetime"]');
        if (dtEl) {
            var t = fmt12(now.getHours());
            dtEl.textContent = days[now.getDay()].slice(0, 3) + ', ' + months[now.getMonth()].slice(0, 3) + ' ' + now.getDate()
                + ', ' + now.getFullYear() + ' \u00b7 ' + t.h + ':' + pad(now.getMinutes()) + ' ' + t.ampm;
        }
    }
    updateClock();
    setInterval(updateClock, 1000);

    function setStat(name, value) {
        var nodes = document.querySelectorAll('[data-live="' + name + '"]');
        if (!nodes.length) return;
        var text = value;
        if (name === 'averageRating') text = Number(value).toFixed(1);
        for (var i = 0; i < nodes.length; i++) nodes[i].textContent = text;
    }

    function setList(key, html) {
        var el = document.querySelector('[data-live-list="' + key + '"]');
        if (el && html) el.innerHTML = html;
    }

    function updateAvgStars(avg) {
        var stars = document.querySelector('[data-live-stars]');
        if (!stars) return;
        var filled = Math.round(Number(avg) || 0);
        stars.innerHTML = '';
        for (var i = 1; i <= 5; i++) {
            var icon = document.createElement('i');
            icon.className = 'bi ' + (i <= filled ? 'bi-star-fill' : 'bi-star');
            icon.style.color = i <= filled ? 'var(--secondary)' : 'rgba(255,255,255,0.3)';
            stars.appendChild(icon);
        }
    }

    function updateComplaintChart(stats) {
        if (!stats) return;
        window.__lastComplaintStats = stats;
        // Every category is shown, including zero counts, so the card keeps its
        // full list instead of collapsing to an empty state when there is no
        // complaint data yet. The server sends the padded COMPLAINT_TYPES list.
        var visible = stats;
        var body = document.getElementById('complaintChartBody');
        if (body) {
            var max = 0;
            for (var i = 0; i < visible.length; i++) max = Math.max(max, visible[i].total);
            var html = '';
            for (var i = 0; i < visible.length; i++) {
                var s = visible[i];
                var pct = max > 0 ? Math.round((s.total / max) * 100) : 0;
                html += '<div class="' + (s.total === 0 ? 'opacity-50' : '') + '">' +
                    '<div class="mb-0.5 flex items-center justify-between gap-2 text-[10px]">' +
                    '<span class="truncate font-semibold text-slate-600">' + escHtml(s.complaint_type) + '</span>' +
                    '<span class="shrink-0 font-bold text-slate-900">' + s.total + '</span></div>' +
                    '<div class="h-1.5 overflow-hidden rounded-full bg-slate-100">' +
                    '<div class="h-full rounded-full" style="width:' + pct + '%;background:linear-gradient(90deg,#2e7dd1,#0A2A5E);"></div></div>' +
                    '</div>';
            }
            body.innerHTML = html;
        }
        var modal = document.getElementById('complaintModalBody');
        if (!modal) return;
        var sum = stats.reduce(function (a, s) { return a + s.total; }, 0);
        var mhtml = '';
        for (var i = 0; i < stats.length; i++) {
            var s = stats[i];
            var pct = sum > 0 ? Math.round((s.total / sum) * 100) : 0;
            mhtml += '<div class="mb-3">' +
                '<div class="mb-1 flex items-center justify-between text-sm text-slate-700"><span>' + escHtml(s.complaint_type) + '</span><strong>' + s.total + '</strong></div>' +
                '<div class="h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-blue-600" style="width:' + pct + '%;"></div></div>' +
                '</div>';
        }
        modal.innerHTML = mhtml;
    }

    window.__rerenderComplaints = function () {
        if (window.__lastComplaintStats) updateComplaintChart(window.__lastComplaintStats);
    };

    function updateRatingChart(dist) {
        if (!dist) return;
        var body = document.getElementById('ratingChartBody');
        if (!body) return;
        var max = 0;
        for (var i = 1; i <= 5; i++) max = Math.max(max, dist[i] || 0);
        var bars = '';
        var labels = '';
        for (var star = 1; star <= 5; star++) {
            var count = dist[star] || 0;
            var pct = max > 0 ? Math.round((count / max) * 100) : 0;
            var height = count > 0 ? Math.max(pct, 4) : 0;
            bars += '<div class="relative h-full flex-1">' +
                '<div class="absolute inset-x-0 bottom-0 rounded-t-md bg-gradient-to-t from-navy-700 to-navy-500 shadow-sm" style="height:' + height + '%;"></div>' +
                '<span class="absolute inset-x-0 text-center text-[11px] font-bold text-slate-700" style="bottom:calc(' + height + '% + 4px);">' + count + '</span>' +
                '</div>';
            labels += '<div class="flex-1 text-center text-[10px] font-semibold text-slate-500">' + star + ' Star</div>';
        }
        body.innerHTML = '<div class="flex flex-1 items-end gap-3">' + bars + '</div>' +
            '<div class="mt-2 flex gap-3">' + labels + '</div>';
    }

    function setVisibility(id, show) {
        var el = document.getElementById(id);
        if (el) el.style.display = show ? '' : 'none';
    }

    function poll() {
        return fetch(window.location.href, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error('poll failed'); return r.json(); })
            .then(function (data) {
                Object.keys(data).forEach(function (key) {
                    if (key === 'complaintsHtml') setList('complaints', data.complaintsHtml);
                    else if (key === 'topHtml') setList('top', data.topHtml);
                    else if (key === 'ratingsHtml') setList('ratings', data.ratingsHtml);
                    else if (key === 'breakdownHtml') setList('breakdown', data.breakdownHtml);
                    else if (key === 'complaintStats') updateComplaintChart(data.complaintStats);
                    else if (key === 'ratingDistribution') updateRatingChart(data.ratingDistribution);
                    else if (key === 'averageRating') { setStat(key, data[key]); updateAvgStars(data.averageRating); }
                    else setStat(key, data[key]);
                });
                if (typeof data.totalRatings !== 'undefined') {
                    var cap = document.querySelector('[data-live="ratingCaption"]');
                    if (cap) {
                        var n = Number(data.totalRatings);
                        cap.textContent = 'Avg Rating \u00b7 ' + (n > 0 ? n + (n === 1 ? ' Rating' : ' Ratings') : 'No Ratings Yet');
                    }
                }
                if (typeof data.unreadCount !== 'undefined') {
                    setVisibility('unreadBanner', data.unreadCount > 0);
                    var badges = document.querySelectorAll('[data-unread-badge]');
                    for (var i = 0; i < badges.length; i++) {
                        badges[i].textContent = data.unreadCount;
                        badges[i].style.display = data.unreadCount > 0 ? '' : 'none';
                    }
                    var t = document.getElementById('unreadCountText');
                    if (t) t.textContent = data.unreadCount + ' unread notification' + (data.unreadCount !== 1 ? 's' : '');
                }
            })
            .catch(function () {});
    }

    var cfg = window.TriFairRealtimeConfig || {};
    var channels = [];
    if (cfg.privateEnabled && cfg.dashboardChannel) channels.push(cfg.dashboardChannel);
    if (cfg.privateEnabled && cfg.userId && cfg.userChannelPrefix) channels.push(String(cfg.userChannelPrefix) + String(cfg.userId));
    var statusEl = document.querySelector('[data-realtime-status]');

    if (window.TriFairRealtime && typeof window.TriFairRealtime.initRealtime === 'function') {
        window.TriFairRealtime.initRealtime({
            channels: channels,
            realtimeEnabled: !!(cfg.privateEnabled && channels.length),
            onRefresh: poll,
            pollIntervalMs: 5000,
            hiddenPollIntervalMs: 30000,
            debounceMs: 700,
            statusEl: statusEl,
            label: 'dashboard',
            privateMode: !!cfg.privateEnabled,
            authUrl: cfg.authUrl || null
        });
    } else {
        setTimeout(poll, 1500);
        setInterval(poll, 5000);
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) poll();
        });
    }

    setTimeout(poll, 1500);
})();
</script>
