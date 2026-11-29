# Standar API LMS (`/api/v1`)

## Format respons
Sukses:
```json
{ "data": { ... }, "meta": {} }
```
Daftar (paginasi): `data` berisi array, `meta` berisi `current_page`, `per_page`, `total`.

Gagal:
```json
{ "message": "Pesan untuk pengguna", "errors": { "field": ["detail"] } }
```
`errors` hanya ada pada validasi (422).

## Status code
200 OK · 201 dibuat · 204 tanpa isi · 401 belum login · 403 tidak berhak · 404 tidak ada · 422 validasi gagal · 429 terlalu banyak request.

## Aturan
1. Controller tipis: validasi di `FormRequest`, logika di `Service`/`Action` (pakai `DB::transaction`), output lewat API Resource. Turunkan dari `App\Http\Controllers\Api\ApiController`.
2. Otorisasi memakai Policy / middleware `permission:` (Spatie). Jangan cek role di controller.
3. Route sumber daya bersarang di `course-offerings/{id}/...` sesuai blueprint.
4. Semua endpoint selain `health` memakai `auth:sanctum`.
5. Upload memakai limiter `throttle:uploads`; file disimpan di bucket privat dan diakses via signed URL.
6. Jangan membocorkan pesan exception mentah; log dengan `report()`.
7. Primary key UUID; jangan menerima ID berurutan.

## Autentikasi
Frontend Blade (same-origin) memakai cookie session + CSRF (Sanctum stateful). Token pribadi hanya bila ada klien non-browser.
