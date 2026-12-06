# Menambahkan rentang tanggal dalam satu field

## Referensi dan rencana commit

- Work item: DFORM-TBD-8. Referensi Plane belum diberikan.
- Rencana commit: `feat: add single-field date ranges`
- Tanggal: 06-12-2026
- Developer: howienathan

## Perubahan

### Frontend

- Menambahkan preset Rentang Tanggal pada kategori Date & Time. Preset tetap memakai satu field `date` dengan metadata `range: true`, bukan tipe atau field baru.
- Menambahkan kontrol tanggal mulai dan selesai pada preview, form isi, dan konfirmasi anggota. Pasangan disimpan dalam satu jawaban field.
- Menolak pasangan parsial dan tanggal selesai sebelum tanggal mulai di client; field wajib juga meminta kedua ujung. Validasi backend tetap menjadi sumber kebenaran.
- Menampilkan jawaban melalui varian `date-range` dari `formatDateTime` yang sudah tersedia.
- Mempertahankan satu metadata key `range` di titik baca/tulis karena key tersebut merupakan kontrak serialisasi builder-server.
- Menambahkan tes unit dan E2E untuk preset desktop/mobile, pasangan jawaban, validasi client, dan tampilan rentang.

### Backend, database, dan konfigurasi

- Tidak ada perubahan backend, database, konfigurasi, atau dependensi. `FormDateRange` dan tes feature yang sudah ada membuktikan server telah menerima pasangan, menyimpan satu array, dan menolak urutan atau pasangan yang tidak valid dengan 422.

## Alasan dan keputusan

Pendekatan ini mempertahankan satu field date dan kontrak backend yang sudah tersedia. Dua field terpisah ditolak karena melanggar kebutuhan dan mengubah bentuk jawaban; builder type baru serta migration juga ditolak karena tidak diperlukan. Validasi client hanya memberi umpan balik awal, sementara server tetap menentukan validitas akhir. Kontrol tanggal dan formatter yang ada digunakan kembali agar perilaku serta format tetap konsisten.

## Bukti validasi

- `docker exec -i -w /app d_form_app npm run test:unit -- --maxWorkers=1`: exit 0, 151 file dan 1.536 tes lulus. Run paralel awal terkena timeout pada tes import-boundary yang memindai workspace; run serial menyelesaikan seluruh suite.
- `docker exec -i -w /app d_form_app npm run typecheck:unit`: exit 0.
- `docker exec -i -w /app d_form_app npm run typecheck`: exit 0.
- `docker exec -i -w /app d_form_app npm run lint`: exit 0, 0 error dan 3 warning pra-ada di `FormAnswersPanel.vue` dan `ProfileConnectionsPanel.vue`.
- `docker exec -i -w /app d_form_app npm run build`: exit 0, 4.169 modul ditransformasi. Ukuran bundle tidak diukur karena perubahan tidak mencakup code splitting atau vendor berat.
- `docker exec -i -w /app d_form_app npm run test:e2e:types`: exit 0.
- `docker exec -i -w /app d_form_app php artisan test --filter=FormDateRangeValidationTest`: exit 0, 10 tes dan 42 assertion lulus.
- `npx prettier --check` untuk semua file frontend dan E2E yang diubah: exit 0.
- `git diff --check`: exit 0.
- E2E desktop dan mobile belum mencapai tes browser: global setup berhenti dengan exit 1 karena `E2E_ADMIN_EMAIL` dan `E2E_ADMIN_PASSWORD` tidak dikonfigurasi. Percobaan awal juga memakai URL host yang tidak dapat dijangkau dari container; setelah diarahkan ke `127.0.0.1:8000`, preflight mengonfirmasi kredensial pengujian yang hilang.

## Risiko, rollback, dan tindak lanjut

- Risiko rendah: perubahan hanya menambah metadata dan alur tampilan client; backend serta schema tidak berubah.
- Rollback: hapus preset, kontrol, validasi, dan formatting date-range di frontend. Tidak ada migration atau data baru yang perlu dibalik.
- Tindak lanjut: jalankan skenario E2E desktop/mobile setelah kredensial admin E2E tersedia.
- Plane belum diperbarui karena referensi work item belum diberikan.

## File untuk ditinjau lebih dulu

- `resources/js/components/modules/builder/formBuilderPalette.ts`
- `resources/js/components/modules/builder/FieldEditor.vue`
- `resources/js/components/modules/dashboard/FormFillFieldSlotRows.vue`
- `resources/js/hooks/useFormFillValidation.ts`
- `resources/js/lib/formDateRange.ts`
- `resources/js/components/modules/dashboard/FormFieldAnswerDisplay.vue`
- `tests/e2e/form-submission-boundary.desktop.spec.ts`
