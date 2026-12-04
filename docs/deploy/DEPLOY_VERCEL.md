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

## 7. Jika ada masalah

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
- Penjadwal (`schedule:run`) tidak berjalan di Vercel; gunakan Vercel Cron bila diperlukan.
- Opsional untuk mempercepat: tambahkan `RUN php artisan event:cache && php artisan view:cache` di akhir tahap `dependencies` pada Dockerfile (setelah `composer dump-autoload`).
- Image bawaan FrankenPHP belum menyertakan `gd`; jika kelak butuh pemrosesan gambar, tambahkan `gd` ke `install-php-extensions`.
