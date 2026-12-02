<?php

namespace Tests\Feature\Forms;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\Form;
use App\Models\FormAnswer;
use App\Models\FormField;
use App\Models\FormSession;
use App\Models\User;
use App\Services\Registration\RegistrationSelectionQuotaService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;
use Throwable;

/**
 * Proves that concurrent reservations for the final seat serialize on MySQL.
 *
 * This class writes only to an explicitly opted-in disposable database; it does not wrap tests
 * in a transaction because the worker must see the parent's committed reservation.
 */
class RegistrationSelectionQuotaConcurrencyTest extends TestCase
{
    /** @var list<string> */
    private array $formIds = [];

    /** @var list<string> */
    private array $eventIds = [];

    /** @var list<string> */
    private array $userIds = [];

    protected function tearDown(): void
    {
        if ($this->formIds !== []) {
            DB::connection('mysql')->table('form_answers')->whereIn('form_id', $this->formIds)->delete();
            DB::connection('mysql')->table('form_sessions')->whereIn('form_id', $this->formIds)->delete();
            DB::connection('mysql')->table('form_fields')->whereIn('form_id', $this->formIds)->delete();
            DB::connection('mysql')->table('forms')->whereIn('id', $this->formIds)->delete();
        }

        if ($this->eventIds !== []) {
            DB::connection('mysql')->table('events')->whereIn('id', $this->eventIds)->delete();
        }

        if ($this->userIds !== []) {
            DB::connection('mysql')->table('users')->whereIn('id', $this->userIds)->delete();
        }

        parent::tearDown();
    }

    public function test_concurrent_choice_card_submissions_allow_only_one_last_seat(): void
    {
        $this->assertLastSeatRace('choice_cards');
    }

    public function test_concurrent_slot_picker_submissions_allow_only_one_last_seat(): void
    {
        $this->assertLastSeatRace('slot_picker');
    }

    private function assertLastSeatRace(string $builderType): void
    {
        $this->skipUnlessDisposableMysqlRaceTarget();

        $event = Event::factory()->create([
            'status' => EventStatus::Published,
            'quota' => 1,
        ]);
        $this->eventIds[] = (string) $event->id;

        $form = Form::factory()->create(['event_id' => $event->id]);
        $this->formIds[] = (string) $form->id;

        $fieldName = $builderType === 'choice_cards' ? 'choice' : 'session';
        $selectionId = 'choice-one';

        if ($builderType === 'choice_cards') {
            FormField::factory()->create([
                'form_id' => $form->id,
                'input_type' => 'radio',
                'name' => $fieldName,
                'metadata' => [
                    'builderType' => 'choice_cards',
                    'options' => [['id' => $selectionId, 'label' => 'Pilihan', 'quota' => 1]],
                ],
            ]);
        } else {
            FormField::factory()->create([
                'form_id' => $form->id,
                'input_type' => 'selectInput',
                'name' => $fieldName,
                'metadata' => ['builderType' => 'slot_picker'],
            ]);
            $session = FormSession::factory()->create([
                'form_id' => $form->id,
                'session_date' => now()->toDateString(),
            ]);
            $selectionId = (string) $session->id;
        }

        $selection = [$fieldName => $selectionId];
        $parentUser = User::factory()->create();
        $this->userIds[] = (string) $parentUser->id;
        $workerUser = User::factory()->create();
        $this->userIds[] = (string) $workerUser->id;

        DB::purge('mysql');
        $sockets = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        if ($sockets === false) {
            self::fail('Could not create synchronization sockets for the MySQL race test.');
        }

        $workerPid = pcntl_fork();
        if ($workerPid === -1) {
            fclose($sockets[0]);
            fclose($sockets[1]);
            self::fail('Could not start the MySQL race worker process.');
        }

        if ($workerPid === 0) {
            fclose($sockets[0]);
            $this->runWorkerReservation($sockets[1], (string) $form->id, $selection, (string) $workerUser->id);
            exit(0);
        }

        fclose($sockets[1]);
        stream_set_timeout($sockets[0], 10);
        $workerReady = trim((string) fgets($sockets[0]));

        $connection = DB::connection('mysql');
        $connection->beginTransaction();
        $lockedForm = Form::query()->whereKey($form->id)->lockForUpdate()->firstOrFail();
        app(RegistrationSelectionQuotaService::class)->assertCanReserve($lockedForm, [$selection]);
        FormAnswer::withoutEvents(static fn (): FormAnswer => FormAnswer::query()->create([
            'form_id' => $form->id,
            'user_id' => $parentUser->id,
            'answers' => $selection,
        ]));
        fwrite($sockets[0], 'start'.PHP_EOL);

        $connectionIdLine = fgets($sockets[0]);
        $connectionId = is_string($connectionIdLine) ? (int) trim($connectionIdLine) : 0;
        $lockWaitObserved = $connectionId > 0 && $this->waitForMysqlLockWait($connectionId);

        $connection->commit();
        $workerResult = trim((string) stream_get_contents($sockets[0]));
        fclose($sockets[0]);

        pcntl_waitpid($workerPid, $workerStatus);

        self::assertSame('ready', $workerReady);
        self::assertTrue($lockWaitObserved, 'The competing submission must wait for the form row lock.');
        self::assertSame(0, pcntl_wexitstatus($workerStatus), $workerResult);
        self::assertSame('conflict', $workerResult);
        self::assertSame(1, FormAnswer::query()->where('form_id', $form->id)->count());
    }

    /**
     * @param  resource  $socket
     * @param  array<string, string>  $selection
     */
    private function runWorkerReservation($socket, string $formId, array $selection, string $userId): void
    {
        try {
            DB::purge('mysql');
            DB::setDefaultConnection('mysql');
            $connection = DB::connection('mysql');
            fwrite($socket, 'ready'.PHP_EOL);
            $startSignal = fgets($socket);
            if (trim((string) $startSignal) !== 'start') {
                throw new \RuntimeException('Parent did not release the race worker.');
            }

            $connection->beginTransaction();
            $connectionId = (int) $connection->selectOne('SELECT CONNECTION_ID() AS connection_id')->connection_id;
            fwrite($socket, $connectionId.PHP_EOL);
            $form = Form::query()->whereKey($formId)->lockForUpdate()->firstOrFail();
            app(RegistrationSelectionQuotaService::class)->assertCanReserve($form, [$selection]);
            FormAnswer::withoutEvents(static fn (): FormAnswer => FormAnswer::query()->create([
                'form_id' => $formId,
                'user_id' => $userId,
                'answers' => $selection,
            ]));
            $connection->commit();
            fwrite($socket, 'reserved');
        } catch (ConflictHttpException $exception) {
            if (DB::connection('mysql')->transactionLevel() > 0) {
                DB::connection('mysql')->rollBack();
            }
            fwrite($socket, $exception->getStatusCode() === 409 ? 'conflict' : 'unexpected-conflict');
        } catch (Throwable $exception) {
            if (DB::connection('mysql')->transactionLevel() > 0) {
                DB::connection('mysql')->rollBack();
            }
            fwrite($socket, 'error:'.$exception->getMessage());
        } finally {
            fclose($socket);
        }
    }

    private function waitForMysqlLockWait(int $connectionId): bool
    {
        $deadline = microtime(true) + 10;

        do {
            $waiting = DB::connection('mysql')->selectOne(
                'SELECT trx_mysql_thread_id FROM information_schema.innodb_trx '
                .'WHERE trx_mysql_thread_id = ? AND trx_state = ?',
                [$connectionId, 'LOCK WAIT'],
            );

            if ($waiting !== null) {
                return true;
            }

            usleep(10_000);
        } while (microtime(true) < $deadline);

        return false;
    }

    private function skipUnlessDisposableMysqlRaceTarget(): void
    {
        $optIn = $_SERVER['RUN_MYSQL_RACE_TESTS'] ?? getenv('RUN_MYSQL_RACE_TESTS');
        if ($optIn !== '1' || DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped(
                'MySQL race test requires RUN_MYSQL_RACE_TESTS=1 and a disposable database name.',
            );
        }

        $database = DB::connection('mysql')->getDatabaseName();
        if (preg_match('/\A[a-z0-9]+(?:_[a-z0-9]+)*_(?:test|testing|e2e)\z/i', $database) !== 1) {
            $this->markTestSkipped('MySQL race test database name is not disposable.');
        }

        try {
            $hasRequiredTables = Schema::connection('mysql')->hasTable('form_answers')
                && Schema::connection('mysql')->hasTable('form_fields')
                && Schema::connection('mysql')->hasTable('form_sessions')
                && Schema::connection('mysql')->hasTable('forms')
                && Schema::connection('mysql')->hasTable('events');
        } catch (QueryException $exception) {
            $this->markTestSkipped(
                'Disposable MySQL race database is not reachable or not prepared: '.$exception->getMessage(),
            );
        }

        if (! $hasRequiredTables) {
            $this->markTestSkipped('Disposable MySQL race database schema is not prepared.');
        }
    }
}
