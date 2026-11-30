# Validasi Backend Field Tanggal Lahir

## Ringkasan
validasi tanggal lahir, umur minimum/maksimum opsional, penolakan tanggal masa depan, dan perhitungan umur dengan zona Asia/Jakarta.

## Perubahan

- Mendukung kontrak metadata `metadata.validationPreset = birth_date` dengan `metadata.minAge` dan `metadata.maxAge` opsional.
- Validasi konfigurasi hanya menerima preset tersebut pada field `datePicker` dengan `builderType = date`, umur integer non-negatif, serta batas minimum yang tidak melebihi maksimum.
- Saat submit, tanggal wajib berbentuk `YYYY-MM-DD`, tidak boleh di masa depan, dan umur diperiksa terhadap batas yang dikonfigurasi.
- Perhitungan umur memakai tanggal kalender `Asia/Jakarta`; batas usia inklusif.
- Tidak ada perubahan frontend, API type, kolom `input_type`, atau migration. Format tampilan jawaban tetap menjadi cakupan frontend.

## Validasi

- `FormRegistrationTest.php`: 96 test lulus, termasuk masa depan, umur di luar rentang, batas usia inklusif, dan pergantian hari Jakarta.
- `FieldOperationTest.php`: 20 test lulus, termasuk validasi metadata dan konfigurasi rentang umur.
- `RulesBuilderTest.php` dan `RulesBuilderOptionWhitelistTest.php`: 5 test lulus.
- Pint pada empat file PHP yang berubah: lulus.
- `git diff --check`: lulus.

Catatan: output PHPUnit menyertakan skip yang sudah diberlakukan proyek untuk penghapusan index redundan tanpa `APPLY_REDUNDANT_INDEX_DROP=true`.
