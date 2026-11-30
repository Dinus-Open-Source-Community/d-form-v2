# DFORM-SSO-TIMEOUT — batas waktu dan log durasi panggilan OAuth

- **Work item:** tidak ada ID Plane di sesi ini; scope ditetapkan user setelah audit SSO 02-12-2026.
- **Planned commit:** `perf(auth): bound SSO OAuth calls with timeouts and per-hop timing logs` (belum di-commit atas instruksi user).
- **Date:** 02-12-2026
- **Developer:** sapto

## What changed

### Backend
- Baru: `app/Services/Auth/Socialite/OAuthHttpClientFactory.php` — client Guzzle untuk panggilan OAuth keluar dengan `connect_timeout` 3 s dan `timeout` 8 s, plus middleware pencatat `oauth_http` (`provider`, `method`, `path`, `status`, `error`, `ms`) per request.
- `app/Services/Auth/Socialite/DoscomSsoProvider.php` — override `getHttpClient()` memakai client di atas. Client yang sudah dipasang lewat `setHttpClient()` (dipakai tes) tetap dihormati.

### Database / config
Tidak ada migration, route baru, config baru, atau dependency baru.

## Why
Audit menemukan callback login SSO hanya melakukan kerja app 4 query (< 100 ms), tetapi memanggil SSO dua kali secara serial (POST `/token`, GET `/userinfo`) memakai `new Client([])` dari Socialite (`vendor/laravel/socialite/src/Two/AbstractProvider.php:447`) yang tidak punya timeout. Akibatnya latency/hang SSO menjadi latency login tanpa batas atas; callback dengan state valid tidak menjawab ≥ 60 s dan baru diputus ingress di detik ke-60.

Alternatif ditolak: mengubah `BaseOAuthController` (mock Socialite di tes memakai kontrak `Provider`, bukan `AbstractProvider`); memasang timeout di provider Google/GitHub (di luar scope keluhan); menambah opsi config baru (dua angka tetap di satu kelas sudah cukup).

## Evidence
- Audit produksi: callback state valid + code invalid → 60.09 s, 60.03 s, 60.03 s (3×, koneksi ditutup ingress). Path sama di lokal 0.39–0.56 s.
- Query log callback lokal: 4 query. Linker user lama 4 query/30 ms, user baru 7 query/24 ms.
- Test baru `tests/Unit/Services/Auth/Socialite/OAuthHttpClientFactoryTest.php`: 4 passed (7 assertions).
- `php artisan test --filter=DoscomSso`: 10 passed (52 assertions).
- `./vendor/bin/pint --test app/Services/Auth/Socialite tests/Unit/Services/Auth/Socialite`: PASS.
- Verifikasi runtime lokal (setelah `octane:reload`): log `oauth_http {"provider":"doscom-sso","path":"/token","status":401,"ms":282}` dengan `request_id` ikut terpasang.
- Full `php artisan test`: 2422 passed, 16 skipped (15042 assertions), 186.94 s.
- Probe batas waktu nyata via client yang sama: `http://192.0.2.1/token` gagal `ConnectException` di 3024 ms, `http://sso.doscom.org:81/token` di 3002 ms.

## Risks / rollback
- Timeout 8 s memotong login yang SSO-nya lebih lambat dari itu; user melihat pesan gagal yang sudah ada (`Gagal masuk dengan akun Doscom`). Naikkan konstanta bila terlalu ketat.
- Ini bukan perbaikan kecepatan SSO: bila SSO lambat, login tetap lambat sampai 8 s. Rollback cukup menghapus override `getHttpClient()`.
- Setelah deploy, baca `oauth_http` di log prod untuk membuktikan hop mana yang lambat sebelum menyentuh sisi SSO.

## Files to read first
1. `app/Services/Auth/Socialite/OAuthHttpClientFactory.php`
2. `app/Services/Auth/Socialite/DoscomSsoProvider.php`
3. `tests/Unit/Services/Auth/Socialite/OAuthHttpClientFactoryTest.php`
