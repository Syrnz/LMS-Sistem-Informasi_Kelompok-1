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

    'purposes' => [
        'material' => [
            'bucket' => env('SUPABASE_BUCKET_MATERIALS', 'lms-materials'),
            'max_size_kb' => 25600,
            'max_attachments' => 5,
            'allowed_mimes' => [
                'application/pdf',
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/vnd.ms-powerpoint',
                'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/zip',
                'application/x-zip-compressed',
                'image/jpeg',
                'image/png',
                'image/webp',
            ],
        ],
        'submission' => [
            'bucket' => env('SUPABASE_BUCKET_SUBMISSIONS', 'lms-submissions'),
            'max_size_kb' => 25600,
            'max_attachments' => 5,
            'allowed_mimes' => [
                'application/pdf',
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/vnd.ms-powerpoint',
                'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/zip',
                'application/x-zip-compressed',
                'image/jpeg',
                'image/png',
                'image/webp',
            ],
        ],
        'announcement' => [
            'bucket' => env('SUPABASE_BUCKET_ANNOUNCEMENTS', 'lms-announcements'),
            'max_size_kb' => 10240,
            'max_attachments' => 5,
            'allowed_mimes' => [
                'application/pdf',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'image/jpeg',
                'image/png',
                'image/webp',
            ],
        ],
        'event_poster' => [
            'bucket' => env('SUPABASE_BUCKET_EVENT_POSTERS', 'lms-event-posters'),
            'max_size_kb' => 5120,
            'allowed_mimes' => [
                'image/jpeg',
                'image/png',
                'image/webp',
            ],
        ],
        'quiz_asset' => [
            'bucket' => env('SUPABASE_BUCKET_QUIZ_ASSETS', 'lms-quiz-assets'),
            'max_size_kb' => 5120,
            'allowed_mimes' => [
                'image/jpeg',
                'image/png',
                'image/webp',
            ],
        ],
    ],

    'signed_url_ttl_minutes' => 5,

    /*
    |--------------------------------------------------------------------------
    | Gambar publik di landing page
    |--------------------------------------------------------------------------
    | Bucket tetap privat. Route /media-publik hanya me-redirect ke signed URL
    | berumur pendek untuk sampul pengumuman atau poster kegiatan yang tampil
    | publik. Cache-Control harus lebih pendek dari TTL signed URL.
    */
    'public_media' => [
        'signed_url_ttl_minutes' => (int) env('LMS_PUBLIC_MEDIA_SIGNED_URL_TTL_MINUTES', 10),
        'cache_max_age_seconds' => 120,
        'allowed_mimes' => ['image/jpeg', 'image/png', 'image/webp'],
    ],

    'attendance' => [
        'min_percentage' => (float) env('LMS_ATTENDANCE_MIN_PERCENTAGE', 75),
        'code_length' => (int) env('LMS_ATTENDANCE_CODE_LENGTH', 6),
        'code_alphabet' => (string) env('LMS_ATTENDANCE_CODE_ALPHABET', 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'),
        'default_window_minutes' => (int) env('LMS_ATTENDANCE_WINDOW_MINUTES', 15),
        'close_grace_minutes' => (int) env('LMS_ATTENDANCE_CLOSE_GRACE_MINUTES', 30),
        'checkin_attempts' => 5,
        'checkin_decay_seconds' => 60,
        'report_per_page' => 20,
        'report_csv_max_rows' => 5000,
    ],

    'assignments' => [
        'max_attempts' => 10,
        'per_page' => 20,
        'report_per_page' => 20,
        'report_csv_max_rows' => 5000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Laporan akademik lintas kelas (Kaprodi, Admin Prodi, Super Admin)
    |--------------------------------------------------------------------------
    | attendance_risk_threshold : persentase kehadiran di bawah angka ini ditandai berisiko.
    | min_sessions_for_risk     : minimal pertemuan selesai agar mahasiswa dinilai (hindari awal semester).
    | pending_threshold         : penilaian tertunda di atas angka ini menandai kelas bermasalah.
    */
    'reports' => [
        'per_page' => 20,
        'attendance_risk_threshold' => (float) env('LMS_REPORT_ATTENDANCE_RISK_THRESHOLD', 75),
        'min_sessions_for_risk' => (int) env('LMS_REPORT_MIN_SESSIONS_FOR_RISK', 4),
        'pending_threshold' => (int) env('LMS_REPORT_PENDING_THRESHOLD', 10),
        'csv_max_rows' => 5000,
    ],
];
