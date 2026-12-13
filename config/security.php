<?php

/*
|--------------------------------------------------------------------------
| Keamanan aplikasi (CSP, dll.)
|--------------------------------------------------------------------------
| csp.mode hanya mengenal "off" dan "report-only". Nilai "enforce" sengaja
| tidak didukung pada fase ini; header yang dipasang selalu
| Content-Security-Policy-Report-Only sehingga tidak memblokir apa pun.
|
| Default: "report-only" di produksi, "off" di lokal/development agar Vite
| dev server (eval/HMR) tidak menghasilkan noise di konsol.
*/

$cspMode = env('CSP_MODE', env('APP_ENV', 'production') === 'production' ? 'report-only' : 'off');

return [

    'cron' => [
        // Bearer token untuk /internal/cron/*. Kosong = endpoint selalu 404.
        'secret' => env('CRON_SECRET'),
    ],

    'csp' => [
        'mode' => in_array($cspMode, ['off', 'report-only'], true) ? $cspMode : 'off',

        /*
         * Direktif disusun dari sumber yang benar-benar dipakai:
         * - script-src  : aset Vite ('self'), blok <script> inline di layout ('unsafe-inline'),
         *                 Alpine 3 standar memakai new AsyncFunction ('unsafe-eval'), reCAPTCHA.
         * - style-src   : CSS hasil build ('self'), <style> inline di layout ('unsafe-inline'),
         *                 Google Fonts (dashboard.css mengimpor fonts.googleapis.com).
         * - font-src    : berkas font dari fonts.gstatic.com.
         * - img-src     : aset lokal, data URI, dan signed URL Supabase Storage.
         * - frame-src   : widget reCAPTCHA di halaman login.
         */
        'directives' => [
            'default-src' => ["'self'"],
            'script-src' => [
                "'self'",
                "'unsafe-inline'",
                "'unsafe-eval'",
                'https://www.google.com/recaptcha/',
                'https://www.gstatic.com/recaptcha/',
            ],
            'style-src' => ["'self'", "'unsafe-inline'", 'https://fonts.googleapis.com'],
            'font-src' => ["'self'", 'data:', 'https://fonts.gstatic.com'],
            'img-src' => ["'self'", 'data:', 'https://*.supabase.co'],
            'connect-src' => ["'self'"],
            'frame-src' => ['https://www.google.com/recaptcha/'],
            'frame-ancestors' => ["'self'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            'object-src' => ["'none'"],
        ],
    ],

];
