# Validasi Backend Currency Rupiah

## Ringkasan
Validasi nilai rupiah sebagai bilangan bulat non-negatif, simpan jawaban sebagai integer, dan simpan input opsional kosong sebagai null.

## Perubahan

- Kontrak field tetap `type = input`, `metadata.builderType = number`, dan `metadata.type = number`; `metadata.rules.format = currency` menandai input nominal rupiah.
- Validasi konfigurasi hanya mengizinkan format currency pada input number.
- Submission menerima angka integer non-negatif atau string digit tanpa pemisah; minus, desimal, huruf, nilai berformat, dan overflow integer ditolak.
- Jawaban non-kosong dikonversi ke integer sebelum disimpan di `form_answers.answers`. Nilai kosong opsional menjadi `null`; field wajib tetap ditolak.
- Konversi berada pada mapper jawaban bersama sehingga berlaku pada alur submission dan pembaruan jawaban yang memakai mapper. `FormPriceService` tidak berubah.
- Tidak ada perubahan frontend, API type, kolom `input_type`, atau migration. Pemisah ribuan saat mengetik dan tampilan nominal tetap menjadi cakupan frontend.

## Informasi

Frontend mengirim nilai kanonis tanpa pemisah; separator hanya untuk presentasi saat mengetik. Server tidak menormalisasi teks seperti `Rp 1.000`.

## Validasi

- `FieldInputPatternValidationTest.php`: 22 test lulus.
- `FieldOperationTest.php`: 22 test lulus.
- `FormRegistrationTest.php`: 96 test lulus.
- `TeamInvitationAnswerMappingTest.php`: 7 test lulus.
- `FormPriceServiceTest.php`: 13 test lulus.
- `RulesBuilderTest.php` dan `RulesBuilderOptionWhitelistTest.php`: 5 test lulus.
- Pint pada enam file PHP yang berubah: lulus.

Catatan: output PHPUnit menyertakan skip bawaan proyek untuk penghapusan index redundan tanpa `APPLY_REDUNDANT_INDEX_DROP=true`.
