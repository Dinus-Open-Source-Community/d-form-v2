<?php

namespace App\Console\Commands\E2e;

use App\Console\Commands\E2e\Concerns\ResolvesFixtureIdentity;
use App\Support\E2e\AcceptedAnswerFixtureWriter;
use App\Support\E2e\BroadcastFixtureWriter;
use App\Support\E2e\FixtureIdentity;
use App\Support\E2e\FixtureJournal;
use App\Support\E2e\RecruitmentFixtureWriter;
use App\Support\E2e\RunLedger;
use App\Support\E2e\TeamAnswerFixtureWriter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Tulis fixture e2e (user, event, form, field, answer, attendance) yang seluruhnya ber-marker. */
final class FixtureCommand extends Command
{
    use ResolvesFixtureIdentity;

    protected $signature = 'e2e:fixture
        {--marker= : Marker kanonik e2e+<runId>+o<12 hex>}
        {--run-id= : runId bila marker diturunkan dari ownerId}
        {--owner-id= : ownerId bila marker diturunkan dari ownerId}
        {--payload= : Test-only inline JSON payload; production/local wajib stdin}
        {--json : Cetak hasil sebagai JSON}';

    protected $description = 'Create marker-owned e2e fixture rows from a JSON payload on stdin.';

    private FixtureJournal $journal;

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('e2e:fixture dilarang di production.');

            return self::FAILURE;
        }

        $identity = $this->resolveIdentity();
        $payload = $this->readPayload();
        $forms = $this->normalizeForms($payload);
        $this->journal = new FixtureJournal();

        // Baseline ditulis sebelum baris pertama: batas window illegal-marker milik run ini.
        (new RunLedger())->recordBaseline($identity);

        try {
            $ids = $this->create($identity, $payload, $forms);
        } catch (\Throwable $exception) {
            $this->journal->rollback($exception);
            throw $exception;
        }

        $this->line(json_encode($ids, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }

    /**
     *
     * Buat seluruh baris fixture dan kembalikan id yang dipakai spec.
     *
     * @param  array<string, mixed>  $payload
     * @param  list<array{title: string, fields: list<array{label: string, name: string, input_type: string, required: bool}>, submissions: int, purpose: ?string, registration_mode: ?string, team_members: list<array{name: string, status: string}>}>  $forms
     * @return array<string, mixed>
     *
     */
    private function create(FixtureIdentity $identity, array $payload, array $forms): array
    {
        $now = now();
        $userId = $this->firstId('users', ['email' => $identity->email()]);

        if ($userId === null) {
            $userId = (string) Str::orderedUuid();
            DB::table('users')->insert([
                'id' => $userId,
                'name' => 'E2E '.$identity->ownerKey,
                'email' => $identity->email(),
                'email_verified_at' => $now,
                'password' => Hash::make(Str::random(40)),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->journal->record('users', $userId);
        }

        $eventOwnerId = $userId;
        $ownerEmail = $payload['ownerEmail'] ?? null;

        if ($ownerEmail !== null) {
            if (! is_string($ownerEmail) || $ownerEmail === '') {
                throw new \InvalidArgumentException('payload.ownerEmail must be a non-empty string.');
            }

            $eventOwnerId = $this->firstId('users', ['email' => $ownerEmail]);

            if ($eventOwnerId === null) {
                throw new \InvalidArgumentException('payload.ownerEmail does not match any users.email row.');
            }
        }

        $eventId = $this->firstId('events', ['slug' => $identity->slug()]);

        if ($eventId === null) {
            $eventId = (string) Str::orderedUuid();
            DB::table('events')->insert([
                'id' => $eventId,
                'title' => ($payload['title'] ?? 'E2E fixture '.$identity->ownerKey),
                'slug' => $identity->slug(),
                'description' => '<p>E2E fixture</p>',
                'start_date' => $now->toDateString(),
                'end_date' => $now->copy()->addDay()->toDateString(),
                'registration_start' => $now->copy()->subDay(),
                'registration_end' => $now->copy()->addDay(),
                'location' => 'E2E / '.$identity->ownerKey,
                'quota' => 100,
                'registered_count' => 0,
                'banner' => 'events/banners/placeholder.jpg',
                'price' => 0,
                'session' => 'general',
                'status' => 'published',
                'category' => 'etc',
                'created_by' => $eventOwnerId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->journal->record('events', $eventId);
        }

        $results = [];

        foreach ($forms as $formRequest) {
            $results[] = $this->createForm($identity, $eventId, $userId, $formRequest, $now);
        }

        $formIds = array_map(static fn (array $form): string => $form['formId'], $results);
        $acceptedAnswers = (new AcceptedAnswerFixtureWriter($this->journal))
            ->create($payload, $formIds, $eventId, $userId, $now);
        $recruitment = null;

        if (array_key_exists('recruitment', $payload)) {
            $recruitmentPayload = $payload['recruitment'];

            if (! is_array($recruitmentPayload)) {
                throw new \InvalidArgumentException('payload.recruitment must be an object.');
            }

            $recruitment = (new RecruitmentFixtureWriter($identity, $this->journal))->create($recruitmentPayload, $now);
        }

        $broadcasts = array_key_exists('broadcasts', $payload)
            ? (new BroadcastFixtureWriter($identity, $this->journal))->create($payload, $userId, $now)
            : null;

        $result = [
            'marker' => $identity->marker,
            'slug' => $identity->slug(),
            'userId' => $userId,
            'eventId' => $eventId,
            'eventSlug' => $identity->slug(),
            'forms' => $results,
            'acceptedAnswers' => $acceptedAnswers,
        ];

        if ($recruitment !== null) {
            $result['recruitment'] = $recruitment;
        }

        if ($broadcasts !== null) {
            $result['broadcasts'] = $broadcasts;
        }

        return $result;
    }

    /**
     *
     * Buat satu form beserta field dan submission-nya (idempoten per judul ber-marker).
     *
     * @param  array{title: string, fields: list<array{label: string, name: string, input_type: string, required: bool}>, submissions: int, purpose: ?string, registration_mode: ?string, team_members: list<array{name: string, status: string}>}  $request
     * @return array{formId: string, fieldIds: list<string>, submissionIds: list<string>}
     *
     */
    private function createForm(
        FixtureIdentity $identity,
        string $eventId,
        string $userId,
        array $request,
        \Illuminate\Support\Carbon $now,
    ): array {
        $title = $identity->suffixed($request['title']);
        $formId = $this->firstId('forms', ['event_id' => $eventId, 'title' => $title]);

        if ($formId === null) {
            $formId = (string) Str::orderedUuid();
            DB::table('forms')->insert([
                'id' => $formId,
                'title' => $title,
                'description' => '<p>E2E fixture form</p>',
                'visible_for' => json_encode(['public'], JSON_THROW_ON_ERROR),
                'closed_at' => null,
                'metadata' => json_encode([
                    'marker' => $identity->marker,
                    ...($request['purpose'] !== null ? ['purpose' => $request['purpose']] : []),
                    ...($request['registration_mode'] !== null ? [
                        'registration_mode' => $request['registration_mode'],
                        ...($request['registration_mode'] === 'team' ? [
                            'team_size' => count($request['team_members']) + 1,
                            'max_team_size' => count($request['team_members']) + 1,
                        ] : []),
                    ] : []),
                ], JSON_THROW_ON_ERROR),
                'event_id' => $eventId,
                'created_by' => $userId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->journal->record('forms', $formId);
        }

        $fieldIds = [];

        foreach ($request['fields'] as $order => $field) {
            $label = $identity->suffixed($field['label']);
            $fieldId = $this->firstId('form_fields', ['form_id' => $formId, 'name' => $field['name']]);

            if ($fieldId === null) {
                $fieldId = (string) Str::orderedUuid();
                DB::table('form_fields')->insert([
                    'id' => $fieldId,
                    'input_type' => $field['input_type'],
                    'label' => $label,
                    'name' => $field['name'],
                    'metadata' => json_encode([
                        'rules' => ['required' => $field['required']],
                        'placeholder' => 'E2E',
                        'type' => 'text',
                    ], JSON_THROW_ON_ERROR),
                    'form_id' => $formId,
                    'order' => $order + 1,
                    'is_append' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $this->journal->record('form_fields', $fieldId);
            }

            $fieldIds[] = $fieldId;
        }

        $submissionIds = $this->createSubmissions($identity, $formId, $userId, $request['submissions'], $now);

        $teamMemberSubmissionIds = [];

        if ($request['registration_mode'] === 'team' && $request['team_members'] !== []) {
            $teamMemberSubmissionIds = (new TeamAnswerFixtureWriter($this->journal))
                ->create($request['team_members'], $formId, $userId, $identity, $now);
        }

        return [
            'formId' => $formId,
            'fieldIds' => $fieldIds,
            'submissionIds' => $submissionIds,
            'teamMemberSubmissionIds' => $teamMemberSubmissionIds,
        ];
    }

    /**
     *
     * Buat answer + attendance pemilik; baris answer yang sudah ada dipakai ulang.
     *
     * @return list<string>
     *
     */
    private function createSubmissions(
        FixtureIdentity $identity,
        string $formId,
        string $userId,
        int $requested,
        \Illuminate\Support\Carbon $now,
    ): array {
        $existing = DB::table('form_answers')
            ->where('form_id', $formId)
            ->where('user_id', $userId)
            ->orderBy('id')
            ->pluck('id')
            ->all();
        $missing = max(0, $requested - count($existing));

        $rows = [];
        $answerIds = [];

        for ($index = 0; $index < $missing; $index++) {
            $answerId = (string) Str::orderedUuid();
            $answerIds[] = $answerId;
            $rows[] = [
                'id' => $answerId,
                'answers' => json_encode(['field_1' => 'jawaban e2e'], JSON_THROW_ON_ERROR),
                'user_id' => $userId,
                'form_id' => $formId,
                'is_active' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('form_answers')->insert($chunk);

            foreach ($chunk as $row) {
                $this->journal->record('form_answers', $row['id']);
            }
        }

        $allAnswerIds = array_merge($existing, $answerIds);
        $attendanceRows = [];

        foreach ($allAnswerIds as $answerId) {
            $attendanceId = $this->firstId('event_attendances', ['form_answer_id' => $answerId]);

            if ($attendanceId !== null) {
                continue;
            }

            $attendanceRows[] = [
                'id' => (string) Str::orderedUuid(),
                'event_id' => DB::table('forms')->where('id', $formId)->value('event_id'),
                'form_answer_id' => $answerId,
                'scanned_by_user_id' => $userId,
                'scanned_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($attendanceRows, 500) as $chunk) {
            DB::table('event_attendances')->insert($chunk);

            foreach ($chunk as $row) {
                $this->journal->record('event_attendances', $row['id']);
            }
        }

        return $allAnswerIds;
    }

    /**
     *
     * Cari id pertama untuk predikat exact; `null` bila belum ada.
     *
     * @param  array<string, mixed>  $where
     *
     */
    private function firstId(string $table, array $where): ?string
    {
        $id = DB::table($table)->where($where)->orderBy('id')->value('id');

        return $id === null ? null : (string) $id;
    }

    /**
     *
     * Normalisasi payload `forms` dengan default yang aman untuk spec.
     *
     * @param  array<string, mixed>  $payload
     * @return list<array{title: string, fields: list<array{label: string, name: string, input_type: string, required: bool}>, submissions: int, purpose: ?string, registration_mode: ?string, team_members: list<array{name: string, status: string}>}>
     *
     */
    private function normalizeForms(array $payload): array
    {
        $rawForms = $payload['forms'] ?? [];

        if (! is_array($rawForms)) {
            throw new \InvalidArgumentException('payload.forms must be an array.');
        }

        $forms = [];

        foreach ($rawForms as $index => $rawForm) {
            if (! is_array($rawForm)) {
                throw new \InvalidArgumentException('each payload.forms entry must be an object.');
            }

            $rawFields = is_array($rawForm['fields'] ?? null) ? $rawForm['fields'] : [['label' => 'Field 1', 'name' => 'field_1']];
            $fields = [];

            foreach ($rawFields as $fieldIndex => $rawField) {
                if (! is_array($rawField)) {
                    throw new \InvalidArgumentException('each field entry must be an object.');
                }

                $fields[] = [
                    'label' => (string) ($rawField['label'] ?? 'Field '.($fieldIndex + 1)),
                    'name' => (string) ($rawField['name'] ?? 'field_'.($fieldIndex + 1)),
                    'input_type' => (string) ($rawField['input_type'] ?? 'input'),
                    'required' => (bool) ($rawField['required'] ?? false),
                ];
            }

            $purpose = $rawForm['purpose'] ?? null;

            if ($purpose !== null && ! in_array($purpose, ['registration', 'answer_collection', 'feedback', 'd_kelas', 'other'], true)) {
                throw new \InvalidArgumentException('payload.forms['.$index.'].purpose must be one of: registration, answer_collection, feedback, d_kelas, other.');
            }

            $forms[] = [
                'title' => (string) ($rawForm['title'] ?? 'Form '.($index + 1)),
                'fields' => $fields,
                'submissions' => max(0, (int) ($rawForm['submissions'] ?? 0)),
                'purpose' => $purpose,
                'registration_mode' => $this->normalizeRegistrationMode($rawForm['registration_mode'] ?? null, $index),
                'team_members' => $this->normalizeTeamMembers($rawForm['team_members'] ?? [], $index),
            ];
        }

        return $forms;
    }

    private function normalizeRegistrationMode(mixed $value, int $index): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! is_string($value) || ! in_array($value, ['single', 'bundle', 'team'], true)) {
            throw new \InvalidArgumentException('payload.forms['.$index.'].registration_mode must be one of: single, bundle, team.');
        }

        return $value;
    }

    /** @return list<array{name: string, status: string}> */
    private function normalizeTeamMembers(mixed $raw, int $index): array
    {
        if ($raw === null) {
            return [];
        }

        if (! is_array($raw)) {
            throw new \InvalidArgumentException('payload.forms['.$index.'].team_members must be an array.');
        }

        $members = [];

        foreach ($raw as $memberIndex => $member) {
            if (! is_array($member)) {
                throw new \InvalidArgumentException('each payload.forms['.$index.'].team_members entry must be an object.');
            }

            $status = $member['status'] ?? 'pending';

            if (! is_string($status) || ! in_array($status, TeamAnswerFixtureWriter::STATUSES, true)) {
                throw new \InvalidArgumentException('payload.forms['.$index.'].team_members['.$memberIndex.'].status must be one of: '.implode(', ', TeamAnswerFixtureWriter::STATUSES).'.');
            }

            $members[] = [
                'name' => (string) ($member['name'] ?? 'Anggota '.($memberIndex + 1)),
                'status' => $status,
            ];
        }

        return $members;
    }
}
