# Backend Location Picker

## Referensi dan rencana commit

- Work item: Location Picker backend; ID Plane belum diberikan dan integrasi Plane tidak tersedia.
- Rencana commit: `feat: add backend location picker field`
- Hash commit: belum ada; perubahan dibiarkan di working tree.

## Perubahan

### Backend

- Mendaftarkan `location_picker` dengan API type `input` pada registry backend dan fixture kontrak bersama. `API_TYPES` tidak berubah.
- Memvalidasi subtype input, pusat opsional `{lat, lng}`, dan `radiusMeters`; radius memerlukan dua koordinat pusat yang valid.
- Memvalidasi jawaban sebagai objek `lat`, `lng`, `label`: koordinat dibatasi ke rentang WGS84, label wajib dan maksimal 120 karakter, serta radius opsional diperiksa memakai jarak geodesik.
- Menyimpan koordinat sebagai angka JSON dan label yang sudah di-trim.
- Menampilkan label beserta koordinat pada ringkasan jawaban dan export CSV/ZIP.

### Frontend

- Tidak diubah sesuai scope backend. Google Maps Platform telah disetujui untuk implementasi FE; batas chunk lazy yang disetujui adalah 200 kB gzip. Pencarian alamat, perpindahan pin, pesan offline, dan pengukuran bundle tetap menjadi pekerjaan FE.
- Tes parity frontend sudah gagal sebelum perubahan ini karena registry guard FE tidak mengenali beberapa tipe yang sudah ada di fixture bersama. Kegagalan tetap ada setelah fixture diperbarui; memperbaiki registry/UI FE berada di luar scope ini.

### Database dan konfigurasi

- Tidak ada migration, perubahan kolom `form_fields.input_type`, dependency, API key, atau konfigurasi runtime.

## Keputusan

Menggunakan kontrak metadata `{center: {lat, lng}, radiusMeters}` dengan satuan meter, serta jawaban `{lat, lng, label}`. Jarak dihitung server-side menggunakan rumus haversine agar batas radius tidak bergantung pada UI atau layanan peta. Alternatif menambah API type/kolom/tabel ditolak karena tipe `input` dan kolom JSON jawaban sudah memadai; memanggil Google dari backend juga ditolak karena pencarian alamat adalah tanggung jawab FE dan validasi radius dapat dilakukan dari koordinat tanpa mengirim data ke pihak ketiga.

## Bukti validasi

| Perintah / pemeriksaan                                                                                                                                                                                                                                                                                                                                                                                                                                                                  | Exit | Hasil                                                                                      |
| --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---: | ------------------------------------------------------------------------------------------ |
| `docker exec -i -w /app d_form_app php artisan test tests/Feature/Forms/LocationPickerFieldTest.php tests/Unit/Support/FormFieldContractTest.php`                                                                                                                                                                                                                                                                                                                                       |    0 | 10 passed, 91 assertions.                                                                  |
| `docker exec -i -w /app d_form_app ./vendor/bin/pint --test app/Rules/LocationPickerAnswer.php app/Support/FormFieldTypeMapping.php app/Support/FormFieldsRequestValidation.php app/Services/Form/RulesBuilder.php app/Services/Registration/FormAnswerInputMapper.php app/Services/Registration/FormAnswersExportService.php app/Services/Registration/RegistrationAnswersSummarizer.php tests/Feature/Forms/LocationPickerFieldTest.php tests/Unit/Support/FormFieldContractTest.php` |    0 | 9 file lulus.                                                                              |
| `git diff --check`                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |    0 | Lulus.                                                                                     |
| `npm run test:unit -- formFieldContract.test.ts`                                                                                                                                                                                                                                                                                                                                                                                                                                        |    1 | Gagal pada registry guard frontend; kegagalan sudah ada sebelum perubahan Location Picker. |
| `docker exec -i -w /app d_form_app php artisan test`                                                                                                                                                                                                                                                                                                                                                                                                                                    |    0 | 2.464 passed, 18 skipped, 15.355 assertions; durasi 2.007 detik.                           |

Build frontend dan ukuran bundle tidak berlaku untuk perubahan backend-only.

## Risiko, rollback, dan tindak lanjut

- Backend memverifikasi bentuk, rentang koordinat, dan radius, tetapi tidak membuktikan bahwa label teks cocok dengan koordinat. Jika dibutuhkan verifikasi alamat, itu memerlukan keputusan produk/API terpisah.
- FE perlu menambahkan Location Picker ke registry/renderers, memuat Google Maps secara dinamis, menangani kondisi offline, serta membuktikan chunk lazy tetap ≤200 kB gzip.
- Rollback dengan revert file aplikasi, fixture, tes, dan changelog. Tidak ada migration atau data yang perlu dipulihkan.
- Plane belum diperbarui karena ID work item dan integrasi Plane tidak tersedia.

## File untuk review

1. `app/Rules/LocationPickerAnswer.php`
2. `app/Support/FormFieldsRequestValidation.php`
3. `app/Services/Form/RulesBuilder.php`
4. `app/Services/Registration/FormAnswerInputMapper.php`
5. `app/Services/Registration/FormAnswersExportService.php`
6. `app/Services/Registration/RegistrationAnswersSummarizer.php`
7. `tests/Feature/Forms/LocationPickerFieldTest.php`
8. `tests/fixtures/form-field-contract.json`
