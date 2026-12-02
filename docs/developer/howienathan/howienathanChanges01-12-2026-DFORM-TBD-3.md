# Menambahkan preset tanggal lahir

## Referensi dan rencana commit

- Work item: DFORM-TBD-3. Referensi Plane belum diberikan.
- Rencana commit: `feat: add birth date preset to form builder`
- Tanggal: 01-12-2026
- Developer: howienathan

## Perubahan

### Frontend

- Menambahkan preset tanggal lahir pada panel Date & Time, dengan batas usia minimum dan maksimum opsional serta inklusif.
- Mengosongkan opsi tanggal yang bertentangan saat preset diaktifkan dan membersihkan batas umur saat preset dimatikan.
- Menampilkan error validasi tanggal lahir tepat di bawah kontrol tanggal, dengan status invalid dan relasi aksesibel ke pesan.
- Memformat jawaban tanggal lahir sebagai tanggal panjang berbahasa Indonesia melalui `formatDateTime`.
- Menambahkan regresi E2E untuk konfigurasi/persistensi preset, penempatan error, dan tampilan jawaban.

### Backend dan database

- Tidak ada perubahan backend, API, atau skema. Validasi preset, perhitungan umur WIB, dan kontrak `minAge`/`maxAge` sudah tersedia.

## Alasan dan keputusan

Solusi memakai kontrak backend dan formatter tanggal Jakarta yang sudah ada, sehingga batas umur tetap divalidasi server dan tidak ada logika tanggal duplikat di frontend. Menambah tipe API atau migrasi ditolak karena kontrak yang diperlukan sudah tersedia.

## Bukti validasi

- `docker exec -i -w /app d_form_app npm run lint`: exit 0, 0 error dan 3 warning pra-ada.
- `docker exec -i -w /app d_form_app npm run typecheck`: exit 0.
- `docker exec -i -w /app d_form_app npm run typecheck:unit`: exit 0.
- `docker exec -i -w /app d_form_app npm run test:unit`: exit 0, 145 file dan 1.504 tes lulus.
- `docker exec -i -w /app d_form_app npm run test:e2e:types`: exit 0.
- `docker exec -i -w /app d_form_app npx prettier --check <changed files>`: exit 0.
- `docker exec -i -w /app d_form_app npm run build`: exit 0.
- `git diff --check`: exit 0.
- Tes desktop dan mobile dengan grep `tanggal lahir`: masing-masing terhenti pada global setup (exit 1), karena `E2E_ARTISAN`, `E2E_BASE_URL`, dan kredensial E2E tidak tersedia.

## Risiko, rollback, dan tindak lanjut

- Risiko utama: alur UI belum terverifikasi melalui browser E2E karena environment E2E tidak dikonfigurasi. Jalankan tes desktop dan mobile setelah variabel environment E2E tersedia.
- Tidak ada perubahan data atau migration. Rollback dengan mengembalikan perubahan komponen, tes E2E, dan changelog terkait.
- Plane tidak tersedia pada sesi ini, sehingga work item belum diperbarui.

## File untuk ditinjau lebih dulu

- `resources/js/components/modules/builder/FieldEditor.vue`
- `resources/js/components/modules/dashboard/FormFillFieldSlotRows.vue`
- `resources/js/components/modules/dashboard/FormFieldAnswerDisplay.vue`
- `tests/e2e/form-preview-dropdown.desktop.spec.ts`
- `tests/e2e/form-submission-boundary.desktop.spec.ts`
- `tests/e2e/form-answer-display-only.desktop.spec.ts`
