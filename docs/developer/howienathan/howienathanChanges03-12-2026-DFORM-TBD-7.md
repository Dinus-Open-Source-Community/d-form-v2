# Menambahkan pencarian per kategori pada palette form builder

## Referensi dan rencana commit

- Work item: DFORM-36.resources/js/components/ui/searchable-select/SearchableSelect.vue
.
- Rencana commit: `feat: add category-scoped palette search`
- Tanggal: 03-12-2026
- Developer: howienathan

## Perubahan

### Frontend

- Menampilkan kolom pencarian saat kategori palette dibuka secara manual.
- Membatasi pencarian kategori pada label, deskripsi, dan tipe komponen di kategori tersebut.
- Mempertahankan pencarian global lintas kategori dan menyembunyikan kolom lokal saat pencarian global aktif.
- Menampilkan pesan kosong untuk pencarian kategori tanpa hasil.
- Menambahkan tes unit untuk pencocokan pencarian dan tes E2E untuk pencarian kategori, hasil kosong, pencarian global, dan drag komponen.

### Backend, database, dan config

- Tidak ada perubahan backend, database, konfigurasi, atau dependensi.
- Query pencarian kategori hanya tersimpan di state workspace dan tidak dikirim ke server.

## Alasan dan keputusan

Menggunakan satu fungsi pencarian palette untuk perilaku global dan lokal agar pencocokan label, deskripsi, dan tipe tetap konsisten. Pencarian global dipertahankan karena membantu menemukan komponen lintas kategori; menggantinya dengan pencarian per kategori akan menghilangkan kemampuan tersebut. Kolom pencarian lokal hanya muncul saat kategori dibuka manual agar mode global tidak menampilkan banyak kolom pencarian tambahan.

Reading this as: palette form builder untuk admin, mengikuti kontrol dan token D-Form yang sudah ada, dial ENERGY 1 / RHYTHM 1 / MOTION 1. Input pencarian ditempatkan di dalam kategori yang terbuka agar cakupan hasil mudah dipahami; tidak ada warna, aset, atau pola visual baru.

## Bukti validasi

- `docker exec -i -w /app d_form_app npm run typecheck`: exit 0.
- `docker exec -i -w /app d_form_app npm run typecheck:unit`: exit 0.
- `docker exec -i -w /app d_form_app npm run test:unit -- --maxWorkers=1`: exit 0, 149 file dan 1.525 tes lulus.
- `docker exec -i -w /app d_form_app npx vitest run resources/js/components/modules/builder/__tests__/formBuilderPalette.test.ts`: exit 0, 4 tes lulus.
- `docker exec -i -w /app d_form_app npm run lint`: exit 0, 0 error dan 3 warning pra-ada di `FormAnswersPanel.vue` dan `ProfileConnectionsPanel.vue`.
- `docker exec -i -w /app d_form_app npm run test:e2e:types`: exit 0.
- `docker exec -i -w /app d_form_app npx prettier --check resources/js/components/modules/builder/FormBuilderPalettePanel.vue resources/js/components/modules/builder/FormBuilderWorkspace.vue resources/js/components/modules/builder/formBuilderPalette.ts resources/js/components/modules/builder/__tests__/formBuilderPalette.test.ts resources/js/hooks/useFormBuilderWorkspace.ts tests/e2e/form-builder-palette-search.desktop.spec.ts`: exit 0.
- `docker exec -i -w /app d_form_app npm run build`: exit 0, 4.167 modul ditransformasi. Build menampilkan warning `eval` yang sudah ada dari `lottie-web`.
- `git diff --check` untuk file yang dikerjakan: exit 0.
- Tes E2E desktop dan mobile tidak berjalan: keduanya exit 1 karena `E2E_ARTISAN` kosong. `E2E_BASE_URL`, `E2E_ADMIN_EMAIL`, dan `E2E_ADMIN_PASSWORD` juga belum disetel.
- Browser lokal dialihkan ke halaman login, sehingga klik-through UI belum terverifikasi secara manual.
- Percobaan full unit test pertama saat beberapa validasi berat berjalan bersamaan mengalami timeout di 2 tes guard. Pengulangan serial di atas lulus seluruh suite. Percobaan lint pertama saat validasi berjalan bersamaan gagal membuka file probe sementara; pengulangan lint mandiri di atas lulus.

## Risiko, rollback, dan tindak lanjut

- Risiko rendah: perubahan hanya memfilter daftar komponen statis di client. Jalur drag-and-drop yang ada tetap dipakai.
- Rollback: hapus input pencarian kategori dan state-nya, lalu kembalikan filter pencarian global sebelumnya. Tidak ada migration atau perubahan data yang perlu dibalik.
- Tindak lanjut: jalankan tes E2E dan klik-through desktop dengan environment E2E yang tersedia, termasuk `E2E_ARTISAN`, `E2E_BASE_URL`, serta kredensial admin yang disetel secara lokal.
- Plane belum diperbarui karena referensi work item belum diberikan.

## File untuk ditinjau lebih dulu

- `resources/js/components/modules/builder/FormBuilderPalettePanel.vue`
- `resources/js/components/modules/builder/formBuilderPalette.ts`
- `resources/js/hooks/useFormBuilderWorkspace.ts`
- `resources/js/components/modules/builder/FormBuilderWorkspace.vue`
- `resources/js/components/modules/builder/__tests__/formBuilderPalette.test.ts`
- `tests/e2e/form-builder-palette-search.desktop.spec.ts`
