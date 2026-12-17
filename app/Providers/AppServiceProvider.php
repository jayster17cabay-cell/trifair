<?php

namespace App\Providers;

use App\Http\ViewComposers\NotificationComposer;
use App\Http\ViewComposers\TfrbReviewComposer;
use App\Mail\Transport\GmailApiTransport;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register()
    {
        //
    }

    public function boot()
    {
        // Register the HTTPS-based Gmail transport. SMTP is blocked on Render's
        // free tier, and sending as a @gmail.com address through Brevo fails
        // SPF/DKIM/DMARC alignment (so it lands in Spam). Sending through the
        // Gmail API as the real mailbox fixes that without owning a domain.
        Mail::extend('gmail-api', function () {
            return new GmailApiTransport(
                (string) config('services.gmail_api.client_id'),
                (string) config('services.gmail_api.client_secret'),
                (string) config('services.gmail_api.refresh_token'),
                (string) config('services.gmail_api.sender')
            );
        });

        // Production traffic is served over HTTPS (Render edge TLS or cPanel/nginx).
        // Force https URL generation so signed URLs and asset links match the real
        // request scheme. Also honor an https APP_URL outside the production env.
        // Normalize a mistaken APP_URL ending in /public (common when the domain
        // document root was left at the project root). Canonical URLs must not
        // include /public; the document root should be public_html/public.
        $appUrl = (string) config('app.url', '');
        if (app()->environment('production') || str_starts_with($appUrl, 'https://')) {
            URL::forceScheme('https');
            if (str_starts_with($appUrl, 'https://')) {
                $root = rtrim($appUrl, '/');
                $normalized = preg_replace('#/public(?:/index\.php)?$#i', '', $root);
                URL::forceRootUrl(($normalized !== null && $normalized !== '') ? $normalized : $root);
            }
        }

        View::composer(['layouts.tfrb-officer', 'layouts.superadmin', 'layouts.president', 'notifications.index'], NotificationComposer::class);
        View::composer('layouts.tfrb-officer', TfrbReviewComposer::class);
    }
}
