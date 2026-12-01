# Backend Scale Field
## Perubahan

### Backend

- Mendaftarkan `builderType=scale` dengan API type `input` dan menambahkan tipe tersebut ke fixture kontrak bersama. `API_TYPES` tidak berubah.
- Builder memvalidasi `metadata.type=number`, batas integer `scaleMin` dan `scaleMax`, serta rentang inklusif maksimal 5 angka. Kedua batas wajib dikirim bersama; label ujung dan tengah opsional.
- `RulesBuilder` mewajibkan jawaban integer dalam rentang yang dikonfigurasi. `FormAnswerInputMapper` menyimpan jawaban sebagai angka JSON, bukan string.
- Export jawaban menyertakan angka dan label saat pilihan cocok dengan endpoint berlabel atau titik tengah bilangan bulat berlabel. Jika titik tengah matematis pecahan, `middleLabel` tidak dipetakan ke nilai pilihan.
- Menambahkan feature test builder, validasi submission, penyimpanan integer, export label, dan parity registry.

### Database dan konfigurasi

- Tidak ada migration, perubahan schema, enum `input_type`, atau konfigurasi runtime.

### Frontend

- Tidak diubah. FE perlu menghubungkan `minLabel`/`maxLabel` ke deskripsi kontrol untuk screen reader dan menampilkan angka beserta label di answer drawer.

## Keputusan

Scale tetap menggunakan `input` dan metadata builder agar tidak menambah API type atau migration. Kedua batas diwajibkan berpasangan untuk mencegah rentang ambigu; batas dihitung inklusif, sehingga `1–5` berisi tepat 5 titik dan rentang `1–6` ditolak. `middleLabel` hanya berlaku bila rentang memiliki titik tengah integer. Tidak menambahkan tipe jawaban terpisah karena mapper dan export dapat mempertahankan kontrak angka yang sudah ada.

## Bukti validasi

| Perintah | Exit | Hasil |
| --- | ---: | --- |
| `docker exec -i -w /app d_form_app php artisan test tests/Feature/Forms/ScaleFieldTest.php tests/Feature/Dashboard/FormAnswersExportTest.php tests/Unit/Support/FormFieldContractTest.php` | 0 | 17 passed, 118 assertions |
| `docker exec -i -w /app d_form_app ./vendor/bin/pint --test app/Support/FormFieldsRequestValidation.php app/Services/Registration/FormAnswersExportService.php tests/Feature/Forms/ScaleFieldTest.php` | 0 | 3 file lulus |
| `git diff --check` | 0 | Lulus |
| `docker exec -i -w /app d_form_app php artisan test --compact` | 0 | 2.428 passed, 16 skipped, 15.090 assertions. PHPUnit menampilkan peringatan metadata doc-comment yang sudah ada; test skip mengikuti approval drop index redundan. |

Build frontend dan ukuran bundle tidak berlaku karena perubahan backend-only.

## Risiko, rollback, dan tindak lanjut

- Risiko integrasi: FE belum mendaftarkan Scale dalam registry dan belum menampilkan label endpoint secara visual/aksesibel. Fixture parity bersama sudah memuat tipe ini.
- Batas maksimum yang semula 10 titik dipersempit menjadi 5 titik sesuai perubahan permintaan; rentang di luar batas kini ditolak saat menyimpan konfigurasi.
- Rollback: revert perubahan aplikasi, fixture, test, dan changelog. Tidak ada migration atau data yang perlu dipulihkan.
- Tindak lanjut: implementasi FE perlu memastikan label endpoint menjadi accessible description, angka disertai label yang relevan di jawaban, dan registry FE sinkron.
- Status Plane: belum diperbarui karena integrasi Plane tidak tersedia pada sesi ini.

## File untuk review

1. `app/Support/FormFieldTypeMapping.php`
2. `app/Support/FormFieldsRequestValidation.php`
3. `app/Services/Form/RulesBuilder.php`
4. `app/Services/Registration/FormAnswerInputMapper.php`
5. `app/Services/Registration/FormAnswersExportService.php`
6. `tests/Feature/Forms/ScaleFieldTest.php`
7. `tests/Fixtures/form-field-contract.json`
