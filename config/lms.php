<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Domain email kampus yang diizinkan
    |--------------------------------------------------------------------------
    | Daftar dipisah koma di .env, contoh: LMS_ALLOWED_EMAIL_DOMAINS=kampus.ac.id
    | Subdomain ikut diizinkan (student.kampus.ac.id). Kosong = tanpa pembatasan
    | (dipakai saat pengembangan lokal).
    */
    'allowed_email_domains' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('LMS_ALLOWED_EMAIL_DOMAINS', ''))
    ))),

];
