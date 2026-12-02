# DFORM-QUEUE-PAYLOAD — job email queue kompatibel dengan payload lama

- **Work item:** hotfix produksi 02-12-2026 (tanpa nomor Plane), commit direncanakan: `<diisi setelah commit manual>`
- **Tanggal / developer:** 02-12-2026 / sapto
- **Klasifikasi:** bug (production)

## Yang berubah

### Backend

- Properti job queue yang boleh tidak ada di payload lama tidak lagi memakai constructor promotion. Properti dideklarasikan terpisah dengan default, parameter constructor tetap kompatibel:
    - `SendRegistrationAcceptedJob`, `SendRegistrationRejectedJob`, `SendDuRedeemIssuedJob` → `dispatchAttempt`.
    - `DispatchFormReviewEmailOutboxJob` → `claimed`, `claimAttempt`.
    - `Recruitment/SendRecruitmentNotificationJob` → `interviewId`, `revisionSections`, `revisionNotes`, `whatsappGroupUrl`, `qrEmailLogId`.
    - `Recruitment/SendRecruitmentInterviewerNotificationJob` → `templateKey`.
    - `SendTeamInvitationLeaderNoticeJob` → `declineReason`.
- `TracksOutgoingEmail::reserveEmailLog()` menolak payload tanpa delivery key (dibuat sebelum fitur delivery key ada) dengan warning, bukan crash dan bukan menulis `email_logs.delivery_key = ''`.

### Test

- `tests/Unit/Jobs/QueueJobPayloadCompatibilityTest.php`: guard agar tidak ada lagi promoted property dengan default di `app/Jobs`, plus unserialize payload lama untuk job review, dispatcher outbox, dan recruitment notification.

### Database / config

- Tidak ada migration atau perubahan config.

## Kenapa

Payload queue di-`unserialize()` tanpa memanggil constructor. Properti hasil constructor promotion hanya mendapat default dari constructor, sehingga payload lama yang tidak memuat properti itu membuat property uninitialized dan melempar `Error: Typed property ... must not be accessed before initialization` tepat di baris aksesnya (`SendRegistrationRejectedJob:83`, `SendRegistrationAcceptedJob:96`). Job gagal sebelum `Mail::send`, jadi email tidak pernah terkirim.

Bukti produksi: `delivery_key: ""` pada log `failed()` — job yang dibuat kode sekarang selalu memakai UUID, jadi payload tersebut berasal dari versi sebelum delivery key ada. Mekanisme diuji di container: class dengan promoted property + payload tanpa properti itu → uninitialized.

Alternatif yang ditolak:

- Hanya purge payload lama tanpa perbaikan kode — bug yang sama akan muncul lagi setiap ada properti baru pada job lama.
- Membuat delivery key baru otomatis untuk payload lama — berisiko mengirim notifikasi berumur minggu ke penerima secara massal dan membuat `email_logs` ganda.

## Bukti

- `podman exec -w /app d_form_app php artisan test --filter='QueueJobPayloadCompatibilityTest|EmailJobIdempotencyTest|DuRedeemIssuedEmailTest|FailedJobProviderWiringTest|QueueJobPayloadPrivacyTest|EmailLogRedactionTest|RedactedMailDeliveryExceptionTest'` → exit 0, 41 passed (232 assertions).
- `podman exec -w /app d_form_app ./vendor/bin/pint --test <9 file>` → exit 0, PASS.
- `podman exec -w /app d_form_app php artisan test` → exit 0, 2426 passed / 16 skipped (15152 assertions), 183.18 s. Log: `/tmp/opencode/validator/phpunit-full-131950.log`. Catatan: working tree saat run juga memuat perubahan SSO dari sesi lain.
- 16 skip adalah guard environment (FULLTEXT/race MySQL, satu flow broadcast), bukan regresi.

## Risiko, rollback, follow-up

- Rollback: kembalikan 8 file job + hapus test; tidak ada perubahan data.
- Payload lama tanpa delivery key sekarang **di-skip** (warning), tidak mengirim email. Kirim ulang butuh keputusan produk; belum ada tombol resend untuk email accepted/rejected.
- Temuan operasional produksi yang belum diperbaiki (di luar scope kode ini):
    - Worker di `docker/entrypoint.prod.sh` hardcode `queue:work redis`, sedangkan job id di log berupa angka (queue `database`) — sumber backlog lama.
    - Worker supervisor memakai `--tries=1` (log `attempt: 1`), berbeda dari entrypoint `--tries=3`.
    - Scheduler (`schedule:run`) tidak berjalan di container; recovery outbox dan pengingat interview tidak otomatis.
    - `AppliesOutgoingEmailDelay` tidur 5–10 detik per email di dalam worker.
- Deploy wajib restart container agar worker memakai kode baru.

## File yang perlu dibaca reviewer

1. `app/Jobs/Concerns/TracksOutgoingEmail.php` (guard delivery key).
2. `app/Jobs/SendRegistrationAcceptedJob.php` dan `SendRegistrationRejectedJob.php` (pola properti + assignment).
3. `tests/Unit/Jobs/QueueJobPayloadCompatibilityTest.php`.
