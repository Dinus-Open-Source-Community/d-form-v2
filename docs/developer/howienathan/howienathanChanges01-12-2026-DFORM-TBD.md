# Menggabungkan kontrol tanggal dan jam

## Referensi dan rencana commit

- Work item: DFORM-37. * resources/js/lib/dateTime.ts
* resources/js/components/ui/date-picker/.
- Rencana commit: `fix: combine date and time form fields`
- Tanggal: 01-12-2026
- Developer: howienathan

## Perubahan

### Frontend

- Field baru bertipe date memakai metadata `builderType=date` dan `withTime=true`; palette tidak lagi menawarkan field time terpisah.
- Kontrol tanggal dan jam tampil sebagai satu komponen pada kanvas, pratinjau, dan form isian.
- Nilai lengkap dikirim sebagai ISO dengan offset `+07:00`. Pilihan parsial atau nilai di luar batas tidak dikirim.
- Editor field mempertahankan batas min/max tanggal dan waktu saat menyimpan serta saat berganti mode.
- Jawaban datetime memakai `formatDateTime` varian `date-time`.
- Field time lama tetap dapat dibaca.

### Backend dan database

- Tidak ada perubahan backend, API type, atau skema. Kontrak memakai dukungan datetime yang sudah tersedia.

## Alasan dan keputusan

Solusi ini mengikuti kontrak backend `datePicker` dan `builderType=date`, jadi satu kontrol frontend dapat memenuhi kebutuhan tanpa tipe API atau migrasi baru. Membuat tipe backend date-time terpisah ditolak karena menduplikasi kontrak yang sudah tersedia.

## Bukti validasi

- `docker exec -w /app d_form_app npx prettier --check <changed files>`: exit 0.
- `docker exec -w /app d_form_app npm run typecheck`: exit 0.
- `docker exec -w /app d_form_app npm run typecheck:unit`: exit 0.
- Tes unit terpilih: 3 file, 47 tes lulus.
- `docker exec -w /app d_form_app npm run test:unit`: 143 file, 1.496 tes lulus.
- `docker exec -w /app d_form_app npm run lint`: exit 0, satu warning pra-ada pada `ProfileConnectionsPanel.vue`.
- `docker exec -w /app d_form_app npm run test:e2e:types`: exit 0.
- `docker exec -w /app d_form_app npm run build`: exit 0. Build mencatat warning `eval` dari dependency `lottie-web`.
- `git diff --check`: exit 0.
- `npm run test:e2e -- tests/e2e/form-preview-dropdown.desktop.spec.ts`: terhalang sebelum tes dimulai, exit 1 karena executable Chromium Playwright belum terpasang di container.

## Risiko, rollback, dan tindak lanjut

- Risiko utama adalah browser E2E belum dijalankan. Jalankan setelah Chromium Playwright tersedia dan verifikasi alur pratinjau serta form isian.
- Tidak ada perubahan data atau migration. Rollback dengan mengembalikan integrasi komponen, mapping metadata, dan perubahan palette frontend.
- Tidak ada referensi Plane yang tersedia pada permintaan ini, jadi work item belum diperbarui.

## File untuk ditinjau lebih dulu

- `resources/js/components/core/FormDateTimePicker.vue`
- `resources/js/lib/formDateTime.ts`
- `resources/js/components/modules/builder/FieldEditor.vue`
- `resources/js/components/modules/builder/fieldMapping.ts`
- `resources/js/components/modules/builder/FormPreviewDialog.vue`
- `resources/js/components/modules/dashboard/FormFillFieldSlotRows.vue`
- `resources/js/components/modules/dashboard/FormFieldAnswerDisplay.vue`
