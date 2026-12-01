# Backend Matrix Field

## Perubahan

- Mendaftarkan `builderType=matrix` dengan API type `checkbox` dan menambahkan tipe tersebut ke fixture kontrak bersama.
- Memvalidasi metadata `rows`, `columns`, dan `requiredPerRow`; daftar baris/kolom wajib berisi ID dan label nonkosong, dengan ID unik pada tiap daftar.
- Memvalidasi jawaban sebagai pasangan row ID ke column ID. Server menolak row/column yang tidak dikenal dan mewajibkan semua baris atau minimal satu jawaban sesuai konfigurasi.
- Menyimpan map jawaban mengikuti urutan baris dari metadata.
- Mengekspor Matrix sebagai satu kolom CSV per baris, menggunakan label baris dan kolom, bukan JSON mentah.
- Menambahkan feature test builder, validasi submission, urutan penyimpanan, dan ekspor.

## Keputusan

Matrix menggunakan API type `checkbox` dan metadata karena API type lama telah mencakup bentuk input ini; menambah enum atau migration tidak diperlukan. Validasi custom yang menerima ID dari metadata dipilih daripada memakai opsi checkbox biasa, karena setiap baris punya pilihan kolom tunggal dan konfigurasi berbeda.

## Bukti validasi

| Perintah | Exit | Hasil |
| --- | ---: | --- |
| `docker exec -i -w /app d_form_app php artisan test tests/Feature/Forms/MatrixFieldTest.php tests/Feature/Forms/FormRegistrationTest.php tests/Feature/Dashboard/FormAnswersExportTest.php tests/Unit/Support/FormFieldContractTest.php` | 0 | 115 passed, 812 assertions. |
| `docker exec -i -w /app d_form_app ./vendor/bin/pint --test` | 0 | 1.021 file lulus. |
| `docker exec -i -w /app d_form_app php artisan test` | 0 | 2.433 passed, 16 skipped, 15.139 assertions. |
| `git diff --check` | 0 | Lulus. |

Build frontend tidak relevan untuk perubahan backend-only.

## Risiko, rollback, dan tindak lanjut

- Tidak ada migration atau perubahan kolom; rollback dilakukan dengan revert perubahan aplikasi, fixture, test, dan changelog.
- UI Matrix dan perilaku responsif 375 px berada di lingkup frontend, bukan perubahan ini.
- Status Plane: belum diperbarui pada sesi ini.

## File untuk review

1. `app/Support/FormFieldTypeMapping.php`
2. `app/Support/FormFieldsRequestValidation.php`
3. `app/Services/Form/RulesBuilder.php`
4. `app/Rules/MatrixAnswer.php`
5. `app/Services/Registration/FormAnswerInputMapper.php`
6. `app/Services/Registration/FormAnswersExportService.php`
7. `tests/Feature/Forms/MatrixFieldTest.php`
8. `tests/fixtures/form-field-contract.json`
