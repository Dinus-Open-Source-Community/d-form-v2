# Backend Field Type Registry

## Ringkasan
Fondasi sinkronisasi tipe field baru — bagian backend


## Perubahan

- `FormFieldTypeMapping` menjadi registry backend `builderType` → API type dan satu sumber daftar `DISPLAY_ONLY_BUILDER_TYPES`.
- `FormFieldsRequestValidation` menerima hanya `builderType` yang terdaftar; `builderType` yang tidak dikenal ditolak dengan HTTP 422. Nilai yang tidak dikirim tetap kompatibel.
- `RulesBuilder`, `FormAnswersExportService`, `FormPriceService`, dan validasi field memakai helper bersama untuk membaca `metadata.builderType`.
- Daftar display-only pada `RulesBuilder` dipertahankan sebagai alias ke sumber pusat; export dan validasi memakai helper yang sama.
- Test parity membandingkan registry backend, API types, dan display-only types dengan `tests/fixtures/form-field-contract.json`.

### Database dan konfigurasi

- Tidak ada perubahan migration, schema, enum `input_type`, `API_TYPES`, atau konfigurasi.

## Keputusan

Solusi ini menjaga satu registry runtime untuk konsumen backend, dengan fixture kontrak bersama sebagai pemeriksaan parity lintas PHP/TypeScript. Menyalin daftar pada setiap consumer ditolak karena mudah drift; membaca fixture di runtime ditolak karena mengikat aplikasi produksi pada file test.

Penolakan `builderType` yang tidak dikenal menyelaraskan batas request dengan registry yang terdaftar. Field lama yang tidak mengirim `builderType` tetap diterima.

## Bukti validasi

| Perintah | Exit | Hasil |
| --- | ---: | --- |
| `docker exec -i -w /app d_form_app php artisan test tests/Unit/Support/FormFieldContractTest.php tests/Feature/Forms tests/Feature/Dashboard/FormAnswersExportTest.php` | 0 | 773 passed, 3 skipped, 4.076 assertions |
| `docker exec -i -w /app d_form_app ./vendor/bin/pint --test` | 0 | 1.011 file lulus |
| `git diff --check` | 0 | Lulus |
| `docker exec -i -w /app d_form_app php artisan test` | 2 | 2.398 passed, 16 skipped, 3 failed. Gagal di luar perubahan ini: `ProfilePageTest` mengharapkan 2 koneksi tetapi mendapat 3; `MigrationRollbackTest` tidak menemukan `docs/runbook/database-migrations.md` (satu assertion dan satu error). Perintah full suite dimulai sebelum konsolidasi akhir helper metadata; suite terkait setelah konsolidasi lulus seperti tercantum di atas. |

Build frontend dan ukuran bundle tidak berlaku karena tidak ada file frontend yang diubah.

## Risiko, rollback, dan tindak lanjut

- Risiko perilaku: string `builderType` yang tidak terdaftar kini menghasilkan 422 pada penyimpanan field.
- Rollback: revert perubahan aplikasi dan test; tidak ada migration atau data yang perlu dipulihkan.
- Tindak lanjut frontend: pastikan parity test juga gagal bila registry/flags frontend memiliki tipe tambahan yang belum ada di fixture, dan pastikan drawer memakai helper display-only frontend.

## File untuk review

1. `app/Support/FormFieldTypeMapping.php`
2. `app/Support/FormFieldsRequestValidation.php`
3. `app/Services/Form/RulesBuilder.php`
4. `app/Services/Form/FormPriceService.php`
5. `app/Services/Registration/FormAnswersExportService.php`
6. `tests/Unit/Support/FormFieldContractTest.php`
7. `tests/Feature/Forms/FormBuilderHttpTest.php` dan `tests/Feature/Dashboard/FormAnswersExportTest.php`
