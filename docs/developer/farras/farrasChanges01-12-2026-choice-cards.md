# Backend Choice Cards

## Referensi dan rencana commit

- Referensi work item: belum diberikan; Plane tidak dapat diperbarui dari tool yang tersedia.
- Rencana commit: `feat: add choice cards with option quotas`

## Perubahan

### Backend

- Mendaftarkan `builderType=choice_cards` dengan API type `radio`; ID opsi tervalidasi sebagai nilai tunggal milik field.
- Memvalidasi metadata opsi, termasuk label, harga nonnegatif, kuota opsional, serta path gambar dari direktori upload form.
- Menambahkan `ChoiceCardQuotaService` untuk mengirim status ketersediaan dan menolak reservasi yang melebihi kuota dengan HTTP 409.
- Menggunakan service kuota di submission tunggal, guest, team, bundle, dan jawaban appendable saat undangan dikonfirmasi. Penghitungan mengecualikan jawaban yang ditolak atau undangan yang ditolak/kedaluwarsa.
- Menyerialkan pemesanan melalui lock form dan mengunci field terkait untuk mencegah oversell pada submission bersamaan.
- Mengubah export CSV/ZIP dan ringkasan jawaban agar menampilkan label kartu, bukan ID.
- Harga kartu tetap sebagai metadata tampilan; `FormPriceService` tidak diubah.

### Database

- Tidak ada migration, tabel, atau perubahan `input_type`. Jawaban tetap menyimpan satu ID opsi sebagai string.

### Frontend

- Tidak ada perubahan frontend. Payload fill menyediakan `metadata.options[].available`; UI perlu memakai flag tersebut untuk menonaktifkan kartu yang penuh.

## Keputusan

Implementasi memakai `FormAnswer` aktif sebagai sumber penggunaan kuota, tanpa tabel/counter baru. Ini menghindari drift state dan memenuhi batas tanpa migration; row lock form menyerialkan reservasi. Menambah API type atau mengubah `FormPriceService` ditolak karena tipe `radio` sudah ada dan harga kartu tidak boleh memengaruhi transaksi.

## Bukti validasi

| Perintah / pemeriksaan | Exit | Hasil |
| --- | ---: | --- |
| `docker exec -i -w /app d_form_app php artisan test tests/Feature/Forms/ChoiceCardsFieldTest.php tests/Feature/Forms/FormRegistrationTest.php tests/Feature/Forms/GuestFormSubmissionTest.php tests/Feature/Forms/FormSubmissionBoundaryTest.php tests/Feature/Forms/FormImageUploadValidationTest.php tests/Feature/Dashboard/FormAnswersExportTest.php tests/Unit/Services/RegistrationAnswersSummarizerTest.php` | 0 | 167 passed, 1.032 assertions. |
| `docker exec -i -w /app d_form_app php artisan test tests/Feature/Forms/ChoiceCardsFieldTest.php tests/Feature/Forms/FormRegistrationTest.php tests/Feature/Forms/TeamInvitationAnswerMappingTest.php` | 0 | 108 passed, 813 assertions; dijalankan ulang setelah finalisasi jalur konflik kuota dan append. |
| `docker exec -i -w /app d_form_app ./vendor/bin/pint --test` untuk file PHP yang berubah | 0 | 14 file lulus. |
| `git diff --check` | 0 | Lulus. |
| `EXPLAIN` query hitung kuota via Laravel Query Builder | 0 | Memilih indeks `form_answers_active_guest_email_form_unique`; estimasi 1 row, `Using where`. |
| Pemeriksaan perubahan `database/migrations/` | 0 | Tidak ada migration baru. |

Build frontend tidak dijalankan karena perubahan ini backend-only.

## Risiko, rollback, dan tindak lanjut

- Perubahan tidak membutuhkan migrasi; rollback dengan revert file aplikasi, tes, dan changelog terkait.
- Perubahan kuota saat metadata kartu diedit dapat memengaruhi pilihan berikutnya; jawaban yang sudah tersimpan tetap menjadi bagian dari penggunaan kuota kecuali ditolak atau undangannya berakhir.
- UI harus menampilkan dan menonaktifkan opsi `available: false`; E2E responsif berada pada lingkup frontend.
- Plane belum diperbarui karena akses Plane tidak tersedia.

## File untuk review

1. `app/Services/Registration/ChoiceCardQuotaService.php`
2. `app/Support/FormFieldsRequestValidation.php`
3. `app/Services/Form/RulesBuilder.php`
4. `app/Http/Controllers/Dashboard/User/TeamInvitationController.php`
5. `app/Services/Registration/FormAnswersExportService.php`
6. `tests/Feature/Forms/ChoiceCardsFieldTest.php`
