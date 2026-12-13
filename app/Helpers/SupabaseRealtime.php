<?php

namespace App\Helpers;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SupabaseRealtime
{
    /**
     * Send a signal-only broadcast to a Supabase Realtime channel.
     *
     * IMPORTANT: Payload must never contain private record data. Clients use
     * this only as a hint to refresh authorized Laravel endpoints.
     */
    public static function signal(string $channel, string $event = 'refresh', array $payload = []): void
    {
        $url = rtrim((string) config('services.supabase.url', ''), '/');
        $serviceKey = (string) config('services.supabase.key', '');

        if ($url === '' || $serviceKey === '' || $channel === '') {
            return;
        }

        // Keep payload minimal and non-sensitive.
        $safePayload = array_merge([
            'type' => 'refresh',
            'at' => now()->toIso8601String(),
        ], $payload);

        $publicStatsChannel = (string) config('services.supabase.realtime_public_stats_channel', 'trifair-public-stats');
        $isPrivate = $channel !== $publicStatsChannel;

        try {
            Http::timeout(2)
                ->withHeaders([
                    'apikey' => $serviceKey,
                    'Authorization' => 'Bearer ' . $serviceKey,
                    'Content-Type' => 'application/json',
                ])
                ->post($url . '/realtime/v1/api/broadcast', [
                    'messages' => [[
                        'topic' => $channel,
                        'event' => $event,
                        'payload' => $safePayload,
                        'private' => $isPrivate,
                    ]],
                ]);
        } catch (\Throwable $e) {
            // Realtime is best-effort; polling fallback remains active.
            Log::debug('SupabaseRealtime signal failed', [
                'channel' => $channel,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
