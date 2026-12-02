<?php

namespace App\Http\Controllers\Dashboard\Scan;

use App\Enums\EventStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\GlobalScanStoreRequest;
use App\Jobs\RecordAttendanceJob;
use App\Models\Event;
use App\Models\EventAttendance;
use App\Models\User;
use App\Services\Event\EventService;
use App\Services\Form\FormSessionSchedule;
use App\Enums\FormPurpose;
use App\Services\Recruitment\AttendanceCheckInResolver;
use App\Services\Recruitment\AttendanceService;
use App\Services\Recruitment\InterviewSessionService;
use App\Services\Registration\BundleGuestDisplayNameResolver;
use App\Services\Registration\FormAnswerRecipientResolver;
use App\Services\Scan\GlobalScanResolver;
use App\Support\Database\UniqueConstraintViolation;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

class GlobalScanController extends Controller
{
    public function __construct(
        private readonly GlobalScanResolver $scanResolver,
        private readonly AttendanceCheckInResolver $checkInResolver,
        private readonly AttendanceService $attendanceService,
        private readonly BundleGuestDisplayNameResolver $displayNameResolver,
        private readonly FormAnswerRecipientResolver $recipientResolver,
        private readonly InterviewSessionService $sessionService,
        private readonly EventService $eventService,
        private readonly FormSessionSchedule $schedule,
    ) {
    }

    public function show(): Response
    {
        $user = auth()->user();
        abort_unless(
            $user !== null && ($user->can('events.list') || $user->can('recruitment.attendance.scan')),
            403
        );

        $sessions = [];
        if ($user->can('recruitment.attendance.scan')) {
            $sessions = \App\Models\Recruitment\RecruitmentInterviewSession::query()
                ->select([
                    'id', 'recruitment_period_id', 'recruitment_division_id', 'session_date',
                    'starts_at', 'ends_at', 'location', 'room', 'is_active',
                ])
                ->where('is_active', true)
                // Kolom DATE: tanpa DATE() agar index (recruitment_division_id, session_date) tetap terpakai.
                ->where('session_date', '>=', today())
                ->with(['division:id,name,code', 'period:id,name'])
                ->withCount('interviews')
                ->orderBy('session_date')
                ->orderBy('starts_at')
                ->get()
                ->map(fn ($session): array => $this->sessionService->toListArray($session))
                ->values()
                ->all();
        }

        $events = [];
        if ($user->can('events.list')) {
            $events = Event::query()
                ->where('status', EventStatus::Published)
                ->orderByDesc('id')
                ->limit(50)
                ->get(Event::ROUTE_BINDING_COLUMNS)
                ->map(fn (Event $event): array => $this->eventService->eventToInertiaArray($event))
                ->values()
                ->all();
        }

        return Inertia::render('Dashboard/Scan/Global', [
            'targets' => ['sessions' => $sessions, 'events' => $events],
            'globalScanStoreUrl' => route('dashboard.scan.store'),
            'globalScanFeedUrl' => route('dashboard.scan.feed'),
        ]);
    }

    public function store(GlobalScanStoreRequest $request): JsonResponse
    {
        $raw = (string) $request->validated('raw');
        $desk = (string) ($request->validated('desk') ?? '');
        $resolved = $this->scanResolver->resolve($raw);

        if ($resolved['kind'] === 'recruitment') {
            $sessionId = $request->validated('recruitment_session_id');
            if (is_string($sessionId) && $sessionId !== '') {
                $session = \App\Models\Recruitment\RecruitmentInterviewSession::query()->findOrFail($sessionId);
            } else {
                $session = $this->checkInResolver->resolveSessionForApplication($resolved['application']);
            }
            $this->authorize('scanAttendance', $session);

            $result = $this->attendanceService->checkInFromInput(
                $session,
                $resolved['registrationNumber'],
                $resolved['application']->id,
                $raw,
                $request->user(),
                $request,
            );
            $attendee = $this->attendanceService->applicantPayload($result['application']);
            $status = $result['duplicate'] ? 409 : 200;

            return response()->json([
                'type' => 'recruitment',
                'eventTitle' => 'Oprec · '.($session->division?->name ?? '').' · '.($session->session_date ?? ''),
                'attendee' => $attendee,
                'status' => $result['duplicate'] ? 'duplicate' : 'success',
                'scannedAt' => now()->toIso8601String(),
                'desk' => $desk,
            ], $status);
        }

        $answer = $resolved['answer'];
        $event = $answer->form->event;
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        abort_unless($user->can('update', $event), 403);

        $form = $answer->form;
        $purpose = $form->purpose();
        if ($purpose === FormPurpose::AnswerCollection || $purpose === FormPurpose::Feedback) {
            return response()->json([
                'type' => 'event',
                'eventTitle' => $event->title,
                'attendee' => [
                    'name' => $this->displayNameResolver->resolve($answer),
                    'email' => $this->recipientResolver->email($answer) ?? '',
                    'form_answer_id' => $answer->id,
                ],
                'message' => 'Form ini tidak memakai absensi.',
            ], 422);
        }

        $session = null;
        $isDKelas = $purpose === FormPurpose::DKelas;
        $wantsSessionCheckIn = $isDKelas || (($form->metadata['meeting_schedule_enabled'] ?? false) === true);
        $selectedSession = $this->schedule->selectedForAnswer($answer);

        if ($selectedSession !== null) {
            $session = $selectedSession;
            $wantsSessionCheckIn = true;
        }

        if ($session === null && $wantsSessionCheckIn) {
            $session = $this->schedule->todayFor($form);

            if ($session === null) {
                return response()->json([
                    'type' => 'event',
                    'eventTitle' => $event->title,
                    'attendee' => [
                        'name' => $this->displayNameResolver->resolve($answer),
                        'email' => $this->recipientResolver->email($answer) ?? '',
                        'form_answer_id' => $answer->id,
                    ],
                    'message' => 'Hari ini tidak ada jadwal untuk form ini.',
                ], 422);
            }
        }

        $attendanceSlot = $session?->id ?? 'default';
        $payload = [
            'type' => 'event',
            'eventTitle' => $event->title,
            'attendee' => [
                'name' => $this->displayNameResolver->resolve($answer),
                'email' => $this->recipientResolver->email($answer) ?? '',
                'form_answer_id' => $answer->id,
            ],
            'scannedAt' => now()->toIso8601String(),
            'desk' => $desk,
        ];
        if ($session !== null) {
            $payload['session'] = [
                'label' => $session->label,
                'session_date' => $session->session_date->toDateString(),
            ];
        }

        try {
            $attendance = EventAttendance::query()->create([
                'event_id' => $event->id,
                'form_answer_id' => $answer->id,
                'form_session_id' => $session?->id,
                'attendance_slot' => $attendanceSlot,
                'scanned_by_user_id' => $user->id,
                'scanned_at' => now(),
            ]);
        } catch (QueryException $exception) {
            if (! UniqueConstraintViolation::isViolation($exception)) {
                throw $exception;
            }

            $payload['status'] = 'duplicate';

            return response()->json($payload, 409);
        }

        RecordAttendanceJob::dispatch($attendance->id);
        $payload['status'] = 'success';

        return response()->json($payload, 200);
    }
}
