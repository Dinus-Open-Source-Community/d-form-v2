# Backend Consent Field

## Perubahan

- Mendaftarkan `builderType=consent` dengan API type `checkbox` dan menambahkan Consent ke fixture kontrak bersama.
- Memvalidasi `policyVersion`, `policyText`, URL HTTP(S) opsional, serta persyaratan konfigurasi per peserta untuk mode team (`is_append`) dan bundle (`duplicatable`).
- Membuat jawaban Consent sebagai nilai scalar; saat disetujui server menyimpan `agreed`, `agreed_at` UTC ISO-8601, dan `policyVersion` dari metadata field. Nilai bukti dari client tidak dipakai.
- Mencegah bukti Consent pemimpin disalin ke jawaban anggota team. Anggota mencatat persetujuan sendiri ketika menerima undangan. Bundle memetakan persetujuan terpisah dari tiap slot peserta.
- Menambahkan feature test builder, validasi, bukti server, perubahan kebijakan, team, dan bundle.

### Database dan konfigurasi

- Tidak ada migration, perubahan schema, enum `input_type`, atau konfigurasi runtime.

## Keputusan

Pendekatan ini memakai metadata field dan API type `checkbox` yang sudah ada agar tidak menambah kolom atau migration. Bukti persetujuan dibentuk di server dari state checkbox dan versi kebijakan yang tersimpan; menerima `agreed_at` atau `policyVersion` client sebagai bukti ditolak sebagai sumber kebenaran. Untuk team dan bundle, field wajib dikonfigurasi agar setiap peserta memberikan persetujuan sendiri; menyalin jawaban pemimpin ditolak karena tidak membuktikan persetujuan anggota.

## Bukti validasi

| Perintah | Exit | Hasil |
| --- | ---: | --- |
| `docker exec -i -w /app d_form_app php artisan test tests/Feature/Forms/ConsentFieldTest.php` | 0 | 8 passed, 62 assertions |
| `docker exec -i -w /app d_form_app php artisan test tests/Feature/Forms/FormRegistrationTest.php` | 0 | 96 passed, 689 assertions |
| `docker exec -i -w /app d_form_app php artisan test tests/Feature/Forms/TeamBundleParticipantQueryCountTest.php tests/Unit/Support/FormFieldContractTest.php` | 0 | 17 passed, 59 assertions |
| `docker exec -i -w /app d_form_app php artisan test` | 0 | 2.425 passed, 16 skipped, 15.048 assertions |
| `docker exec -i -w /app d_form_app ./vendor/bin/pint --test` | 0 | 1.018 file lulus |
| `git diff --check` | 0 | Lulus |

Build frontend dan ukuran bundle tidak berlaku karena perubahan backend-only.

## Risiko, rollback, dan tindak lanjut

- Risiko integrasi: FE belum mendaftarkan `consent`; fixture kontrak bersama sudah memuat tipe ini sehingga parity FE perlu diselaraskan sebelum integrasi penuh.
- Rollback: revert perubahan aplikasi, fixture, test, dan changelog. Tidak ada migration atau data yang memerlukan pemulihan.
- Tindak lanjut: implementasi UI FE harus menampilkan teks kebijakan sebagai teks biasa dan membuka tautan di tab baru dengan `rel` aman.
- Status Plane: belum diperbarui karena integrasi Plane tidak tersedia pada sesi ini.

## File untuk review

1. `app/Support/FormFieldTypeMapping.php`
2. `app/Support/FormFieldsRequestValidation.php`
3. `app/Services/Form/RulesBuilder.php`
4. `app/Services/Registration/FormAnswerInputMapper.php`
5. `app/Services/Registration/TeamRegistrationSubmitter.php`
6. `app/Http/Controllers/Dashboard/Events/Forms/FormSubmissionController.php`
7. `tests/Feature/Forms/ConsentFieldTest.php`
8. `tests/Fixtures/form-field-contract.json`
