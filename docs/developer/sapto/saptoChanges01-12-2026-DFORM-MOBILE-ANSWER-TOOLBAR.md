# DFORM-MOBILE-ANSWER-TOOLBAR — toolbar jawaban rapat dan menu Export utuh

- **Work item:** tidak ada ID Plane di sesi ini; scope ditetapkan user (perbaikan tampilan toolbar tab Jawaban di mobile).
- **Planned commit:** `fix(form-answers): keep the mobile toolbar on two rows and the export menu inside the viewport` (belum di-commit atas instruksi user).
- **Date:** 01-12-2026
- **Developer:** sapto

## What changed

### Frontend

- `components/modules/dashboard/FormAnswerToolbar.vue`
    - Pencarian dan slot aksi kini berada dalam satu wrapper: mobile satu baris (`flex`), desktop wrapper dibubarkan dengan `sm:contents` dan `sm:order-*` mengembalikan aksi ke ujung kanan, jadi layout desktop tidak berubah.
    - Input pencarian memakai `flex-1` (sebelumnya `w-full shrink-0`), dan padding kanan hanya `pr-12` saat tombol bersihkan pencarian benar-benar tampil.
    - Placeholder dipersingkat `Cari nama, email, atau kode` → `Cari nama / kode` agar tidak terpotong di 360 px (pencarian email dan kode referral di server tidak berubah).
- `components/modules/dashboard/FormAnswersPanel.vue`
    - Menu Export selalu `align="end"`; `exportMenuAlign`, cabang `matchesMediaQuery`, dan import `@/adapters/browser/mediaQuery` dihapus.
- `tests/e2e/form-answer-mobile-list.desktop.spec.ts`: dua regression test baru — Export sebaris dengan pencarian (selisih titik tengah vertikal ≤ 4 px dan Export di kanan input), dan menu Export seluruhnya di dalam viewport mobile.

### Backend / Database / config

Tidak ada perubahan.

## Why

Toolbar mobile bertumpuk tiga baris (pencarian, chip, aksi) karena kontainer memakai `flex-col`, dan baris aksi memakai `self-end` sehingga Export duduk sendiri dengan area kosong lebar di kirinya: tinggi toolbar 157,5 px di viewport 390 px.

Menu Export terpotong karena `toggleExportMenu` memilih `align="start"` di bawah 768 px berdasarkan komentar lama "trigger Export ada di kiri header". Trigger justru berada di kanan, jadi menu 225 px berangkat dari tepi kiri trigger dan melewati tepi kanan viewport sejauh 103 px (terukur: kiri 268 px, lebar 225 px, viewport 390 px). Collision avoidance Reka tidak menggesernya. Meratakan ke `end` menaruh menu pada 124–349 px sehingga seluruh isi terbaca.

Alternatif ditolak: menaruh Export sebaris dengan chip (chip "Ditolak" jadi tersembunyi di balik scroll horizontal tanpa indikator); memindahkan Export ke header kartu (mengubah layout desktop yang di luar scope); menggeser `<ul>` jawaban (tidak berhubungan).

## Evidence

| Perintah                                                                                           | Exit | Hasil                                                                                                                                                                                            |
| -------------------------------------------------------------------------------------------------- | ---- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `npx prettier --check` (3 komponen + spec)                                                         | 0    | bersih                                                                                                                                                                                           |
| `npm run lint`                                                                                     | 0    | 0 error, 1 warning pre-existing (`ProfileConnectionsPanel.vue`)                                                                                                                                  |
| `npm run test:e2e:types`                                                                           | 0    | bersih                                                                                                                                                                                           |
| `npm run test:unit`                                                                                | 0    | 142 file / 1488 test passed                                                                                                                                                                      |
| `npx playwright test tests/e2e/form-answer-mobile-list.desktop.spec.ts --project=chromium-desktop` | 0    | 7 passed (termasuk 2 regression baru)                                                                                                                                                            |
| `npm run build` (dalam container `d_form_app`)                                                     | 0    | built in 13.67s                                                                                                                                                                                  |
| `npm run typecheck`                                                                                | 2    | 96 error pre-existing di 3 file tak terkait (`OpenRecruitment/Track/Edit.vue`, `Dashboard/Recruitment/Periods/Create.vue`, `recruitment/PeriodSettingsSection.vue`); 0 error di file yang diubah |

Verifikasi browser pada data 16 jawaban:

| Ukuran                      | Sebelum                                      | Sesudah                      |
| --------------------------- | -------------------------------------------- | ---------------------------- |
| Tinggi toolbar 390 px       | 157,5 px (3 baris)                           | 112,5 px (2 baris)           |
| Posisi Export               | baris sendiri, `y` 368,9                     | sebaris pencarian, `y` 266,8 |
| Menu Export di 390 px       | kiri 268, kanan 493 (103 px keluar viewport) | kiri 124, kanan 349          |
| Overflow horizontal halaman | 0                                            | 0                            |
| Placeholder di 360 px       | terpotong ("Cari nama atau ko")              | utuh ("Cari nama / kode")    |

Desktop 1440 px tetap satu baris: pencarian 256 px, chip, Export di 1290–1377 px.

## Risks / follow-up

- Placeholder menyebut "nama / kode" saja; pencarian email tetap berjalan di server (`FormController` mencocokkan `name`, `email`, dan kode referral).
- Di 360 px chip "Ditolak" masih perlu digeser horizontal. Perilaku ini sudah ada sebelum perubahan dan di luar scope.
- `npm run typecheck` di HEAD memang merah karena tiga file tanpa hubungan dengan perubahan ini.

## Files to read first

1. `resources/js/components/modules/dashboard/FormAnswerToolbar.vue`
2. `resources/js/components/modules/dashboard/FormAnswersPanel.vue`
3. `tests/e2e/form-answer-mobile-list.desktop.spec.ts`
