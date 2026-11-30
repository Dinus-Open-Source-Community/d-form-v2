# Validasi Backend Field Datetime

## Ringkasan
Validasi dan penyimpanan tanggal-waktu ISO ber-offset +07:00, termasuk pemeriksaan batas tanggal dan jam.

## Perubahan

- Field tetap memakai `input_type = datePicker` dan `metadata.builderType = date`, dengan `metadata.withTime = true` sebagai penanda datetime.
- Submission menerima ISO date-time ber-offset `+07:00` dalam presisi menit, detik, atau milidetik; tanggal saja, waktu saja, tanggal tidak valid, dan offset lain ditolak.
- Jawaban valid disimpan sebagai string yang sama, mempertahankan offset `+07:00`.
- `metadata.rules.min_date` dan `max_date` untuk field datetime wajib menyertakan waktu dan offset `+07:00`; batas dibandingkan hingga jam dan inklusif.
- Flag `withTime` ditolak pada field selain date, serta tidak dapat digabung dengan preset tanggal lahir. Field date tanpa `withTime` tetap memakai perilaku lama.
- Tidak ada perubahan frontend, API type, kolom `input_type`, atau migration. FE perlu mengirim offset `+07:00`; komponen saat ini menghasilkan nilai tanpa offset.

## Informasi

Validasi offset tetap `+07:00`. Menerima offset lain atau mengonversi diam-diam ke UTC ditolak agar nilai lokal yang dikirim FE tetap jelas dan dapat dipertahankan.

## Validasi

- `JakartaDateTimeTest.php`: **9 passed**; format ISO, offset, dan tanggal kalender.
- `FormDateTimeValidationTest.php`: **16 passed**; metadata builder, submission, penyimpanan jawaban, serta batas min/max datetime.
- Regression `FieldOperationTest.php`, `FieldInputPatternValidationTest.php`, `FormRegistrationTest.php`, `RulesBuilderTest.php`, dan `RulesBuilderOptionWhitelistTest.php`: **145 passed**.
- Seluruh suite terpilih: **170 passed (962 assertions)**. Pint dan `git diff --check` lulus.

Catatan: output PHPUnit menyertakan skip proyek untuk penghapusan index redundan tanpa `APPLY_REDUNDANT_INDEX_DROP=true`.

