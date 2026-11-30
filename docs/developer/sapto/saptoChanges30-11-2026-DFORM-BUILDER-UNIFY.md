# DFORM-BUILDER-UNIFY — satu pipeline form builder

- **Work item:** tidak ada ID Plane di sesi ini; scope ditetapkan user (spec/plan 2026-11-30).
- **Planned commit:** `refactor(form-builder): unify builder layout, controller, and write path` (belum di-commit atas instruksi user).
- **Date:** 30-11-2026
- **Developer:** sapto

## What changed

### Frontend
- Satu layout: `layouts/FormBuilderLayout.vue` + `FormBuilderPageActions`, `FormBuilderSettingsPane`, `FormBuilderAutosaveStatus`. Create, edit, dan wizard memakai shell yang sama (`idPrefix="builder"`).
- Satu controller: `hooks/useFormBuilderPage.ts` (models, hidrasi, simpan per intent, error map, history, flush) + `useFormBuilderTabs` (`?tab=` tanpa request penuh, answers lazy).
- `FormAnswersPanel.vue` diekstrak dari Show; tab Jawaban memuat data sekali.
- `FormBuilderEditorTabs.vue`, demo builder (`pages/FormBuilder.vue`, hook, 3 komponen, `FormBannerSettings`, parity test), `formDraftAccess`, `PageHeader` (bila tak terpakai), `isReadyToSave`, `buildSnapshot` dihapus.
- Judul form 100 karakter (DB/backend/UI); copy label/toast satu sumber (`FORM_BUILDER_COPY`); fallback create 403 unreachable dihapus.

### Backend
- `FormHeaderRules` (rules/messages tunggal), `FormProvisioner` (draft form seragam), `FormPayloadSerializer` (form/field tunggal), `FormWriteService` (settings/fields/publish/unpublish).
- `FormController@update` tidak lagi menulis field manual; semua lewat `FormFieldSnapshotSync`.
- Wizard provisioning memakai metadata + `created_by` + status Draft; super-admin lolos guard draft sesuai `EventPolicy@update`; wizard Selesai menerbitkan form bila event published dan header lengkap.
- `FormController@show` hanya membangun data jawaban saat `?tab=jawaban`.

### Database / config
Tidak ada migration, route baru, atau dependency baru.

## Why
Audit 2026-11-30 menemukan tiga model state, tiga jalur simpan, error judul/deskripsi tidak tampil di Show/wizard, banner create hilang setelah refresh, dan dua penulis `form_fields` dengan semantik berbeda. Spec/plan mengunci solusi ke satu layout/controller/write path dan menghapus seluruh duplikasi.

Alternatif ditolak: satu page component raksasa; mempertahankan `useForm` Show; endpoint baru; menaikkan batas judul backend ke 200 (kolom DB 100); menyatukan renderer preview dengan form fill.

## Evidence
- Spec: `docs/superpowers/specs/2026-11-30-form-builder-unification-design.md`
- Plan: `docs/superpowers/plans/2026-11-30-form-builder-unification-plan.md`
- Vitest: 142 file / 1488 test pass.
- PHPUnit full: **2324 passed, 16 skipped, 0 failed** setelah memperbaiki akar pre-existing: runbook migration memang dihapus sesuai keputusan user, jadi test yang mewajibkan runbook dihapus dan deteksi destructive tetap diuji; `ProfilePageTest` disinkronkan dengan provider ketiga (`doscom-sso`).
- `vue-tsc`, `tsc -p tsconfig.e2e.json`, ESLint, Prettier, Pint: exit 0.
- Build container: entry 99.40 kB gzip, chunk terbesar 145.66 kB gzip; chunk builder 50.69 kB gzip.
- E2E affected (create/wizard/autosave/answers/show/share/schedule/header desktop+mobile/preview asset): hijau pada run terarah. Full `npm run test:e2e` pernah dijalankan tetapi proses container restart mematikan run; CI workflow tidak menjalankan E2E.

## Follow-up UI consistency (30-11-2026)

- Bagikan tersedia di create, wizard, edit, dan tab Jawaban (desktop + mobile); payload `form_share` ikut snapshot draf. Pratinjau/Simpan/undo disembunyikan di tab Jawaban.
- Copy modal tujuan diperbaiki (D-Kelas bisa diubah); Bagikan di create/wizard tampil disabled sampai payload draf siap, bukan hilang; `findDraftForEntry` menjadi satu query untuk `storeDraft` dan `draftExtras` (termasuk draf legacy tanpa purpose).
- Pengaturan Show, **create, dan wizard** menampilkan Referral + Jadwal pertemuan dari payload halaman/draf yang sudah ada (`FormPayloadSerializer::referral/sessions`), tanpa endpoint baru; `useFormReferralCodes` menerima `reloadKeys` per halaman; `FormSessionController` redirect `back()` agar create/wizard tidak terlempar ke halaman edit. Teks aturan tujuan diperbaiki: D-Kelas juga memakai kuota & jendela daftar acara.
- Tujuan form bisa diubah lagi (D-Kelas tidak terkunci). `withFormPurpose` menjadi satu aturan mode; `setPurpose` menambah/menghapus field sistem `du_course_uid`; backend menghapus baris sistem saat keluar D-Kelas dan memaksa identitas saat masuk D-Kelas.
- Bukti tambahan: Vitest 1487, PHPUnit 2321, E2E konsistensi 11 passed.
- Scope draf create memakai `purpose` + `registration_mode`: URL `mode=bundle|team|single` tidak lagi melanjutkan draf mode lain yang lebih lama. Diverifikasi headed Playwright: ketiga mode menampilkan Registration mode yang sesuai.
- Opsi Kelas tidak kosong setelah pindah tujuan: `setPurpose` memuat katalog DU (`listDuCourses`) dan mengisi `options` field sistem di tempat, tanpa reload halaman. Duplicate `du_course_uid` saat keluar-masuk D-Kelas: validasi nama kini mengecualikan field sistem (identitas ditegakkan server), sehingga id baru dari klien tidak ditolak; regression test menambah/menghapus/mengembalikan field sistem. Duplikat live lama di-heal oleh `ensure()`; kanal `/fields` dan update kini sama-sama memakai `FormWriteService::saveFields` (enforce identity + strip), jadi dua card tidak bisa muncul lagi.

## Risks / follow-up
- Full E2E matrix memakan waktu lama; jalankan sampai selesai sebelum menyatakan CI hijau.
- 3 kegagalan PHPUnit di atas pre-existing; CI tetap gagal sampai pemilik repo memutuskan restore runbook / memperbaiki test profile.
- Mobile visual builder telah dicek lewat `form-builder-header.mobile` (hijau); full mobile matrix belum dijalankan ulang setelah semua perubahan.
- Sisa duplikasi nol menurut gate spec §12; `PageHeader.vue` dihapus setelah preview memakai `FieldRenderer` (Task 9). Preview bersifat read-only, termasuk rating.

## Files to read first
1. `resources/js/layouts/FormBuilderLayout.vue`
2. `resources/js/hooks/useFormBuilderPage.ts`
3. `resources/js/pages/Dashboard/Events/Forms/{Create,Show}.vue`, `Dashboard/Events/Create.vue`
4. `app/Services/Form/FormWriteService.php`
5. `app/Support/Forms/FormHeaderRules.php`
