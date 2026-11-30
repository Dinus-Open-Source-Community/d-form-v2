<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { requestFormDraft, resolveBuilderImageUploadUrl } from '@/adapters/http/forms';
import { FORM_BUILDER_COPY } from '@/constants/formBuilderCopy';
import { useToastNotifications } from '@/hooks/useToastNotifications';
import { useFormBuilderPage, type IFormBuilderEntrySnapshot } from '@/hooks/useFormBuilderPage';
import { useFormShareActions } from '@/hooks/useFormShareActions';
import type { IFormSharePayload } from '@/types/formShare';
import type { IReferralPayload } from '@/types/referral';
import type { IFormSession } from '@/types/form';
import { useFormReferralCodes } from '@/hooks/useFormReferralCodes';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import FormBuilderLayout from '@/layouts/FormBuilderLayout.vue';
import { FORM_VISIBILITY_OPTIONS } from '@/components/modules/builder/formBuilderPalette';
import FormBuilderWorkspace from '@/components/modules/builder/FormBuilderWorkspace.vue';
import FormShareDialog from '@/components/modules/dashboard/FormShareDialog.vue';
import FormReferralSettingsCard from '@/components/modules/builder/FormReferralSettingsCard.vue';
import FormSchedulePanel from '@/components/modules/builder/FormSchedulePanel.vue';
import { Button } from '@/components/ui/button';
import type { IFormBuilderCapabilities, IFormBuilderEndpoints } from '@/types/form-builder';
import type { IFormSiblingOption, TFormPurpose } from '@/types/form';
import { routes } from '@/lib/routes';
import { setTopbar } from '@/hooks/useDashboardTopbar';
import { update as updateForm } from '@/actions/App/Http/Controllers/Dashboard/Events/Forms/FormController';
import { __invoke as postFields } from '@/actions/App/Http/Controllers/Dashboard/Events/Forms/FieldOperationController';

defineOptions({ layout: DashboardLayout });

const props = defineProps<{
    event: { id: string; title: string };
    siblingForms?: IFormSiblingOption[];
    /** Sudah divalidasi server; query string tidak dipercaya di klien. */
    initialPurpose?: TFormPurpose;
    initialMode?: 'single' | 'team' | 'bundle';
    referral?: IReferralPayload;
    sessions?: IFormSession[];
}>();

const { showErrorToast, showValidationErrorToast } = useToastNotifications();

const capabilities: IFormBuilderCapabilities = {
    answers: false,
    publish: true,
    share: true,
    schedule: true,
    referral: true,
    history: true,
    draftBootstrap: true,
};

/** Ref workspace: aksi Pratinjau hidup di layout, dialog preview dimiliki workspace. */
const workspaceRef = ref<InstanceType<typeof FormBuilderWorkspace> | null>(null);

const draftFormId = ref<string | null>(null);
const draftShare = ref<IFormSharePayload | null>(null);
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

watch(draftShare, (payload): void => {
    if (payload !== null) shareActions.payload.value = payload;
});

const shareEnabled = computed<boolean>(() => draftShare.value !== null);

const referralState = ref<IReferralPayload>(props.referral ?? { enabled: false, codes: [], usage_url: '' });
const sessionsState = ref<IFormSession[]>(props.sessions ?? []);

watch(
    () => props.referral,
    (payload): void => {
        if (payload !== undefined) referralState.value = payload;
    }
);
watch(
    () => props.sessions,
    (sessions): void => {
        if (sessions !== undefined) sessionsState.value = sessions;
    }
);

const referralCodes = useFormReferralCodes({
    eventId: props.event.id,
    formId: () => draftFormId.value ?? '',
    payload: () => referralState.value,
    currentPath: () => '',
    reloadKeys: ['referral'],
});

/** Endpoint builder; `null` sampai draf membawa form id. */
const endpoints = computed<IFormBuilderEndpoints>(() => {
    const formId = draftFormId.value;
    if (formId === null) return { fieldsUrl: null, settingsUrl: null, imageUploadUrl: null };

    return {
        fieldsUrl: postFields({ event: props.event.id, form: formId }).url,
        settingsUrl: updateForm({ event: props.event.id, form: formId }).url,
        imageUploadUrl: resolveBuilderImageUploadUrl(props.event.id, formId),
    };
});

/**
 * Buat atau ambil draf milik user untuk event ini. Endpoint idempoten dan mengembalikan
 * snapshot lengkap, jadi reload melanjutkan isi draf. `null` berarti draf gagal dimuat
 * (mis. jaringan); retry memanggil fungsi ini lagi.
 */
async function loadDraftEntry(): Promise<IFormBuilderEntrySnapshot | null> {
    try {
        const draft = await requestFormDraft(routes.admin.events.forms.draft(props.event.id), {
            purpose: props.initialPurpose ?? 'registration',
            mode: props.initialMode ?? 'single',
        });

        draftFormId.value = draft.formId;
        draftShare.value = draft.formShare;

        return { formId: draft.formId, form: draft.form, fields: draft.fields, editUrl: draft.editUrl };
    } catch {
        showErrorToast(FORM_BUILDER_COPY.draftUnavailableMessage, { title: 'Autosave tidak aktif' });

        return null;
    }
}

const builder = useFormBuilderPage({
    mode: 'create',
    capabilities,
    endpoints,
    isDraft: true,
    loadEntry: loadDraftEntry,
    duCoursesUrl: routes.admin.duCourses.index,
    onError: (message, validationErrors) => {
        if (validationErrors !== undefined) {
            showValidationErrorToast(validationErrors, { title: 'Gagal menyimpan form' });
            return;
        }

        showErrorToast(message);
    },
});

const {
    activeTab,
    allowedTabs,
    selectTab,
    fieldErrors,
    builderEmpty,
    bannerPreviewSrc,
    autosaveStatus,
    canUndo,
    canRedo,
    headerIncomplete,
} = builder;
const { formTitle, formDescription, successContent, closedAt, visibleFor, banner, formFields, formMetadata } =
    builder.models;
const isSaving = builder.isSaving;

// Prefill tujuan/mode dari server agar metadata lokal sudah benar sebelum draf termuat.
builder.models.formMetadata.value = {
    ...formMetadata.value,
    purpose: props.initialPurpose ?? 'registration',
    registration_mode: props.initialMode ?? 'single',
};

function submitBuilder(): void {
    void builder.save('save');
}

function requestPreview(): void {
    workspaceRef.value?.showPreview();
}

function retryAutosave(): void {
    void builder.retryAutosave();
}

onMounted(() => {
    // Topbar builder: judul + konteks acara, tanpa strip breadcrumb (konsisten dengan tab).
    setTopbar({
        title: 'Buat form',
        subtitle: props.event.title,
        segmentLabels: { [props.event.id]: props.event.title },
    });
    // Siapkan draf sekali di awal supaya autosave punya form id sejak edit pertama.
    void builder.ensureEntry().then((snapshot): void => {
        if (snapshot === null) return;
        if (props.referral !== undefined && props.sessions !== undefined) return;

        router.reload({ only: ['referral', 'sessions'] });
    });
});
</script>

<template>
    <Head title="Buat form" />

    <FormBuilderLayout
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
        :processing="isSaving"
        :save-label="FORM_BUILDER_COPY.actions.createPrimary"
        :preview-disabled="builderEmpty"
        :can-undo="canUndo"
        :can-redo="canRedo"
        :visibility-options="FORM_VISIBILITY_OPTIONS"
        :sibling-forms="siblingForms ?? []"
        :share-enabled="shareEnabled"
        :share-loading="draftShare === null"
        @update:active-tab="selectTab"
        @retry-autosave="retryAutosave"
        @save="submitBuilder"
        @preview="requestPreview"
        @undo="builder.undo"
        @redo="builder.redo"
        @purpose-change="builder.setPurpose"
        @share="isShareDialogOpen = true"
    >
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
                :processing="isSaving"
                :field-errors="fieldErrors"
                :image-upload-url="endpoints.imageUploadUrl ?? ''"
                :banner-preview-src="bannerPreviewSrc"
                :referral-enabled="referralState.enabled"
                :mobile-actions="false"
                @save="submitBuilder"
                @open-settings="selectTab('settings')"
            />
        </template>

        <template #settings-extra>
            <FormSchedulePanel
                v-if="formMetadata.purpose === 'd_kelas' || formMetadata.purpose === 'registration'"
                :event-id="event.id"
                :form-id="draftFormId ?? ''"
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
                {{ FORM_BUILDER_COPY.actions.share }}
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
</template>
