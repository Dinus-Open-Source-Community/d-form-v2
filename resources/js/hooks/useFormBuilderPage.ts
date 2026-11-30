import { computed, getCurrentInstance, nextTick, onUnmounted, ref, watch, type ComputedRef, type Ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { updateFormSettings } from '@/adapters/http/forms';
import { listDuCourses } from '@/adapters/http/duCourses';
import { describeRequestErrorMessage, isHttpRequestError } from '@/adapters/http/httpError';
import { FORM_BUILDER_COPY } from '@/constants/formBuilderCopy';
import {
    useFormBuilderAutosave,
    type IFormBuilderAutosaveEndpoints,
    type IFormBuilderPageModels,
} from '@/hooks/useFormBuilderAutosave';
import { useFormBuilderHistory } from '@/hooks/useFormBuilderHistory';
import { useFormBuilderTabs } from '@/hooks/useFormBuilderTabs';
import { builderPendingUploads } from '@/hooks/useBuilderImageUpload';
import { useToastNotifications } from '@/hooks/useToastNotifications';
import { defaultFormBannerState } from '@/components/modules/builder/formBanner';
import { createDuCourseBuilderField, DU_COURSE_FIELD_NAME } from '@/components/modules/builder/fieldMapping';
import {
    hydrateFormBuilderState,
    type IFormBuilderHydrationHeader,
    type IFormBuilderHydrationResult,
} from '@/components/modules/builder/formBuilderHydration';
import { mapFormBuilderFieldErrors } from '@/lib/formBuilderErrors';
import { normalizePublicStorageUrl } from '@/lib/publicStorageUrl';
import { emptyFormRegistrationMetadata, withFormPurpose } from '@/lib/formRegistrationMetadata';
import type { TValidationErrors } from '@/lib/error-message';
import type { TAutosaveStatus } from '@/hooks/useAutosaveSync';
import type { TFormPurpose } from '@/types/form';
import type { IDuCourseOption } from '@/types/du';
import type {
    IBackendField,
    IBuilderField,
    IFormBuilderCapabilities,
    IFormBuilderEndpoints,
    TFormBuilderEntryMode,
    TFormBuilderFieldErrors,
    TFormBuilderSaveIntent,
    TFormBuilderTabKey,
} from '@/types/form-builder';

/** Kontrak model tunggal dipakai controller dan autosave; diekspor ulang di sini untuk halaman. */
export type { IFormBuilderPageModels } from '@/hooks/useFormBuilderAutosave';

/** Snapshot server yang dibutuhkan controller untuk hidrasi dan navigasi setelah simpan. */
export interface IFormBuilderEntrySnapshot {
    formId: string;
    form: IFormBuilderHydrationHeader;
    fields: readonly IBackendField[];
    editUrl?: string | null;
}

export interface IFormBuilderPageOptions {
    mode: TFormBuilderEntryMode;
    capabilities: IFormBuilderCapabilities;
    endpoints: ComputedRef<IFormBuilderEndpoints>;
    isDraft: boolean | ComputedRef<boolean>;
    initialSnapshot?: IFormBuilderEntrySnapshot | null;
    loadEntry?: () => Promise<IFormBuilderEntrySnapshot | null>;
    /** Dipanggil sekali saat tab Jawaban pertama dibuka (muat data jawaban). */
    onAnswersRequested?: () => void;
    /** URL katalog kelas DU; dipakai untuk mengisi opsi field sistem tanpa reload. */
    duCoursesUrl?: string | null;
    onError: (message: string, validationErrors?: TValidationErrors) => void;
}

export type TFormBuilderFormStatus = 'draft' | 'published';

export interface IUseFormBuilderPageResult {
    models: IFormBuilderPageModels;
    activeTab: Ref<TFormBuilderTabKey>;
    allowedTabs: readonly TFormBuilderTabKey[];
    fieldErrors: Ref<TFormBuilderFieldErrors>;
    builderEmpty: ComputedRef<boolean>;
    /** Preview banner ternormalisasi; satu sumber untuk kanvas. */
    bannerPreviewSrc: ComputedRef<string>;
    autosaveStatus: Ref<TAutosaveStatus>;
    hasUnsavedChanges: Ref<boolean>;
    isSaving: Ref<boolean>;
    formStatus: ComputedRef<TFormBuilderFormStatus>;
    /** True saat form published tetapi header belum lengkap (payload autosave ditahan). */
    headerIncomplete: ComputedRef<boolean>;
    /** True saat snapshot entry (draf) gagal dimuat; autosaveStatus menjadi `error`. */
    entryFailed: ComputedRef<boolean>;
    canUndo: ComputedRef<boolean>;
    canRedo: ComputedRef<boolean>;
    /** Tab click harus lewat sini agar `?tab=` dan lazy answers ikut berjalan. */
    selectTab: (tab: TFormBuilderTabKey) => void;
    /** Ubah tujuan form: metadata mengikuti aturan mode, field sistem D-Kelas ikut tujuan. */
    setPurpose: (purpose: TFormPurpose) => void;
    ensureEntry: () => Promise<IFormBuilderEntrySnapshot | null>;
    save: (intent: TFormBuilderSaveIntent) => Promise<boolean>;
    flush: () => Promise<void>;
    retryAutosave: () => Promise<void>;
    undo: () => void;
    redo: () => void;
}

/** Model builder kosong; satu bentuk state untuk create, edit, dan wizard. */
export function createFormBuilderPageModels(): IFormBuilderPageModels {
    return {
        formTitle: ref<string>(''),
        formDescription: ref<string>(''),
        successContent: ref<string>(''),
        closedAt: ref<string>(''),
        visibleFor: ref<string[]>([]),
        banner: ref(defaultFormBannerState()),
        formFields: ref<IBuilderField[]>([]),
        formMetadata: ref(emptyFormRegistrationMetadata()),
    };
}

/** Terapkan hasil mapper ke model builder; satu-satunya tempat penulisan hasil hidrasi. */
export function applyHydratedBuilderState(models: IFormBuilderPageModels, hydrated: IFormBuilderHydrationResult): void {
    models.formTitle.value = hydrated.title;
    models.formDescription.value = hydrated.description;
    models.successContent.value = hydrated.successContent;
    models.closedAt.value = hydrated.closedAt;
    models.visibleFor.value = hydrated.visibleFor;
    models.banner.value = hydrated.banner;
    models.formFields.value = hydrated.fields;
    models.formMetadata.value = hydrated.metadata;
}

/**
 * Controller tunggal form builder.
 *
 * Aturan hidrasi: create pristine mengambil snapshot penuh lalu menetapkan baseline server;
 * create yang sudah disentuh hanya mengambil banner supaya edit lokal tidak hilang;
 * edit/wizard menghidrasi sekali saat mount dan tidak pernah menimpa perubahan lokal.
 */
export function useFormBuilderPage(options: IFormBuilderPageOptions): IUseFormBuilderPageResult {
    const { showSuccessToast } = useToastNotifications();
    const models = createFormBuilderPageModels();
    const isHydrating = ref(false);
    const isSaving = ref(false);
    const fieldErrors = ref<TFormBuilderFieldErrors>({});
    const statusOverride = ref<TFormBuilderFormStatus | null>(null);
    const entryFailed = ref(false);
    let entryApplied = false;
    let entrySnapshot: IFormBuilderEntrySnapshot | null = null;
    let entryRequest: Promise<IFormBuilderEntrySnapshot | null> | null = null;

    const isDraftSource = options.isDraft;
    if (typeof isDraftSource !== 'boolean') {
        watch(isDraftSource, (): void => {
            statusOverride.value = null;
        });
    }

    function readIsDraft(): boolean {
        return typeof isDraftSource === 'boolean' ? isDraftSource : isDraftSource.value;
    }

    const formStatus = computed<TFormBuilderFormStatus>(
        (): TFormBuilderFormStatus => statusOverride.value ?? (readIsDraft() ? 'draft' : 'published')
    );

    const autosave = useFormBuilderAutosave({
        models,
        endpoints: computed<IFormBuilderAutosaveEndpoints | null>(() => {
            const endpoints = options.endpoints.value;
            if (endpoints.fieldsUrl === null || endpoints.settingsUrl === null) return null;

            return { fieldsUrl: endpoints.fieldsUrl, settingsUrl: endpoints.settingsUrl };
        }),
        // Kanal autosave mengikuti status live: publish/unpublish di halaman ini langsung
        // mengubah bentuk payload (draf parsial vs published lengkap).
        isDraft: computed<boolean>(() => formStatus.value === 'draft'),
        enabled: computed<boolean>(() => !isHydrating.value),
        onError: options.onError,
    });

    const headerIncomplete = computed<boolean>(
        (): boolean => formStatus.value === 'published' && !autosave.isHeaderComplete()
    );

    const history = useFormBuilderHistory(models);
    const tabs = useFormBuilderTabs({
        allowed: options.capabilities.answers
            ? (['editor', 'jawaban', 'settings'] as const)
            : (['editor', 'settings'] as const),
        syncQuery: true,
        onAnswersRequested: options.onAnswersRequested,
    });

    function isBuilderPristine(): boolean {
        return (
            models.formTitle.value.trim() === '' &&
            models.formDescription.value.trim() === '' &&
            models.successContent.value.trim() === '' &&
            models.closedAt.value === '' &&
            models.visibleFor.value.length === 0 &&
            models.formFields.value.length === 0
        );
    }

    /**
     * Hydrasi ditutup rapat: `isHydrating` mematikan autosave selama penulisan model,
     * sehingga snapshot server tidak pernah memicu save sendiri.
     */
    async function applyEntrySnapshot(snapshot: IFormBuilderEntrySnapshot, scope: 'full' | 'banner'): Promise<void> {
        const hydrated = hydrateFormBuilderState({ form: snapshot.form, fields: snapshot.fields });

        isHydrating.value = true;
        try {
            if (scope === 'full') applyHydratedBuilderState(models, hydrated);
            else models.banner.value = hydrated.banner;

            await nextTick();
        } finally {
            isHydrating.value = false;
        }
    }

    async function ensureEntry(): Promise<IFormBuilderEntrySnapshot | null> {
        if (entryApplied) return entrySnapshot;
        if (entryRequest !== null) return entryRequest;

        entryRequest = (async (): Promise<IFormBuilderEntrySnapshot | null> => {
            const snapshot =
                options.initialSnapshot ?? (options.loadEntry === undefined ? null : await options.loadEntry());
            if (snapshot === null) {
                entryFailed.value = true;

                return null;
            }

            entryFailed.value = false;
            entrySnapshot = snapshot;

            if (options.mode === 'create') {
                const pristine = isBuilderPristine();
                await applyEntrySnapshot(snapshot, pristine ? 'full' : 'banner');
                entryApplied = true;

                if (pristine) {
                    autosave.markSaved();
                    history.reset();
                } else {
                    // Baseline tetap state sebelum draf: edit lokal ikut terkirim.
                    autosave.schedule();
                }

                return snapshot;
            }

            // Edit/wizard: satu kali hidrasi, tanpa menimpa perubahan lokal.
            if (autosave.hasUnsavedChanges.value || !isBuilderPristine()) {
                entryApplied = true;

                return snapshot;
            }

            await applyEntrySnapshot(snapshot, 'full');
            autosave.markSaved();
            history.reset();
            entryApplied = true;

            return snapshot;
        })().finally((): void => {
            entryRequest = null;
        });

        return entryRequest;
    }

    /**
     * Ganti tujuan form. Metadata memakai aturan bersama (`withFormPurpose`) dan field
     * sistem D-Kelas ditambah/dibuang bersama tujuan supaya payload selalu konsisten.
     */
    function applyDuCourseCatalog(courses: readonly IDuCourseOption[]): void {
        const options = courses.map((course) => ({ id: course.uid, type: 'text' as const, label: course.title }));

        models.formFields.value = models.formFields.value.map((field) =>
            field.name === DU_COURSE_FIELD_NAME ? { ...field, options } : field
        );
    }

    /** Ganti tujuan dalam satu tempat; field sistem DU mengikuti tanpa reload halaman. */
    function setPurpose(purpose: TFormPurpose): void {
        models.formMetadata.value = withFormPurpose(models.formMetadata.value, purpose);

        const withoutSystem = models.formFields.value.filter((field) => field.name !== DU_COURSE_FIELD_NAME);
        const systemField = models.formFields.value.find((field) => field.name === DU_COURSE_FIELD_NAME);

        models.formFields.value =
            purpose === 'd_kelas' ? [...withoutSystem, systemField ?? createDuCourseBuilderField()] : withoutSystem;

        const url = options.duCoursesUrl;
        if (purpose !== 'd_kelas' || url === null || url === undefined) return;

        // Reload halaman bukan pilihan: opsi katalog diisi di tempat. Gagal muat
        // menyisakan pesan "Belum ada kelas tersinkron" di kartu field.
        void listDuCourses(url)
            .then((courses) => {
                if (models.formMetadata.value.purpose === 'd_kelas') applyDuCourseCatalog(courses);
            })
            .catch(() => undefined);
    }

    function applyFieldErrors(errors: TFormBuilderFieldErrors): void {
        fieldErrors.value = errors;

        if (Object.values(errors).some((message): boolean => message !== undefined)) {
            tabs.focusFirstErrorTab(errors);
        }
    }

    function buildSavePayload(intent: TFormBuilderSaveIntent): Record<string, unknown> {
        if (options.mode === 'edit' && intent === 'unpublish') return { status: 'draft' };

        const fields = autosave.buildFieldsPayload();

        if (options.mode === 'create') return autosave.buildSettingsPayload({ publish: true, fields });
        if (intent === 'publish') return { ...autosave.buildSettingsPayload({ fields }), status: 'published' };

        return autosave.buildSettingsPayload({ fields });
    }

    function applySaveError(error: unknown): void {
        if (isHttpRequestError(error) && error.validationErrors !== null) {
            applyFieldErrors(mapFormBuilderFieldErrors(error.validationErrors));
        }

        options.onError(
            describeRequestErrorMessage(error, 'Gagal menyimpan form.'),
            isHttpRequestError(error) ? (error.validationErrors ?? undefined) : undefined
        );
    }

    /**
     * Simpan per intent. Satu busy flag, satu pending-upload guard, dan satu jalur
     * error; autosave dibekukan selama request manual agar tidak ada dua penulis.
     */
    async function save(intent: TFormBuilderSaveIntent): Promise<boolean> {
        if (intent === 'flush') {
            await autosave.flush();

            return true;
        }

        if (options.mode === 'wizard') {
            // Wizard: `save` tetap flush autosave; `publish` hanya dipakai Selesai saat
            // event sudah published.
            if (intent === 'save') {
                await autosave.flush();

                return true;
            }
            if (intent !== 'publish') return false;

            await autosave.flush();
        }

        if (options.mode === 'create' && intent === 'unpublish') return false;

        // Publish/unpublish (dan save create yang selalu menerbitkan) milik capability.
        // Wizard publish ditentukan halaman: event published + header lengkap.
        const publishes = intent === 'publish' || (options.mode === 'create' && intent === 'save');
        if ((publishes || intent === 'unpublish') && options.mode !== 'wizard' && !options.capabilities.publish) {
            return false;
        }

        if (isSaving.value) return false;

        if (builderPendingUploads.value > 0) {
            options.onError(FORM_BUILDER_COPY.pendingUploadSaveMessage);

            return false;
        }

        isSaving.value = true;
        fieldErrors.value = {};
        let hadUnsavedChanges = false;
        let statePersisted = false;
        let rescheduleAutosave = false;
        autosave.suspend();

        try {
            const snapshot = await ensureEntry();
            await autosave.waitForIdle();

            // Baca setelah hidrasi: status tertunda sebelum ensureEntry bisa sudah berubah.
            hadUnsavedChanges = autosave.hasUnsavedChanges.value;

            if (snapshot === null) {
                options.onError(FORM_BUILDER_COPY.draftUnavailableMessage);

                return false;
            }

            const settingsUrl = options.endpoints.value.settingsUrl;
            if (settingsUrl === null) {
                options.onError(FORM_BUILDER_COPY.draftUnavailableMessage);

                return false;
            }

            await updateFormSettings(settingsUrl, buildSavePayload(intent));

            if (intent === 'unpublish') {
                // Status draf tidak menyimpan payload builder; field tetap menunggu autosave.
                statusOverride.value = 'draft';
                showSuccessToast(FORM_BUILDER_COPY.toasts.unpublished);
                rescheduleAutosave = hadUnsavedChanges;
            } else {
                autosave.markSaved();
                statePersisted = true;

                const published = intent === 'publish' || options.mode === 'create';
                if (published) statusOverride.value = 'published';
                showSuccessToast(published ? FORM_BUILDER_COPY.toasts.published : FORM_BUILDER_COPY.toasts.saved);
            }

            const editUrl = snapshot.editUrl ?? null;
            if (options.mode === 'create' && editUrl !== null) router.visit(editUrl);

            return true;
        } catch (error) {
            applySaveError(error);

            // Error validasi sudah dilaporkan inline + toast; menjadwalkan autosave hanya
            // mengulang payload yang sama dan memunculkan toast kedua.
            const validationFailure = isHttpRequestError(error) && error.validationErrors !== null;
            rescheduleAutosave = hadUnsavedChanges && !validationFailure;

            return false;
        } finally {
            autosave.resume();
            if (rescheduleAutosave && !statePersisted) autosave.schedule();
            isSaving.value = false;
        }
    }

    async function retryAutosave(): Promise<void> {
        const snapshot = await ensureEntry();
        if (snapshot === null) return;

        await autosave.retry();
    }

    if (getCurrentInstance() !== null) {
        onUnmounted((): void => {
            void autosave.flush();
        });
    }

    return {
        models,
        activeTab: tabs.activeTab,
        allowedTabs: tabs.allowedTabs,
        fieldErrors,
        builderEmpty: computed<boolean>(() => models.formFields.value.length === 0),
        bannerPreviewSrc: computed<string>(() => normalizePublicStorageUrl(models.banner.value.bannerUrl)),
        autosaveStatus: computed<TAutosaveStatus>(() => (entryFailed.value ? 'error' : autosave.status.value)),
        hasUnsavedChanges: autosave.hasUnsavedChanges,
        isSaving,
        formStatus,
        headerIncomplete,
        entryFailed: computed<boolean>(() => entryFailed.value),
        canUndo: history.canUndo,
        canRedo: history.canRedo,
        selectTab: tabs.selectTab,
        setPurpose,
        ensureEntry,
        save,
        flush: autosave.flush,
        retryAutosave,
        undo: history.undo,
        redo: history.redo,
    };
}
