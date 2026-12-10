<?php

namespace App\Http\Controllers\Dashboard\User;

use App\Enums\MemberConfirmationStatus;
use App\Enums\RegistrationRole;
use App\Http\Controllers\Controller;
use App\Jobs\SendInviteeInvitationDeclinedNoticeJob;
use App\Jobs\SendRegistrationConfirmationJob;
use App\Jobs\SendTeamInvitationLeaderNoticeJob;
use App\Models\FormAnswer;
use App\Models\Form;
use App\Models\FormField;
use App\Services\Du\DuCourseFieldService;
use App\Services\Du\DuCourseRepository;
use App\Services\Form\RulesBuilder;
use App\Services\Registration\BundleRegistrationSubmitter;
use App\Services\Registration\EventRegistrationCounter;
use App\Services\Registration\FormAnswerFileStorage;
use App\Services\Registration\FormAnswerInputMapper;
use App\Services\Registration\RegistrationSelectionQuotaService;
use App\Services\Registration\TeamRegistrationSubmitter;
use App\Support\FormCurrencyAnswer;
use App\Support\FormFieldTypeMapping;
use App\Support\SecretAnswerInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

class TeamInvitationController extends Controller
{
    public function __construct(
        private EventRegistrationCounter $registrationCounter,
        private FormAnswerFileStorage $formAnswerFiles,
        private FormAnswerInputMapper $formAnswerInputMapper,
        private DuCourseFieldService $duCourseFieldService,
        private DuCourseRepository $duCourses,
        private RegistrationSelectionQuotaService $selectionQuota,
    ) {
    }

    public function show(Request $request, string $token): Response
    {
        $answer = $this->loadInvitationAnswer($token);

        abort_unless((string) $answer->user_id === (string) $request->user()->id, 403);
        abort_unless($answer->registration_role === RegistrationRole::Member, 404);

        $form = $answer->form;
        abort_unless(
            $form !== null && (TeamRegistrationSubmitter::isTeamForm($form) || BundleRegistrationSubmitter::isBundleForm($form)),
            404
        );

        $this->applyPendingExpiry($answer);

        if ($answer->member_confirmation_status === MemberConfirmationStatus::Expired) {
            throw new HttpException(403, (string) __('This invitation has expired.'));
        }

        if ($answer->member_confirmation_status === MemberConfirmationStatus::Rejected) {
            throw new HttpException(403, (string) __('This invitation was declined.'));
        }

        $form->loadMissing(['formFields' => fn ($q) => $q->orderBy('order'), 'event']);

        $fields = $form->formFields
            ->map(fn (FormField $f) => $this->duCourseFieldService->applyOptions($this->fieldToInertia($f)))
            ->values()
            ->all();

        $leaderUser = $answer->teamLeaderSubmission?->user;
        $answers = is_array($answer->answers) ? $answer->answers : [];
        $fileFieldNames = $form->formFields
            ->where('input_type', 'fileUpload')
            ->pluck('name')
            ->values()
            ->all();

        return Inertia::render('Dashboard/User/TeamInvitation', [
            'event'       => [
                'id'    => $form->event->id,
                'slug'  => $form->event->slug,
                'title' => $form->event->title,
            ],
            'form'        => [
                'id'    => $form->id,
                'title' => $form->title,
            ],
            'fields'      => $fields,
            'answers'     => FormCurrencyAnswer::preservePrecisionForDisplay(
                $this->formAnswerFiles->answerUrls($answer, $answers, $fileFieldNames),
                FormCurrencyAnswer::fieldNames($form->formFields),
            ),
            'leader'      => [
                'name'  => $leaderUser?->name ?? '',
                'email' => $leaderUser?->email ?? '',
            ],
            'alreadyConfirmed' => $answer->member_confirmation_status === MemberConfirmationStatus::Accepted,
            'confirmUrl'       => route('dashboard.user.team-invitations.update', ['token' => $token], false),
        ]);
    }

    /** Keep validation inline so authorization and status errors retain their established order. */
    public function update(Request $request, string $token): RedirectResponse
    {
        $answer = $this->loadInvitationAnswer($token);

        abort_unless((string) $answer->user_id === (string) $request->user()->id, 403);
        abort_unless($answer->registration_role === RegistrationRole::Member, 404);

        $form = $answer->form;
        abort_unless(
            $form !== null && (TeamRegistrationSubmitter::isTeamForm($form) || BundleRegistrationSubmitter::isBundleForm($form)),
            404
        );
        $form->loadMissing('event');

        $this->applyPendingExpiry($answer);

        if ($answer->member_confirmation_status !== MemberConfirmationStatus::Pending) {
            return redirect()->route('dashboard.user.team-invitations.show', ['token' => $token]);
        }

        $request->merge([
            'decline_reason' => trim((string) $request->input('decline_reason', '')),
        ]);

        $data = $request->validate([
            'invitation_decision' => ['required', Rule::in(['accept', 'reject'])],
            'decline_reason' => [
                'nullable',
                Rule::requiredIf(fn (): bool => $request->input('invitation_decision') === 'reject'),
                'string',
                'max:2000',
            ],
        ]);

        if ($data['invitation_decision'] === 'reject') {
            $before = $answer->replicate();
            // Baris rejected dipertahankan agar status undangan tampil di daftar admin;
            // cek duplikat sudah mengecualikan anggota rejected, jadi pendaftaran ulang tetap boleh.
            $answer->forceFill([
                'member_confirmation_status' => MemberConfirmationStatus::Rejected,
            ])->save();
            $this->registrationCounter->releaseIfStoppedOccupying($before, $answer->fresh() ?? $answer);

            $answerId = (string) $answer->id;
            $declineReasonForEmail = $data['decline_reason'];
            Bus::chain([
                new SendInviteeInvitationDeclinedNoticeJob($answerId),
                new SendTeamInvitationLeaderNoticeJob($answerId, 'rejected', $declineReasonForEmail),
            ])->dispatch();

            Inertia::flash('toast', [
                'type' => 'success',
                'message' => __('You have declined this registration invitation.'),
            ]);

            return redirect()->route('dashboard.user.events.show', ['event_segment' => $form->event->slug]);
        }

        $form->loadMissing(['formFields' => fn ($q) => $q->orderBy('order')]);
        $appendableFields = $form->formFields->where('is_append', true)->values();

        if ($appendableFields->isEmpty()) {
            $answer->forceFill([
                'member_confirmation_status' => MemberConfirmationStatus::Accepted,
                'member_confirmed_at' => now(),
            ])->save();

            $answerId = (string) $answer->id;
            SendRegistrationConfirmationJob::dispatch($answerId)->afterCommit();
            SendTeamInvitationLeaderNoticeJob::dispatch($answerId, 'accepted')->afterCommit();

            Inertia::flash('toast', [
                'type' => 'success',
                'message' => __('Thank you — your registration is confirmed.'),
            ]);

            return redirect()->route('dashboard.user.events.show', ['event_segment' => $form->event->slug]);
        }

        $names = $appendableFields->pluck('name')->all();

        $answers = is_array($answer->answers) ? $answer->answers : [];

        $rawRules     = RulesBuilder::extractRulesFromFields($appendableFields);
        $laravelRules = RulesBuilder::build($rawRules);
        $laravelRules = $this->relaxFileRulesWhenPathExists($appendableFields, $laravelRules, $answers);

        // Field sistem D-Kelas tidak membawa `rules.in`, jadi pilihan kelas anggota
        // divalidasi terhadap katalog aktif di boundary ini; judul yang sah tersimpan
        // di answers anggota dan diresolusi ke UID saat issuance. Form yang memilih
        // subset course hanya menerima nilai dari subset itu.
        if (in_array('du_course_uid', $names, true)) {
            $allowedCourses = $this->duCourseFieldService->selectableValues($form)
                ?? $this->duCourses->activeSelectableValues();
            $laravelRules['du_course_uid'] = ['required', 'string', Rule::in($allowedCourses)];
        }

        $validator = Validator::make(
            array_merge($request->only($names), $request->allFiles()),
            $laravelRules
        );

        if ($validator->fails()) {
            return redirect()->route('dashboard.user.team-invitations.show', ['token' => $token])
                ->withErrors($validator)
                ->withInput(SecretAnswerInput::flashable($request, $appendableFields));
        }

        $answer = DB::transaction(function () use ($answer, $form, $appendableFields, $validator): FormAnswer {
            $lockedForm = Form::query()->whereKey($form->id)->lockForUpdate()->firstOrFail();
            $lockedAnswer = FormAnswer::query()->whereKey($answer->id)->lockForUpdate()->firstOrFail();

            if ($lockedAnswer->member_confirmation_status !== MemberConfirmationStatus::Pending) {
                throw new HttpException(409, __('This invitation is no longer pending.'));
            }

            $previousAnswers = is_array($lockedAnswer->answers) ? $lockedAnswer->answers : [];
            $reservationAnswers = array_intersect_key(
                $validator->validated(),
                array_flip($appendableFields->pluck('name')->all()),
            );
            foreach ($reservationAnswers as $fieldName => $value) {
                if (($previousAnswers[$fieldName] ?? null) === $value) {
                    unset($reservationAnswers[$fieldName]);
                }
            }
            $this->selectionQuota->assertCanReserve(
                $lockedForm,
                [$reservationAnswers],
                (string) $lockedAnswer->id,
            );
            $answers = $this->formAnswerInputMapper->mergeAnswers(
                $validator->validated(),
                $appendableFields,
                $lockedForm,
                $previousAnswers,
                preserveStoredFiles: true,
            );

            $lockedAnswer->forceFill([
                'answers' => $answers,
                'member_confirmation_status' => MemberConfirmationStatus::Accepted,
                'member_confirmed_at' => now(),
            ])->save();

            return $lockedAnswer;
        });

        $answerId = (string) $answer->id;
        SendRegistrationConfirmationJob::dispatch($answerId)->afterCommit();
        SendTeamInvitationLeaderNoticeJob::dispatch($answerId, 'accepted')->afterCommit();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Thank you — your registration is confirmed.'),
        ]);

        return redirect()->route('dashboard.user.events.show', ['event_segment' => $form->event->slug]);
    }

    private function loadInvitationAnswer(string $token): FormAnswer
    {
        return FormAnswer::query()
            ->where('invitation_token', $token)
            ->with([
                'form.event',
                'form.formFields' => fn ($q) => $q->orderBy('order'),
                'teamLeaderSubmission.user',
                'user',
            ])
            ->firstOrFail();
    }

    private function applyPendingExpiry(FormAnswer $answer): void
    {
        if ($answer->member_confirmation_status !== MemberConfirmationStatus::Pending) {
            return;
        }

        if ($answer->invitation_expired_at !== null && now()->isAfter($answer->invitation_expired_at)) {
            $before = $answer->replicate();
            $answer->forceFill([
                'member_confirmation_status' => MemberConfirmationStatus::Expired,
            ])->save();
            $this->registrationCounter->releaseIfStoppedOccupying($before, $answer->fresh() ?? $answer);
        }
    }

    /**
     *
     * If the leader already stored a file path, allow confirming without re-uploading.
     *
     * @param  \Illuminate\Support\Collection<int, FormField>  $appendableFields
     * @param  array<string, array<int, string>>  $laravelRules
     * @param  array<string, mixed>  $answers
     * @return array<string, array<int, string>>
     *
     */
    private function relaxFileRulesWhenPathExists($appendableFields, array $laravelRules, array $answers): array
    {
        foreach ($appendableFields as $field) {
            if ($field->input_type !== 'fileUpload') {
                continue;
            }

            $path = $answers[$field->name] ?? null;
            if (! is_string($path) || $path === '') {
                continue;
            }

            $name = $field->name;
            if (! isset($laravelRules[$name])) {
                continue;
            }

            $laravelRules[$name] = array_map(
                static fn (mixed $rule): mixed => $rule === 'required' ? 'nullable' : $rule,
                $laravelRules[$name]
            );
        }

        return $laravelRules;
    }

    private function fieldToInertia(FormField $f): array
    {
        $meta = $f->metadata;
        if ($meta instanceof \Illuminate\Support\Collection) {
            $meta = $meta->all();
        } elseif (is_object($meta) && method_exists($meta, 'toArray')) {
            $meta = $meta->toArray();
        } else {
            $meta = (array) $meta;
        }

        return [
            'id'          => $f->id,
            'type'        => FormFieldTypeMapping::toApiType($f->input_type),
            'label'       => $f->label,
            'description' => $f->description,
            'name'        => $f->name,
            'order'       => $f->order,
            'metadata'    => $meta,
            'is_append'   => (bool) $f->is_append,
        ];
    }
}
