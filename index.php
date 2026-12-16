<?php

/*
|--------------------------------------------------------------------------
| Compatibility Front Controller
|--------------------------------------------------------------------------
|
| Preferred production setup: point the domain document root to public_html/public.
| This file exists only as a safe fallback for hosts that keep the document
| root at the Laravel project root. It delegates to Laravel's real public
| front controller without exposing project files.
|
*/

$publicIndex = __DIR__.'/public/index.php';

if (!is_file($publicIndex)) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Application front controller is unavailable.';
    exit;
}

require $publicIndex;