<?php

namespace Tests\Unit\Jobs;

use App\Jobs\DispatchFormReviewEmailOutboxJob;
use App\Jobs\Recruitment\SendRecruitmentNotificationJob;
use App\Jobs\SendDuRedeemIssuedJob;
use App\Jobs\SendRegistrationAcceptedJob;
use App\Jobs\SendRegistrationRejectedJob;
use Illuminate\Support\Facades\File;
use ReflectionClass;
use Tests\TestCase;

/**
 * Payload queue diserialisasi tanpa memanggil constructor. Properti promoted hanya mendapat
 * default dari constructor, sehingga payload lama (tanpa properti itu) akan uninitialized dan
 * melempar "Typed property ... must not be accessed before initialization" saat dibaca.
 */
class QueueJobPayloadCompatibilityTest extends TestCase
{
    public function test_jobs_do_not_use_promoted_properties_with_defaults(): void
    {
        $offenders = [];

        foreach (File::allFiles(app_path('Jobs')) as $file) {
            $class = 'App\\Jobs\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());

            if (! class_exists($class)) {
                continue;
            }

            $constructor = (new ReflectionClass($class))->getConstructor();

            if ($constructor === null) {
                continue;
            }

            foreach ($constructor->getParameters() as $parameter) {
                if ($parameter->isPromoted() && $parameter->isDefaultValueAvailable()) {
                    $offenders[] = $class.'::$'.$parameter->getName();
                }
            }
        }

        $this->assertSame([], $offenders, 'Deklarasikan properti terpisah dengan default agar payload lama tetap aman.');
    }

    public function test_legacy_review_job_payload_keeps_newer_property_defaults(): void
    {
        foreach ([SendRegistrationAcceptedJob::class, SendRegistrationRejectedJob::class, SendDuRedeemIssuedJob::class] as $class) {
            $job = unserialize($this->legacyPayload($class, ['formAnswerId' => 'answer-id']));

            $this->assertInstanceOf($class, $job);
            $this->assertSame('answer-id', $job->formAnswerId);
            $this->assertNull($job->dispatchAttempt);
            $this->assertSame('', $job->deliveryKey);
        }
    }

    public function test_legacy_outbox_dispatcher_payload_keeps_newer_property_defaults(): void
    {
        $job = unserialize($this->legacyPayload(DispatchFormReviewEmailOutboxJob::class, ['outboxId' => 'outbox-id']));

        $this->assertInstanceOf(DispatchFormReviewEmailOutboxJob::class, $job);
        $this->assertFalse($job->claimed);
        $this->assertNull($job->claimAttempt);
    }

    public function test_legacy_recruitment_notification_payload_keeps_newer_property_defaults(): void
    {
        $job = unserialize($this->legacyPayload(SendRecruitmentNotificationJob::class, [
            'applicationId' => 'application-id',
            'templateKey' => 'accepted',
        ]));

        $this->assertInstanceOf(SendRecruitmentNotificationJob::class, $job);
        $this->assertNull($job->interviewId);
        $this->assertNull($job->revisionSections);
        $this->assertNull($job->revisionNotes);
        $this->assertNull($job->whatsappGroupUrl);
        $this->assertNull($job->qrEmailLogId);
    }

    /** @param  array<string, string>  $properties */
    private function legacyPayload(string $class, array $properties): string
    {
        $body = '';

        foreach ($properties as $name => $value) {
            $body .= sprintf('s:%d:"%s";s:%d:"%s";', strlen($name), $name, strlen($value), $value);
        }

        return sprintf('O:%d:"%s":%d:{%s}', strlen($class), $class, count($properties), $body);
    }
}
