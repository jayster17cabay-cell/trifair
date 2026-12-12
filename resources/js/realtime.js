/**
 * Shared TriFair realtime helper.
 *
 * Security rules:
 * - Uses only public Vite env vars (VITE_SUPABASE_URL / VITE_SUPABASE_ANON_KEY).
 * - Never reads or embeds service-role keys or server secrets.
 * - Subscribes only to server-declared channels (data attributes / options).
 * - Treats realtime messages as untrusted signals; it refreshes authorized
 *   Laravel endpoints instead of trusting client payload data.
 * - Falls back to polling when realtime is unavailable, disconnected, offline,
 *   or the tab is hidden.
 */

import { createClient } from '@supabase/supabase-js';

const SUPABASE_URL = (import.meta.env.VITE_SUPABASE_URL || '').trim();
const SUPABASE_ANON_KEY = (import.meta.env.VITE_SUPABASE_ANON_KEY || '').trim();

let client = null;

function hasConfig() {
    return !!(SUPABASE_URL && SUPABASE_ANON_KEY);
}

function getClient() {
    if (!hasConfig()) return null;
    if (client) return client;
    client = createClient(SUPABASE_URL, SUPABASE_ANON_KEY, {
        auth: {
            persistSession: false,
            autoRefreshToken: false,
            detectSessionInUrl: false,
        },
        realtime: {
            timeout: 20000,
        },
    });
    return client;
}

function debounce(fn, delay) {
    let timer = null;
    return function () {
        const args = arguments;
        clearTimeout(timer);
        timer = setTimeout(function () {
            fn.apply(null, args);
        }, delay);
    };
}

function nowIso() {
    return new Date().toISOString();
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

/**
 * @param {Object} options
 * @param {string[]} options.channels - server-declared channel names
 * @param {Function} options.onRefresh - called after a realtime signal or poll
 * @param {number} [options.pollIntervalMs] - active polling interval
 * @param {number} [options.hiddenPollIntervalMs] - background polling interval
 * @param {number} [options.debounceMs]
 * @param {HTMLElement|null} [options.statusEl]
 * @param {boolean} [options.realtimeEnabled] - server-declared gate
 * @param {string} [options.label]
 */
export function initRealtime(options) {
    const channels = Array.isArray(options.channels) ? options.channels.filter(Boolean) : [];
    const onRefresh = typeof options.onRefresh === 'function' ? options.onRefresh : function () {};
    const pollIntervalMs = Number(options.pollIntervalMs || 15000);
    const hiddenPollIntervalMs = Number(options.hiddenPollIntervalMs || 60000);
    const debounceMs = Number(options.debounceMs || 600);
    const statusEl = options.statusEl || null;
    const label = options.label || 'updates';
    const realtimeEnabled = options.realtimeEnabled === true && hasConfig() && channels.length > 0;

    let pollTimer = null;
    let destroyed = false;
    let realtimeConnected = false;
    let subscriptions = [];
    let lastRefreshAt = 0;

    const refreshNow = async function (reason) {
        if (destroyed) return;
        const ts = Date.now();
        // Prevent tight loops from duplicate events.
        if (ts - lastRefreshAt < 250) return;
        lastRefreshAt = ts;
        try {
            await onRefresh(reason || 'refresh');
        } catch (e) {
            // Refresh errors are non-fatal; polling/future signals will retry.
            console.warn('[TriFairRealtime] refresh failed', e);
        }
    };

    const scheduleRefresh = debounce(function (reason) {
        refreshNow(reason);
    }, debounceMs);

    function stopPolling() {
        if (pollTimer) {
            clearInterval(pollTimer);
            pollTimer = null;
        }
    }

    function startPolling() {
        stopPolling();
        if (destroyed) return;
        const interval = !isOnline() ? hiddenPollIntervalMs : (isVisible() ? pollIntervalMs : hiddenPollIntervalMs);
        pollTimer = setInterval(function () {
            if (destroyed) return;
            if (!isOnline()) return;
            // When realtime is connected and tab is visible, keep polling as a
            // low-frequency safety net; otherwise poll at the active fallback rate.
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

    async function teardownRealtime() {
        const supabase = getClient();
        for (const sub of subscriptions) {
            try {
                if (supabase && sub) await supabase.removeChannel(sub);
            } catch (e) {
                // ignore cleanup errors
            }
        }
        subscriptions = [];
        realtimeConnected = false;
        updateStatus();
    }

    async function setupRealtime() {
        if (!realtimeEnabled || destroyed) {
            updateStatus();
            return;
        }
        const supabase = getClient();
        if (!supabase) {
            updateStatus();
            return;
        }

        await teardownRealtime();

        for (const channelName of channels) {
            const channel = supabase.channel(channelName, {
                config: { broadcast: { self: false } },
            });

            // Signal-only broadcast. Payload must not contain private data.
            channel.on('broadcast', { event: 'refresh' }, function () {
                scheduleRefresh('realtime-broadcast');
            });

            // Optional postgres_changes support for safe/public tables only.
            // Private pages should not enable this without approved RLS.
            if (options.postgresChanges && Array.isArray(options.postgresChanges)) {
                for (const spec of options.postgresChanges) {
                    if (!spec || !spec.table) continue;
                    channel.on('postgres_changes', {
                        event: spec.event || '*',
                        schema: spec.schema || 'public',
                        table: spec.table,
                        filter: spec.filter || undefined,
                    }, function () {
                        scheduleRefresh('realtime-postgres');
                    });
                }
            }

            channel.subscribe(function (status) {
                if (destroyed) return;
                if (status === 'SUBSCRIBED') {
                    realtimeConnected = true;
                    updateStatus();
                    // Refresh once after (re)connect so missed events are caught.
                    scheduleRefresh('realtime-subscribed');
                    startPolling();
                } else if (status === 'CHANNEL_ERROR' || status === 'TIMED_OUT' || status === 'CLOSED') {
                    realtimeConnected = false;
                    updateStatus();
                    startPolling();
                }
            });

            subscriptions.push(channel);
        }
    }

    function handleOnline() {
        updateStatus();
        startPolling();
        if (realtimeEnabled) {
            setupRealtime();
        } else {
            refreshNow('online');
        }
    }

    function handleOffline() {
        realtimeConnected = false;
        updateStatus();
        startPolling();
    }

    function handleVisibility() {
        startPolling();
        if (!isVisible()) return;
        if (!isOnline()) return;
        if (realtimeConnected) {
            // Connected: a gentle refresh on return is enough.
            scheduleRefresh('visible');
        } else {
            refreshNow('visible');
            if (realtimeEnabled) setupRealtime();
        }
    }

    function handlePageHide() {
        destroy();
    }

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

    // Initial state
    updateStatus();
    startPolling();
    // Initial fetch/poll is owned by the caller (so existing behavior stays intact).

    if (realtimeEnabled) {
        setupRealtime();
    }

    return {
        refresh: function (reason) { return refreshNow(reason || 'manual'); },
        destroy: destroy,
        isRealtimeConnected: function () { return realtimeConnected; },
        getLabel: function () { return label; },
    };
}

export function realtimeConfigAvailable() {
    return hasConfig();
}

window.TriFairRealtime = {
    initRealtime: initRealtime,
    realtimeConfigAvailable: realtimeConfigAvailable,
};
