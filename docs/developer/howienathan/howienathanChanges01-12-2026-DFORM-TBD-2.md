# Menyelaraskan registry tipe field frontend

## Referensi dan rencana commit

- Work item: DFORM-TBD-2. Nomor Plane belum tersedia.
- Rencana commit: `refactor: align frontend field type registry`
- Tanggal: 01-12-2026
- Developer: howienathan

## Perubahan

### Frontend

- Menjadikan `TFormBuilderType` dan `BUILDER_FIELD_TYPE_FLAGS` kontrak registry tipe frontend yang lengkap, dengan daftar runtime yang bisa diuji.
- Menambahkan parity test terhadap fixture kontrak bersama untuk tipe builder, tipe API, dan daftar display-only.
- Menjadikan metadata presentasi field bertipe penuh dan menguji cakupannya terhadap fixture yang sama.
- Menambahkan pemeriksaan bahwa setiap tipe palette terlihat atau sengaja dikecualikan.
- Memusatkan daftar display-only untuk pemetaan builder dan fill, serta menolak answer key dan nilai awal untuk field display-only.
- Menambahkan `readMetaBuilderType` untuk menerima hanya `builderType` terdaftar dan menggunakannya pada pembaca metadata.
- Memperketat `IBuilderField.type` agar hanya menerima tipe yang terdaftar.
- Menambahkan E2E untuk memastikan field display-only tidak muncul di tabel jawaban maupun drawer detail.

### Backend dan database

- Tidak ada perubahan backend, API, atau skema database. Kontrak backend yang ada tetap dipakai melalui fixture bersama.

## Alasan dan keputusan

Solusi ini memakai registry bertipe dan fixture parity agar perbedaan kontrak antar-layer gagal di tes. Satu koleksi display-only mencegah fill dan drawer memiliki daftar yang bercabang. Alternatif mempertahankan daftar terpisah ditolak karena daftar tersebut dapat tidak sinkron. Cakupan palette yang sudah ada dipertahankan, dengan pengecualian dinyatakan dan diuji, bukan memperluas field yang ditawarkan.

## Bukti validasi

- `npm run lint`: exit 0, 0 error dan 1 warning yang tersisa pada `ProfileConnectionsPanel.vue` (`onMounted` tidak digunakan).
- `npm run test:unit`: exit 0, 144 file dan 1.500 tes lulus.
- `npm run typecheck`: exit 0.
- `npm run typecheck:unit`: exit 0.
- `npm run test:e2e:types`: exit 0.
- `npm run build`: exit 0; Vite melaporkan warning dependency `lottie-web` terkait `eval`.
- `npx prettier --check <changed frontend files>`: exit 0.
- `git diff --check`: exit 0.
- `npm run test:e2e -- tests/e2e/form-answer-display-only.desktop.spec.ts`: belum berjalan sampai tes karena `E2E_ARTISAN` belum diatur.

## Risiko, rollback, dan tindak lanjut

- Risiko utama adalah E2E browser belum diverifikasi. Jalankan ulang dengan konfigurasi E2E yang tersedia dan periksa tabel serta drawer jawaban.
- Tidak ada perubahan data atau migration. Rollback dengan mengembalikan perubahan registry, pembaca metadata, penyaringan jawaban, serta tes frontend terkait.
- Nomor Plane tidak diberikan dan integrasi Plane tidak tersedia pada sesi ini, sehingga work item belum diperbarui.

## File untuk ditinjau lebih dulu

- `resources/js/lib/formBuilderFieldType.ts`
- `resources/js/lib/formFieldContract.ts`
- `resources/js/lib/formFieldMetadata.ts`
- `resources/js/components/modules/builder/fieldTypePresentation.ts`
- `resources/js/components/modules/builder/fieldMapping.ts`
- `resources/js/lib/formFillFields.ts`
- `resources/js/components/modules/dashboard/FormAnswersPanel.vue`
- `tests/e2e/form-answer-display-only.desktop.spec.ts`
