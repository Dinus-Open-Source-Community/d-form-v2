# Validasi Backend Field Date Range

## Ringkasan
Simpan dua tanggal berurutan [start, end], tolak rentang parsial atau terbalik, terapkan batas tanggal, dan tampilkan rentang yang terbaca pada export.

## Perubahan

- Field memakai `input_type = datePicker`, `metadata.builderType = date`, dan `metadata.range = true`; jawaban disimpan sebagai array berisi dua tanggal `Y-m-d` dalam urutan `[start, end]`.
- Range wajib memuat kedua endpoint. Field opsional boleh tidak dijawab, tetapi nilai parsial, format tanggal tidak valid, serta end sebelum start ditolak.
- Batas `min_date` berlaku pada tanggal mulai dan `max_date` berlaku pada tanggal selesai. Endpoint yang sama diperbolehkan.
- Builder hanya menerima `range` pada field date dan menolak kombinasi dengan `withTime` atau preset birth date. Batas tanggal harus berformat `Y-m-d` dan urutannya divalidasi.
- Request JSON yang gagal validasi menerima HTTP 422; alur form/Inertia tetap menggunakan redirect dan session errors.
- Export CSV dan ZIP menampilkan pasangan tanggal dengan pemisah ` | `. Tidak ada perubahan pada layanan export karena serialisasi array yang ada sudah memenuhi format tersebut.
- Tidak ada perubahan frontend, `API_TYPES`, kolom `input_type`, atau migration. Frontend dapat menyimpan dan membaca pasangan tanggal menggunakan metadata dan bentuk jawaban di atas.

## Keputusan dan trade-off

Semantik batas mengikuti kontrak yang dipilih: minimum membatasi tanggal mulai dan maksimum membatasi tanggal selesai. Alternatif menerapkan kedua batas pada kedua endpoint tidak dipakai karena setelah urutan start ≤ end ditegakkan, kedua batas endpoint tersebut sudah membatasi keseluruhan rentang secara konsisten.

## Validasi

- `FormDateRangeTest.php`, `FormDateRangeValidationTest.php`, `GuestFormSubmissionTest.php`, dan `FormAnswersExportTest.php` mencakup validasi bentuk/urutan, nilai opsional, batas, metadata builder, respons 422, penyimpanan, dan ekspor.
- Regression suites untuk datetime, currency, registration, field operations, dan rules builder: **212 passed (1095 assertions)**.
- Pint pada 9 file PHP dan `git diff --check` lulus.

Catatan: output PHPUnit menyertakan skip proyek untuk penghapusan index redundan tanpa `APPLY_REDUNDANT_INDEX_DROP=true`.
