# DFORM-MOBILE-ANSWER-BULK-BAR — bilah aksi massal rapi di mobile

- **Work item:** tidak ada ID Plane di sesi ini; scope ditetapkan user (perbaikan tampilan bilah aksi setelah memilih jawaban di tab Jawaban, mobile).
- **Planned commit:** `fix(form-answers): keep the mobile bulk action bar on wrapping rows` (belum di-commit atas instruksi user).
- **Date:** 01-12-2026
- **Developer:** sapto

## What changed

### Frontend

- `components/modules/dashboard/FormAnswersPanel.vue` — kontainer bilah aksi massal:
    - `flex flex-col gap-3 sm:flex-row` → `flex flex-wrap items-center gap-2 sm:flex-nowrap sm:gap-3`.
    - Span "`N` dipilih" mendapat `basis-full sm:basis-auto` agar mengambil satu baris sendiri di mobile.
- `tests/e2e/form-answer-mobile-list.desktop.spec.ts` — regression test baru: setelah "Pilih semua jawaban", tinggi tiap tombol aksi ≥ 32 px, seluruh tombol berada di dalam kotak bilah, dan "Terima"/"Tolak" sebaris.

### Backend / Database / config

Tidak ada perubahan.

## Why

Bilah memakai `flex-col` di mobile, tetapi anak-anaknya memakai utilitas baris:

- `flex-1` (`flex: 1 1 0%`) menaruh `flex-basis: 0` pada sumbu kolom, sehingga "Terima" dan "Tolak" menyusut ke tinggi isi (21 px) dan kehilangan target sentuh `h-10`.
- `basis-full` pada "Batalkan pilihan" menjadi `100%` dari tinggi kontainer yang tidak terdefinisi, sehingga tombolnya setinggi 115 px dan menembus batas bilah (terukur: bilah berakhir di 506 px, tombol sampai 588 px) lalu menimpa baris "Pilih semua jawaban".

Alternatif ditolak: membiarkan `flex-col` lalu menghapus `flex-1`/`basis-full` (tombol jadi selebar isi dan berderet vertikal penuh); menaruh ketiga tombol sebaris di 390 px (label "Batalkan pilihan" tidak muat tanpa memotong teks).

## Evidence

| Perintah                                                                                           | Exit | Hasil                                                           |
| -------------------------------------------------------------------------------------------------- | ---- | --------------------------------------------------------------- |
| `npx prettier --check` (komponen + spec)                                                           | 0    | bersih                                                          |
| `npm run lint`                                                                                     | 0    | 0 error, 1 warning pre-existing (`ProfileConnectionsPanel.vue`) |
| `npm run test:e2e:types`                                                                           | 0    | bersih                                                          |
| `npx playwright test tests/e2e/form-answer-mobile-list.desktop.spec.ts --project=chromium-desktop` | 0    | 8 passed (termasuk 1 regression baru)                           |
| `npm run build` (dalam container `d_form_app`)                                                     | 0    | built in 13.30s                                                 |

Verifikasi browser pada data 16 jawaban (semua dipilih):

| Ukuran                    | Sebelum                      | Sesudah                       |
| ------------------------- | ---------------------------- | ----------------------------- |
| Tinggi bilah 390 px       | 138 px, isi meluber 82 px    | 132 px, semua isi di dalam    |
| Tinggi "Terima"/"Tolak"   | 21 px                        | 38 px (`h-10`) sebaris        |
| Tinggi "Batalkan pilihan" | 115 px (menimpa baris bawah) | 38 px, selebar bilah          |
| Desktop 1440 px           | satu baris                   | satu baris (`sm:flex-nowrap`) |

## Risks / follow-up

- Di mobile bilah kini tiga baris (jumlah terpilih, Terima/Tolak, Batalkan pilihan). Menjadi lebih tinggi daripada menggabungkan jumlah dan "Batalkan pilihan", tetapi stabil di 320–390 px dan tidak memotong label.
- `npm run typecheck` tetap merah karena 96 error pre-existing di 3 file tak terkait.

## Files to read first

1. `resources/js/components/modules/dashboard/FormAnswersPanel.vue`
2. `tests/e2e/form-answer-mobile-list.desktop.spec.ts`
