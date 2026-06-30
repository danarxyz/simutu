<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Content Security Policy
    |--------------------------------------------------------------------------
    |
    | enabled     — false = no CSP header sent at all.
    | report_only — true  = Content-Security-Policy-Report-Only (violations
    |               logged in browser console, nothing blocked). Flip to false
    |               once you've confirmed no real violations remain.
    |
    | Each directive value is a plain space-separated string. Add domains as
    | the app grows. CSP keywords ('self', 'none', etc.) must be single-quoted.
    |
    */

    'enabled' => env('CSP_ENABLED', true),
    'report_only' => env('CSP_REPORT_ONLY', false),

    'directives' => [
        // Scripts: self + Livewire/Alpine inline scripts
        'script-src' => "'self' 'unsafe-inline' 'unsafe-eval'",

        // Styles: self + BunnyFonts CSS (Filament v5 default font provider)
        'style-src' => "'self' 'unsafe-inline' https://fonts.bunny.net",

        // Fonts: self + BunnyFonts files
        'font-src' => "'self' data: https://fonts.bunny.net",

        // Images: self + UI Avatars (Filament default avatar)
        'img-src' => "'self' data: blob: https://ui-avatars.com",

        // Connections: self + Livewire websocket (ws/wss)
        'connect-src' => "'self' ws: wss:",

        // Web workers: blob URLs used by Chart.js
        'worker-src' => "'self' blob:",

        // Object/embed: lock down
        'object-src' => "'none'",

        // Everything else: same origin only
        'default-src' => "'self'",

        // Automatically upgrade HTTP subresource requests to HTTPS
        'upgrade-insecure-requests' => '',

        // Prevent embedding in iframes (clickjacking protection)
        'frame-ancestors' => "'none'",
    ],
];
