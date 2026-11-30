# DFORM-MOBILE-ANSWER-SCROLL — daftar jawaban mobile bisa digulir

- **Work item:** tidak ada ID Plane di sesi ini; scope ditetapkan user (perbaikan scroll tab Jawaban di mobile).
- **Planned commit:** `fix(form-answers): let the mobile answer list scroll when rows overflow` (belum di-commit atas instruksi user).
- **Date:** 01-12-2026
- **Developer:** sapto

## What changed

### Frontend

- `components/modules/dashboard/FormAnswerMobileList.vue`: root `<ul>` diberi `shrink-0`. Daftar kini setinggi isinya, sehingga wrapper `overflow-y-auto` di `FormAnswersPanel` benar-benar menggulir.
- `components/modules/dashboard/FormAnswersPanel.vue`: wrapper daftar mobile diberi `scrollbar-none` (utilitas CSS murni yang sudah ada di `resources/css/app.css`: `scrollbar-width: none` + `::-webkit-scrollbar { display: none }`), sehingga scrollbar tidak tampak.
- `tests/e2e/form-answer-mobile-list.desktop.spec.ts`: regression test 15 jawaban memastikan daftar tidak terpotong, container gulir melebihi tinggi tampak, gutter scrollbar 0 px, dan baris terakhir tercapai lewat scroll.

### Backend / Database / config

Tidak ada perubahan.

## Why

Daftar jawaban mobile adalah flex item di dalam kolom. Tanpa `shrink-0`, `<ul>` menyusut mengikuti tinggi wrapper (terukur 61 px) sementara isinya 1.080 px, dan `overflow-hidden` di `<ul>` memotong baris. Wrapper `overflow-y-auto` tidak pernah menerima overflow karena anaknya sudah mengecil, jadi pengguna tidak bisa menggulir sama sekali.

Alternatif ditolak: menghapus `overflow-hidden` saja (isi meluber ke luar kartu, tetap tidak bisa digulir); memindahkan scroll ke `<ul>` (mengubah struktur scroll yang sudah ada tanpa perlu).

Scrollbar: hanya scrollbar wrapper yang tampak (gutter 10 px), sedangkan `<ul>` dan kartu tidak. Menyembunyikannya memakai utilitas `scrollbar-none` yang sudah dipakai `FormAnswerToolbar`/`UserDirectoryToolbar`, bukan CSS baru.

## Evidence

| Perintah                                                                                           | Exit | Hasil                                                                                                                                                                                                                   |
| -------------------------------------------------------------------------------------------------- | ---- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `npx prettier --check` (2 file berubah)                                                            | 0    | bersih                                                                                                                                                                                                                  |
| `npm run lint`                                                                                     | 0    | 0 error, 1 warning pre-existing (`ProfileConnectionsPanel.vue`)                                                                                                                                                         |
| `npm run test:e2e:types`                                                                           | 0    | bersih                                                                                                                                                                                                                  |
| `npm run test:unit`                                                                                | 0    | 142 file / 1488 test passed                                                                                                                                                                                             |
| `npx playwright test tests/e2e/form-answer-mobile-list.desktop.spec.ts --project=chromium-desktop` | 0    | 5 passed (termasuk regression baru)                                                                                                                                                                                     |
| `npm run build` (dalam container `d_form_app`)                                                     | 0    | built in 13.83s                                                                                                                                                                                                         |
| `npm run typecheck`                                                                                | 2    | gagal pre-existing di 3 file yang tidak disentuh (`OpenRecruitment/Track/Edit.vue`, `Dashboard/Recruitment/Periods/Create.vue`, `recruitment/PeriodSettingsSection.vue`), 96 error; tidak ada error di file yang diubah |

Verifikasi browser (viewport 390x844, data 16 jawaban): `<ul>` clientHeight 1152 = scrollHeight 1152 (tidak terpotong), wrapper clientHeight 301 < scrollHeight 1224 (bisa digulir), gutter scrollbar wrapper 0 px (sebelumnya 10 px) dan `scrollTop` tetap mencapai 923 = 1224 − 301. Sebelum fix: `<ul>` clientHeight 61 < scrollHeight 1080.

Prasyarat lokal: `npx playwright install chromium` (build 1255) dan `chmod 777 storage/app/e2e` agar global setup menulis heartbeat.

## Risks / follow-up

- Perbaikan hanya untuk daftar mobile; tabel desktop tidak berubah.
- `npm run typecheck` di HEAD memang merah karena tiga file tanpa hubungan dengan perubahan ini. CI `frontend` akan tetap gagal sampai pemilik file tersebut memperbaikinya; jalur ini di luar scope.
- Data uji 16 jawaban dibuat ad-hoc di form target untuk verifikasi manual dan tidak di-commit.

## Files to read first

1. `resources/js/components/modules/dashboard/FormAnswerMobileList.vue`
2. `resources/js/components/modules/dashboard/FormAnswersPanel.vue`
3. `tests/e2e/form-answer-mobile-list.desktop.spec.ts`
