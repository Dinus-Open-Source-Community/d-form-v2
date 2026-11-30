<?php

namespace App\Support\E2e;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Menulis baris tim ber-marker: ketua di baris jawaban pemilik, anggota dengan status undangan tertentu. */
final class TeamAnswerFixtureWriter
{
    /** Status undangan yang boleh diminta payload fixture. */
    public const STATUSES = ['accepted', 'pending', 'rejected', 'expired'];

    public function __construct(private readonly FixtureJournal $journal)
    {
    }

    /**
     *
     * @param  list<array{name: string, status: string}>  $members
     * @return list<string> id baris jawaban anggota
     *
     */
    public function create(
        array $members,
        string $formId,
        string $leaderUserId,
        FixtureIdentity $identity,
        Carbon $now,
    ): array {
        $leaderAnswerId = DB::table('form_answers')
            ->where('form_id', $formId)
            ->where('user_id', $leaderUserId)
            ->orderBy('id')
            ->value('id');

        if ($leaderAnswerId === null) {
            throw new InvalidArgumentException('team fixture requires at least one submission on the form.');
        }

        DB::table('form_answers')->where('id', $leaderAnswerId)->update([
            'registration_role' => 'leader',
            'member_confirmation_status' => 'accepted',
            'member_confirmed_at' => $now,
            'updated_at' => $now,
        ]);

        $answerIds = [];

        foreach ($members as $index => $member) {
            $email = $identity->memberEmail($index);
            $userId = DB::table('users')->where('email', $email)->value('id');

            if ($userId === null) {
                $userId = (string) Str::orderedUuid();
                DB::table('users')->insert([
                    'id' => $userId,
                    'name' => $member['name'],
                    'email' => $email,
                    'email_verified_at' => $now,
                    'password' => Hash::make(Str::random(40)),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $this->journal->record('users', (string) $userId);
            }

            $answerId = (string) Str::orderedUuid();
            DB::table('form_answers')->insert([
                'id' => $answerId,
                'answers' => json_encode(['field_1' => 'jawaban e2e'], JSON_THROW_ON_ERROR),
                'user_id' => $userId,
                'form_id' => $formId,
                'is_active' => in_array($member['status'], ['rejected', 'expired'], true) ? null : 1,
                'leader_form_answer_id' => $leaderAnswerId,
                'registration_role' => 'member',
                'member_confirmation_status' => $member['status'],
                'member_confirmed_at' => $member['status'] === 'accepted' ? $now : null,
                'invitation_token' => Str::random(48),
                'invited_email' => $email,
                'invitation_expired_at' => $now->copy()->addDays(7),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->journal->record('form_answers', $answerId);
            $answerIds[] = $answerId;
        }

        return $answerIds;
    }
}
