# Menambahkan input nominal Rupiah ke form builder

## Referensi dan rencana commit

- Work item: DFORM-35. * resources/js/lib/formatRupiahPrice.ts
* app/Services/Form/FormPriceService.php.
- Rencana commit: `feat: add currency amount field to form builder`
- Tanggal: 02-12-2026
- Developer: howienathan

## Perubahan

### Frontend

- Menambahkan item “Nominal Rupiah” di kategori Content, tetap memakai field `number` dengan `metadata.rules.format=currency`.
- Menambahkan opsi format Currency pada editor field Number, termasuk factory dan payload drag desktop/mobile.
- Memformat digit Rupiah saat peserta mengetik, menolak huruf, tanda minus, desimal, dan pengelompokan yang tidak valid; nilai kosong tetap kosong.
- Menampilkan error validasi dekat input dan memformat jawaban Currency menggunakan `formatRupiahPrice`.
- Menambahkan tes unit untuk palette, pemetaan payload, factory, normalisasi input, dan format jawaban serta E2E desktop.

### Backend dan database

- Memakai validasi currency dan batas `metadata.max` yang sudah tersedia; tidak mengubah `FormPriceService` atau skema.
- Menjaga nominal tetap integer di penyimpanan. Pada payload tampilan dashboard dan undangan tim, jawaban Currency dikirim sebagai digit-string agar nilai di atas `Number.MAX_SAFE_INTEGER` tidak dibulatkan JavaScript.
- Menambahkan regresi feature test untuk batas `max`, jawaban kosong, validasi input, dan presisi payload tampilan.

## Alasan dan keputusan

Field `number` dengan metadata format Currency menjaga kontrak builder/backend yang sudah ada dan membedakan input nominal dari field Price yang dihitung server. Mengubah tipe field backend atau `FormPriceService` ditolak karena tidak diperlukan dan berisiko mengubah perilaku harga yang sudah ada. Nilai integer dipertahankan di database; digit-string hanya dipakai melintasi boundary tampilan agar presisi tidak hilang.

## Bukti validasi

- Tes unit terpilih sebelum implementasi: exit 1, tes baru gagal sesuai harapan; sesudah implementasi tes terkait lulus.
- `docker exec -i -w /app d_form_app npm run test:unit`: exit 1 pada dua percobaan karena tes pemindaian import boundary melewati timeout 5 detik saat suite berjalan paralel; tes yang sama terisolasi lulus.
- `docker exec -i -w /app d_form_app npm run test:unit -- --maxWorkers=1`: exit 0, 148 file dan 1.521 tes lulus.
- `docker exec -i -w /app d_form_app npm run lint`: exit 0, 0 error dan 3 warning pra-ada.
- `docker exec -i -w /app d_form_app npm run typecheck`: exit 0.
- `docker exec -i -w /app d_form_app npm run typecheck:unit`: exit 0.
- `docker exec -i -w /app d_form_app npm run test:e2e:types`: exit 0.
- `docker exec -i -w /app d_form_app npm run build`: exit 0.
- `docker exec -i -w /app d_form_app ./vendor/bin/pint --test`: exit 0, 1.027 file lulus.
- `docker exec -i -w /app d_form_app php artisan test`: exit 0, 2.429 tes lulus, 16 dilewati, 15.160 assertions.
- `docker exec -i -w /app d_form_app php artisan test --filter=FormAnswersPaginationTest`: exit 0, 4 tes lulus, 63 assertions, termasuk payload nominal di atas `Number.MAX_SAFE_INTEGER`.
- `docker exec -i -w /app d_form_app php artisan test --filter=TeamInvitationAnswerMappingTest`: exit 0, 8 tes lulus, 79 assertions, termasuk presisi jawaban undangan.
- `docker exec -i -w /app d_form_app php artisan test --filter=FieldInputPatternValidationTest`: exit 0, 24 tes lulus, 170 assertions.
- `docker exec -i -w /app d_form_app npm run test:e2e:desktop -- --grep "Currency|currency input"`: exit 1 saat global setup karena `E2E_ARTISAN` tidak dikonfigurasi; tidak mencapai assertion aplikasi.
- Mobile E2E belum dijalankan karena environment E2E belum dikonfigurasi.
- `git diff --check`: exit 0.

## Risiko, rollback, dan tindak lanjut

- Perilaku browser desktop/mobile belum terverifikasi melalui E2E runtime. Siapkan konfigurasi E2E (`E2E_ARTISAN`, URL, dan kredensial pengujian) lalu jalankan skenario Currency.
- Tidak ada migration atau perubahan data. Rollback dengan menghapus item palette dan format Currency, helper input/presentasi, serta validasi dan tes terkait.
- Plane belum diperbarui karena referensi work item tidak tersedia pada sesi ini.

## File untuk ditinjau lebih dulu

- `resources/js/components/modules/builder/formBuilderPalette.ts`
- `resources/js/components/modules/builder/FieldEditor.vue`
- `resources/js/components/modules/dashboard/FormFillFieldSlotRows.vue`
- `resources/js/components/modules/dashboard/FormFieldAnswerDisplay.vue`
- `resources/js/lib/formCurrencyInput.ts`
- `resources/js/lib/formatRupiahPrice.ts`
- `app/Support/FormCurrencyAnswer.php`
- `app/Services/Registration/FormAnswerInputMapper.php`
- `app/Http/Controllers/Dashboard/Events/Forms/FormController.php`
- `app/Http/Controllers/Dashboard/User/TeamInvitationController.php`
- `tests/Feature/Forms/FieldInputPatternValidationTest.php`
- `tests/Feature/Dashboard/FormAnswersPaginationTest.php`
