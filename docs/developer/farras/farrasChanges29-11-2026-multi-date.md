# Validasi Backend Field Multi Date

## Ringkasan
Validasi array tanggal unik dan terurut, batas jumlah pilihan, penyimpanan array kosong untuk field opsional, serta export yang terbaca.

## Perubahan

- Field memakai `input_type = datePicker`, `metadata.builderType = date`, dan `metadata.multiple = true`.
- Jawaban harus berupa list tanggal valid berformat `Y-m-d`, unik, dan tersusun menaik. Nilai duplikat atau tidak terurut ditolak server; jawaban tidak dinormalisasi diam-diam.
- `metadata.rules.min` dan `max` membatasi jumlah tanggal pilihan secara inklusif. Batas sama diperbolehkan untuk menentukan jumlah pilihan tetap. Jika `min_date` atau `max_date` disetel, setiap tanggal harus berada dalam batas kalender tersebut.
- Field opsional yang tidak diisi disimpan sebagai array kosong. `required` atau batas minimum positif menolak pilihan kosong.
- Builder menolak `multiple` pada tipe selain date/file upload, dan menolak kombinasi Multi Date dengan `range`, `withTime`, atau preset `birth_date`. Batas jumlah pilihan hanya diterima pada field Multi Date atau input teks yang sudah didukung.
- CSV dan ZIP menampilkan daftar tanggal dengan pemisah ` | `.
- Tidak ada perubahan frontend, `API_TYPES`, kolom `input_type`, atau migration. Frontend dapat mengirim dan membaca array tanggal menggunakan metadata di atas.

## Keputusan dan trade-off

Server menolak input duplikat atau tidak terurut daripada mengurutkan/menghapus duplikat otomatis, agar ketidakcocokan payload terlihat dan jawaban tidak berubah diam-diam. Batas jumlah memakai `metadata.rules.min/max` yang sudah ada, bukan menambah key metadata baru. Batas kalender yang sudah tersedia (`min_date`/`max_date`) diterapkan ke setiap item.

## Validasi

- `FormMultiDateTest.php` dan `FormMultiDateValidationTest.php` mencakup format/list, keunikan, urutan, batas kalender, jumlah pilihan, required/opsional, penyimpanan, dan validasi metadata builder.
- `FormAnswersExportTest.php` memastikan rentang dan Multi Date terbaca pada CSV serta ZIP.
- Suite Multi Date dan regression terkait: **214 passed (1119 assertions)**. Pint pada 7 file PHP dan `git diff --check` lulus.

Catatan: output PHPUnit menyertakan skip proyek untuk penghapusan index redundan tanpa `APPLY_REDUNDANT_INDEX_DROP=true`.
