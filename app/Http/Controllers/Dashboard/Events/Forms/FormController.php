<?php

namespace App\Http\Controllers\Dashboard\Events\Forms;

use App\Enums\DuRedeemStatus;
use App\Enums\FormAnswerReviewStatus;
use App\Enums\FormPurpose;
use App\Enums\FormStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreEventFormRequest;
use App\Http\Requests\UpdateEventFormRequest;
use App\Models\DuCourse;
use App\Models\DuRedeemIssuance;
use App\Models\Event;
use App\Models\Form;
use App\Models\FormAnswer;
use App\Models\FormField;
use App\Services\Form\FormPayloadSerializer;
use App\Services\Form\FormProvisioner;
use App\Services\Form\FormPurposeRules;
use App\Services\Form\FormWriteService;
use App\Services\Du\DuCourseFieldService;
use App\Services\Du\DuCourseRepository;
use App\Services\Du\DuCourseSyncService;
use App\Services\Du\DuFormCourseResolver;
use App\Services\Form\ReferralCodeService;
use App\Services\Registration\FormAnswerFileStorage;
use App\Support\FormCurrencyAnswer;
use App\Support\LegacyFormImage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class FormController extends Controller
{
    /** Pilihan jumlah baris jawaban per halaman; nilai lain jatuh ke default. */
    private const ANSWERS_PER_PAGE_OPTIONS = [10, 20, 50, 100];

    private const ANSWERS_PER_PAGE_DEFAULT = 20;

    /** Sama dengan `FormAnswerReviewService::MAX_BULK_IDS`; select-all tidak pernah melewati batas batch. */
    private const BULK_SELECT_LIMIT = 100;

    public function __construct(
        private readonly FormAnswerFileStorage $formAnswerFiles,
        private readonly DuCourseFieldService $duCourseFieldService,
        private readonly DuCourseSyncService $duCourseSync,
        private readonly DuCourseRepository $duCourses,
        private readonly DuFormCourseResolver $duForms,
        private readonly ReferralCodeService $referralCodes,
        private readonly FormPayloadSerializer $payloads,
        private readonly FormProvisioner $provisioner,
        private readonly FormWriteService $writeService,
    ) {
    }

    public function create(Event $event, Request $request): Response
    {
        $this->authorize('update', $event);

        $initial = FormPurposeRules::prefill($request->query('purpose'), $request->query('mode'));

        return Inertia::render('Dashboard/Events/Forms/Create', array_merge([
            'event' => $this->eventSummary($event),
            'siblingForms' => $this->siblingFormsPayload($event),
            'initialPurpose' => $initial['purpose'],
            'initialMode' => $initial['mode'],
        ], $this->draftExtras($event, $request)));
    }

    public function store(StoreEventFormRequest $request, Event $event): RedirectResponse
    {
        $data = $request->validated();
        // Satu transaksi: validasi flag DU berjalan setelah form dibuat, jadi kegagalannya
        // tidak boleh meninggalkan form yatim.
        $form = \Illuminate\Support\Facades\DB::transaction(function () use ($data, $event): Form {
            $form = $event->forms()->create([
                'title' => $data['title'],
                'description' => $data['description'],
                'success_content' => $this->writeService->normalizeSuccessContent($data['success_content'] ?? null),
                'closed_at' => $data['closed_at'],
                'visible_for' => $data['visible_for'],
                'banner_url' => $data['banner_url'] ?? null,
                'banner_caption' => $data['banner_caption'] ?? null,
                'metadata' => $this->writeService->normalizeMetadata($data['metadata'] ?? null),
            ]);

            // Banner legacy (data: URL) tidak punya validasi penolakan — konversi
            // otomatis ke form-banners/{formId} agar DB hanya simpan path.
            $banner = LegacyFormImage::convertFormBanner($form->banner_url, $form->id);
            if ($banner['converted']) {
                $form->update(['banner_url' => $banner['value']]);
            } elseif ($banner['failed']) {
                Log::warning('[FormController, store] legacy banner auto-convert failed', [
                    'form_id' => $form->id,
                    'hint' => 'php artisan forms:migrate-legacy-images --write',
                ]);
            }

            if (($form->metadata['purpose'] ?? null) === \App\Enums\FormPurpose::DKelas->value) {
                $this->duCourseFieldService->ensure($form);
            }

            if (!empty($data['fields'])) {
                // Lapis kedua: konversi data: URL legacy (optionChoices[].imageUrl, dll.)
                // ke storage; URL/path normal no-op.
                $legacy = LegacyFormImage::convertFieldRows($data['fields'], $form->id);
                if ($legacy['converted'] > 0 || $legacy['failed'] > 0) {
                    Log::warning('[FormController, store] legacy data: image auto-convert', [
                        'form_id' => $form->id,
                        'converted' => $legacy['converted'],
                        'failed' => $legacy['failed'],
                        'hint' => 'php artisan forms:migrate-legacy-images --write',
                    ]);
                }

                // Tanpa field tersimpan, guard ini tetap menolak lebih dari satu field ber-flag
                // dan flag pada tipe field yang tidak mendukung pilihan.
                $this->writeFields($form, $legacy['rows']);
            }

            return $form;
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('messages.form.create.success'),
        ]);

        return redirect()->route('dashboard.events.forms.show', ['event' => $event, 'form' => $form]);
    }

    /** Titik masuk draft server-side untuk halaman "buat form" (wizard). */
    public function storeDraft(Request $request, Event $event): JsonResponse
    {
        $this->authorize('update', $event);

        $user = $request->user();
        abort_if($user === null, 403);
        // EventPolicy@update sudah menegakkan kepemilikan; super-admin lolos tanpa
        // fallback create-form yang lama.
        abort_unless(Form::viewerOwnsEvent($event, $user), 403);

        // Body tidak dipercaya: nilai asing jatuh ke Pendaftaran single.
        $initial = FormPurposeRules::prefill($request->input('purpose'), $request->input('mode'));
        $isDKelas = $initial['purpose'] === FormPurpose::DKelas->value;

        // `mode` hanya input saat pembuatan: bukan kunci scope. Draf dengan tujuan yang sama
        // dilanjutkan apa adanya (registration_mode tersimpan dipertahankan), mode dari URL
        // hanya menentukan isi draf baru.
        $form = $this->findDraftForEntry($event, $user->id, $initial);

        if ($form === null) {
            $form = $this->provisioner->provisionDraft($event, $user, $initial);
        }

        if ($isDKelas) {
            $this->syncDuCourseCatalogIfEmpty($event);
            $this->duCourseFieldService->ensure($form);
        }

        // Field sistem dan opsi cache harus sudah ada pada respons pertama.
        $form->load(['formFields' => fn ($query) => $query->orderBy('order')]);

        return response()->json($this->draftSnapshot($event, $form));
    }

    /** Cache katalog DU kosong diisi sekali; kegagalan upstream tidak memblokir draft. */
    private function syncDuCourseCatalogIfEmpty(Event $event): void
    {
        try {
            $this->duCourseSync->syncIfEmpty();
        } catch (\Throwable $exception) {
            // Body upstream tidak pernah ikut dicatat.
            Log::warning('[FormController, storeDraft] DU catalog sync failed', [
                'event_id' => $event->id,
                'exception' => $exception::class,
            ]);
        }
    }

    /**
     *
     * @return array{form: array<string, mixed>, fields: list<array<string, mixed>>}
     *
     */
    private function draftSnapshot(Event $event, Form $form): array
    {
        return [
            'form' => array_merge($this->payloads->form($form), [
                'edit_url' => route('dashboard.events.forms.show', ['event' => $event, 'form' => $form], false),
            ]),
            'fields' => $this->payloads->fields($form),
            'form_share' => FormShareLinkController::payload($event, $form),
        ];
    }

    public function show(Request $request, Event $event, Form $form): Response
    {
        $this->guardFormOnEvent($event, $form);
        if (($form->metadata['purpose'] ?? null) === \App\Enums\FormPurpose::DKelas->value) {
            $this->duCourseFieldService->ensure($form);
        }

        $form->load([
            'formFields' => function ($q) {
                $q->orderBy('order');
            },
            'formSessions' => function ($q) {
                $q->withCount('attendances')->orderBy('session_date')->orderBy('id');
            },
            'referralCodes',
        ]);

        $duContext = $this->duDrawerContext($form);

        $fields = $this->payloads->fields($form, $duContext['active'] ?? null);

        // Tab Jawaban adalah satu-satunya konsumen daftar jawaban; tab lain tidak boleh
        // membayar query/paginasi jawaban (spec §7.3). Filter tetap dikirim agar panel
        // punya bentuk query yang sama saat dipasang.
        $filters = $this->submissionFilters($request);
        $submissionPayload = [];

        if ($request->query('tab') === 'jawaban') {
            $submissionPayload = $this->answersPayload($request, $form, $filters, $duContext);
        }

        $referralSort = $this->referralSort($request);

        return Inertia::render('Dashboard/Events/Forms/Show', array_merge([
            'event' => $this->eventSummary($event),
            'form' => $this->payloads->form($form),
            'hasSubmissions' => $form->formAnswers()->exists(),
            'sessions' => $form->formSessions
                ->map(static fn ($session): array => [
                    'id' => $session->id,
                    'session_date' => $session->session_date->format('Y-m-d'),
                    'label' => $session->label,
                    'attendance_count' => (int) $session->attendances_count,
                ])
                ->values()
                ->all(),
            'fields' => $fields,
            'siblingForms' => $this->siblingFormsPayload($event, $form->id),
            'saveFieldsUrl' => route('dashboard.events.forms.fields', ['event' => $event, 'form' => $form]),
            'updateFormUrl' => route('dashboard.events.forms.update', ['event' => $event, 'form' => $form]),
            'query' => [
                'search' => $filters['search'],
                'review_status' => $filters['review_status'],
                'referral' => $filters['referral'],
            ],
            'exportUrls' => [
                'csv' => route('dashboard.events.forms.answers-csv', ['event' => $event, 'form' => $form]),
                'zip' => route('dashboard.events.forms.answers-zip', ['event' => $event, 'form' => $form]),
            ],
            'formShare' => FormShareLinkController::payload($event, $form),
            'referral' => [
                'enabled' => $form->isReferralActive(),
                'codes' => $form->isReferralActive() ? $this->referralCodes->payloads($form) : [],
                'sort' => $referralSort,
                'direction' => $referralSort,
                'usage_url' => route('dashboard.events.forms.show', [
                    'event' => $event,
                    'form' => $form,
                    'tab' => 'jawaban',
                ], false),
            ],
        ], $submissionPayload, $duContext === null ? [] : ['duCatalog' => $duContext['catalog']]));
    }

    /**
     * Payload tab Jawaban: satu halaman jawaban, badge total, filter aktif, dan ID
     * bulk-review yang boleh dipilih lintas halaman. Hanya dibangun saat tab diminta.
     *
     * @param  array{search: ?string, review_status: ?string, referral: ?string}  $filters
     * @param  array<string, mixed>|null  $duContext
     * @return array<string, mixed>
     */
    private function answersPayload(
        Request $request,
        Form $form,
        array $filters,
        ?array $duContext
    ): array {
        $fileFieldNames = $form->formFields
            ->where('input_type', 'fileUpload')
            ->pluck('name')
            ->values()
            ->all();
        $currencyFieldNames = FormCurrencyAnswer::fieldNames($form->formFields);

        $hasActiveSubmissionFilters = $filters['search'] !== null
            || $filters['review_status'] !== null
            || $filters['referral'] !== null;

        $submissionQuery = FormAnswer::query()
            ->with([
                'user:id,name,email',
                'reviewer:id,name,email',
                'referralRedemption',
                'teamLeaderSubmission.referralRedemption',
                'duRedeemIssuance',
            ])
            ->where('form_id', $form->id);

        $this->applySubmissionFilters($submissionQuery, $filters);

        $submissionQuery->orderByDesc('created_at');

        $referralSort = $this->referralSort($request);
        if ($referralSort !== null) {
            $this->applyReferralSort($submissionQuery, $referralSort);
        }

        $perPage = $this->resolveAnswersPerPage($request);
        $filteredTotal = (clone $submissionQuery)->count();
        $lastPage = max(1, (int) ceil($filteredTotal / $perPage));
        $page = min(max(1, $request->integer('page', 1)), $lastPage);
        // Badge tab selalu menghitung seluruh jawaban; query tambahan hanya saat filter aktif.
        $submissionsCount = $hasActiveSubmissionFilters
            ? FormAnswer::query()
                ->where('form_id', $form->id)
                ->count()
            : $filteredTotal;

        $paginator = $submissionQuery->paginate($perPage, ['*'], 'page', $page);

        $submissions = collect($paginator->items())
            ->map(fn (FormAnswer $answer) => $this->submissionToInertia(
                $answer,
                $fileFieldNames,
                $currencyFieldNames,
                $duContext,
            ))
            ->values()
            ->all();

        $selectableQuery = $this->bulkReviewEligibleQuery($form);
        // Filter tabel ikut berlaku agar "pilih semua" tidak mengambil baris yang tidak terlihat.
        // Filter status non-pending memang menghasilkan nol ID: baris itu tidak bisa direview massal.
        $this->applySubmissionFilters($selectableQuery, $filters);
        if ($referralSort !== null) {
            $this->applyReferralSort($selectableQuery, $referralSort);
        }
        $bulkSelectableTotal = (clone $selectableQuery)->count();
        $selectableSubmissionIds = $selectableQuery
            ->orderByDesc('created_at')
            ->limit(self::BULK_SELECT_LIMIT)
            ->pluck('id')
            ->map(static fn (mixed $id): string => (string) $id)
            ->values()
            ->all();

        return [
            'submissions' => $submissions,
            'submissionsCount' => $submissionsCount,
            'submissionsPagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'selectableSubmissionIds' => $selectableSubmissionIds,
            'bulkSelectableTotal' => $bulkSelectableTotal,
            'bulkSelectableLimit' => self::BULK_SELECT_LIMIT,
        ];
    }

    private function referralSort(Request $request): ?string
    {
        $value = $request->query('referral_sort');

        return is_string($value) && in_array(strtolower($value), ['asc', 'desc'], true)
            ? strtolower($value)
            : null;
    }

    private function applyReferralSort(Builder $query, string $direction): void
    {
        // Urutkan kode referral langsung, lalu grup bundle, lalu ketua tim, di SQL agar
        // pagination mengurutkan seluruh hasil, bukan hanya satu halaman.
        $referralCode = $this->referralCodeExpression();

        $query
            ->orderByRaw("CASE WHEN {$referralCode} IS NULL THEN 1 ELSE 0 END ASC")
            ->orderByRaw("{$referralCode} {$direction}")
            ->orderByDesc('form_answers.created_at');
    }

    /**
     * Ekspresi kode referral per baris jawaban: redemption langsung, lalu grup bundle,
     * lalu ketua tim. Dipakai bersama oleh sort dan filter agar SQL-nya tunggal.
     */
    private function referralCodeExpression(): string
    {
        return "COALESCE("
            . "(SELECT referral_codes.code FROM referral_redemptions "
            . "JOIN referral_codes ON referral_codes.id = referral_redemptions.referral_code_id "
            . "WHERE referral_redemptions.form_answer_id = form_answers.id LIMIT 1), "
            . "(SELECT referral_codes.code FROM referral_redemptions "
            . "JOIN referral_codes ON referral_codes.id = referral_redemptions.referral_code_id "
            . "WHERE referral_redemptions.form_id = form_answers.form_id "
            . "AND referral_redemptions.group_token = form_answers.group_token "
            . "AND form_answers.group_token IS NOT NULL LIMIT 1), "
            . "(SELECT referral_codes.code FROM referral_redemptions "
            . "JOIN referral_codes ON referral_codes.id = referral_redemptions.referral_code_id "
            . "WHERE referral_redemptions.form_answer_id = form_answers.leader_form_answer_id "
            . "AND form_answers.leader_form_answer_id IS NOT NULL LIMIT 1)"
            . ")";
    }

    /**
     * Filter daftar jawaban dari query string. Nilai di luar daftar diabaikan agar URL
     * yang diedit manual tidak menghasilkan error.
     *
     * @return array{search: string|null, review_status: string|null, referral: string|null}
     */
    private function submissionFilters(Request $request): array
    {
        $search = $request->query('search');
        $reviewStatus = $request->query('review_status');
        $referral = $request->query('referral');
        $search = is_string($search) ? trim($search) : '';

        return [
            'search' => $search === '' ? null : mb_substr($search, 0, 100),
            'review_status' => is_string($reviewStatus) && FormAnswerReviewStatus::tryFrom($reviewStatus) !== null
                ? $reviewStatus
                : null,
            'referral' => in_array($referral, ['with', 'without'], true) ? $referral : null,
        ];
    }

    /**
     * Terapkan pencarian dan filter ke daftar jawaban.
     *
     * Pencarian sengaja hanya menyentuh nama/email pengirim dan kode referral: memindai
     * kolom JSON `answers` memaksa full scan pada tabel domain besar.
     *
     * @param  array{search: string|null, review_status: string|null, referral: string|null}  $filters
     */
    private function applySubmissionFilters(Builder $query, array $filters): void
    {
        if ($filters['review_status'] !== null) {
            $query->where('review_status', $filters['review_status']);
        }

        $referralExpression = $this->referralCodeExpression();

        if ($filters['referral'] === 'with') {
            $query->whereRaw("{$referralExpression} IS NOT NULL");
        } elseif ($filters['referral'] === 'without') {
            $query->whereRaw("{$referralExpression} IS NULL");
        }

        if ($filters['search'] === null) {
            return;
        }

        // Wildcard milik pengguna di-escape agar `%` dan `_` dicari sebagai karakter biasa.
        $term = '%' . addcslashes($filters['search'], '%_\\') . '%';

        $query->where(static function (Builder $search) use ($term, $referralExpression): void {
            $search
                ->whereHas('user', static function (Builder $user) use ($term): void {
                    $user->where('name', 'like', $term)->orWhere('email', 'like', $term);
                })
                ->orWhereRaw("{$referralExpression} LIKE ?", [$term]);
        });
    }

    private function resolveAnswersPerPage(Request $request): int
    {
        $requested = $request->integer('per_page', self::ANSWERS_PER_PAGE_DEFAULT);

        return in_array($requested, self::ANSWERS_PER_PAGE_OPTIONS, true)
            ? $requested
            : self::ANSWERS_PER_PAGE_DEFAULT;
    }

    /**
     * Hanya baris yang lolos aturan bulk review: pending dan pendaftaran tunggal.
     *
     * @return \Illuminate\Database\Eloquent\Builder<FormAnswer>
     */
    private function bulkReviewEligibleQuery(Form $form): \Illuminate\Database\Eloquent\Builder
    {
        return FormAnswer::query()
            ->where('form_id', $form->id)
            ->whereListedForOrganizerParticipantRoster()
            ->where(static function ($query): void {
                $query->whereNull('review_status')
                    ->orWhere('review_status', FormAnswerReviewStatus::Pending->value);
            })
            ->whereNull('registration_role')
            ->where(static function ($query): void {
                $query->whereNull('group_token')->orWhere('group_token', '');
            })
            ->whereNull('member_confirmation_status');
    }

    public function edit(Event $event, Form $form): RedirectResponse
    {
        $this->guardFormOnEvent($event, $form);

        return redirect()->route('dashboard.events.forms.show', ['event' => $event, 'form' => $form]);
    }

    public function update(UpdateEventFormRequest $request, Event $event, Form $form)
    {
        $this->guardFormOnEvent($event, $form);
        $data = $request->validated();

        // D-Kelas memakai field sistem dan menyembunyikan toggle kustom; konversi saat
        // flag kustom masih aktif akan membekukan opsi yang tidak bisa dibuka lagi.
        if (($data['metadata']['purpose'] ?? null) === FormPurpose::DKelas->value
            && $form->purpose() !== FormPurpose::DKelas
            && $this->duCourseFieldService->hasFlaggedCustomField($form)) {
            throw ValidationException::withMessages([
                'metadata.purpose' => 'Matikan integrasi DU pada field kustom sebelum mengubah tujuan form menjadi D-Kelas.',
            ]);
        }

        // Lapis kedua (pre-transaction): konversi data: URL legacy yang lolos
        // validasi (forms.banner_url, optionChoices[].imageUrl) ke storage.
        $banner = LegacyFormImage::convertFormBanner($data['banner_url'] ?? null, $form->id);
        if ($banner['converted']) {
            $data['banner_url'] = $banner['value'];
        }
        if (isset($data['fields']) && is_array($data['fields'])) {
            $legacy = LegacyFormImage::convertFieldRows($data['fields'], $form->id);
            $data['fields'] = $legacy['rows'];
        } else {
            $legacy = ['converted' => 0, 'failed' => 0];
        }
        if ($banner['converted'] || $banner['failed'] || $legacy['converted'] > 0 || $legacy['failed'] > 0) {
            Log::warning('[FormController, update] legacy data: image auto-convert', [
                'form_id' => $form->id,
                'banner_converted' => $banner['converted'],
                'banner_failed' => $banner['failed'],
                'fields_converted' => $legacy['converted'],
                'fields_failed' => $legacy['failed'],
                'hint' => 'php artisan forms:migrate-legacy-images --write',
            ]);
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($form, $data, $request) {
            if ($request->isStatusDraftTransition()) {
                $this->writeService->unpublish($form);

                return;
            }

            $this->writeService->saveSettings($form, $data, $request->isDraftAutosave());

            if (isset($data['fields'])) {
                $this->writeFields($form, $data['fields']);
            }

            if (! empty($data['publish']) || ($data['status'] ?? null) === FormStatus::Published->value) {
                $this->writeService->publish($form);
            }
        });

        // Autosave global (background, tanpa navigasi) → JSON.
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'status' => $form->fresh()->status->value,
            ]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('messages.form.edit.success'),
        ]);

        return redirect()->route('dashboard.events.forms.show', ['event' => $event, 'form' => $form]);
    }

    public function destroy(Event $event, Form $form): RedirectResponse
    {
        $this->guardFormOnEvent($event, $form);
        $form->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('messages.form.delete.success'),
        ]);

        return redirect()->route('dashboard.events.show', ['event' => $event]);
    }

    /**
     * Satu penulis field: aturan DU disiapkan di sini, snapshot ditulis oleh service.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function writeFields(Form $form, array $rows): void
    {
        $this->writeService->saveFields($form, $rows);
    }

    private function guardFormOnEvent(Event $event, Form $form): void
    {
        abort_unless($form->event_id === $event->id, 404);
        // Draft tidak pernah terlihat di luar pembuat event: jawab 404 agar
        // keberadaan draft tidak bisa ditebak dari status code.
        abort_unless($form->isDraftVisibleTo($event, auth()->user()), 404);
        $this->authorize('update', $event);
    }

    /**
     * Draf yang dilanjutkan untuk satu user+event+purpose+mode; legacy tanpa tujuan
     * tetap dianggap Pendaftaran.
     *
     * @param  array{purpose: string, mode: string}  $initial
     */
    private function findDraftForEntry(Event $event, string $userId, array $initial): ?Form
    {
        return $event->forms()
            ->where('status', FormStatus::Draft->value)
            ->where('created_by', $userId)
            ->where(function (Builder $query) use ($initial): void {
                $query->where(function (Builder $purposeQuery) use ($initial): void {
                    $purposeQuery->where('metadata->purpose', $initial['purpose']);

                    if ($initial['purpose'] !== FormPurpose::Registration->value) {
                        return;
                    }

                    $purposeQuery->where(function (Builder $modeQuery) use ($initial): void {
                        $modeQuery->where('metadata->registration_mode', $initial['mode']);

                        if ($initial['mode'] === 'single') {
                            $modeQuery->orWhereNull('metadata->registration_mode');
                        }
                    });
                });

                if ($initial['purpose'] === FormPurpose::Registration->value) {
                    $query->orWhereNull('metadata')->orWhereNull('metadata->purpose');
                }
            })
            ->orderBy('created_at')
            ->first();
    }

    /**
     * Referral dan jadwal milik draf yang sedang dilanjutkan; kosong bila draf belum ada.
     *
     * @return array{referral?: array<string, mixed>, sessions?: list<array<string, mixed>>}
     */
    private function draftExtras(Event $event, Request $request): array
    {
        $user = $request->user();
        if ($user === null) {
            return [];
        }

        $initial = FormPurposeRules::prefill($request->query('purpose'), $request->query('mode'));
        $form = $this->findDraftForEntry($event, $user->id, $initial);

        if ($form === null) {
            return [];
        }

        $form->load(['formSessions' => fn ($query) => $query->withCount('attendances')->orderBy('session_date')->orderBy('id')]);

        return [
            'referral' => $this->payloads->referral($form),
            'sessions' => $this->payloads->sessions($form),
        ];
    }

    private function eventSummary(Event $event): array
    {
        return [
            'id' => $event->id,
            'title' => $event->title,
        ];
    }

    /**
     *
     * Other forms in the same event (for prerequisite picker).
     *
     * @return list<array{id: string, title: string}>
     *
     */
    private function siblingFormsPayload(Event $event, ?string $excludeFormId = null): array
    {
        $query = $event->forms()->published()->orderBy('title');

        if ($excludeFormId !== null) {
            $query->where('id', '!=', $excludeFormId);
        }

        return $query
            ->get(['id', 'title'])
            ->map(fn (Form $f) => [
                'id' => $f->id,
                'title' => $f->title,
            ])
            ->values()
            ->all();
    }

    /**
     * Konteks drawer DU untuk satu request: field kelas, katalog aktif, indeks saran,
     * indeks cache penuh, dan mapping opsi. Satu query cache, dipakai semua jawaban.
     *
     * @return array{
     *     field: FormField|null,
     *     active: Collection<int, DuCourse>,
     *     catalog: list<array{uid: string, title: string}>,
     *     mapping: array<string, array{course_uid: string, course_title: string}>,
     *     suggestions: array<string, DuCourse|null>,
     *     courses: array<string, DuCourse|null>,
     * }|null
     */
    private function duDrawerContext(Form $form): ?array
    {
        if (! $this->duForms->enabled($form)) {
            return null;
        }

        $field = $this->duForms->classField($form);
        $cachedCourses = $this->duCourses->cached();
        $activeCourses = $cachedCourses
            ->filter(static fn (DuCourse $course): bool => $course->is_active)
            ->values();

        return [
            'field' => $field,
            'active' => $activeCourses,
            'catalog' => $activeCourses
                ->map(static fn (DuCourse $course): array => [
                    'uid' => $course->uid,
                    'title' => $course->title,
                ])
                ->values()
                ->all(),
            'mapping' => $field === null ? [] : $this->duForms->mappingFor($field),
            'suggestions' => $this->duForms->activeSuggestions($activeCourses),
            'courses' => $this->duForms->activeSuggestions($cachedCourses),
        ];
    }

    /**
     * Payload DU satu jawaban. Mapping divalidasi terhadap cache penuh: UID yang hilang
     * berarti belum terhubung, UID tidak aktif tetap terhubung (DU yang berwenang).
     * Saran hanya berasal dari katalog aktif dan hanya saat belum ada mapping.
     *
     * @param  array{
     *     field: FormField|null,
     *     active: Collection<int, DuCourse>,
     *     catalog: list<array{uid: string, title: string}>,
     *     mapping: array<string, array{course_uid: string, course_title: string}>,
     *     suggestions: array<string, DuCourse|null>,
     *     courses: array<string, DuCourse|null>,
     * }  $context
     * @return array{
     *     enabled: bool,
     *     class_field: array{id: string, name: string, label: string}|null,
     *     class_value: string|null,
     *     mapping: array{course_uid: string, course_title: string, is_active: bool}|null,
     *     suggestion: array{course_uid: string, course_title: string, is_active: bool}|null,
     *     issuance: array{status: string, code: string|null, message: string|null}|null,
     *     can_issue: bool,
     * }
     */
    private function duPayload(FormAnswer $answer, array $context): array
    {
        $field = $context['field'];
        $fieldName = $field instanceof FormField ? $field->name : DuFormCourseResolver::SYSTEM_FIELD_NAME;
        $answers = is_array($answer->answers) ? $answer->answers : [];
        $rawValue = $answers[$fieldName] ?? null;
        $classValue = is_string($rawValue) && $rawValue !== '' ? $rawValue : null;

        $isSystemField = $field === null || $field->name === DuFormCourseResolver::SYSTEM_FIELD_NAME;
        $course = null;

        if ($classValue !== null) {
            $course = $isSystemField
                ? ($context['courses'][$classValue] ?? null)
                : $this->mappedCourse($context['mapping'][$classValue] ?? null, $context['courses']);
        }

        $mapping = $this->courseMapping($course);

        $issuance = $answer->duRedeemIssuance;
        $issuancePayload = $this->issuancePayload($issuance);

        return [
            'enabled' => true,
            'class_field' => $field === null ? null : [
                'id' => $field->id,
                'name' => $field->name,
                'label' => $field->label,
            ],
            'class_value' => $classValue,
            'mapping' => $mapping,
            'suggestion' => $mapping === null && $classValue !== null
                ? $this->courseMapping($context['suggestions'][$classValue] ?? null)
                : null,
            'issuance' => $issuancePayload,
            // Status `unknown` tidak pernah diulang otomatis.
            'can_issue' => $answer->review_status === FormAnswerReviewStatus::Accepted
                && $mapping !== null
                && ($issuance === null || in_array($issuance->status, [
                    DuRedeemStatus::Pending,
                    DuRedeemStatus::Failed,
                ], true)),
        ];
    }

    /**
     * Payload drawer per jawaban: konteks penuh untuk form DU-enabled, atau payload
     * khusus kode saat flag sudah dimatikan tetapi kode sudah pernah terbit.
     * Kode adalah hasil yang tidak bisa hilang; rollback flag tidak boleh menyembunyikannya.
     *
     * @param  array{
     *     field: FormField|null,
     *     active: Collection<int, DuCourse>,
     *     catalog: list<array{uid: string, title: string}>,
     *     mapping: array<string, array{course_uid: string, course_title: string}>,
     *     suggestions: array<string, DuCourse|null>,
     *     courses: array<string, DuCourse|null>,
     * }|null  $context
     * @return array<string, mixed>|null
     */
    private function duPayloadForAnswer(FormAnswer $answer, ?array $context): ?array
    {
        if ($context !== null) {
            return $this->duPayload($answer, $context);
        }

        if ($answer->duRedeemIssuance === null) {
            return null;
        }

        return [
            'enabled' => false,
            'class_field' => null,
            'class_value' => null,
            'mapping' => null,
            'suggestion' => null,
            'issuance' => $this->issuancePayload($answer->duRedeemIssuance),
            'can_issue' => false,
        ];
    }

    /** @return array{status: string, code: string|null, message: string|null}|null */
    private function issuancePayload(?DuRedeemIssuance $issuance): ?array
    {
        return $issuance === null ? null : [
            'status' => $issuance->status->value,
            'code' => $issuance->status === DuRedeemStatus::Issued ? $issuance->redeem_code : null,
            'message' => $issuance->status === DuRedeemStatus::Failed ? $issuance->failure_reason : null,
        ];
    }

    /**
     * Course cache untuk satu entri `du_option_map`; UID yang tidak ada di cache
     * berarti opsi sudah tidak terhubung.
     *
     * @param  array{course_uid: string, course_title: string}|null  $entry
     * @param  array<string, DuCourse|null>  $courses
     */
    private function mappedCourse(?array $entry, array $courses): ?DuCourse
    {
        $uid = $entry['course_uid'] ?? null;

        if (! is_string($uid)) {
            return null;
        }

        $course = $courses[$uid] ?? null;

        return $course instanceof DuCourse ? $course : null;
    }

    /** @return array{course_uid: string, course_title: string, is_active: bool}|null */
    private function courseMapping(?DuCourse $course): ?array
    {
        return $course === null ? null : [
            'course_uid' => $course->uid,
            'course_title' => $course->title,
            'is_active' => $course->is_active,
        ];
    }

    /**
     *
     * @param  list<string>  $fileFieldNames
     * @param  list<string>  $currencyFieldNames
     * @param  array{
     *     field: FormField|null,
     *     active: Collection<int, DuCourse>,
     *     catalog: list<array{uid: string, title: string}>,
     *     mapping: array<string, array{course_uid: string, course_title: string}>,
     *     suggestions: array<string, DuCourse|null>,
     *     courses: array<string, DuCourse|null>,
     * }|null  $duContext
     * @return array{
     * id: string,
     * user: array{id: string, name: string, email: string}|null,
     * answers: array<string, mixed>,
     * submitted_at: string,
     * review_status: string|null,
     * reviewed_at: string|null,
     * reviewed_by: string|null,
     * reviewer: array{id: string, name: string, email: string}|null,
     * registration_role: string|null,
     * member_confirmation_status: string|null,
     * group_token: string|null,
     * referral: array<string, mixed>|null,
     * du: array{
     *     enabled: bool,
     *     class_field: array{id: string, name: string, label: string}|null,
     *     class_value: string|null,
     *     mapping: array{course_uid: string, course_title: string, is_active: bool}|null,
     *     suggestion: array{course_uid: string, course_title: string, is_active: bool}|null,
     *     issuance: array{status: string, code: string|null, message: string|null}|null,
     *     can_issue: bool,
     * }|null,
     * }
     *
     */
    private function submissionToInertia(
        FormAnswer $answer,
        array $fileFieldNames,
        array $currencyFieldNames,
        ?array $duContext,
    ): array {
        $redemption = $answer->referralRedemption ?? $answer->teamLeaderSubmission?->referralRedemption;
        $referral = $redemption === null ? null : [
            'code' => $redemption->attribution_snapshot['code'] ?? $redemption->referralCode?->code,
            'attribution' => $redemption->attribution_snapshot['assigned_name']
                ?? $redemption->attribution_snapshot['attribution_name']
                ?? '',
            'unit' => $redemption->group_token === null ? 'single' : 'group',
            'redeemed_at' => $redemption->redeemed_at?->toISOString(),
        ];

        return [
            'id' => $answer->id,
            'user' => $answer->user
                ? [
                    'id' => $answer->user->id,
                    'name' => $answer->user->name,
                    'email' => $answer->user->email,
                ]
                : null,
            'answers' => FormCurrencyAnswer::preservePrecisionForDisplay(
                $this->formAnswerFiles->answerUrls(
                    $answer,
                    is_array($answer->answers) ? $answer->answers : [],
                    $fileFieldNames,
                ),
                $currencyFieldNames,
            ),
            'submitted_at' => $answer->created_at->toISOString(),
            'review_status' => $answer->review_status?->value,
            'reviewed_at' => $answer->reviewed_at?->toIso8601String(),
            'reviewed_by' => $answer->reviewed_by,
            'reviewer' => $answer->reviewer
                ? [
                    'id' => $answer->reviewer->id,
                    'name' => $answer->reviewer->name,
                    'email' => $answer->reviewer->email,
                ]
                : null,
            'registration_role' => $answer->registration_role?->value,
            'member_confirmation_status' => $answer->member_confirmation_status?->value,
            'group_token' => $answer->group_token,
            'referral' => $referral,
            'du' => $this->duPayloadForAnswer($answer, $duContext),
        ];
    }
}
