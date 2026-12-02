# Backend Kuota Opsi Form

## Referensi dan rencana commit

- Work item: opsi kuota bersama untuk Choice Cards dan Slot Picker; ID Plane belum diberikan.
- Rencana commit: `feat: centralize form selection quota reservations`

## Perubahan

### Backend

- Memusatkan pemeriksaan kuota dan ketersediaan Choice Cards serta Slot Picker di `RegistrationSelectionQuotaService`.
- Mengelompokkan hitungan reservasi opsi Choice Cards dalam satu query per field, sekaligus memakai helper hitungan yang sama untuk fill payload dan validasi reservasi.
- Menambahkan regresi bahwa penolakan review, penolakan undangan, dan penghapusan jawaban melepaskan kapasitas. Pengulangan perubahan status tidak menambah pelepasan.
- Menambahkan regresi opsi Choice Cards tanpa kuota agar tetap dapat dipilih.
- Menyiapkan tes race opt-in berbasis dua proses dan lock MySQL: reservasi pertama memegang kursi terakhir; submission kedua harus menunggu dan berakhir sebagai konflik 409.

### Database

- Tidak ada migration, counter baru, atau perubahan skema.
- Kuota dihitung dari jawaban yang masih aktif. Penolakan/pembatalan mengubah state jawaban; kapasitas tersedia kembali dari hasil hitungan tanpa operasi decrement terpisah yang berisiko dijalankan dua kali.

### Frontend dan config

- Tidak ada perubahan.

## Keputusan

Jawaban aktif tetap menjadi sumber kebenaran. Counter denormalisasi dan migration ditolak karena status review/undangan sudah menentukan apakah jawaban menahan kursi; menghitung ulang state membuat retry idempoten tanpa counter yang bisa dikurangi dua kali. Penghitungan grouped query dipilih untuk menghindari satu query per opsi Choice Cards.

## Bukti validasi

| Perintah / pemeriksaan                                                                                                                      | Exit | Hasil                                                                                                                                                  |
| ------------------------------------------------------------------------------------------------------------------------------------------- | ---: | ------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Tes backend terarah untuk kuota, Choice Cards, Slot Picker, submission team/bundle/guest, review, dan batas submission                      |    0 | 206 passed, 1.274 assertions; 2 tes race dilewati pada konfigurasi SQLite.                                                                             |
| `./vendor/bin/phpunit --configuration=phpunit.race.xml tests/Feature/Forms/RegistrationSelectionQuotaConcurrencyTest.php --display-skipped` |    0 | 2 tes dilewati; koneksi ke target `d_form_test` gagal autentikasi (`Access denied` untuk user race config).                                            |
| Pint pada service dan dua test file baru                                                                                                    |    0 | Lulus.                                                                                                                                                 |
| `php -l` pada service dan dua test file baru                                                                                                |    0 | Tidak ada syntax error.                                                                                                                                |
| `EXPLAIN` pada query hitung reservasi grouped JSON di MySQL                                                                                 |    0 | Memakai indeks `form_answers_active_guest_email_form_unique`; estimasi 1 row, `Using where; Using temporary`. Estimasi lokal bukan benchmark produksi. |
| `git diff --check`                                                                                                                          |    0 | Lulus.                                                                                                                                                 |

Tes race concurrency nyata belum terukur: koneksi race config tidak dapat mengakses `d_form_test`. Pembuatan atau penyiapan database baru tidak disetujui, sehingga tes tidak dialihkan ke database aplikasi.

## Risiko, rollback, dan tindak lanjut

- Persyaratan stress test MySQL sebelum merge masih terbuka. Sediakan kredensial yang dapat mengakses database disposable berakhiran `_test`, pastikan skemanya tersedia, lalu jalankan tes race dengan `phpunit.race.xml`.
- Penghitungan pilihan memakai JSON; execution plan menunjukkan temporary table. Uji beban dengan data representatif masih diperlukan.
- Rollback dengan revert service, test, dan changelog; tidak ada migration yang perlu dibalik.
- Plane belum diperbarui karena ID work item tidak tersedia.

## File untuk review

1. `app/Services/Registration/RegistrationSelectionQuotaService.php`
2. `app/Observers/FormAnswerObserver.php`
3. `app/Services/Form/FormAnswerReviewService.php`
4. `tests/Feature/Forms/RegistrationSelectionQuotaServiceTest.php`
5. `tests/Feature/Forms/RegistrationSelectionQuotaConcurrencyTest.php`
