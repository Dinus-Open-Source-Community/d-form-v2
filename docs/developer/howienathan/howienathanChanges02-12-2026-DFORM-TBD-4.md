# Menambahkan komponen Tanggal Lahir ke palette

## Referensi dan rencana commit

- Work item: DFORM-TBD-4. Referensi Plane belum diberikan.
- Rencana commit: `feat: add birth date field to builder palette`
- Tanggal: 02-12-2026
- Developer: howienathan

## Perubahan

### Frontend

- Menambahkan item palette “Tanggal Lahir” di kategori Date & Time tanpa menghapus “Date & Time”.
- Meneruskan preset `birth_date` lewat drag desktop dan pilihan dari sheet mobile sampai ke factory field.
- Membuat field tanggal lahir sebagai field `date` dengan validasi preset aktif dan input jam nonaktif; batas umur tetap kosong agar opsional.
- Saat preset diaktifkan, menghapus batas `min_date`/`max_date` tersembunyi yang tidak berlaku untuk tanggal lahir, sambil mempertahankan aturan lain.
- Menambahkan unit test untuk palette, payload, factory, dan batas tanggal; serta E2E desktop dan mobile.

### Backend dan database

- Tidak ada perubahan backend atau skema. Preset disimpan pada metadata field date yang sudah didukung.

## Alasan dan keputusan

Memakai tipe `date` beserta preset yang sudah ada adalah pilihan paling sederhana dan konsisten dengan kontrak backend. Menambah tipe field backend baru ditolak karena akan menggandakan pemetaan tanpa menambah kemampuan validasi.

## Bukti validasi

- Tes unit terpilih sebelum implementasi: exit 1, tiga tes baru gagal sesuai harapan; sesudah implementasi exit 0, 29 tes lulus.
- Tes regresi metadata batas tanggal sebelum implementasi: exit 1 karena helper belum tersedia; setelah implementasi exit 0, 1 tes lulus.
- `docker exec -i -w /app d_form_app npm run test:unit`: satu eksekusi exit 1 ketika tes pemindaian import boundary timeout saat build/typecheck berjalan bersamaan; eksekusi tanpa proses pesaing exit 0, 147 file dan 1.508 tes lulus.
- `docker exec -i -w /app d_form_app npm run lint`: exit 0, 0 error dan 3 warning pra-ada.
- `docker exec -i -w /app d_form_app npm run typecheck`: exit 0.
- `docker exec -i -w /app d_form_app npm run typecheck:unit`: exit 0.
- `docker exec -i -w /app d_form_app npm run test:e2e:types`: exit 0.
- `docker exec -i -w /app d_form_app npx prettier --check docs/developer/howienathan/README.md docs/developer/howienathan/howienathanChanges02-12-2026-DFORM-TBD-4.md resources/js/components/modules/builder/DraggableItem.vue resources/js/components/modules/builder/FieldEditor.vue resources/js/components/modules/builder/FormBuilderAddFieldSheet.vue resources/js/components/modules/builder/FormBuilderPalettePanel.vue resources/js/components/modules/builder/__tests__/formBuilderDatePreset.test.ts resources/js/components/modules/builder/__tests__/formBuilderFieldFactory.test.ts resources/js/components/modules/builder/__tests__/formBuilderPalette.test.ts resources/js/components/modules/builder/formBuilderDatePreset.ts resources/js/components/modules/builder/formBuilderFieldFactory.ts resources/js/components/modules/builder/formBuilderPalette.ts resources/js/hooks/useFormBuilderWorkspace.ts resources/js/lib/__tests__/formBuilderFieldList.test.ts resources/js/lib/formBuilderFieldList.ts resources/js/types/form-builder.ts tests/e2e/form-builder-mobile-fab.mobile.spec.ts tests/e2e/form-preview-dropdown.desktop.spec.ts`: exit 0.
- `docker exec -i -w /app d_form_app npm run build`: exit 0.
- `git diff --check`: exit 0.
- Tes E2E desktop dan mobile tidak berjalan: keduanya exit 1 pada global setup karena `E2E_ARTISAN` tidak dikonfigurasi.

## Risiko, rollback, dan tindak lanjut

- Perilaku drag browser dan pemilihan sheet mobile belum terverifikasi melalui E2E sampai `E2E_ARTISAN` tersedia. Jalankan kedua tes E2E terkait setelah environment dikonfigurasi.
- Tidak ada perubahan data atau migration. Rollback dengan mengembalikan item palette dan penerusan preset, beserta tes dan changelog terkait.
- Plane belum diperbarui karena referensi work item tidak tersedia pada sesi ini.

## File untuk ditinjau lebih dulu

- `resources/js/components/modules/builder/formBuilderPalette.ts`
- `resources/js/components/modules/builder/FieldEditor.vue`
- `resources/js/components/modules/builder/formBuilderDatePreset.ts`
- `resources/js/components/modules/builder/formBuilderFieldFactory.ts`
- `resources/js/lib/formBuilderFieldList.ts`
- `resources/js/hooks/useFormBuilderWorkspace.ts`
- `tests/e2e/form-preview-dropdown.desktop.spec.ts`
- `tests/e2e/form-builder-mobile-fab.mobile.spec.ts`
