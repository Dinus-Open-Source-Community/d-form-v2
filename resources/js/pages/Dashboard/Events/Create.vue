<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { resolveBuilderImageUploadUrl } from '@/adapters/http/forms';
import { removeStorage } from '@/adapters/browser/storage';
import { useToastNotifications } from '@/hooks/useToastNotifications';
import DashboardFocusLayout from '@/layouts/DashboardFocusLayout.vue';
import FormBuilderLayout from '@/layouts/FormBuilderLayout.vue';
import EventDashboardForm from '@/components/modules/dashboard/events/EventDashboardForm.vue';
import EventWizardStepper from '@/components/modules/dashboard/events/EventWizardStepper.vue';
import FormBuilderWorkspace from '@/components/modules/builder/FormBuilderWorkspace.vue';
import { FORM_VISIBILITY_OPTIONS } from '@/components/modules/builder/formBuilderPalette';
import ConfirmationModal from '@/components/core/ConfirmationModal.vue';
import { Button } from '@/components/ui/button';
import { Loader2 } from 'lucide-vue-next';
import { setTopbar } from '@/hooks/useDashboardTopbar';
import { destroy as destroyEvent } from '@/actions/App/Http/Controllers/Dashboard/Events/EventController';
import { update as updateForm } from '@/actions/App/Http/Controllers/Dashboard/Events/Forms/FormController';
import { __invoke as postFields } from '@/actions/App/Http/Controllers/Dashboard/Events/Forms/FieldOperationController';
import { useFormBuilderPage, type IFormBuilderEntrySnapshot } from '@/hooks/useFormBuilderPage';
import { useFormShareActions } from '@/hooks/useFormShareActions';
import FormShareDialog from '@/components/modules/dashboard/FormShareDialog.vue';
import FormReferralSettingsCard from '@/components/modules/builder/FormReferralSettingsCard.vue';
import FormSchedulePanel from '@/components/modules/builder/FormSchedulePanel.vue';
import type { IFormSharePayload } from '@/types/formShare';
import type { IReferralPayload } from '@/types/referral';
import type { IFormSession } from '@/types/form';
import { useFormReferralCodes } from '@/hooks/useFormReferralCodes';
import type { IBackendField } from '@/components/modules/builder/fieldMapping';
import type { IFormBuilderCapabilities, IFormBuilderEndpoints } from '@/types/form-builder';
import { routes } from '@/lib/routes';

defineOptions({ layout: DashboardFocusLayout });

const { handleInertiaFormErrors, notifyAutosaveFailure, showErrorToast } = useToastNotifications();

interface WizardDraftForm {
    id: string;
    title: string;
    description: string;
    success_content: string | null;
    closed_at: string | null;
    visible_for: string[];
    banner_url: string | null;
    banner_caption: string | null;
    metadata: unknown;
    fields: IBackendField[];
    form_share: IFormSharePayload | null;
    referral: IReferralPayload;
    sessions: IFormSession[];
}

interface WizardDraftEvent extends IEvent {
    forms: WizardDraftForm[];
}

const props = defineProps<{
    options?: {
        categories: { value: string; label: string }[];
        sessions: { value: string; label: string }[];
    };
    draftEvent?: WizardDraftEvent;
}>();

const page = usePage();

const queryStep = computed(() => new URLSearchParams(page.url.split('?')[1] ?? '').get('step') ?? 'event');
const queryDraftId = computed(() => new URLSearchParams(page.url.split('?')[1] ?? '').get('draftId') ?? '');

const step = ref<'event' | 'forms'>(
    queryStep.value === 'forms' && queryDraftId.value && props.draftEvent ? 'forms' : 'event'
);

const draftEvent = computed<WizardDraftEvent | null>(() => props.draftEvent ?? null);
const draftForm = computed<WizardDraftForm | null>(() => draftEvent.value?.forms?.[0] ?? null);
const eventFormRef = ref<InstanceType<typeof EventDashboardForm> | null>(null);
const isShareDialogOpen = ref(false);

const EMPTY_SHARE: IFormSharePayload = {
    participant_path: '',
    admin_path: '',
    short_path: null,
    barcode_path: '',
    update_url: '',
    alias: null,
    can_share_participant: false,
};

const shareActions = useFormShareActions(EMPTY_SHARE);

const referralState = computed<IReferralPayload>(
    () => draftForm.value?.referral ?? { enabled: false, codes: [], usage_url: '' }
);
const sessionsState = computed<IFormSession[]>(() => draftForm.value?.sessions ?? []);

const referralCodes = useFormReferralCodes({
    eventId: draftEvent.value?.id ?? '',
    formId: () => draftForm.value?.id ?? '',
    payload: () => referralState.value,
    currentPath: () => '',
    reloadKeys: ['draftEvent'],
});
const draftShare = computed<IFormSharePayload | null>(() => draftForm.value?.form_share ?? null);
const shareEnabled = computed<boolean>(() => draftShare.value !== null);

watch(draftShare, (payload): void => {
    if (payload !== null) shareActions.payload.value = payload;
});

onMounted(() => {
    setTopbar({ title: 'Buat acara', subtitle: 'Detail acara & formulir pendaftaran' });
});

// ── Step event → forms: setelah POST wizard, Inertia render ulang dgn draftEvent ──
// Guard: hanya auto-pindah saat draft baru dibuat (oldId falsy), bukan saat
// user sengaja kembali ke step event via goBackToEvent (?step=event&draftId=...).
watch(
    () => props.draftEvent?.id,
    (id, oldId) => {
        if (id && !oldId && step.value === 'event') {
            const params: Record<string, string> = { step: 'forms', draftId: String(id) };
            router.get(routes.admin.events.create, params, { preserveState: false });
        }
    }
);

// ── Step forms: builder memakai controller + layout bersama create/edit ──
const capabilities: IFormBuilderCapabilities = {
    answers: false,
    publish: false,
    share: false,
    schedule: false,
    referral: false,
    history: true,
    draftBootstrap: false,
};

/** Ref workspace: Pratinjau dipicu dari bar aksi wizard, bukan dari toolbar builder. */
const workspaceRef = ref<InstanceType<typeof FormBuilderWorkspace> | null>(null);

/** Endpoint builder; `null` sampai draf event membawa form id. */
const endpoints = computed<IFormBuilderEndpoints>(() => {
    const eventId = draftEvent.value?.id;
    const formId = draftForm.value?.id;
    if (!eventId || !formId) return { fieldsUrl: null, settingsUrl: null, imageUploadUrl: null };

    return {
        fieldsUrl: postFields({ event: eventId, form: formId }).url,
        settingsUrl: updateForm({ event: eventId, form: formId }).url,
        imageUploadUrl: resolveBuilderImageUploadUrl(eventId, formId),
    };
});

/** Snapshot server yang dihidrasi controller; tidak ada hidrasi manual di page. */
const draftSnapshot = computed<IFormBuilderEntrySnapshot | null>(() => {
    const form = draftForm.value;
    if (!form) return null;

    return {
        formId: form.id,
        form: {
            title: form.title,
            description: form.description ?? '',
            success_content: form.success_content,
            closed_at: form.closed_at,
            visible_for: form.visible_for ?? [],
            banner_url: form.banner_url,
            banner_caption: form.banner_caption,
            metadata: form.metadata,
        },
        fields: form.fields ?? [],
    };
});

const builder = useFormBuilderPage({
    mode: 'wizard',
    capabilities,
    endpoints,
    isDraft: true,
    loadEntry: async (): Promise<IFormBuilderEntrySnapshot | null> => draftSnapshot.value,
    duCoursesUrl: routes.admin.duCourses.index,
    onError: (message) => notifyAutosaveFailure(message, retryAutosave),
});

const {
    activeTab,
    allowedTabs,
    selectTab,
    fieldErrors,
    builderEmpty,
    bannerPreviewSrc,
    autosaveStatus,
    headerIncomplete,
    canUndo,
    canRedo,
} = builder;
const { formTitle, formDescription, successContent, closedAt, visibleFor, banner, formFields, formMetadata } =
    builder.models;

watch(
    () => (step.value === 'forms' ? (draftForm.value?.id ?? null) : null),
    (formId) => {
        if (formId !== null) void builder.ensureEntry();
    },
    { immediate: true }
);

function retryAutosave(): void {
    void builder.retryAutosave();
}

/**
 * Semua jalan keluar dari step form wajib menunggu `flush()` autosave (single-flight).
 * Perubahan yang masih di debounce 800 ms tidak boleh hilang karena `router.get`/`visit`;
 * bila save gagal, navigasi diblokir agar user sempat retry dari status autosave.
 */
type TLeaveStepAction = 'back' | 'next' | 'skip' | 'finish';

const leavingFormStep = ref(false);
const activeExitAction = ref<TLeaveStepAction | null>(null);

async function afterFinalFlush(action: TLeaveStepAction, navigate: () => void): Promise<boolean> {
    if (leavingFormStep.value) return false;

    leavingFormStep.value = true;
    activeExitAction.value = action;
    try {
        await builder.flush();
        if (autosaveStatus.value === 'error') {
            showErrorToast('Perubahan terakhir belum tersimpan. Periksa koneksi lalu coba lagi.', {
                title: 'Gagal menyimpan',
            });
            return false;
        }
        navigate();
        return true;
    } finally {
        leavingFormStep.value = false;
        activeExitAction.value = null;
    }
}

// ── Navigasi ────────────────────────────────────────────────────
function goBackToEvent(): void {
    void afterFinalFlush('back', () => {
        const params: Record<string, string> = { step: 'event' };
        if (draftEvent.value?.id) params.draftId = String(draftEvent.value.id);
        router.get(routes.admin.events.create, params, { preserveState: false });
    });
}

function goToForms(): void {
    const api = eventFormRef.value as unknown as {
        validateRequired?: () => boolean;
        submitForm?: (publish: boolean) => void;
    } | null;

    if (!draftEvent.value) {
        if (api?.validateRequired && !api.validateRequired()) return;
        api?.submitForm?.(false);
        return;
    }

    if (api?.validateRequired && !api.validateRequired()) return;

    const eventId = draftEvent.value?.id;
    if (!eventId) return;
    void afterFinalFlush('next', () => {
        router.get(routes.admin.events.create, { step: 'forms', draftId: String(eventId) }, { preserveState: false });
    });
}

function clearDraftCache(): void {
    const id = draftEvent.value?.id;
    if (!id) return;
    removeStorage({ area: 'local', key: `dform:draft:form:${id}` });
}

// ── Selesai ─────────────────────────────────────────────────────
const finishing = ref(false);

async function finishWizard(): Promise<void> {
    const eventId = draftEvent.value?.id;
    if (!eventId || finishing.value) return;
    finishing.value = true;
    activeExitAction.value = 'finish';
    try {
        if (draftEvent.value?.status === 'published') {
            // Event published tanpa form published = form tak pernah tampil ke peserta.
            // `save('publish')` memvalidasi header lengkap dan memindahkan tab ke error.
            if (!(await builder.save('publish'))) return;
        } else {
            await builder.flush();
            if (autosaveStatus.value === 'error') {
                showErrorToast('Perubahan terakhir belum tersimpan. Periksa koneksi lalu coba lagi.', {
                    title: 'Gagal menyimpan',
                });
                return;
            }
        }
        clearDraftCache();
        router.visit(routes.admin.events.show(eventId));
    } finally {
        finishing.value = false;
        activeExitAction.value = null;
    }
}

function skipWizard(): void {
    const eventId = draftEvent.value?.id;
    if (!eventId) return;
    void afterFinalFlush('skip', () => {
        clearDraftCache();
        router.visit(routes.admin.events.show(eventId));
    });
}

// ── Batalkan ────────────────────────────────────────────────────
const showCancelModal = ref(false);
const cancelBusy = ref(false);

function confirmCancel(): void {
    const eventId = draftEvent.value?.id;
    if (!eventId || cancelBusy.value) return;
    cancelBusy.value = true;
    clearDraftCache();
    router.delete(destroyEvent({ event: eventId }).url, {
        onSuccess: () => {
            // BE redirect ke index — Inertia mengikuti; fallback bila URL belum berubah.
            if (page.url !== routes.admin.events.index) {
                router.visit(routes.admin.events.index);
            }
        },
        onError: (errors) => {
            handleInertiaFormErrors(errors, { title: 'Gagal membatalkan' });
        },
        onFinish: () => {
            cancelBusy.value = false;
            showCancelModal.value = false;
        },
    });
}

// ── Stepper header ──────────────────────────────────────────────
const steps = [
    { key: 'event', label: 'Detail acara' },
    { key: 'forms', label: 'Formulir pendaftaran' },
];
const currentIndex = computed(() => (step.value === 'forms' ? 1 : 0));

function requestPreview(): void {
    workspaceRef.value?.showPreview();
}
</script>

<template>
    <Head title="Buat acara" />

    <div class="flex min-h-0 flex-1 flex-col gap-5">
        <EventDashboardForm
            v-if="step === 'event'"
            ref="eventFormRef"
            :variant="draftEvent ? 'edit' : 'create'"
            :event="draftEvent ?? undefined"
            :options="options"
            :wizard-mode="true"
        >
            <template #header-leading>
                <div class="flex w-full min-w-0 flex-wrap items-center justify-between gap-3">
                    <EventWizardStepper :steps="steps" :active-index="currentIndex" />
                    <div class="flex shrink-0 items-center gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            class="border-destructive/30 text-destructive hover:bg-destructive/10"
                            @click="showCancelModal = true"
                        >
                            Batalkan
                        </Button>
                        <Button size="sm" class="shrink-0" @click="goToForms"> Lanjutkan </Button>
                    </div>
                </div>
            </template>
        </EventDashboardForm>

        <FormBuilderLayout
            v-else-if="step === 'forms' && draftEvent"
            v-model:closed-at="closedAt"
            v-model:visible-for="visibleFor"
            v-model:form-metadata="formMetadata"
            v-model:success-content="successContent"
            :active-tab="activeTab"
            :tabs="allowedTabs"
            :field-errors="fieldErrors"
            :autosave-status="autosaveStatus"
            :header-incomplete="headerIncomplete"
            :capabilities="capabilities"
            :processing="finishing || leavingFormStep"
            save-label="Selesai"
            :preview-disabled="builderEmpty"
            :can-undo="canUndo"
            :can-redo="canRedo"
            :visibility-options="FORM_VISIBILITY_OPTIONS"
            :share-enabled="shareEnabled"
            :share-loading="draftShare === null"
            @update:active-tab="selectTab"
            @retry-autosave="retryAutosave"
            @save="finishWizard"
            @preview="requestPreview"
            @undo="builder.undo"
            @redo="builder.redo"
            @purpose-change="builder.setPurpose"
            @share="isShareDialogOpen = true"
        >
            <template #header>
                <EventWizardStepper :steps="steps" :active-index="currentIndex" />
            </template>

            <template #actions>
                <Button variant="outline" size="sm" :disabled="leavingFormStep" @click="goBackToEvent">
                    <Loader2 v-if="activeExitAction === 'back'" class="size-4 animate-spin" aria-hidden="true" />
                    Kembali ke event
                </Button>
                <Button variant="outline" size="sm" :disabled="leavingFormStep" @click="skipWizard">
                    <Loader2 v-if="activeExitAction === 'skip'" class="size-4 animate-spin" aria-hidden="true" />
                    Lewati
                </Button>
                <Button
                    variant="outline"
                    size="sm"
                    class="border-destructive/30 text-destructive hover:bg-destructive/10"
                    :disabled="leavingFormStep"
                    @click="showCancelModal = true"
                >
                    Batalkan
                </Button>
            </template>

            <template #editor>
                <FormBuilderWorkspace
                    ref="workspaceRef"
                    v-model:form-title="formTitle"
                    v-model:form-description="formDescription"
                    v-model:closed-at="closedAt"
                    v-model:visible-for="visibleFor"
                    v-model:banner="banner"
                    v-model:form-fields="formFields"
                    v-model:form-metadata="formMetadata"
                    :image-upload-url="endpoints.imageUploadUrl ?? ''"
                    :processing="finishing || leavingFormStep"
                    :field-errors="fieldErrors"
                    :banner-preview-src="bannerPreviewSrc"
                    :referral-enabled="referralState.enabled"
                    :mobile-actions="false"
                    @save="finishWizard"
                    @open-settings="selectTab('settings')"
                />
            </template>

            <template #settings-extra>
                <FormSchedulePanel
                    v-if="formMetadata.purpose === 'd_kelas' || formMetadata.purpose === 'registration'"
                    :event-id="draftEvent.id"
                    :form-id="draftForm?.id ?? ''"
                    :sessions="sessionsState"
                    :toggleable="formMetadata.purpose === 'registration'"
                    :enabled="formMetadata.purpose === 'd_kelas' || formMetadata.meeting_schedule_enabled"
                    @update:enabled="(enabled: boolean) => (formMetadata.meeting_schedule_enabled = enabled)"
                />
            </template>

            <template #referral>
                <FormReferralSettingsCard
                    v-if="formMetadata.purpose === 'registration' || formMetadata.purpose === 'd_kelas'"
                    :referral="referralState"
                    :processing="referralCodes.processing.value"
                    :field-errors="referralCodes.fieldErrors.value"
                    :error-message="referralCodes.errorMessage.value"
                    @toggle-enabled="referralCodes.toggleEnabled"
                    @create="referralCodes.createCode"
                    @update="referralCodes.updateCode"
                    @remove="referralCodes.deleteCode"
                    @clear-errors="referralCodes.clearErrors"
                />
            </template>

            <template #mobile-leading>
                <Button
                    variant="outline"
                    :disabled="!shareEnabled"
                    class="border-border/80 bg-background h-11 text-sm font-medium shadow-sm"
                    aria-haspopup="dialog"
                    @click="isShareDialogOpen = true"
                >
                    Bagikan
                </Button>
            </template>

            <template #dialogs>
                <FormShareDialog
                    v-if="shareEnabled"
                    v-model:open="isShareDialogOpen"
                    :form-title="formTitle"
                    :actions="shareActions"
                />
            </template>
        </FormBuilderLayout>
    </div>

    <ConfirmationModal
        :open="showCancelModal"
        title="Batalkan pembuatan?"
        description="Event draf akan dihapus. Tindakan ini tidak dapat dibatalkan."
        confirm-text="Hapus draf"
        cancel-text="Batal"
        variant="destructive"
        :loading="cancelBusy"
        @confirm="confirmCancel"
        @cancel="showCancelModal = false"
        @update:open="
            (v) => {
                if (!v) showCancelModal = false;
            }
        "
    />
</template>
