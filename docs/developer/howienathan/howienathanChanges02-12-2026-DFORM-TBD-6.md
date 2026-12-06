# Menambahkan combobox dropdown pada form builder

## Referensi dan rencana commit

- Work item: DFORM-36. resources/js/components/ui/searchable-select/SearchableSelect.vue
.
- Rencana commit: `feat: make static dropdowns searchable in the builder`
- Tanggal: 02-12-2026
- Developer: howienathan

## Perubahan

### Frontend

- Semua dropdown statis single-select baru langsung memakai combobox, tanpa toggle pengaturan.
- Klik kontrol dropdown pada kanvas membuka SearchableSelect dan tetap menjaga klik bagian kartu lainnya untuk membuka editor.
- Pencarian menyaring opsi statis di client. Nilai pilihan memakai ID opsi, dan jawaban lama yang tersimpan sebagai label tetap dapat ditampilkan.
- SearchableSelect dipakai pada form peserta, pratinjau builder, undangan tim, dan kanvas. Dropdown dinamis DU serta multi-select tidak ikut diubah.
- Menambahkan tes unit, tes validasi backend, tes backfill, dan skenario E2E desktop/mobile untuk pencarian, keyboard, metadata, serta kompatibilitas jawaban lama.

### Backend dan database

- Tidak ada perubahan endpoint atau kontrak request. Backend tetap membatasi nilai submission pada ID opsi yang diizinkan dan menolak nilai asing dengan 422.
- Migration backfill mengubah metadata dropdown statis single-select lama secara bertahap, membuat ID stabil untuk opsi yang belum memilikinya, dan memakai marker agar rollback hanya membalik flag yang ditambahkan migration.
- Tidak ada perubahan schema dan jawaban peserta tidak ditulis ulang. Rollback mempertahankan ID opsi tambahan agar data existing tidak hilang.

### Config

- Tidak ada perubahan konfigurasi atau dependensi.

## Alasan dan keputusan

ID opsi stabil dipakai sebagai nilai jawaban, sementara label tetap menjadi teks yang dilihat peserta. SearchableSelect yang tersedia dipakai kembali agar filter client-side dan navigasi keyboard konsisten. Toggle ditolak karena permintaan menetapkan perilaku combobox sebagai default, dan mempertahankan metadata lama tanpa backfill akan membuat form lama berbeda dari form baru. Endpoint pencarian baru ditolak karena pilihan bersifat statis; dropdown DU dan multi-select dikecualikan karena kontrak backend-nya berbeda.

Reading this as: kontrol form builder dan peserta untuk penyelenggara dan pendaftar, mengikuti bahasa visual komponen DForm yang sudah ada, dial ENERGY 1 / RHYTHM 1 / MOTION 1. SearchableSelect dipakai tanpa initials karena opsi form bukan identitas orang; tidak ada layout atau aset baru. Kontrol canvas berada di atas trigger kartu agar pilihan dapat digunakan langsung, sementara trigger editor tetap tersedia di bagian kartu yang lain.

## Bukti validasi

- Tes regresi dibuat sebelum implementasi: exit 1 sesuai ekspektasi karena metadata belum searchable dan ID opsi belum dipertahankan.
- `docker exec -i -w /app d_form_app php artisan test`: exit 0, 2.433 passed, 16 skipped, 15.187 assertions; durasi 363.81 detik. Ada warning PHPUnit pra-ada untuk metadata doc-comment.
- `docker exec -i -w /app d_form_app php artisan tinker --execute "dump(DB::select('EXPLAIN SELECT id FROM form_fields WHERE input_type = ? ORDER BY id LIMIT 500', ['selectInput']))"`: exit 0, MySQL memakai PRIMARY index dan `Using where`; estimasi 72 row pada database lokal. Ini mengukur rencana query lokal, bukan performa pada dataset produksi.
- `docker exec -i -w /app d_form_app npm run test:unit -- --maxWorkers=1`: exit 0, 149 file dan 1.524 tes.
- `docker exec -i -w /app d_form_app php artisan test tests/Feature/Migrations/SearchableDropdownBackfillTest.php`: exit 0, 2 tes dan 15 assertion; termasuk 501 field yang melewati batas batch 500.
- `docker exec -i -w /app d_form_app php artisan test tests/Feature/Forms/SearchableDropdownValidationTest.php`: exit 0, 5 tes dan 22 assertion.
- `docker exec -i -w /app d_form_app npx vitest run resources/js/components/modules/builder/__tests__/fieldMapping.test.ts resources/js/components/modules/builder/__tests__/formBuilderFieldFactory.test.ts resources/js/lib/__tests__/formFieldOptions.test.ts`: exit 0, 3 file dan 42 tes.
- `docker exec -i -w /app d_form_app npm run lint`: exit 0, 0 error dan 3 warning pra-ada.
- `docker exec -i -w /app d_form_app npm run typecheck`: exit 0.
- `docker exec -i -w /app d_form_app npm run typecheck:unit`: exit 0.
- `docker exec -i -w /app d_form_app npm run test:e2e:types`: exit 0 sebelum koreksi literal fixture E2E terakhir dari `select` menjadi `selectInput`; koreksi ini tidak mengubah tipe.
- `docker exec -i -w /app d_form_app npx prettier --check resources/js/components/modules/builder/FieldRenderer.vue resources/js/components/modules/builder/FormPreviewDialog.vue resources/js/components/modules/builder/fieldMapping.ts resources/js/components/modules/builder/formBuilderFieldFactory.ts resources/js/components/modules/builder/__tests__/fieldMapping.test.ts resources/js/components/modules/builder/__tests__/formBuilderFieldFactory.test.ts resources/js/components/modules/dashboard/FormFieldAnswerDisplay.vue resources/js/components/modules/dashboard/FormFillFieldSlotRows.vue resources/js/lib/formFieldOptions.ts resources/js/lib/__tests__/formFieldOptions.test.ts resources/js/pages/Dashboard/User/TeamInvitation.vue resources/js/types/form.ts tests/e2e/form-builder-mobile-fab.mobile.spec.ts tests/e2e/form-preview-dropdown.desktop.spec.ts tests/e2e/form-submission-boundary.desktop.spec.ts docs/developer/howienathan/README.md docs/developer/howienathan/howienathanChanges02-12-2026-DFORM-TBD-6.md`: exit 0 sebelum koreksi literal fixture E2E terakhir; perubahan tersebut tidak mengubah format.
- `docker exec -i -w /app d_form_app ./vendor/bin/pint --test`: exit 0, 1.029 file.
- `docker exec -i -w /app d_form_app npm run build`: exit 0, 4.167 modul ditransformasi. Build menampilkan warning `eval` yang sudah ada dari `lottie-web`.
- `git diff --check`: exit 0.
- `docker exec -e E2E_ARTISAN="php artisan" -e E2E_BASE_URL="http://localhost:8000" -i -w /app d_form_app npm run test:e2e:desktop -- --grep "canvas dropdown"`: exit 1 pada global setup karena `E2E_ADMIN_EMAIL` dan `E2E_ADMIN_PASSWORD` tidak tersedia.
- `docker exec -e E2E_ARTISAN="php artisan" -e E2E_BASE_URL="http://localhost:8000" -i -w /app d_form_app npm run test:e2e:mobile -- --grep "combobox dropdown"`: exit 1 pada global setup karena `E2E_ADMIN_EMAIL` dan `E2E_ADMIN_PASSWORD` tidak tersedia.

## Risiko, rollback, dan tindak lanjut

- Perilaku klik dan keyboard di browser desktop/mobile masih memerlukan verifikasi Playwright dengan kredensial E2E.
- Migration melakukan scan bertahap pada `form_fields`; query plan lokal memakai PRIMARY index, tanpa index tambahan agar tidak menambah biaya schema untuk migration satu kali. Ukuran dan waktu pada dataset produksi belum diukur.
- Rollback migration menonaktifkan flag yang ditambahkan migration dan mempertahankan ID opsi. Rollback kode setelah migration memerlukan migration `down()` terlebih dahulu bila form harus kembali ke perilaku lama.
- Plane belum diperbarui karena referensi work item tidak diberikan.

## File untuk ditinjau lebih dulu

- `resources/js/components/modules/builder/FieldRenderer.vue`
- `resources/js/components/modules/builder/formBuilderFieldFactory.ts`
- `resources/js/components/modules/builder/fieldMapping.ts`
- `database/migrations/2026_12_02_000001_backfill_searchable_dropdown_metadata.php`
- `tests/Feature/Migrations/SearchableDropdownBackfillTest.php`
- `tests/Feature/Forms/SearchableDropdownValidationTest.php`
- `resources/js/components/modules/dashboard/FormFillFieldSlotRows.vue`
- `resources/js/components/modules/builder/FormPreviewDialog.vue`
- `resources/js/lib/formFieldOptions.ts`
- `resources/js/pages/Dashboard/User/TeamInvitation.vue`
- `resources/js/components/modules/dashboard/FormFieldAnswerDisplay.vue`
- `tests/e2e/form-preview-dropdown.desktop.spec.ts`
- `tests/e2e/form-builder-mobile-fab.mobile.spec.ts`
- `tests/e2e/form-submission-boundary.desktop.spec.ts`
