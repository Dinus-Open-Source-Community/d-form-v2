# Dokumentasi perubahan — Farras

- [farrasChanges01-12-2026-DFORM-TBD.md](./farrasChanges01-12-2026-DFORM-TBD.md) | Backend Slot Picker: sesi terjadwal dengan validasi ketersediaan, reservasi kuota per peserta, scan dan export memakai sesi pilihan tanpa migration.
- [farrasChanges01-12-2026-choice-cards.md](./farrasChanges01-12-2026-choice-cards.md) | Backend Choice Cards: validasi metadata, kuota per peserta dengan konflik 409, ketersediaan opsi, serta jawaban berlabel tanpa migration.
- [farrasChanges01-12-2026-matrix.md](./farrasChanges01-12-2026-matrix.md) | Backend Matrix: validasi metadata dan jawaban, penyimpanan sesuai urutan baris, serta export CSV satu kolom per baris tanpa migration.
- [farrasChanges01-12-2026-scale.md](./farrasChanges01-12-2026-scale.md) | Backend Scale: validasi rentang integer maksimal 10 titik, penyimpanan angka, dan label pada export.
- [farrasChanges01-12-2026-consent.md](./farrasChanges01-12-2026-consent.md) | Backend Consent: validasi metadata kebijakan, bukti persetujuan dari server, serta pencatatan mandiri untuk peserta team dan bundle.
- [farrasChanges30-11-2026-backend-field-type-registry.md](./farrasChanges30-11-2026-backend-field-type-registry.md) | Registry backend `builderType`, validasi builder type terdaftar, helper metadata bersama, serta parity dengan fixture kontrak.
- [farrasChanges30-11-2026-searchable-dropdown.md](./farrasChanges30-11-2026-searchable-dropdown.md) | Validasi backend dropdown searchable berbasis ID opsi statis dan export CSV/ZIP menggunakan label opsi.
- [farrasChanges29-11-2026-multi-date.md](./farrasChanges29-11-2026-multi-date.md) | Validasi Multi Date backend: array tanggal unik dan terurut, batas jumlah pilihan, penyimpanan array kosong opsional, serta export terbaca tanpa migration.
- [farrasChanges29-11-2026-date-range.md](./farrasChanges29-11-2026-date-range.md) | Validasi backend rentang tanggal sebagai pasangan `[start, end]`, dukungan batas tanggal, respons JSON 422, dan ekspor jawaban yang terbaca tanpa migration.
- [farrasChanges29-11-2026-currency-rupiah.md](./farrasChanges29-11-2026-currency-rupiah.md) | Validasi nominal rupiah sebagai bilangan bulat non-negatif, simpan jawaban sebagai integer JSON, dan pertahankan input kosong sebagai `null` bila opsional. `FormPriceService` tidak diubah.
- [farrasChanges29-11-2026-datetime.md](./farrasChanges29-11-2026-datetime.md) | Validasi field datetime dengan offset `+07:00`, menyimpan string ISO, dan membandingkan batas minimum/maksimum hingga jam tanpa migration.
- [farrasChanges29-11-2026-tanggal-lahir.md](./farrasChanges29-11-2026-tanggal-lahir.md) | Validasi backend tanggal lahir dengan `metadata.validationPreset = birth_date`, batas umur opsional, serta perhitungan umur pada kalender `Asia/Jakarta`.
