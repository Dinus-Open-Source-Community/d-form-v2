# DFORM-REFERRAL-LIMITER — rate limiter referral hilang saat route:cache

- **Work item:** hotfix produksi 02-12-2026 (tanpa nomor Plane), commit direncanakan: `<diisi setelah commit manual>`
- **Tanggal / developer:** 02-12-2026 / sapto
- **Klasifikasi:** bug (production)

## Yang berubah

### Backend

- `app/Providers/RateLimitServiceProvider::boot()` kini mendaftarkan `form-referral-write` dan `form-referral-check`.
- `routes/web/admin/event.php` tidak lagi mendaftarkan kedua limiter tersebut (import `Limit`, `Request`, `RateLimiter` yang jadi tidak terpakai dihapus).
- `app/Services/Reporting/EventReportingQuery.php`: `diffInWeeks()` yang mengembalikan float di-cast `(int)` sebelum dipakai sebagai index array, menghilangkan deprecation `Implicit conversion from float to int loses precision`.

### Test

- `tests/Unit/Routing/RouteRateLimiterPlacementTest.php` baru: gagal bila ada `RateLimiter::for(` di folder `routes/`.

### Database / config

- Tidak ada migration atau perubahan config.

## Kenapa

Produksi menjalankan `php artisan route:cache` di `docker/entrypoint.prod.sh`. Saat route cache aktif, file `routes/**` tidak dimuat, sehingga limiter yang dideklarasikan di dalam route file tidak pernah terdaftar. Request ke `POST .../referral-codes` (buat kode redeem) lalu gagal dengan `MissingRateLimiterException`.

Reproduksi di container:

- tanpa route cache: `RateLimiter::limiter('form-referral-write')` → `true`
- setelah `php artisan route:cache`: `false` (sebelum fix), `du-issuance` tetap `true`
- setelah fix + `route:cache`: `form-referral-write`, `form-referral-check`, `du-issuance` → `true`

Alternatif yang ditolak:

- Menonaktifkan `route:cache` di produksi — menurunkan performa hanya untuk dua limiter.
- Mendaftarkan limiter di `bootstrap/app.php` — melanggar pola yang sudah ada (semua limiter di provider).

## Bukti

- `podman exec -w /app d_form_app php artisan test --filter='RouteRateLimiterPlacementTest|ReferralCodeManagementTest|ReferralCodeCheckTest|DashboardWeeklyKpiTrendsTest|DuRedeemThrottleTest'` → exit 0, 44 passed (183 assertions).
- `podman exec -w /app d_form_app ./vendor/bin/pint --test <4 file>` → exit 0, PASS.
- `podman exec -w /app d_form_app php artisan test` → exit 0, 2418 passed (15000 assertions), 16 skipped (FULLTEXT MySQL, feature flag broadcast, migration approval), durasi 173.65 s. Log: `/tmp/opencode/php-test-full-20261202-110245.log`.
- Reproduksi route cache sebelum/sesudah fix dijalankan di container `d_form_app`; `bootstrap/cache/routes-v7.php` sudah dibersihkan setelah verifikasi.

## Risiko, rollback, follow-up

- Rollback: kembalikan tiga file + hapus test; tidak ada perubahan data.
- Deploy ulang wajib melewati entrypoint (menjalankan `route:cache`), atau jalankan `php artisan optimize` manual agar cache memuat kode baru.
- Follow-up produksi: `LOG_DEPRECATIONS_CHANNEL` di `.env.production` menunjuk channel yang tidak terdefinisi (memicu `Log [deprecations] is not defined` saat deprecation terjadi). Set ke `null`, `daily`, atau `stack`; bukan bug aplikasi.
- Perilaku throttle tidak berubah: tetap 30/menit untuk tulis kode (per user/IP) dan 60/menit untuk cek kode.

## File yang perlu dibaca reviewer

1. `app/Providers/RateLimitServiceProvider.php` (blok `form-referral-*`).
2. `routes/web/admin/event.php` (bagian atas, memastikan tidak ada side effect lain di route file).
3. `tests/Unit/Routing/RouteRateLimiterPlacementTest.php`.
