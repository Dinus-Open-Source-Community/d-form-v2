# DFORM — Autosave draf parsial: banner, settings, metadata

- **Work item:** tidak ada ID Plane di sesi ini (tidak ada akses MCP Plane); scope ditetapkan user langsung.
- **Planned commit:** `fix(form-builder): persist draft banner and changed settings keys on autosave` (belum di-commit atas instruksi user).
- **Date:** 30-11-2026
- **Developer:** sapto

## What changed

### Frontend

| File                                                                 | Perubahan                                                                                                                                                                                                                                                                                                                                                           |
| -------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `resources/js/lib/formBuilderAutosave.ts`                            | `buildFormBuilderSettingsValues()` menjadi satu sumber nilai settings (termasuk `banner_url`/`banner_caption` yang disanitasi `cleanStoredImageUrl`). `collectChangedSettings()` memilih key yang berbeda dari snapshot tersimpan. `buildHeaderAutosavePayload()` dihapus; `buildHeaderKeepalivePayload()` untuk draf hanya membawa key berubah + `autosave: true`. |
| `resources/js/hooks/useFormBuilderAutosave.ts`                       | Baseline "sudah tersimpan" (`savedSettings`, `savedFieldsSignature`) diambil saat autosave aktif, sehingga hidrasi tidak memicu save. Kanal fields hanya dikirim saat daftar field berubah; kanal settings hanya mengirim key berubah. Keepalive `pagehide` memakai aturan yang sama. `markSaved()` me-reset baseline.                                              |
| `resources/js/pages/Dashboard/Events/Forms/Create.vue`               | Banner dari snapshot draf tetap diterapkan walau builder tidak pristine (banner tidak bisa diketik manual), mencegah state kosong menimpa banner tersimpan.                                                                                                                                                                                                         |
| `resources/js/components/modules/builder/FormBuilderBannerBlock.vue` | Nilai banner yang disimpan memakai `result.path` dari server (referensi kanonis), `url` hanya fallback. Tidak ada blob/data URL yang masuk state/payload.                                                                                                                                                                                                           |

### Backend

Tidak ada perubahan produksi. `UpdateEventFormRequest::isDraftAutosave()` dan `FormController::formAttributesFrom()` sudah menerima `banner_url`, `banner_caption`, `closed_at`, `visible_for`, `success_content`, dan `metadata` secara parsial. Regression test baru di `tests/Feature/Forms/FormDraftTest.php`.

### Database / config

Tidak ada migration atau perubahan konfigurasi.

## Why

Bug: banner yang sudah diunggah hilang setelah refresh halaman `/forms/create` tanpa menekan Save Form. Root cause: autosave draf hanya mengirim `title` + `description` (`buildHeaderAutosavePayload`), sementara `formFields` tidak membawa banner. File terunggah ke `form-images/{formId}/...` tetapi `forms.banner_url` tetap `NULL`, sehingga hidrasi membaca kosong.

Perubahan memperluas scope agar `closed_at`, `visible_for`, `success_content`, dan `metadata` (termasuk section) juga bertahan saat refresh, dengan pemisahan kanal untuk menghindari payload besar berulang:

- Kanal fields hanya dikirim saat field berubah (payload besar tidak ikut di setiap ketikan header).
- Kanal settings hanya mengirim key berubah (metadata/section tidak dikirim ulang saat mengetik judul).
- Banner selalu berasal dari path server hasil upload, bukan blob/data URL; sanitasi tetap di boundary payload.

Alternatif yang ditolak:

- Mengirim seluruh settings setiap autosave: ditolak karena mengulang metadata/field besar dan memperbesar risiko beban memori/request.
- Menyimpan `bannerUrl` absolut hasil upload: ditolak; path disk adalah referensi kanonis yang dipakai `forms.banner_url` dan `normalizePublicStorageUrl()`.
- Menyimpan blob/data URL: dilarang `isPersistableImageUrl` dan `cleanStoredImageUrl`.
- Mengubah limiter `du-sync` untuk route draf: di luar scope; hanya di-reset di helper E2E.

## Evidence

| Command                                                                                                                                                                  | Result                                                                                                                                                                                             |
| ------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `podman exec -w /app d_form_app php artisan test --filter=FormDraftTest`                                                                                                 | exit 0, 39 passed (307 assertions)                                                                                                                                                                 |
| `npx vitest run`                                                                                                                                                         | exit 0, 143 files / 1458 tests passed                                                                                                                                                              |
| `npm run typecheck` (`vue-tsc --noEmit`)                                                                                                                                 | exit 0, tanpa error                                                                                                                                                                                |
| `npm run test:e2e:types` (`tsc -p tsconfig.e2e.json`)                                                                                                                    | exit 0                                                                                                                                                                                             |
| `npx eslint <8 file berubah>`                                                                                                                                            | exit 0, no issues                                                                                                                                                                                  |
| `npx prettier --check <file berubah>`                                                                                                                                    | semua terformat                                                                                                                                                                                    |
| `podman exec -w /app d_form_app ./vendor/bin/pint --test tests/Feature/Forms/FormDraftTest.php`                                                                          | PASS                                                                                                                                                                                               |
| `E2E_BASE_URL=... npx playwright test tests/e2e/form-builder-autosave-channels.desktop.spec.ts --project=chromium-desktop`                                               | exit 0, 5 passed (setup + 4 skenario, termasuk banner bertahan setelah reload dan section/metadata tersimpan)                                                                                      |
| `... playwright test tests/e2e/form-builder-header.desktop.spec.ts --project=chromium-desktop`                                                                           | exit 0, 4 passed                                                                                                                                                                                   |
| `... playwright test tests/e2e/builder-section-rename.desktop.spec.ts tests/e2e/form-builder-header.mobile.spec.ts --project=chromium-desktop --project=chromium-mobile` | exit 0, 3 passed                                                                                                                                                                                   |
| `... playwright test tests/e2e/form-create-autosave.desktop.spec.ts --project=chromium-desktop`                                                                          | 4 passed, 1 gagal **pre-existing**: `non-creator` menerima 403 dari `EventPolicy::update()` (butuh creator atau super-admin; `admin@gmail.com` bukan keduanya). Policy tidak diubah oleh diff ini. |

Bukti browser: setelah reload halaman create, `forms.banner_url` berisi `form-images/{formId}/...` (bukan blob/URL absolut) dan preview banner tampil kembali.

## Risks, rollback, follow-up

- **Rate limit draf:** route `POST .../forms/draft` memakai limiter `du-sync` 6/menit per user; refresh berulang bisa 429. Ditemukan saat E2E, tidak diubah di tiket ini. Spec E2E mereset bucket per test agar tidak saling memakan kuota.
- **Filename banner:** `bannerFileName` tidak punya kolom DB; setelah reload label file jatuh ke "Banner form" walau gambar tampil.
- **Section aktif:** builder selalu membuka section pertama setelah reload; field di section lain tampil setelah navigasi section. Perilaku lama, terlihat sekarang karena section ikut tersimpan.
- **Orphan file:** mengganti/menghapus banner atau meninggalkan draf tidak menghapus file lama di `form-images/` (pre-existing).
- **Race hidrasi:** baseline diambil saat autosave aktif; ketikan yang terjadi sebelum draf siap tidak dianggap perubahan (perilaku lama). Banner selalu diambil dari snapshot agar tidak menimpa nilai server.
- **Rollback:** revert 8 file di bawah; tanpa migration atau perubahan skema.

## Read first

1. `resources/js/lib/formBuilderAutosave.ts`
2. `resources/js/hooks/useFormBuilderAutosave.ts`
3. `resources/js/components/modules/builder/FormBuilderBannerBlock.vue`
4. `resources/js/pages/Dashboard/Events/Forms/Create.vue`
5. `tests/e2e/form-builder-autosave-channels.desktop.spec.ts`
6. `tests/Feature/Forms/FormDraftTest.php`
