<?php

namespace App\Providers;

use App\Support\RedactedDatabaseUuidFailedJobProvider;
use App\Support\RedactedFailedJobProvider;
use App\Support\RedactedPrunableFailedJobProvider;
use Illuminate\Contracts\Foundation\Application as ApplicationContract;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Queue\Failed\DatabaseFailedJobProvider;
use Illuminate\Queue\Failed\DatabaseUuidFailedJobProvider;
use Illuminate\Queue\Failed\FailedJobProviderInterface;
use Illuminate\Queue\Failed\PrunableFailedJobProvider;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;

class QueueServiceProvider extends ServiceProvider
{
    /** Register queue failer redaction logic. */
    public function register(): void
    {
        // The binding resolves lazily, so this runs on the queue failure path rather than at boot.
        // An unrecognised provider is kept instead of throwing: a broken failure handler would
        // also hide the job error that is being recorded.
        $this->app->extend('queue.failer', function (mixed $provider, ApplicationContract $app): mixed {
            if (! $provider instanceof FailedJobProviderInterface) {
                Log::warning('queue.failed_provider_not_redacted', [
                    'provider' => is_object($provider) ? $provider::class : get_debug_type($provider),
                ]);

                return $provider;
            }

            // The resolved instance is replaced by an equivalent provider built from the same
            // config keys, because the UUID adapter's insert cannot be redacted from outside.
            if ($provider instanceof DatabaseUuidFailedJobProvider) {
                return new RedactedDatabaseUuidFailedJobProvider(
                    $app->make(ConnectionResolverInterface::class),
                    (string) config('queue.failed.database'),
                    (string) config('queue.failed.table'),
                );
            }

            // The legacy driver never writes the NOT NULL failed_jobs.uuid column, so the insert
            // would throw exactly when a job fails. Warning instead of throwing keeps that path
            // recording, and surfaces the misconfiguration before the first incident.
            if ($provider instanceof DatabaseFailedJobProvider) {
                Log::warning('queue.failed_provider_legacy_database', [
                    'provider' => $provider::class,
                    'reason' => 'legacy database driver does not populate failed_jobs.uuid',
                ]);
            }

            if ($provider instanceof PrunableFailedJobProvider) {
                return new RedactedPrunableFailedJobProvider($provider);
            }

            return new RedactedFailedJobProvider($provider);
        });
    }

    /** Bootstrap queue failer driver check. */
    public function boot(): void
    {
        // Resolve the failer at deploy time when it is not the schema-compatible default, so a
        // misconfigured failed-job driver warns during boot instead of on the first job failure.
        if (config('queue.failed.driver') !== 'database-uuids') {
            $this->app->make('queue.failer');
        }
    }
}
