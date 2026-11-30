# Validasi Backend Searchable Dropdown

## Ringkasan
Validasi dan simpan ID opsi dropdown statis, tolak ID tidak dikenal, dan tampilkan label opsi pada export CSV/ZIP. Pencarian serta navigasi keyboard tetap menjadi pekerjaan frontend.

## Perubahan

- Searchable Dropdown memakai API `type = select`, `metadata.builderType = dropdown`, dan `metadata.searchable = true`; input tetap single-select.
- Builder hanya menerima opsi statis dalam `metadata.optionChoices`, dengan setiap opsi mempunyai `id` dan `label` non-kosong serta ID unik. Opsi dinamis, termasuk sumber DU, tidak didukung untuk mode searchable.
- Saat submit, backend menerima dan menyimpan ID opsi yang terdaftar. ID tidak dikenal atau label yang dikirim sebagai jawaban ditolak melalui validasi Laravel (JSON `422`).
- Dropdown non-searchable tetap mempertahankan kontrak jawaban sebelumnya.
- Export CSV dan ZIP menerjemahkan ID searchable ke label agar nilai jawaban tetap terbaca.
- Pencarian/filtering client-side serta navigasi keyboard tetap menjadi pekerjaan frontend. Tidak ada perubahan FE, `API_TYPES`, kolom `input_type`, endpoint pencarian, atau migration.

## Keputusan dan trade-off

Nilai jawaban memakai ID opsi yang stabil, bukan label yang dapat berubah. Server tidak menambah endpoint pencarian karena daftar pilihannya statis dan kebutuhan pencarian berjalan di client. Export memakai label dari metadata opsi yang tersimpan; bila ID jawaban lama tidak lagi ada dalam daftar, export mempertahankan ID sebagai fallback agar nilainya tidak hilang.

## Validasi

- `SearchableDropdownValidationTest.php` mencakup penyimpanan ID, penolakan label/ID asing, metadata builder valid, serta penolakan daftar opsi tanpa ID, ID duplikat, sumber dinamis, multi-select, dan tipe builder salah.
- `FormAnswersExportTest.php` memverifikasi CSV dan ZIP menampilkan label dan bukan ID.
- Regression dropdown, multi-select, DU, registrasi, undangan tim, dan export: **176 passed (963 assertions)**.
- Pint pada 5 file PHP dan `git diff --check` lulus.

Catatan: output PHPUnit menyertakan skip proyek untuk penghapusan index redundan tanpa `APPLY_REDUNDANT_INDEX_DROP=true`.
