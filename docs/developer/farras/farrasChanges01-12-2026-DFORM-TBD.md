# Backend Slot Picker

## Referensi dan rencana commit

- Work item: Slot Picker backend; ID Plane belum tersedia dan integrasi Plane tidak tersedia pada sesi ini.
- Rencana commit: `feat: add session slot picker with quota`

## Perubahan

### Backend

- Mendaftarkan `slot_picker` dengan API type `select`; opsi berasal dari sesi form, bukan konfigurasi manual.
- Membatasi satu field slot picker per form dan menolak opsi manual, multiple selection, `is_append`, serta `duplicatable`.
- Menampilkan sesi hari ini dan mendatang beserta status kuota. Submission memvalidasi kepemilikan sesi; sesi lampau atau penuh ditolak dengan HTTP 409.
- Menggabungkan reservasi slot picker dan Choice Cards ke `RegistrationSelectionQuotaService`. Reservasi menghitung satu kursi per peserta, termasuk anggota team/bundle, dan memakai lock form serta sesi dalam transaksi.
- Mencegah penghapusan sesi yang masih direferensikan pendaftaran aktif atau absensi.
- Menggunakan sesi pilihan saat scan, serta menampilkan tanggal dan label sesi pada export dan ringkasan jawaban.

### Frontend

- Tidak ada perubahan; tampilan dan status disabled opsi menjadi tindak lanjut frontend.

### Database

- Tidak ada migration, tabel, kolom, atau perubahan API `input_type`.

### Config

- Tidak ada perubahan.

## Keputusan

Solusi memakai tabel `form_sessions` dan `events.quota` yang sudah ada, dengan satu kursi per peserta pada sesi yang dipilih. Ini mempertahankan kontrak database tanpa endpoint jadwal baru atau counter denormalisasi. API type baru dan migration ditolak karena `select` dan sumber data sesi sudah tersedia. Pemisahan service kuota per tipe juga ditolak agar Choice Cards dan Slot Picker memakai satu implementasi locking dan penghitungan.

## Bukti validasi

| Perintah / pemeriksaan                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        | Exit | Hasil                                                                                                                                                                                       |
| ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---: | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `docker exec -i -w /app d_form_app php artisan test tests/Feature/Forms/SlotPickerFieldTest.php tests/Feature/Forms/FormSessionControllerTest.php tests/Feature/Forms/FormSessionScheduleTest.php tests/Feature/Forms/ChoiceCardsFieldTest.php tests/Feature/Forms/FormRegistrationTest.php tests/Feature/Forms/GuestFormSubmissionTest.php tests/Feature/Forms/FormSubmissionBoundaryTest.php tests/Feature/Forms/TeamInvitationAnswerMappingTest.php tests/Feature/Forms/FormSubmissionControllerCharacterizationTest.php tests/Feature/Forms/FormMultipleSubmissionTest.php tests/Feature/Scan/ClassAttendanceScanTest.php tests/Feature/Scan/GlobalScanTest.php tests/Feature/Dashboard/FormAnswersExportTest.php tests/Unit/Services/RegistrationAnswersSummarizerTest.php tests/Unit/Support/FormFieldContractTest.php` |    0 | 222 passed, 1.387 assertions; 184,16 detik.                                                                                                                                                 |
| `docker exec -i -w /app d_form_app ./vendor/bin/pint --test` pada 20 file PHP yang berubah                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    |    0 | Semua file lulus.                                                                                                                                                                           |
| `git diff --check`                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            |    0 | Lulus.                                                                                                                                                                                      |
| `EXPLAIN` query agregasi reservasi JSON melalui Laravel Query Builder pada MySQL                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                              |    0 | Memakai indeks `form_answers_active_guest_email_form_unique`, estimasi 1 row, `Using where; Using temporary`. Angka estimasi berasal dari dataset lokal dan bukan benchmark skala produksi. |
| Pemeriksaan `database/migrations/`                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            |    0 | Tidak ada migration baru.                                                                                                                                                                   |

Build, lint, typecheck, dan E2E frontend tidak dijalankan karena tidak ada kode frontend yang berubah. Test runner menggunakan SQLite; contention paralel pada MySQL belum diukur.

## Risiko, rollback, dan tindak lanjut

- Penghitungan pilihan membaca nilai dari JSON jawaban; execution plan memakai indeks form, tetapi agregasi dapat memakai temporary table. Uji beban dengan data representatif masih diperlukan.
- Pengujian ini tidak mengukur contention paralel pada MySQL. Verifikasi konkurensi perlu dilakukan pada environment MySQL sebelum rilis.
- Rollback dilakukan dengan revert perubahan aplikasi, test, fixture, dan changelog; tidak ada migration yang perlu dibalik.
- Frontend perlu merender dan menonaktifkan sesi dengan `available: false`; Plane perlu diperbarui setelah work item dapat diidentifikasi.

## File untuk review

1. `app/Services/Registration/RegistrationSelectionQuotaService.php`
2. `app/Services/Form/RulesBuilder.php`
3. `app/Services/Form/FormSessionSchedule.php`
4. `app/Http/Controllers/Dashboard/Events/Forms/FormSessionController.php`
5. `app/Http/Controllers/Dashboard/Scan/GlobalScanController.php`
6. `tests/Feature/Forms/SlotPickerFieldTest.php`
