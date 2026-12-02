<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { resolveBuilderImageUploadUrl } from '@/adapters/http/forms';
import { currentOrigin } from '@/adapters/browser/navigation';
import { FORM_BUILDER_COPY } from '@/constants/formBuilderCopy';
import { useToastNotifications } from '@/hooks/useToastNotifications';
import { useFormBuilderPage, type IFormBuilderEntrySnapshot } from '@/hooks/useFormBuilderPage';
import { useFormReferralCodes } from '@/hooks/useFormReferralCodes';
import { useFormShareActions } from '@/hooks/useFormShareActions';
import { setTopbar } from '@/hooks/useDashboardTopbar';
import { routes } from '@/lib/routes';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import FormBuilderLayout from '@/layouts/FormBuilderLayout.vue';
import FormBuilderWorkspace from '@/components/modules/builder/FormBuilderWorkspace.vue';
import FormReferralSettingsCard from '@/components/modules/builder/FormReferralSettingsCard.vue';
import FormSchedulePanel from '@/components/modules/builder/FormSchedulePanel.vue';
import { FORM_VISIBILITY_OPTIONS } from '@/components/modules/builder/formBuilderPalette';
import { Button } from '@/components/ui/button';
import type { IBackendField } from '@/components/modules/builder/fieldMapping';
import FormAnswersPanel from '@/components/modules/dashboard/FormAnswersPanel.vue';
import FormShareDialog from '@/components/modules/dashboard/FormShareDialog.vue';
import type { IFormBuilderCapabilities, IFormBuilderEndpoints } from '@/types/form-builder';
import type { IFormSession, IFormSiblingOption } from '@/types/form';
import type { IDuCourseOption } from '@/types/du';
import type { IFormSharePayload } from '@/types/formShare';
import type { IFormSubmissionQuery, ISubmissionsPagination } from '@/types/formSubmissions';
import type { IReferralPayload } from '@/types/referral';

defineOptions({ layout: DashboardLayout });

/** Props jawaban hanya ada setelah tab Jawaban diminta (`?tab=jawaban`). */
const ANSWERS_RELOAD_PROPS = [
    'submissions',
    'submissionsCount',
    'submissionsPagination',
    'selectableSubmissionIds',
    'bulkSelectableTotal',
    'bulkSelectableLimit',
    'hasSubmissions',
] as const;

const props = defineProps<{
    event: { id: string; title: string };
    form: IForm;
    formShare: IFormSharePayload;
    fields: IBackendField[];
    siblingForms?: IFormSiblingOption[];
    saveFieldsUrl: string;
    updateFormUrl: string;
    submissions?: IFormSubmission[];
    submissionsCount?: number;
    submissionsPagination?: ISubmissionsPagination;
    sessions?: IFormSession[];
    hasSubmissions?: boolean;
    selectableSubmissionIds?: string[];
    bulkSelectableTotal?: number;
    bulkSelectableLimit?: number;
    referral: IReferralPayload;
    /** Filter aktif tab Jawaban dari query string. */
    query: IFormSubmissionQuery;
    /** URL unduhan jawaban dari backend; `csv` per field, `zip` per pengirim beserta berkas. */
    exportUrls: { csv: string; zip: string };
    /** Katalog course DU aktif untuk drawer jawaban; kosong untuk form tanpa integrasi DU. */
    duCatalog?: IDuCourseOption[];
}>();

const capabilities: IFormBuilderCapabilities = {
    answers: true,
    publish: true,
    share: true,
    schedule: true,
    referral: true,
    history: true,
    draftBootstrap: false,
};

const page = usePage();
const { showErrorToast, showValidationErrorToast } = useToastNotifications();

/** Snapshot server untuk hidrasi controller; tidak ada hidrasi manual di halaman. */
const initialSnapshot: IFormBuilderEntrySnapshot = {
    formId: props.form.id,
    form: {
        title: props.form.title,
        description: props.form.description,
        success_content: props.form.success_content,
        closed_at: props.form.closed_at,
        visible_for: props.form.visible_for,
        banner_url: props.form.banner_url,
        banner_caption: props.form.banner_caption,
        metadata: props.form.metadata,
    },
    fields: props.fields,
};

/** Endpoint builder halaman edit; form sudah ada sehingga selalu tersedia. */
const endpoints = computed<IFormBuilderEndpoints>(() => ({
    fieldsUrl: props.saveFieldsUrl,
    settingsUrl: props.updateFormUrl,
    imageUploadUrl: resolveBuilderImageUploadUrl(props.event.id, props.form.id),
}));

/** Muat jawaban sekali saat tab pertama dibuka; deep-link sudah membawa payload dari server. */
function loadAnswers(): void {
    if (props.submissions !== undefined) return;

    router.reload({ only: [...ANSWERS_RELOAD_PROPS] });
}

const builder = useFormBuilderPage({
    mode: 'edit',
    capabilities,
    endpoints,
    isDraft: props.form.status === 'draft',
    initialSnapshot,
    duCoursesUrl: routes.admin.duCourses.index,
    onAnswersRequested: loadAnswers,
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
    headerIncomplete,
    canUndo,
    canRedo,
} = builder;
const { formTitle, formDescription, successContent, closedAt, visibleFor, banner, formFields, formMetadata } =
    builder.models;
const isSaving = builder.isSaving;
const formStatus = builder.formStatus;

/** Ref workspace: aksi Pratinjau hidup di layout, dialog preview dimiliki workspace. */
const workspaceRef = ref<InstanceType<typeof FormBuilderWorkspace> | null>(null);

const formSessions = computed<IFormSession[]>(() => props.sessions ?? props.form.sessions ?? []);
const hasSubmissions = computed<boolean>(
    () => props.hasSubmissions ?? props.form.hasSubmissions ?? (props.submissionsCount ?? 0) > 0
);

const referralPayload = computed<IReferralPayload>(() => props.referral);
const referralEnabled = computed<boolean>(() => referralPayload.value.enabled);
const referralCodes = useFormReferralCodes({
    eventId: props.event.id,
    formId: props.form.id,
    payload: () => referralPayload.value,
    currentPath: () => new URL(page.url, currentOrigin()).pathname,
});
const referralProcessing = referralCodes.processing;
const referralFieldErrors = referralCodes.fieldErrors;
const referralErrorMessage = referralCodes.errorMessage;

const isShareDialogOpen = ref(false);
const formShareActions = useFormShareActions(props.formShare);

/** Share payload server berubah setelah publish/unpublish; sinkronkan ke aksi dialog. */
watch(
    () => props.formShare.can_share_participant,
    (canShareParticipant: boolean): void => {
        formShareActions.payload.value = {
            ...formShareActions.payload.value,
            can_share_participant: canShareParticipant,
        };
    }
);

const statusLabel = computed<string>(() =>
    formStatus.value === 'draft' ? FORM_BUILDER_COPY.actions.publish : FORM_BUILDER_COPY.actions.unpublish
);

/** Toggle jadwal pertemuan hanya menulis metadata; simpan form yang mempersistensikannya. */
function setMeetingScheduleEnabled(enabled: boolean): void {
    formMetadata.value.meeting_schedule_enabled = enabled;
}

function submitBuilder(): void {
    void builder.save('save');
}

function requestPreview(): void {
    workspaceRef.value?.showPreview();
}

function retryAutosave(): void {
    void builder.retryAutosave();
}

/** Status mempertahankan simpan parsial: publish mengirim state, unpublish hanya status. */
async function submitStatus(): Promise<void> {
    const saved = await builder.save(formStatus.value === 'draft' ? 'publish' : 'unpublish');
    if (!saved) return;

    // Payload share bergantung status terbit; segarkan tanpa memuat ulang seluruh halaman.
    router.reload({ only: ['formShare'] });
}

onMounted(() => {
    // Topbar builder: judul form + konteks acara, tanpa strip breadcrumb.
    setTopbar({
        title: props.form.title || 'Form tanpa judul',
        subtitle: props.event.title,
        segmentLabels: {
            [props.event.id]: props.event.title,
            [props.form.id]: props.form.title || 'Form tanpa judul',
        },
    });
    void builder.ensureEntry();
});
</script>

<template>
    <Head :title="form.title" />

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
        :save-label="FORM_BUILDER_COPY.actions.save"
        :status-label="statusLabel"
        :share-enabled="capabilities.share"
        :preview-disabled="builderEmpty"
        :can-undo="canUndo"
        :can-redo="canRedo"
        :visibility-options="FORM_VISIBILITY_OPTIONS"
        :sibling-forms="siblingForms ?? []"
        @update:active-tab="selectTab"
        @retry-autosave="retryAutosave"
        @save="submitBuilder"
        @preview="requestPreview"
        @status="submitStatus"
        @share="isShareDialogOpen = true"
        @undo="builder.undo"
        @redo="builder.redo"
        @purpose-change="builder.setPurpose"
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
                :image-upload-url="endpoints.imageUploadUrl ?? ''"
                :referral-enabled="referralEnabled"
                :processing="isSaving"
                :field-errors="fieldErrors"
                :banner-preview-src="bannerPreviewSrc"
                :mobile-actions="false"
                @save="submitBuilder"
                @open-settings="selectTab('settings')"
            />
        </template>

        <template #settings-extra>
            <FormSchedulePanel
                v-if="formMetadata.purpose === 'd_kelas' || formMetadata.purpose === 'registration'"
                :event-id="event.id"
                :form-id="form.id"
                :sessions="formSessions"
                :toggleable="formMetadata.purpose === 'registration'"
                :enabled="formMetadata.purpose === 'd_kelas' || formMetadata.meeting_schedule_enabled"
                @update:enabled="setMeetingScheduleEnabled"
            />
        </template>

        <template #referral>
            <FormReferralSettingsCard
                v-if="formMetadata.purpose === 'registration' || formMetadata.purpose === 'd_kelas'"
                :referral="referralPayload"
                :processing="referralProcessing"
                :field-errors="referralFieldErrors"
                :error-message="referralErrorMessage"
                @toggle-enabled="referralCodes.toggleEnabled"
                @create="referralCodes.createCode"
                @update="referralCodes.updateCode"
                @remove="referralCodes.deleteCode"
                @clear-errors="referralCodes.clearErrors"
            />
        </template>

        <template #answers>
            <FormAnswersPanel
                :submissions="submissions"
                :submissions-count="submissionsCount"
                :submissions-pagination="submissionsPagination"
                :fields="fields"
                :referral-enabled="referralEnabled"
                :query="query"
                :selectable-submission-ids="selectableSubmissionIds"
                :bulk-selectable-total="bulkSelectableTotal"
                :bulk-selectable-limit="bulkSelectableLimit"
                :export-urls="exportUrls"
                :event-id="event.id"
                :form-id="form.id"
                :purpose="formMetadata.purpose"
                :has-submissions="hasSubmissions"
                :du-catalog="duCatalog"
                :invitation-status-visible="formMetadata.registration_mode === 'team'"
            />
        </template>

        <template #mobile-leading>
            <div class="grid grid-cols-2 gap-2">
                <Button
                    variant="outline"
                    class="border-border/80 bg-background h-11 min-w-0 gap-1.5 px-3 text-sm font-medium whitespace-nowrap shadow-sm"
                    aria-haspopup="dialog"
                    @click="isShareDialogOpen = true"
                >
                    {{ FORM_BUILDER_COPY.actions.share }}
                </Button>
                <Button
                    variant="outline"
                    class="border-border/80 bg-background h-11 min-w-0 px-3 text-sm font-medium whitespace-nowrap shadow-sm"
                    :disabled="isSaving"
                    :aria-label="statusLabel"
                    @click="submitStatus"
                >
                    {{ statusLabel }}
                </Button>
            </div>
        </template>

        <template #dialogs>
            <FormShareDialog v-model:open="isShareDialogOpen" :form-title="formTitle" :actions="formShareActions" />
        </template>
    </FormBuilderLayout>
</template>
