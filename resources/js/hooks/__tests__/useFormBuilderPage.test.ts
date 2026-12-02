import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { computed, nextTick, ref } from 'vue';
import { HttpRequestError } from '@/adapters/http/httpError';
import type { IFormBuilderEntrySnapshot, IFormBuilderPageOptions } from '@/hooks/useFormBuilderPage';
import type { IFormBuilderEndpoints, TFormBuilderEntryMode } from '@/types/form-builder';

const saveFormFields = vi.fn<(url: string, fields: unknown[]) => Promise<void>>();
const updateFormSettings = vi.fn<(url: string, payload: Record<string, unknown>) => Promise<void>>();
const persistFormSnapshotKeepalive = vi.fn<(options: unknown) => void>();
const listDuCourses = vi.fn<(url: string) => Promise<Array<{ uid: string; title: string }>>>();
const showSuccessToast = vi.fn();
const visit = vi.fn();
const pendingUploads = ref(0);
const undo = vi.fn<() => void>();
const redo = vi.fn<() => void>();

vi.mock('@/adapters/http/forms', () => ({
    saveFormFields: (...args: [string, unknown[]]) => saveFormFields(...args),
    updateFormSettings: (...args: [string, Record<string, unknown>]) => updateFormSettings(...args),
    persistFormSnapshotKeepalive: (...args: [unknown]) => persistFormSnapshotKeepalive(...args),
}));

vi.mock('@/adapters/http/duCourses', () => ({ listDuCourses: (...args: [string]) => listDuCourses(...args) }));

vi.mock('@/hooks/useToastNotifications', () => ({
    useToastNotifications: () => ({
        showSuccessToast,
        notifyAutosaveTerminalFailure: (): void => undefined,
    }),
}));

vi.mock('@/hooks/useBuilderImageUpload', () => ({ builderPendingUploads: pendingUploads }));

vi.mock('@/hooks/useFormBuilderHistory', () => ({
    useFormBuilderHistory: () => ({
        canUndo: computed<boolean>(() => false),
        canRedo: computed<boolean>(() => false),
        undo,
        redo,
        reset: (): void => undefined,
    }),
}));

vi.mock('@inertiajs/vue3', () => ({ router: { visit } }));

const { applyHydratedBuilderState, createFormBuilderPageModels, useFormBuilderPage } =
    await import('@/hooks/useFormBuilderPage');

const HEADER = {
    title: 'Judul server',
    description: 'Deskripsi server',
    visible_for: ['public'],
    closed_at: '2026-12-01T10:00',
};

const BACKEND_FIELD = {
    id: 'field-1',
    type: 'input' as const,
    label: 'Nama',
    name: 'nama',
    order: 1,
    description: null,
    metadata: {},
};

function snapshot(overrides: Partial<IFormBuilderEntrySnapshot> = {}): IFormBuilderEntrySnapshot {
    return {
        formId: 'form-1',
        form: { ...HEADER },
        fields: [BACKEND_FIELD],
        editUrl: '/admin/events/event-1/forms/form-1',
        ...overrides,
    };
}

interface IPageHarness {
    controller: ReturnType<typeof useFormBuilderPage>;
    onError: ReturnType<typeof vi.fn>;
}

function createPage(mode: TFormBuilderEntryMode, overrides: Partial<IFormBuilderPageOptions> = {}): IPageHarness {
    const onError = vi.fn<(message: string) => void>();
    const endpoints = computed<IFormBuilderEndpoints>(() => ({
        fieldsUrl: '/admin/forms/form-1/fields',
        settingsUrl: '/admin/forms/form-1',
        imageUploadUrl: null,
    }));

    const controller = useFormBuilderPage({
        mode,
        capabilities: {
            answers: mode === 'edit',
            publish: mode !== 'wizard',
            share: false,
            schedule: false,
            referral: false,
            history: true,
            draftBootstrap: mode === 'create',
        },
        endpoints,
        isDraft: mode !== 'edit',
        onError,
        ...overrides,
    });

    return { controller, onError };
}

/** Deferred snapshot loader agar state lokal bisa diubah sebelum snapshot server tiba. */
function deferredEntry(): {
    loadEntry: () => Promise<IFormBuilderEntrySnapshot | null>;
    resolve: (value: IFormBuilderEntrySnapshot | null) => void;
} {
    let resolveFn: (value: IFormBuilderEntrySnapshot | null) => void = () => undefined;
    const loadEntry = (): Promise<IFormBuilderEntrySnapshot | null> =>
        new Promise<IFormBuilderEntrySnapshot | null>((resolve) => {
            resolveFn = resolve;
        });

    return { loadEntry, resolve: (value) => resolveFn(value) };
}

beforeEach(() => {
    vi.useFakeTimers();
    saveFormFields.mockReset();
    saveFormFields.mockResolvedValue(undefined);
    updateFormSettings.mockReset();
    updateFormSettings.mockResolvedValue(undefined);
    persistFormSnapshotKeepalive.mockReset();
    listDuCourses.mockReset();
    listDuCourses.mockResolvedValue([{ uid: 'c-1', title: 'Kelas A' }]);
    showSuccessToast.mockReset();
    visit.mockReset();
    pendingUploads.value = 0;
});

afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

/** Window minimal: hanya `?tab=` dan `history.replaceState` yang dipakai adapter tab. */
function stubTabQuery(tab: string): ReturnType<typeof vi.fn> {
    const replaceState = vi.fn();
    vi.stubGlobal('window', {
        location: { search: `?tab=${tab}`, pathname: '/admin/events/event-1/forms/form-1', hash: '' },
        history: { state: null, replaceState },
        addEventListener: (): void => undefined,
        removeEventListener: (): void => undefined,
    });

    return replaceState;
}

const HYDRATED_EXAMPLE = {
    title: 'Judul awal',
    description: 'Deskripsi awal',
    successContent: '',
    closedAt: '2026-12-01T10:00',
    visibleFor: ['public'],
    banner: { id: null, bannerUrl: '', bannerFileName: '', caption: '' },
    metadata: {
        purpose: 'registration' as const,
        requires_form_id: null,
        registration_mode: null,
        max_team_size: null,
        team_size: null,
        allow_multiple_submissions: false,
        allow_guest_submissions: false,
        max_submissions: 1,
        sections: [],
        referral_position: 'end' as const,
        meeting_schedule_enabled: false,
    },
    fields: [],
};

describe('hidrasi entry', () => {
    it('create pristine mengisi model dari snapshot dan baseline = snapshot', async () => {
        const { controller } = createPage('create', { initialSnapshot: snapshot() });

        await controller.ensureEntry();

        expect(controller.models.formTitle.value).toBe('Judul server');
        expect(controller.models.formFields.value).toHaveLength(1);
        expect(controller.hasUnsavedChanges.value).toBe(false);

        await controller.flush();
        expect(updateFormSettings).not.toHaveBeenCalled();
        expect(saveFormFields).not.toHaveBeenCalled();
    });

    it('create tidak pristine hanya mengambil banner; edit lokal tetap dianggap perubahan', async () => {
        const deferred = deferredEntry();
        const { controller } = createPage('create', { loadEntry: deferred.loadEntry });

        const entry = controller.ensureEntry();
        controller.models.formTitle.value = 'Judul lokal';
        await nextTick();

        deferred.resolve(snapshot({ form: { ...HEADER, banner_url: 'form-images/form-1/banner.png' } }));
        await entry;

        expect(controller.models.formTitle.value).toBe('Judul lokal');
        expect(controller.models.banner.value.bannerUrl).toBe('form-images/form-1/banner.png');
        expect(controller.hasUnsavedChanges.value).toBe(true);

        await controller.flush();

        const payload = updateFormSettings.mock.calls[0]?.[1] ?? {};
        expect(payload.title).toBe('Judul lokal');
        expect(payload.banner_url).toBe('form-images/form-1/banner.png');
        expect(payload.autosave).toBe(true);
    });

    it('mode edit tidak menimpa state saat snapshot tiba setelah ada perubahan lokal', async () => {
        const deferred = deferredEntry();
        const { controller } = createPage('edit', { loadEntry: deferred.loadEntry, isDraft: false });

        const entry = controller.ensureEntry();
        controller.models.formTitle.value = 'Judul lokal';
        await nextTick();
        expect(controller.hasUnsavedChanges.value).toBe(true);

        deferred.resolve(snapshot());
        await entry;

        expect(controller.models.formTitle.value).toBe('Judul lokal');
    });

    it('applyHydratedBuilderState menulis seluruh model header dan field', () => {
        const { controller } = createPage('edit', { isDraft: false });

        applyHydratedBuilderState(controller.models, {
            title: 'A',
            description: 'B',
            successContent: 'C',
            closedAt: '2026-12-01T10:00',
            visibleFor: ['public'],
            banner: { id: null, bannerUrl: 'banner.png', bannerFileName: 'banner.png', caption: 'Cap' },
            metadata: {
                purpose: 'registration',
                requires_form_id: null,
                registration_mode: null,
                max_team_size: null,
                team_size: null,
                allow_multiple_submissions: false,
                allow_guest_submissions: false,
                max_submissions: 1,
                sections: [],
                referral_position: 'end',
                meeting_schedule_enabled: false,
            },
            fields: [],
        });

        expect(controller.models.formTitle.value).toBe('A');
        expect(controller.models.successContent.value).toBe('C');
        expect(controller.models.banner.value.caption).toBe('Cap');
        expect(controller.models.formMetadata.value.sections).toEqual([]);
    });
});

describe('simpan per intent', () => {
    it('create save mengirim publish + fields lalu navigasi ke edit', async () => {
        const { controller } = createPage('create', { initialSnapshot: snapshot() });

        const saved = await controller.save('save');

        expect(saved).toBe(true);
        expect(updateFormSettings).toHaveBeenCalledTimes(1);
        const payload = updateFormSettings.mock.calls[0]?.[1] ?? {};
        expect(payload.publish).toBe(true);
        expect(payload.fields).toHaveLength(1);
        expect(visit).toHaveBeenCalledWith('/admin/events/event-1/forms/form-1');
    });

    it('edit save mengirim PUT tanpa status/publish', async () => {
        const { controller } = createPage('edit', { initialSnapshot: snapshot(), isDraft: false });

        const saved = await controller.save('save');

        expect(saved).toBe(true);
        const payload = updateFormSettings.mock.calls[0]?.[1] ?? {};
        expect(payload.title).toBe('Judul server');
        expect(payload.fields).toHaveLength(1);
        expect(payload).not.toHaveProperty('status');
        expect(payload).not.toHaveProperty('publish');
        expect(visit).not.toHaveBeenCalled();
    });

    it('edit publish mengirim status published + payload lengkap dan mengubah formStatus', async () => {
        const { controller } = createPage('edit', { initialSnapshot: snapshot(), isDraft: true });

        const saved = await controller.save('publish');

        expect(saved).toBe(true);
        const payload = updateFormSettings.mock.calls[0]?.[1] ?? {};
        expect(payload.status).toBe('published');
        expect(payload.fields).toHaveLength(1);
        expect(controller.formStatus.value).toBe('published');
    });

    it('edit unpublish hanya mengirim status draft tanpa payload field', async () => {
        const { controller } = createPage('edit', { initialSnapshot: snapshot(), isDraft: false });

        const saved = await controller.save('unpublish');

        expect(saved).toBe(true);
        expect(updateFormSettings).toHaveBeenCalledTimes(1);
        expect(updateFormSettings.mock.calls[0]?.[1]).toEqual({ status: 'draft' });
        expect(controller.formStatus.value).toBe('draft');
    });

    it('wizard save hanya flush autosave; publish mengirim status published', async () => {
        const { controller } = createPage('wizard', { initialSnapshot: snapshot() });
        await controller.ensureEntry();

        controller.models.formDescription.value = 'Deskripsi lokal';
        await nextTick();

        expect(await controller.save('save')).toBe(true);

        const payload = updateFormSettings.mock.calls[0]?.[1] ?? {};
        expect(payload.description).toBe('Deskripsi lokal');
        expect(payload.autosave).toBe(true);

        expect(await controller.save('publish')).toBe(true);
        const publishPayload = updateFormSettings.mock.calls[1]?.[1] ?? {};
        expect(publishPayload.status).toBe('published');
        expect(controller.formStatus.value).toBe('published');
    });

    it('intent yang tidak tersedia tidak mengirim apa pun', async () => {
        const { controller } = createPage('create', { initialSnapshot: snapshot() });

        expect(await controller.save('unpublish')).toBe(false);
        expect(updateFormSettings).not.toHaveBeenCalled();
    });

    it('menolak simpan saat masih ada unggahan gambar berjalan', async () => {
        const { controller, onError } = createPage('create', { initialSnapshot: snapshot() });
        pendingUploads.value = 1;

        expect(await controller.save('save')).toBe(false);
        expect(updateFormSettings).not.toHaveBeenCalled();
        expect(onError).toHaveBeenCalledTimes(1);
    });
});

describe('error dan status', () => {
    it('422 menaruh error di key yang benar lalu memindahkan tab pemiliknya', async () => {
        const titleCase = createPage('edit', { initialSnapshot: snapshot(), isDraft: false });
        updateFormSettings.mockRejectedValueOnce(
            new HttpRequestError({
                kind: 'validation',
                status: 422,
                message: 'Invalid',
                validationErrors: { title: 'Please enter the form title.' },
            })
        );

        expect(await titleCase.controller.save('save')).toBe(false);
        expect(titleCase.controller.fieldErrors.value.title).toBeDefined();
        expect(titleCase.controller.activeTab.value).toBe('editor');
        expect(titleCase.onError).toHaveBeenCalledTimes(1);

        const settingsCase = createPage('edit', { initialSnapshot: snapshot(), isDraft: false });
        updateFormSettings.mockRejectedValueOnce(
            new HttpRequestError({
                kind: 'validation',
                status: 422,
                message: 'Invalid',
                validationErrors: { closed_at: 'Please select when the form closes.' },
            })
        );

        expect(await settingsCase.controller.save('save')).toBe(false);
        expect(settingsCase.controller.fieldErrors.value.closed_at).toBeDefined();
        expect(settingsCase.controller.activeTab.value).toBe('settings');
    });

    it('422 meneruskan bag validasi ke onError agar toast bisa merinci field', async () => {
        const { controller, onError } = createPage('edit', { initialSnapshot: snapshot(), isDraft: true });
        const validationErrors = { title: 'Judul form wajib diisi.', closed_at: 'Pilih tanggal tutup form.' };
        updateFormSettings.mockRejectedValueOnce(
            new HttpRequestError({ kind: 'validation', status: 422, message: 'Invalid', validationErrors })
        );

        expect(await controller.save('save')).toBe(false);
        expect(onError.mock.calls[0]?.[1]).toEqual(validationErrors);
    });

    it('published dengan header tidak lengkap tidak menghasilkan status saved', async () => {
        const { controller } = createPage('edit', {
            initialSnapshot: snapshot({
                form: { title: '', description: '', visible_for: [], closed_at: '' },
            }),
            isDraft: false,
        });
        await controller.ensureEntry();

        controller.models.formTitle.value = 'Judul baru';
        await nextTick();
        await controller.flush();

        expect(controller.autosaveStatus.value).not.toBe('saved');
        expect(controller.hasUnsavedChanges.value).toBe(true);
        expect(updateFormSettings).not.toHaveBeenCalled();
    });

    it('validation error tidak menjadwalkan ulang autosave (tanpa toast ganda)', async () => {
        const { controller, onError } = createPage('edit', { initialSnapshot: snapshot(), isDraft: true });
        await controller.ensureEntry();

        controller.models.formTitle.value = 'Judul lokal';
        await nextTick();
        updateFormSettings.mockRejectedValueOnce(
            new HttpRequestError({
                kind: 'validation',
                status: 422,
                message: 'Invalid',
                validationErrors: { title: 'Please enter the form title.' },
            })
        );

        expect(await controller.save('save')).toBe(false);
        await vi.runAllTimersAsync();

        expect(updateFormSettings).toHaveBeenCalledTimes(1);
        expect(onError).toHaveBeenCalledTimes(1);
    });
});

describe('status live dan header', () => {
    it('publish mengubah autosave berikutnya ke payload lengkap', async () => {
        const { controller, onError } = createPage('edit', { initialSnapshot: snapshot(), isDraft: true });
        await controller.ensureEntry();

        await controller.save('publish');
        updateFormSettings.mockClear();

        controller.models.formDescription.value = 'Deskripsi berubah';
        await nextTick();
        await controller.flush();

        const payload = updateFormSettings.mock.calls[0]?.[1] ?? {};
        expect(payload).toMatchObject({
            title: 'Judul server',
            description: 'Deskripsi berubah',
            closed_at: '2026-12-01T10:00',
            visible_for: ['public'],
        });
        expect(payload.autosave).toBeUndefined();
        expect(controller.autosaveStatus.value).toBe('saved');
        expect(onError).not.toHaveBeenCalled();
    });

    it('unpublish mengembalikan autosave berikutnya ke payload parsial', async () => {
        const { controller } = createPage('edit', { initialSnapshot: snapshot(), isDraft: false });
        await controller.ensureEntry();

        await controller.save('unpublish');
        updateFormSettings.mockClear();

        controller.models.formDescription.value = 'Deskripsi berubah';
        await nextTick();
        await controller.flush();

        expect(updateFormSettings.mock.calls[0]?.[1]).toEqual({
            description: 'Deskripsi berubah',
            autosave: true,
        });
    });

    it('headerIncomplete hanya true saat published dengan header tidak lengkap', async () => {
        const incomplete = createPage('edit', {
            initialSnapshot: snapshot({ form: { title: '', description: '', visible_for: [], closed_at: '' } }),
            isDraft: false,
        });
        await incomplete.controller.ensureEntry();
        expect(incomplete.controller.headerIncomplete.value).toBe(true);

        const complete = createPage('edit', { initialSnapshot: snapshot(), isDraft: false });
        await complete.controller.ensureEntry();
        expect(complete.controller.headerIncomplete.value).toBe(false);

        const draft = createPage('edit', {
            initialSnapshot: snapshot({ form: { title: '', description: '', visible_for: [], closed_at: '' } }),
            isDraft: true,
        });
        await draft.controller.ensureEntry();
        expect(draft.controller.headerIncomplete.value).toBe(false);
    });
});

describe('hidrasi dan riwayat', () => {
    it('ensureEntry bersamaan hanya memuat satu snapshot', async () => {
        const deferred = deferredEntry();
        const loadEntry = vi.fn(deferred.loadEntry);
        const { controller } = createPage('create', { loadEntry });

        const first = controller.ensureEntry();
        const second = controller.ensureEntry();
        deferred.resolve(snapshot());

        const [firstResult, secondResult] = await Promise.all([first, second]);

        expect(loadEntry).toHaveBeenCalledTimes(1);
        expect(firstResult).toBe(secondResult);
        expect(controller.models.formTitle.value).toBe('Judul server');
    });

    it('history reset menjadikan hidrasi baseline, bukan langkah undo', async () => {
        const actualHistory = await vi.importActual<typeof import('@/hooks/useFormBuilderHistory')>(
            '@/hooks/useFormBuilderHistory'
        );
        const models = createFormBuilderPageModels();
        const history = actualHistory.useFormBuilderHistory(models);

        applyHydratedBuilderState(models, HYDRATED_EXAMPLE);
        await nextTick();
        await vi.advanceTimersByTimeAsync(700);

        history.reset();
        history.undo();

        expect(history.canUndo.value).toBe(false);
        expect(models.formTitle.value).toBe('Judul awal');
    });

    it('membaca ?tab= pada create dan wizard', async () => {
        stubTabQuery('settings');
        const create = createPage('create', { initialSnapshot: snapshot() });
        const wizard = createPage('wizard', { initialSnapshot: snapshot() });

        expect(create.controller.activeTab.value).toBe('settings');
        expect(wizard.controller.activeTab.value).toBe('settings');
    });
});

describe('permukaan layout', () => {
    it('allowedTabs mengikuti capability answers', () => {
        expect(createPage('create').controller.allowedTabs).toEqual(['editor', 'settings']);
        expect(createPage('edit', { isDraft: false }).controller.allowedTabs).toEqual([
            'editor',
            'jawaban',
            'settings',
        ]);
    });

    it('selectTab memindahkan tab, menulis ?tab=, dan memuat jawaban sekali', () => {
        const replaceState = stubTabQuery('editor');
        const onAnswersRequested = vi.fn<() => void>();
        const { controller } = createPage('edit', {
            initialSnapshot: snapshot(),
            isDraft: false,
            onAnswersRequested,
        });

        controller.selectTab('settings');
        expect(controller.activeTab.value).toBe('settings');
        expect(replaceState).toHaveBeenCalledTimes(1);

        controller.selectTab('jawaban');
        controller.selectTab('editor');
        controller.selectTab('jawaban');

        expect(controller.activeTab.value).toBe('jawaban');
        expect(onAnswersRequested).toHaveBeenCalledTimes(1);
    });

    it('selectTab mengabaikan tab yang tidak diizinkan', () => {
        const { controller } = createPage('create');

        controller.selectTab('jawaban');

        expect(controller.activeTab.value).toBe('editor');
    });

    it('bannerPreviewSrc menormalkan path banner tersimpan', () => {
        const { controller } = createPage('create');

        controller.models.banner.value = {
            ...controller.models.banner.value,
            bannerUrl: 'form-images/form-1/banner.png',
        };

        expect(controller.bannerPreviewSrc.value).toBe('/storage/form-images/form-1/banner.png');
    });
});

describe('ganti tujuan form', () => {
    it('d_kelas menambahkan field sistem DU tepat satu dan tidak menggandakan', async () => {
        const { controller } = createPage('edit', { initialSnapshot: snapshot(), isDraft: false });
        await controller.ensureEntry();

        controller.setPurpose('d_kelas');
        controller.setPurpose('d_kelas');

        expect(controller.models.formMetadata.value.purpose).toBe('d_kelas');
        expect(controller.models.formMetadata.value.registration_mode).toBe('single');

        const systemFields = controller.models.formFields.value.filter((field) => field.name === 'du_course_uid');

        expect(systemFields).toHaveLength(1);
        expect(systemFields[0]?.type).toBe('dropdown');
        expect(systemFields[0]?.label).toBe('Kelas');
        expect(systemFields[0]?.required).toBe(true);
        expect(systemFields[0]?.metadata).toMatchObject({
            system: true,
            locked: true,
            options_source: 'du_catalog',
            duplicatable: true,
            rules: { required: true },
        });
        // Field lain tetap ada; tujuan hanya menambah field sistem.
        expect(controller.models.formFields.value).toHaveLength(2);
    });

    it('meninggalkan d_kelas membuang field sistem dan memaksa mode single', async () => {
        const { controller } = createPage('edit', { initialSnapshot: snapshot(), isDraft: false });
        await controller.ensureEntry();

        controller.setPurpose('d_kelas');
        controller.models.formMetadata.value = { ...controller.models.formMetadata.value, registration_mode: 'team' };
        controller.setPurpose('feedback');

        expect(controller.models.formMetadata.value.purpose).toBe('feedback');
        expect(controller.models.formMetadata.value.registration_mode).toBe('single');
        expect(controller.models.formMetadata.value.max_team_size).toBeNull();
        expect(controller.models.formFields.value.some((field) => field.name === 'du_course_uid')).toBe(false);
        expect(controller.models.formFields.value).toHaveLength(1);
    });

    it('kembali ke pendaftaran tidak mengubah field lain', async () => {
        const { controller } = createPage('edit', { initialSnapshot: snapshot(), isDraft: false });
        await controller.ensureEntry();

        controller.setPurpose('d_kelas');
        controller.setPurpose('registration');

        expect(controller.models.formMetadata.value.purpose).toBe('registration');
        expect(controller.models.formFields.value.map((field) => field.name)).toEqual(['nama']);
    });
});

describe('kegagalan muat draf', () => {
    it('create melaporkan draf tidak tersedia saat load gagal dan tidak menyimpan', async () => {
        const { controller, onError } = createPage('create', { loadEntry: async () => null });

        expect(await controller.save('save')).toBe(false);
        expect(onError).toHaveBeenCalledTimes(1);
        expect(updateFormSettings).not.toHaveBeenCalled();
    });

    it('retryAutosave memuat ulang draf setelah load gagal', async () => {
        const loadEntry = vi.fn<() => Promise<IFormBuilderEntrySnapshot | null>>().mockResolvedValue(null);
        const { controller } = createPage('create', { loadEntry });

        expect(await controller.save('save')).toBe(false);
        await controller.retryAutosave();

        expect(loadEntry).toHaveBeenCalledTimes(2);
    });

    it('status autosave menjadi error saat entry gagal dan pulih setelah retry', async () => {
        const loadEntry = vi
            .fn<() => Promise<IFormBuilderEntrySnapshot | null>>()
            .mockResolvedValueOnce(null)
            .mockResolvedValueOnce(snapshot());
        const { controller } = createPage('create', { loadEntry });

        await controller.ensureEntry();

        expect(controller.entryFailed.value).toBe(true);
        expect(controller.autosaveStatus.value).toBe('error');

        await controller.retryAutosave();

        expect(controller.entryFailed.value).toBe(false);
        expect(controller.autosaveStatus.value).not.toBe('error');
    });
});

describe('capability gate', () => {
    it('capabilities.publish=false menolak publish/unpublish dan save create', async () => {
        const capabilities = {
            answers: false,
            publish: false,
            share: false,
            schedule: false,
            referral: false,
            history: true,
            draftBootstrap: false,
        };
        const edit = createPage('edit', { initialSnapshot: snapshot(), isDraft: true, capabilities });
        const create = createPage('create', { initialSnapshot: snapshot(), capabilities });

        expect(await edit.controller.save('publish')).toBe(false);
        expect(await edit.controller.save('unpublish')).toBe(false);
        expect(await create.controller.save('save')).toBe(false);
        expect(updateFormSettings).not.toHaveBeenCalled();
    });

    describe('setPurpose D-Kelas catalog', () => {
        it('mengisi opsi field sistem dari katalog tanpa reload', async () => {
            const { controller } = createPage('edit', { duCoursesUrl: '/admin/du/courses' });

            controller.setPurpose('d_kelas');
            await Promise.resolve();
            await Promise.resolve();

            const field = controller.models.formFields.value.find((entry) => entry.name === 'du_course_uid');
            expect(field?.options).toEqual([{ id: 'c-1', type: 'text', label: 'Kelas A' }]);
        });
    });
});
