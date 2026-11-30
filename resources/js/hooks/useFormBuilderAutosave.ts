import { computed, type ComputedRef, type Ref } from 'vue';
import { persistFormSnapshotKeepalive, saveFormFields, updateFormSettings } from '@/adapters/http/forms';
import { describeRequestErrorMessage, isHttpRequestError } from '@/adapters/http/httpError';
import { useAutosaveSync, type TAutosaveSaveResult, type TAutosaveStatus } from '@/hooks/useAutosaveSync';
import { useToastNotifications } from '@/hooks/useToastNotifications';
import { builderPendingUploads } from '@/hooks/useBuilderImageUpload';
import { toBackendFields } from '@/components/modules/builder/fieldMapping';
import type { IFormBannerState } from '@/components/modules/builder/formBanner';
import { classifyAutosaveFailure } from '@/lib/autosaveFailure';
import {
    buildFormBuilderSettingsPayload,
    buildFormBuilderSettingsValues,
    buildHeaderKeepalivePayload,
    collectChangedSettings,
    isFormBuilderHeaderComplete,
    type IFormBuilderDraftState,
    type TFormBuilderSettingsValues,
} from '@/lib/formBuilderAutosave';
import type { IBackendField, IBuilderField } from '@/types/form-builder';
import type { IFormRegistrationMetadata } from '@/types/form';

/**
 * Satu model state builder untuk create, edit, dan wizard. Tidak ada model kedua:
 * halaman memakai ref yang sama untuk workspace, settings pane, dan autosave.
 */
export interface IFormBuilderPageModels {
    formTitle: Ref<string>;
    formDescription: Ref<string>;
    successContent: Ref<string>;
    closedAt: Ref<string>;
    visibleFor: Ref<string[]>;
    banner: Ref<IFormBannerState>;
    formFields: Ref<IBuilderField[]>;
    formMetadata: Ref<IFormRegistrationMetadata>;
}

export interface IFormBuilderAutosaveEndpoints {
    fieldsUrl: string;
    settingsUrl: string;
}

export interface IUseFormBuilderAutosaveOptions {
    models: IFormBuilderPageModels;
    endpoints: ComputedRef<IFormBuilderAutosaveEndpoints | null>;
    isDraft?: boolean | ComputedRef<boolean>;
    debounceMs?: number;
    enabled?: ComputedRef<boolean>;
    onError: (message: string) => void;
}

export interface IUseFormBuilderAutosaveResult {
    status: Ref<TAutosaveStatus>;
    hasUnsavedChanges: Ref<boolean>;
    flush: () => Promise<void>;
    retry: () => Promise<void>;
    waitForIdle: () => Promise<void>;
    suspend: () => void;
    resume: () => void;
    markSaved: () => void;
    schedule: () => void;
    buildSettingsPayload: (options?: {
        publish?: boolean;
        autosave?: boolean;
        fields?: unknown[];
    }) => Record<string, unknown>;
    buildFieldsPayload: () => IBackendField[];
    isHeaderComplete: () => boolean;
}

const STATUS_PRIORITY: Record<TAutosaveStatus, number> = {
    idle: 0,
    saved: 1,
    saving: 2,
    uploading: 3,
    error: 4,
};

/** Prioritaskan status terburuk untuk indikator autosave tunggal. */
export function aggregateAutosaveStatus(statuses: readonly TAutosaveStatus[]): TAutosaveStatus {
    return statuses.reduce<TAutosaveStatus>(
        (worst, current) => (STATUS_PRIORITY[current] > STATUS_PRIORITY[worst] ? current : worst),
        'idle'
    );
}

/** Satu autosave untuk snapshot builder: fields dikirim dulu, header kemudian. */
export function useFormBuilderAutosave(options: IUseFormBuilderAutosaveOptions): IUseFormBuilderAutosaveResult {
    const { notifyAutosaveTerminalFailure } = useToastNotifications();
    let terminalFailureHandled = false;

    function isDraftForm(): boolean {
        const flag = options.isDraft;
        return flag === undefined ? false : typeof flag === 'boolean' ? flag : flag.value;
    }

    function readState(): IFormBuilderDraftState {
        const models = options.models;
        return {
            title: models.formTitle.value,
            description: models.formDescription.value,
            successContent: models.successContent.value,
            closedAt: models.closedAt.value,
            visibleFor: models.visibleFor.value,
            banner: models.banner.value,
            fields: models.formFields.value,
            metadata: models.formMetadata.value,
        };
    }

    /** Header snapshot dipisahkan dari fields agar autosave field-only tidak mengulang PUT settings. */
    function buildHeaderSnapshot(state: IFormBuilderDraftState): string {
        return JSON.stringify({
            title: state.title,
            description: state.description,
            successContent: state.successContent,
            closedAt: state.closedAt,
            visibleFor: state.visibleFor,
            banner: state.banner,
            metadata: state.metadata,
        });
    }

    /** Signature daftar field; pemetaan backend hanya dibuat saat benar-benar berubah. */
    const buildFieldsSignature = (state: IFormBuilderDraftState): string => JSON.stringify(state.fields);
    const buildFieldsPayload = (fields?: readonly IBuilderField[]): IBackendField[] =>
        toBackendFields([...(fields ?? options.models.formFields.value)]);
    const isHeaderComplete = (): boolean => isFormBuilderHeaderComplete(readState());
    const buildSettingsPayload = (
        settingsOptions: { publish?: boolean; autosave?: boolean; fields?: unknown[] } = {}
    ) => buildFormBuilderSettingsPayload(readState(), settingsOptions);
    const enabled = computed<boolean>(() => options.endpoints.value !== null && (options.enabled?.value ?? true));

    /** Baseline "sudah tersimpan": autosave hanya mengirim yang berbeda dari snapshot ini. */
    let savedSettings: Partial<TFormBuilderSettingsValues> = {};
    let savedFieldsSignature = '';
    let savedHeaderSnapshot = '';

    function resetSavedBaselines(state: IFormBuilderDraftState = readState()): void {
        savedSettings = buildFormBuilderSettingsValues(state);
        savedFieldsSignature = buildFieldsSignature(state);
        savedHeaderSnapshot = buildHeaderSnapshot(state);
    }

    resetSavedBaselines();

    // Baseline tidak lagi di-reset saat `enabled` berubah: reset di titik itu menimpa
    // edit yang diketik sebelum draf siap. Controller memanggil `markSaved()` setelah
    // hidrasi agar snapshot server menjadi baseline tanpa membuang perubahan lokal.

    function handleFailure(error: unknown): void {
        const status = isHttpRequestError(error) ? error.status : null;
        const body = isHttpRequestError(error) ? error.body : null;
        const decision = classifyAutosaveFailure(status, body);
        if (decision.kind === 'terminal') {
            terminalFailureHandled = true;
            sync.fail();
            notifyAutosaveTerminalFailure(decision);
            throw new Error(decision.message);
        }
        throw new Error(describeRequestErrorMessage(error, 'Gagal menyimpan form otomatis.'));
    }

    async function saveSnapshot(): Promise<TAutosaveSaveResult | void> {
        const endpoints = options.endpoints.value;
        if (endpoints === null) return;

        const state = readState();

        try {
            // Kanal field hanya dikirim saat daftar berubah: payload besar tidak ikut
            // di setiap ketikan header, dan tidak ada dua salinan field dalam satu siklus.
            const fieldsSignature = buildFieldsSignature(state);
            if (fieldsSignature !== savedFieldsSignature) {
                await saveFormFields(endpoints.fieldsUrl, buildFieldsPayload(state.fields));
                savedFieldsSignature = fieldsSignature;
            }

            if (isDraftForm()) {
                const changedSettings = collectChangedSettings(buildFormBuilderSettingsValues(state), savedSettings);

                if (Object.keys(changedSettings).length > 0) {
                    await updateFormSettings(endpoints.settingsUrl, { ...changedSettings, autosave: true });
                    savedSettings = { ...savedSettings, ...changedSettings };
                }

                return;
            }

            const headerSnapshot = buildHeaderSnapshot(state);

            if (headerSnapshot === savedHeaderSnapshot) return;

            // Published wajib header lengkap; jangan klaim tersimpan bila belum bisa dikirim.
            if (!isFormBuilderHeaderComplete(state)) return 'skipped';

            await updateFormSettings(endpoints.settingsUrl, buildFormBuilderSettingsPayload(state));
            savedHeaderSnapshot = headerSnapshot;
        } catch (error) {
            handleFailure(error);
        }
    }

    function saveOnUnload(): void {
        const endpoints = options.endpoints.value;
        if (endpoints === null) return;
        const state = readState();
        const fieldsDirty = buildFieldsSignature(state) !== savedFieldsSignature;

        persistFormSnapshotKeepalive({
            ...(fieldsDirty ? { fieldsUrl: endpoints.fieldsUrl, fields: buildFieldsPayload(state.fields) } : {}),
            ...(isDraftForm()
                ? buildHeaderKeepalivePayload(state, endpoints, { isDraft: true, savedSettings })
                : buildHeaderSnapshot(state) !== savedHeaderSnapshot
                  ? buildHeaderKeepalivePayload(state, endpoints, { isDraft: false })
                  : {}),
        });
    }

    function markSaved(): void {
        resetSavedBaselines();
        sync.markSaved();
    }

    const sync = useAutosaveSync(() => JSON.stringify(readState()), saveSnapshot, {
        debounceMs: options.debounceMs ?? 800,
        enabled,
        isBlocked: () => builderPendingUploads.value > 0,
        onError: (message) => {
            if (!terminalFailureHandled) options.onError(message);
        },
        saveOnUnload,
    });

    return {
        status: sync.status,
        hasUnsavedChanges: sync.hasUnsavedChanges,
        flush: sync.flush,
        retry: sync.retry,
        waitForIdle: sync.waitForIdle,
        suspend: sync.suspend,
        resume: sync.resume,
        markSaved,
        schedule: sync.schedule,
        buildSettingsPayload,
        buildFieldsPayload,
        isHeaderComplete,
    };
}
