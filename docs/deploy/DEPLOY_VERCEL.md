# Deploy ke Vercel (container FrankenPHP)

Berdasarkan panduan resmi Vercel "Laravel PHP with Docker". Dua perubahan kecil di kode wajib dilakukan sendiri (langkah 2 dan 3), karena bergantung pada isi berkas proyekmu.

## 1. Salin berkas

Salin ke **akar repo** (struktur zip sama dengan struktur repo):

| Berkas | Fungsi |
|---|---|
| `vercel.json` | Mendeklarasikan layanan container dan rewrite semua path |
| `Dockerfile` | Build Vite, Composer, PHP 8.4 + FrankenPHP + `pdo_pgsql` |
| `Caddyfile` | Web server, melayani `public/` dan `index.php` |
| `.dockerignore` | Menjaga `.env`, `vendor`, `tests`, dll. tidak masuk image |
| `docs/deploy/.env.vercel.example` | Daftar variabel environment (referensi) |

Jika sudah ada `.dockerignore` atau `vercel.json`, gabungkan, jangan timpa buta.

## 2. Percayai proxy Vercel (wajib)

Di `bootstrap/app.php`, dalam `->withMiddleware(...)`, tambahkan satu baris:

```php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->trustProxies(at: '*');
    // ... middleware lain yang sudah ada tetap dipertahankan
})
```

Tanpa ini, URL, redirect, dan cookie `Secure` bisa salah karena Laravel mengira permintaan memakai HTTP.

## 3. Tabel sesi, cache, dan antrean

`SESSION_DRIVER=database` dan `CACHE_STORE=database` memerlukan tabel `sessions`, `cache`, dan `cache_locks`. Cek di `database/migrations`. Jika belum ada:

```bash
php artisan session:table
php artisan cache:table
php artisan migrate
```

## 4. Migrasi database (dari laptop, bukan dari Vercel)

Arahkan `.env` lokal ke Supabase (mode session atau koneksi langsung, bukan mode transaction), lalu:

```bash
php artisan migrate --force
```

## 5. Siapkan di Vercel

1. Buat `APP_KEY`: `php artisan key:generate --show`, lalu simpan di Vercel.
2. Import repo di vercel.com, pilih framework **Other**.
3. Isi Environment Variables sesuai `docs/deploy/.env.vercel.example`.
4. Deploy sebagai **Preview** dulu.
5. Tambahkan domain `*.vercel.app` (atau domain sendiri) di konsol reCAPTCHA.

## 6. Cek setelah deploy

- [ ] `https://<domain>/up` menampilkan status sehat (route bawaan Laravel)
- [ ] Halaman landing tampil lengkap (CSS/JS dari `public/build`)
- [ ] Login + reCAPTCHA berhasil, sesi bertahan setelah pindah halaman
- [ ] Dasbor tiap peran
- [ ] Unggah dan unduh berkas (materi, tugas, gambar soal)
- [ ] Pengumuman dan acara tampil di landing page

## 7. Penjadwal: Vercel Cron (Hobby vs Pro)

Vercel **tidak** menjalankan `schedule:run`. Vercel Cron memanggil URL, dan pada plan **Hobby**
hanya boleh **sekali sehari** (ketepatan ±59 menit). Jadwal lebih sering memerlukan plan **Pro**
atau pemicu eksternal (mis. cron server lain yang memanggil URL yang sama).

`vercel.json` memanggil `GET /internal/cron/housekeeping` sekali sehari. Endpoint itu:

- Hanya menerima `Authorization: Bearer <CRON_SECRET>` (dibandingkan dengan `hash_equals`).
  Bila `CRON_SECRET` kosong, endpoint selalu **404**; token salah **401**.
- Menjalankan pekerjaan idempoten: finalisasi kuis kedaluwarsa, hapus notifikasi lama,
  dan prune token Sanctum. Respons hanya ringkasan jumlah.
- Pembersihan media yatim (`lms:cleanup-orphan-media`) tetap tersedia untuk dijalankan
  manual dan tidak termasuk cron.
- Throttle 6 permintaan/menit per IP.

Vercel Cron otomatis mengirim header `Authorization: Bearer $CRON_SECRET` bila environment
variable `CRON_SECRET` diisi di project Vercel. Buat nilainya sekali, mis.:

```bash
openssl rand -hex 32
```

Simpan hanya di Vercel (dan runner cron eksternal bila ada), jangan di repo.

Kebenaran data **tidak** bergantung pada cron: percobaan kuis yang melewati batas waktu juga
difinalisasi saat halaman terkait dibuka (hasil mahasiswa, rekap kuis dosen, buku nilai/nilai akhir).

## 8. CSP (Report-Only)

`CSP_MODE` hanya mengenal `off` dan `report-only`; header yang dipasang selalu
`Content-Security-Policy-Report-Only` (tidak memblokir). Default produksi: `report-only`.
Lokal/development: `off` agar Vite dev server tidak berisik. Lihat `config/security.php`
untuk direktif dan alasannya.

## 9. Health check pasca-deploy

`GET /health` mengembalikan JSON ringkas: status aplikasi, koneksi database (`select 1`),
tabel `cache` dan `sessions` dapat dibaca, serta versi/commit bila env tersedia.
Status **200** bila sehat, **503** bila database tidak dapat dijangkau. Endpoint ini tanpa
rahasia dan tanpa nama host; throttle 60/menit per IP.

## 10. Checklist rilis

- [ ] `php artisan migrate --force` dijalankan ke Supabase (dari laptop, `.env` menunjuk DB produksi).
- [ ] Seeder izin (`php artisan db:seed --class=RolesAndPermissionsSeeder`) hanya bila ada permission baru.
- [ ] Bucket Supabase ada: `lms-materials`, `lms-submissions`, `lms-quiz-assets`, `lms-announcements`, `lms-event-posters`.
- [ ] Domain Vercel (dan domain kustom) terdaftar di konsol reCAPTCHA.
- [ ] `APP_KEY` tetap sama seperti deployment sebelumnya (jangan diganti).
- [ ] `CRON_SECRET` diisi di Vercel; cron harian terdaftar.
- [ ] `CSP_MODE=report-only` di produksi; periksa pelanggaran di konsol browser sebelum kelak enforce.
- [ ] `LOG_CHANNEL=stderr`, `LOG_LEVEL=warning`, `APP_DEBUG=false`.
- [ ] `GET /health` dan `GET /up` mengembalikan 200.
- [ ] Supabase Advisors (Security/Performance) diperiksa; RLS aktif di semua tabel public.
- [ ] Cadangan database sesuai plan Supabase; contoh manual: `pg_dump "$DATABASE_URL" -Fc -f lms-$(date +%F).dump`.
- [ ] Pemulihan Super Admin: `php artisan lms:reset-password` dijalankan dari laptop dengan `.env` yang menunjuk database produksi.

## 11. Jika ada masalah

| Gejala | Kemungkinan penyebab |
|---|---|
| 502 | FrankenPHP tidak mendengarkan `PORT`; pastikan `Caddyfile` ikut terbawa ke image |
| 500 "No application encryption key" | `APP_KEY` belum diisi di Vercel |
| 500 soal `storage` / `bootstrap/cache` | Folder tidak bisa ditulis; periksa langkah `mkdir` dan `chown` di Dockerfile |
| CSS/JS tidak tampil | `npm run build` gagal di tahap `assets`; lihat log build |
| Error `prepared statement ... does not exist` | Pooler mode transaction; di `config/database.php` (koneksi `pgsql`) tambahkan `'options' => [PDO::ATTR_EMULATE_PREPARES => true]`, atau pakai pooler mode session (port 5432) |
| Login berulang kembali ke halaman login | `SESSION_SECURE_COOKIE=true` tetapi proxy belum dipercaya (langkah 2), atau `APP_URL` salah |
| Unggah berkas besar gagal | Batas ukuran body Vercel Functions (umumnya sekitar 4,5 MB). Cek apakah berlaku di mode container; bila ya, unggah langsung ke Supabase lewat signed upload URL |
| Impor CSV / rekap terpotong | Batas durasi fungsi pada plan Vercel-mu |

## Catatan

- Jangan jalankan `php artisan optimize` atau `config:cache` saat build; env belum tersedia saat itu.
- Antrean `sync` berarti pekerjaan berjalan langsung dalam permintaan; tidak ada worker latar belakang.
- Penjadwal (`schedule:run`) tidak berjalan di Vercel; gunakan Vercel Cron (lihat bagian 7). Pada Hobby, cron hanya sekali sehari; finalisasi kuis tetap terjadi saat halaman terkait dibuka.
- Opsional untuk mempercepat: tambahkan `RUN php artisan event:cache && php artisan view:cache` di akhir tahap `dependencies` pada Dockerfile (setelah `composer dump-autoload`).
- Image bawaan FrankenPHP belum menyertakan `gd`; jika kelak butuh pemrosesan gambar, tambahkan `gd` ke `install-php-extensions`.
