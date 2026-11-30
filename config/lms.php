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

    /*
    |--------------------------------------------------------------------------
    | Impor pengguna dari CSV
    |--------------------------------------------------------------------------
    | Tiap akun baru memerlukan hash bcrypt (lambat by design), jadi jumlah baris
    | per unggahan dibatasi. Pecah file besar menjadi beberapa bagian.
    */
    'import' => [
        'max_rows' => (int) env('LMS_IMPORT_MAX_ROWS', 200),
        'max_kb' => (int) env('LMS_IMPORT_MAX_KB', 512),
    ],

];
