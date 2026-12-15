<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Notification extends Model
{
    use HasFactory;

    /**
     * Drop the cached unread badge for the notification's owner whenever a
     * notification changes, so the cached count in NotificationComposer can
     * never go stale.
     */
    protected static function booted()
    {
        $forget = function (self $notification) {
            if ($notification->user_id) {
                Cache::forget('notif_unread:' . $notification->user_id);

                // Signal-only hint for that user's private channel (no payload data).
                if ((bool) config('services.supabase.realtime_private_enabled', false)) {
                    $prefix = (string) config('services.supabase.realtime_user_channel_prefix', 'trifair-user-');
                    \App\Helpers\SupabaseRealtime::signal($prefix . $notification->user_id);
                }
            }
        };

        static::saved($forget);
        static::deleted($forget);
    }

    protected $fillable = [
        'user_id',
        'rating_id',
        'type',
        'title',
        'message',
        'is_read',
    ];

    protected $casts = [
        'is_read' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function rating()
    {
        return $this->belongsTo(Rating::class);
    }

    public function scopeUnread($query)
    {
        return $query->where('is_read', false);
    }

    public function scopeForUser($query, $userId)
    {
        return $query->where('user_id', $userId);
    }

    public function getDateGroupAttribute(): string
    {
        if ($this->created_at->isToday()) {
            return 'Today';
        }
        if ($this->created_at->isYesterday()) {
            return 'Yesterday';
        }
        if ($this->created_at->greaterThanOrEqualTo(now()->startOfWeek())) {
            return 'This Week';
        }
        return 'Earlier';
    }

    public function getShortTimeAttribute(): string
    {
        $minutes = (int) $this->created_at->diffInMinutes(now());

        if ($minutes < 1) {
            return 'Just now';
        }
        if ($minutes < 60) {
            return $minutes . 'm ago';
        }

        $hours = intdiv($minutes, 60);
        if ($hours < 24) {
            return $hours . 'h ago';
        }

        $days = intdiv($hours, 24);
        if ($days < 7) {
            return $days . 'd ago';
        }

        return $this->created_at->format('M j');
    }

    /**
     * Render the notification message for a given user, redacting passenger
     * identity data for non-privileged users (toda_president / operator).
     */
    public function messageFor(?User $user): string
    {
        $message = (string) $this->message;

        // Strip legacy "Contact: {passenger_email}" tail that was embedded in
        // some notification messages; sanitize it away so it doesn't appear
        // as trailing contact info in HTML/JSON responses.
        $message = preg_replace('/\s*Contact:\s*\S+.*/i', '', $message) ?? $message;

        // Redact email and phone number for non-privileged users.
        if (! $user?->canViewPassengerIdentity()) {
            $message = preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[redacted-email]', $message) ?? $message;
            $message = preg_replace('/\+?\d[\d\s\-()]{7,}\d/', '[redacted-contact]', $message) ?? $message;
        }

        return trim($message);
    }
}
