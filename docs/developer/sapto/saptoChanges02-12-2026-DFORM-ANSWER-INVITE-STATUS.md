# DFORM-ANSWER-INVITE-STATUS — kolom status undangan tim di tab Jawaban

- **Work item:** tidak ada ID Plane di sesi ini; scope ditetapkan user (kolom status undangan: mengundang / menerima / menolak / belum menjawab, baris anggota tampil read-only, baris menolak tidak lagi dihapus).
- **Planned commit:** `feat(form-answers): show team invitation status and keep declined members` (belum di-commit atas instruksi user).
- **Date:** 02-12-2026
- **Developer:** sapto

## What changed

### Backend

- `app/Http/Controllers/Dashboard/Events/Forms/FormController.php` — daftar tab Jawaban dan hitungan badge tidak lagi memakai `whereListedForOrganizerParticipantRoster()`, sehingga anggota tim berstatus `pending`/`rejected` ikut tampil.
- `app/Services/Registration/FormAnswersExportService.php` — export CSV/ZIP memakai scope yang sama dengan daftar (leader + semua anggota). `BroadcastDatasetResolver` **tetap** memakai scope lama agar broadcast tidak mengirim ke orang yang belum menerima undangan.
- `app/Http/Controllers/Dashboard/User/TeamInvitationController.php` — rantai job penolakan tinggal dua job (email ke pengundang dan ketua); `DeleteDeclinedInvitationMemberSubmissionJob` dihapus dari `app/Jobs/` dan dari dua test job. Baris anggota tetap `member_confirmation_status = rejected` dengan `is_active = null`.
- `tests/Feature/Forms/FormRegistrationTest.php` — test penolakan kini memverifikasi baris rejected tetap ada + `is_active` null; test daftar jawaban tim kini mengharapkan 2 baris (ketua + anggota pending).
- `app/Support/E2e/TeamAnswerFixtureWriter.php` (baru), `FixtureIdentity::memberEmail()`, `app/Console/Commands/E2e/FixtureCommand.php` — payload `e2e:fixture` menerima `registration_mode` dan `team_members` (status `accepted`/`pending`/`rejected`/`expired`) untuk membuat form tim ber-marker.

### Frontend

- `resources/js/lib/registrationStatusUi.ts` — `LEADER_INVITATION_BADGE` ("Mengundang") dan `INVITATION_STATUS_LABELS` (Menerima / Menolak / Belum menjawab / Kedaluwarsa). Kelas badge tetap memakai peta `MEMBER_CONFIRMATION_STATUS_BADGES`, hanya labelnya yang khusus daftar admin.
- `resources/js/lib/formSubmissionsUi.ts` — `submissionInvitationBadge()` (null untuk pendaftar tunggal) dan `submissionRowLocked()` menggantikan `submissionAdminAcceptBlocked()` yang tidak dipakai.
- `resources/js/components/modules/dashboard/FormAnswersPanel.vue` — kolom "Status undangan" setelah "Status review" (hanya saat prop `invitationStatusVisible`, +1 `colspan`); baris anggota non-accepted tidak bisa diklik/Enter, tanpa tombol Terima/Tolak/Detail (kolom Aksi berisi `—`).
- `resources/js/components/modules/dashboard/FormAnswerMobileList.vue` — badge status undangan di baris kedua; baris terkunci tanpa `ChevronRight`, tanpa arahan buka detail.
- `resources/js/pages/Dashboard/Events/Forms/Show.vue` — mengirim `invitationStatusVisible = formMetadata.registration_mode === 'team'`.
- `tests/e2e/support/fixtures.ts` — field `registrationMode`/`teamMembers` (dipetakan ke `registration_mode`/`team_members`) dan `teamMemberSubmissionIds` pada hasil fixture.
- `tests/e2e/form-answers-invitation-status.desktop.spec.ts` (baru) — header kolom, empat badge, baris "Menolak" tidak membuka drawer, baris "Menerima" membuka drawer.
- `resources/js/lib/__tests__/formSubmissionsUi.test.ts` (baru) — 4 test untuk badge dan baris terkunci.
- `resources/js/constants/recruitmentUi.ts` (baru) — `WHATSAPP_GROUP_URL_PLACEHOLDER`; dipakai `Periods/Create.vue` dan `PeriodSettingsSection.vue` lewat `:placeholder`. `Track/Edit.vue` memakai `urlPlaceholder` lokal. Alasan: vue-tsc 3.3.14 salah menafsirkan nilai atribut statis yang memuat `://` pada komponen, lalu melaporkan setiap `form.*` di file itu sebagai akses `.value` pada `InertiaForm`.
- Enam file diformat ulang agar gate Prettier CI hijau (tidak ada perubahan perilaku).

### Database / config

Tidak ada migration. Penghapusan baris rejected dihentikan di kode; unique index aktif sudah dihapus sejak `2026_11_21_000003`, dan `excludeRejectedSubmissions()` sudah mengecualikan anggota rejected, sehingga pendaftaran ulang tetap boleh.

## Why

- Tanpa baris `pending`/`rejected` di daftar, kolom yang diminta mustahil menampilkan "Menolak" dan "Belum menjawab": `whereListedForOrganizerParticipantRoster()` hanya meloloskan ketua dan anggota accepted.
- Job penghapusan baris menolak membuat status "Menolak" hanya terlihat beberapa detik lalu hilang, sehingga tidak bisa dipakai audit. Job itu memang diperlukan saat unique index `form_answers_active_user_form_unique` masih ada; setelah index diganti lookup index, menyimpan baris rejected tidak lagi memblokir pendaftaran ulang (dibuktikan test `test_member_can_register_individually_after_declining_invitation`).
- Alternatif ditolak: menyembunyikan kolom untuk bundle (bundle tidak punya siklus undangan sejak `23985635`, semua anggota auto-accepted) dan membuat group card terpisah (di luar scope; sudah ada di `admin-bundling-submissions-requirements.md`).
- Baris terkunci dibuat read-only karena menerima anggota yang belum konfirmasi sudah ditolak server dengan 422, dan drawer detail hanya akan menampilkan aksi yang tidak valid.

## Evidence

| Perintah                                                                                                                       | Exit | Hasil                                                                                  |
| ------------------------------------------------------------------------------------------------------------------------------ | ---- | -------------------------------------------------------------------------------------- |
| `podman exec -i -w /app d_form_app php artisan test`                                                                           | 0    | 2324 passed, 16 skipped (14724 assertions), 160.12 s                                   |
| `php artisan test --filter='FormRegistrationTest\|FormAnswersExportTest\|SafeExceptionReportingTest\|EmailJobIdempotencyTest'` | 0    | 122 passed (835 assertions)                                                            |
| `npx vitest run resources/js/lib/__tests__`                                                                                    | 0    | 60 file, 809 test passed                                                               |
| `npm run test:unit`                                                                                                            | 0    | 143 file, 1492 test passed (termasuk 4 test baru)                                      |
| `npx eslint` (8 file berubah)                                                                                                  | 0    | 0 issue                                                                                |
| `npx prettier --check` (file berubah)                                                                                          | 0    | bersih                                                                                 |
| `npx prettier --check "resources/js/**/*.{ts,vue,js}" eslint.config.js "scripts/**/*.{js,mjs,ts}"` (gate CI)                   | 0    | bersih setelah 6 file diformat                                                         |
| `npx eslint "resources/js/**/*.{ts,vue,js}"` (gate CI)                                                                         | 0    | 0 error, 1 warning pre-existing                                                        |
| `podman exec ... ./vendor/bin/pint --test` (9 file PHP)                                                                        | 0    | PSR 12 PASS                                                                            |
| `pint --test` seluruh 439 file PHP yang dilacak git                                                                            | 0    | PSR 12 PASS (folder audit lokal yang di-gitignore tidak ikut CI)                       |
| `npm run typecheck:unit`                                                                                                       | 0    | bersih                                                                                 |
| `npm run typecheck`                                                                                                            | 0    | 0 error (96 error lama hilang lewat binding placeholder)                               |
| `podman exec ... npm run build`                                                                                                | 0    | 14.13 s, entry 99.40 kB gzip, chunk terbesar 145.46 kB gzip                            |
| `podman exec ... npm run build:ssr`                                                                                            | 0    | 13.12 s                                                                                |
| `node scripts/build/check-bundle-budget.mjs`                                                                                   | 0    | entry 15.7 kB gzip, 272 chunk ≤ 200 kB                                                 |
| `composer validate --strict` + `composer audit --locked --abandoned=report`                                                    | 0    | manifest valid, 0 advisory                                                             |
| `npm audit --omit=dev --audit-level=critical`                                                                                  | 0    | 0 vulnerability                                                                        |
| `npm run test:e2e:types`                                                                                                       | 0    | ok                                                                                     |
| `npx playwright test tests/e2e/form-answers-invitation-status.desktop.spec.ts --project=chromium-desktop`                      | 0    | 2 passed (setup + kasus baru)                                                          |
| `npx playwright test form-answers-columns form-answer-mobile-list harness --project=chromium-desktop`                          | 0    | 32 passed                                                                              |
| `php artisan tinker` cek data seed                                                                                             | 0    | form `team`: 3 leader, 2 anggota accepted, 2 pending, 2 rejected, 16 single (25 baris) |

## Risks / follow-up

- Total jawaban dan export pada form tim naik karena anggota pending/rejected ikut dihitung (data seed: 21 → 25 baris). Ini konsekuensi yang disetujui; broadcast tetap memakai scope lama.
- Baris anggota yang masih `pending` tidak bisa direview admin sampai anggota menerima undangan. Itu aturan server yang sudah ada, sekarang terlihat di UI.
- `rejected` bersifat final: tidak ada UI kirim undangan ulang. Bila dibutuhkan nanti, alur re-invite harus dibuat terpisah.
- Form bundle dan non-team tidak berubah (`—` pada kolom bila kolom ditampilkan, dan saat ini tidak ditampilkan).
- vue-tsc 3.3.14 masih salah menafsirkan atribut statis berisi `://` pada komponen; nilai seperti placeholder URL harus diikat lewat konstanta agar typecheck tidak merah.
- Rollback: kembalikan pemanggilan `whereListedForOrganizerParticipantRoster()` di dua file, hapus kolom/badge, dan pulihkan job dari Git bila kebijakan hapus baris menolak dikembalikan.

## Files to read first

1. `resources/js/components/modules/dashboard/FormAnswersPanel.vue`
2. `resources/js/lib/formSubmissionsUi.ts`
3. `app/Http/Controllers/Dashboard/User/TeamInvitationController.php`
4. `app/Console/Commands/E2e/FixtureCommand.php`
5. `tests/e2e/form-answers-invitation-status.desktop.spec.ts`
