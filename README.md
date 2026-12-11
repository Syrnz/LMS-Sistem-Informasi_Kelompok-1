# LMS Program Studi Sistem Informasi

Learning Management System (LMS) untuk Program Studi Sistem Informasi, Universitas Trunojoyo Madura (UTM). Mengelola data akademik, kelas perkuliahan, materi, presensi, tugas, kuis, pengumuman, dan acara dalam satu aplikasi web, dengan REST API `/api/v1` sebagai dasar logika bisnis.

## Fitur

| Area | Isi |
|---|---|
| Autentikasi | Login berbasis sesi (web) dan token Sanctum (API), wajib ganti kata sandi awal, reCAPTCHA, pembatasan domain email |
| Pengguna & peran | Super Admin, Admin Prodi, Kaprodi, Dosen, Mahasiswa; hak akses dengan Spatie Permission dan cakupan per program studi; impor pengguna via CSV |
| Data akademik | Program studi, kurikulum, mata kuliah, semester, kelas perkuliahan, dosen pengampu, jadwal |
| Pendaftaran peserta | Enrollment mahasiswa ke kelas dengan pencarian, validasi satu mata kuliah per semester lintas kelas |
| Kelas Saya | Tampilan kelas untuk dosen dan mahasiswa |
| Materi | Bagian kelas, materi, dan berkas (Supabase Storage, URL bertanda tangan) |
| Pertemuan & presensi | Pertemuan, presensi manual, check-in mandiri dengan kode, rekap, ekspor CSV |
| Tugas | Pengelolaan tugas, pengumpulan (berkas/teks), keterlambatan, penilaian, rekap nilai |
| Kuis | Soal multi-tipe, pengacakan opsional, batas waktu, penilaian esai manual, tinjauan hasil, ekspor CSV |
| Dasbor | Tampilan dasbor berbeda untuk tiap peran |
| Pengumuman & acara | Manajemen pengumuman dan acara, ditampilkan di landing page |

## Teknologi

- PHP 8.4, Laravel 13
- PostgreSQL (Supabase), Supabase Storage (S3-compatible)
- Laravel Sanctum, Spatie Laravel Permission
- Blade, Tailwind CSS 4, Alpine.js, Vite
- Pest 5 (pengujian), Laravel Pint (gaya kode)

## Struktur singkat

```
app/Http/Controllers/Api/V1   Controller REST API (tipis)
app/Http/Controllers/Web      Controller halaman web
app/Services                  Logika bisnis (transaksi, penguncian, otorisasi cakupan)
app/Policies                  Kebijakan akses (mis. CourseOfferingPolicy)
database/migrations           Skema basis data
routes/                       web, api, dan route per modul
resources/views               Blade (layout dasbor, landing page)
tests/                        Pest (Feature dan Unit)
docs/                         Standar API dan lisensi pihak ketiga
```

Konvensi API ada di [`docs/api-standard.md`](docs/api-standard.md). Respons sukses berbentuk `{ "data": ..., "meta": ... }`, respons gagal `{ "message": ..., "errors": ... }`.

## Persiapan lokal

Prasyarat: PHP 8.4, Composer, Node.js, dan akses ke database PostgreSQL.

```bash
git clone https://github.com/Syrnz/LMS-Sistem_Informasi.git
cd LMS-Sistem_Informasi

composer install
cp .env.example .env
php artisan key:generate

# isi variabel di .env (lihat bagian berikut), lalu:
php artisan migrate --seed

npm install
npm run dev        # atau: npm run build
php artisan serve
```

Skrip Composer bawaan juga tersedia: `composer setup`, `composer dev`, dan `composer test`.

## Konfigurasi `.env`

| Variabel | Keterangan |
|---|---|
| `DB_*`, `DB_SSLMODE` | Koneksi PostgreSQL (Supabase memerlukan SSL) |
| `SUPABASE_S3_KEY`, `SUPABASE_S3_SECRET`, `SUPABASE_S3_REGION`, `SUPABASE_S3_ENDPOINT` | Kredensial S3 Supabase Storage |
| `SUPABASE_S3_BUCKET`, `SUPABASE_BUCKET_MATERIALS` | Bucket materi |
| `SUPABASE_BUCKET_SUBMISSIONS` | Bucket pengumpulan tugas |
| `SUPABASE_BUCKET_QUIZ_ASSETS` | Bucket gambar soal kuis |
| `SUPABASE_BUCKET_ANNOUNCEMENTS`, `SUPABASE_BUCKET_EVENT_POSTERS` | Bucket pengumuman dan poster acara |
| `RECAPTCHA_SITE_KEY`, `RECAPTCHA_SECRET_KEY` | Kunci reCAPTCHA (isi dari konsol Google; nama variabel sesuaikan dengan `.env.example`) |
| `LMS_ALLOWED_EMAIL_DOMAINS` | Domain email yang diizinkan |
| `LMS_IMPORT_MAX_ROWS`, `LMS_IMPORT_MAX_KB` | Batas impor CSV |
| `MAIL_*` | Konfigurasi email (LMS tidak memakai email untuk reset kata sandi; reset dilakukan Admin Prodi) |

Bucket penyimpanan dibuat privat; berkas diakses lewat URL bertanda tangan. Jangan pernah meng-commit `.env` atau kunci rahasia.

## Pengujian dan kualitas kode

```bash
php artisan test          # seluruh tes Pest
vendor/bin/pint --test    # cek gaya kode (dipakai di CI)
vendor/bin/pint           # rapikan otomatis
```

Catatan: tes berjalan di SQLite, sehingga aturan khusus PostgreSQL (CHECK, composite FK) perlu diverifikasi langsung di database Supabase.

## Alur Git

- `main`: rilis stabil
- `develop`: integrasi fitur
- `feature/*`: pengerjaan fitur, digabung ke `develop` lewat Pull Request

Pesan commit memakai Conventional Commits dalam bahasa Indonesia, contoh: `feat(kuis): tambahkan penilaian esai manual`.

## Pustaka & Template Pihak Ketiga

| Nama | Digunakan untuk | Lisensi | Sumber |
|---|---|---|---|
| TailAdmin Laravel (Free) v1.3.1 | Kerangka dashboard (layout, komponen UI Blade, gaya) | MIT (c) 2025 TailAdmin | https://github.com/tailadmin/tailadmin-laravel |
| Preline UI | Landing page (ditambahkan kemudian) | MIT + Preline UI Fair Use License | https://preline.co |

File lisensi TailAdmin: `docs/licenses/TAILADMIN_LICENSE.txt`

Bagian TailAdmin yang dipakai dimodifikasi oleh tim: sidebar berbasis config & role, header/notifikasi memakai data asli, teks Bahasa Indonesia, halaman login disederhanakan, logo diganti logo prodi.

## Lisensi

Aplikasi ini dibangun di atas Laravel, yang berlisensi [MIT](https://opensource.org/licenses/MIT). Lisensi kode LMS ini ditentukan oleh pemilik repositori [cek: tambahkan bila diperlukan].
