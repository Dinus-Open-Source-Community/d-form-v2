<?php

namespace App\Http\Controllers\Dashboard\Events\Forms;

use App\Enums\FormPurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreFormSessionRequest;
use App\Models\Event;
use App\Models\EventAttendance;
use App\Models\Form;
use App\Models\FormSession;
use App\Services\Registration\RegistrationSelectionQuotaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FormSessionController extends Controller
{
    public function __construct(private readonly RegistrationSelectionQuotaService $selectionQuota)
    {
    }

    public function store(StoreFormSessionRequest $request, Event $event, Form $form): RedirectResponse
    {
        $this->guardForm($event, $form);

        $data = $request->validated();

        DB::transaction(function () use ($event, $form, $data): void {
            $lockedForm = Form::query()->whereKey($form->id)->lockForUpdate()->firstOrFail();

            if ($lockedForm->formSessions()->count() >= 100) {
                throw ValidationException::withMessages(['session_date' => 'Maksimal 100 sesi dapat dibuat.']);
            }

            if ($lockedForm->formSessions()->whereDate('session_date', $data['session_date'])->exists()) {
                throw ValidationException::withMessages(['session_date' => 'Tanggal sesi sudah digunakan.']);
            }

            $lockedForm->formSessions()->create([
                'session_date' => $data['session_date'],
                'label' => $data['label'] ?? null,
            ]);
        });

        return back();
    }

    public function destroy(Event $event, Form $form, FormSession $session): RedirectResponse
    {
        $this->authorize('update', $event);
        $this->guardForm($event, $form);
        abort_unless($session->form_id === $form->id, 404);

        DB::transaction(function () use ($form, $session): void {
            Form::query()->whereKey($form->id)->lockForUpdate()->firstOrFail();
            $lockedSession = FormSession::query()
                ->where('form_id', $form->id)
                ->whereKey($session->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                EventAttendance::query()->where('form_session_id', $lockedSession->id)->exists()
                || $this->selectionQuota->hasSessionReservations($lockedSession)
            ) {
                throw ValidationException::withMessages([
                    'session' => 'Sesi dengan pendaftaran aktif atau kehadiran tidak dapat dihapus.',
                ]);
            }

            $lockedSession->delete();
        });

        return back();
    }

    private function guardForm(Event $event, Form $form): void
    {
        $this->authorize('update', $event);
        abort_unless($form->event_id === $event->id, 404);
        abort_unless(
            in_array($form->purpose()->value, FormPurpose::registrationValues(), true),
            403
        );
    }
}
