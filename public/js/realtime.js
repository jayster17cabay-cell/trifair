/**
 * Shared TriFair realtime helper (plain browser script).
 *
 * Security rules:
 * - Uses only public config exposed via meta tags / window.TriFairRealtimeConfig.
 * - Never reads or embeds service-role keys or server secrets.
 * - Subscribes only to server-declared channels.
 * - For private realtime, validates the authenticated user's Supabase Auth
 *   access token via the same-origin Laravel session endpoint (/realtime/auth).
 *   Never trusts client-supplied role/user ID.
 * - Treats realtime messages as untrusted signals; refreshes authorized Laravel
 *   endpoints instead of trusting client payload data.
 * - Falls back to polling when realtime is unavailable, disconnected, offline,
 *   or the tab is hidden.
 */
(function () {
    'use strict';

    var client = null;
    var clientPromise = null;

    function readConfig() {
        var cfg = window.TriFairRealtimeConfig || {};
        var url = String(cfg.url || '').trim();
        var anonKey = String(cfg.anonKey || '').trim();
        return { url: url, anonKey: anonKey, enabled: !!(url && anonKey) };
    }

    function hasConfig() {
        return readConfig().enabled;
    }

    function loadClient() {
        if (client) return Promise.resolve(client);
        if (clientPromise) return clientPromise;
        var cfg = readConfig();
        if (!cfg.enabled) return Promise.resolve(null);
        clientPromise = import('https://cdn.jsdelivr.net/npm/@supabase/supabase-js@2/+esm')
            .then(function (mod) {
                var createClient = mod.createClient;
                client = createClient(cfg.url, cfg.anonKey, {
                    auth: {
                        persistSession: false,
                        autoRefreshToken: false,
                        detectSessionInUrl: false,
                    },
                    realtime: { timeout: 20000 },
                });
                return client;
            })
            .catch(function (err) {
                console.warn('[TriFairRealtime] Supabase client unavailable, polling fallback only.', err);
                clientPromise = null;
                return null;
            });
        return clientPromise;
    }

    function debounce(fn, delay) {
        var timer = null;
        return function () {
            var args = arguments;
            var ctx = this;
            clearTimeout(timer);
            timer = setTimeout(function () { fn.apply(ctx, args); }, delay);
        };
    }

    function setStatus(el, state, text) {
        if (!el) return;
        el.dataset.realtimeState = state;
        el.textContent = text;
        el.title = text;
    }

    function isOnline() {
        return typeof navigator === 'undefined' ? true : navigator.onLine !== false;
    }

    function isVisible() {
        return typeof document === 'undefined' ? true : document.visibilityState !== 'hidden';
    }

    function fetchRealtimeAuth(authUrl) {
        if (!authUrl) return Promise.resolve(null);

        // Get the Supabase access token from the auth session
        var supabase = client;
        if (!supabase) return Promise.resolve(null);

        var accessToken = null;
        try {
            // supabase.auth.getAccessToken() returns the JWT access token
            accessToken = supabase.auth.getAccessToken();
        } catch (e) {
            console.warn('[TriFairRealtime] Could not get Supabase access token', e);
            accessToken = null;
        }

        return fetch(authUrl, {
            method: 'GET',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                // Send the Supabase access token for server-side validation
                'X-Supabase-Access-Token': accessToken || ''
            },
            credentials: 'same-origin'
        }).then(function (r) {
            if (!r.ok) return null;
            return r.json();
        }).then(function (data) {
            if (!data || !data.enabled) return null;
            // Return the token data for ensureAuthToken to use
            // The token itself is validated server-side; we just need to know
            // that private realtime is authorized for this user
            return data;
        }).catch(function () { return null; });
    }

    function initRealtime(options) {
        options = options || {};
        var channels = Array.isArray(options.channels) ? options.channels.filter(Boolean) : [];
        var onRefresh = typeof options.onRefresh === 'function' ? options.onRefresh : function () {};
        var pollIntervalMs = Number(options.pollIntervalMs || 15000);
        var hiddenPollIntervalMs = Number(options.hiddenPollIntervalMs || 60000);
        var debounceMs = Number(options.debounceMs || 600);
        var statusEl = options.statusEl || null;
        var label = options.label || 'updates';
        var authUrl = options.authUrl || null;
        var privateMode = options.privateMode === true;
        var realtimeEnabled = options.realtimeEnabled === true && hasConfig() && channels.length > 0;

        var pollTimer = null;
        var destroyed = false;
        var realtimeConnected = false;
        var subscriptions = [];
        var lastRefreshAt = 0;
        var authToken = null;
        var authExpiresAt = 0;

        function refreshNow(reason) {
            if (destroyed) return Promise.resolve();
            var ts = Date.now();
            if (ts - lastRefreshAt < 250) return Promise.resolve();
            lastRefreshAt = ts;
            try {
                return Promise.resolve(onRefresh(reason || 'refresh')).catch(function (e) {
                    console.warn('[TriFairRealtime] refresh failed', e);
                });
            } catch (e) {
                console.warn('[TriFairRealtime] refresh failed', e);
                return Promise.resolve();
            }
        }

        var scheduleRefresh = debounce(function (reason) { refreshNow(reason); }, debounceMs);

        function stopPolling() {
            if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
        }

        function startPolling() {
            stopPolling();
            if (destroyed) return;
            var interval = !isOnline() ? hiddenPollIntervalMs : (isVisible() ? pollIntervalMs : hiddenPollIntervalMs);
            pollTimer = setInterval(function () {
                if (destroyed || !isOnline()) return;
                // When realtime is connected and tab is visible, keep polling as
                // fallback only when disconnected; safety refresh is handled by callers.
                if (realtimeConnected && isVisible()) return;
                refreshNow('poll');
            }, interval);
        }

        function updateStatus() {
            if (!statusEl) return;
            if (!isOnline()) {
                setStatus(statusEl, 'offline', 'Offline - waiting to reconnect');
                return;
            }
            if (realtimeConnected) {
                setStatus(statusEl, 'live', 'Live updates connected');
                return;
            }
            if (realtimeEnabled) {
                setStatus(statusEl, 'fallback', 'Live reconnecting - polling fallback active');
                return;
            }
            setStatus(statusEl, 'polling', 'Auto-refresh active');
        }

        function teardownRealtime() {
            var supabase = client;
            var pending = [];
            for (var i = 0; i < subscriptions.length; i++) {
                (function (sub) {
                    if (supabase && sub) {
                        try { pending.push(supabase.removeChannel(sub)); } catch (e) { /* ignore */ }
                    }
                })(subscriptions[i]);
            }
            subscriptions = [];
            realtimeConnected = false;
            updateStatus();
            return Promise.all(pending).catch(function () {});
        }

        function ensureAuthToken(supabase) {
            if (!privateMode) return Promise.resolve(true);
            if (!authUrl) return Promise.resolve(true);
            var nowSec = Math.floor(Date.now() / 1000);
            if (authToken && authExpiresAt > (nowSec + 30)) {
                try { supabase.realtime.setAuth(authToken); } catch (e) {}
                return Promise.resolve(true);
            }
            return fetchRealtimeAuth(authUrl).then(function (data) {
                if (!data || !data.enabled) {
                    authToken = null;
                    authExpiresAt = 0;
                    return false;
                }
                // Server has validated the user's Supabase Auth access token.
                // The token itself is managed by the Supabase client; we store
                // the fact that auth is valid and let the Supabase client manage it.
                authToken = data.token || null;
                authExpiresAt = Number(data.expires_at || 0);
                // If we have a token from the server validation, try to set it
                // on the Supabase realtime client. If not, the polling fallback
                // will be kept active.
                if (authToken) {
                    try { supabase.realtime.setAuth(authToken); } catch (e) {}
                }
                return true;
            });
        }

        function setupRealtime() {
            if (!realtimeEnabled || destroyed) { updateStatus(); return Promise.resolve(); }
            return loadClient().then(function (supabase) {
                if (!supabase || destroyed) { updateStatus(); return; }
                return ensureAuthToken(supabase).then(function (authed) {
                    if (privateMode && !authed) {
                        // Private mode requires a valid server-validated Supabase token;
                        // keep polling fallback.
                        realtimeConnected = false;
                        updateStatus();
                        return teardownRealtime();
                    }
                    return teardownRealtime().then(function () {
                        if (destroyed) return;
                        channels.forEach(function (channelName) {
                            var channel = supabase.channel(channelName, { config: { broadcast: { self: false } } });

                            channel.on('broadcast', { event: 'refresh' }, function () {
                                scheduleRefresh('realtime-broadcast');
                            });

                            if (options.postgresChanges && Array.isArray(options.postgresChanges)) {
                                options.postgresChanges.forEach(function (spec) {
                                    if (!spec || !spec.table) return;
                                    var filter = { event: spec.event || '*', schema: spec.schema || 'public', table: spec.table };
                                    if (spec.filter) filter.filter = spec.filter;
                                    channel.on('postgres_changes', filter, function () {
                                        scheduleRefresh('realtime-postgres');
                                    });
                                });
                            }

                            channel.subscribe(function (status) {
                                if (destroyed) return;
                                if (status === 'SUBSCRIBED') {
                                    realtimeConnected = true;
                                    updateStatus();
                                    scheduleRefresh('realtime-subscribed');
                                    startPolling();
                                } else if (status === 'CHANNEL_ERROR' || status === 'TIMED_OUT' || status === 'CLOSED') {
                                    realtimeConnected = false;
                                    updateStatus();
                                    startPolling();
                                }
                            });

                            subscriptions.push(channel);
                        });
                    });
                });
            });
        }

        function handleOnline() {
            updateStatus();
            startPolling();
            if (realtimeEnabled) { setupRealtime(); } else { refreshNow('online'); }
        }
        function handleOffline() {
            realtimeConnected = false;
            updateStatus();
            startPolling();
        }
        function handleVisibility() {
            startPolling();
            if (!isVisible() || !isOnline()) return;
            if (realtimeConnected) { scheduleRefresh('visible'); }
            else { refreshNow('visible'); if (realtimeEnabled) setupRealtime(); }
        }
        function handlePageHide() { destroy(); }

        window.addEventListener('online', handleOnline);
        window.addEventListener('offline', handleOffline);
        document.addEventListener('visibilitychange', handleVisibility);
        window.addEventListener('pagehide', handlePageHide);
        window.addEventListener('beforeunload', handlePageHide);

        function destroy() {
            if (destroyed) return;
            destroyed = true;
            stopPolling();
            window.removeEventListener('online', handleOnline);
            window.removeEventListener('offline', handleOffline);
            document.removeEventListener('visibilitychange', handleVisibility);
            window.removeEventListener('pagehide', handlePageHide);
            window.removeEventListener('beforeunload', handlePageHide);
            teardownRealtime();
        }

        updateStatus();
        startPolling();
        if (realtimeEnabled) { setupRealtime(); }

        return {
            refresh: function (reason) { return refreshNow(reason || 'manual'); },
            destroy: destroy,
            isRealtimeConnected: function () { return realtimeConnected; }
        };
    }

    window.TriFairRealtime = {
        initRealtime: initRealtime,
        realtimeConfigAvailable: hasConfig,
    };
})();