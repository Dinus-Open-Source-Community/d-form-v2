<script setup lang="ts">
import { computed, type Component } from 'vue';
import { ListChecks, PenLine, Settings } from 'lucide-vue-next';
import { Button } from '@/components/ui/button';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { FORM_BUILDER_COPY } from '@/constants/formBuilderCopy';
import FormBuilderAutosaveStatus from '@/components/modules/builder/FormBuilderAutosaveStatus.vue';
import FormBuilderPageActions from '@/components/modules/builder/FormBuilderPageActions.vue';
import FormBuilderSettingsPane from '@/components/modules/builder/FormBuilderSettingsPane.vue';
import type { TAutosaveStatus } from '@/hooks/useAutosaveSync';
import type { IFormBuilderCapabilities, TFormBuilderFieldErrors, TFormBuilderTabKey } from '@/types/form-builder';
import type { IFormRegistrationMetadata, IFormSiblingOption, TFormPurpose } from '@/types/form';

/**
 * Shell form builder untuk create, edit, dan wizard: posisi tab, indikator autosave,
 * cluster aksi, wrapper settings, dan bar aksi mobile. Layout hanya komposisi; state
 * domain tetap di controller halaman (`useFormBuilderPage`).
 */
const activeTab = defineModel<TFormBuilderTabKey>('activeTab', { required: true });
const closedAt = defineModel<string>('closedAt', { required: true });
const visibleFor = defineModel<string[]>('visibleFor', { required: true });
const formMetadata = defineModel<IFormRegistrationMetadata>('formMetadata', { required: true });
const successContent = defineModel<string>('successContent', { required: true });

const props = withDefaults(
    defineProps<{
        tabs: readonly TFormBuilderTabKey[];
        /** Prefix id input settings; selalu `builder` untuk ketiga entry. */
        idPrefix?: string;
        fieldErrors?: TFormBuilderFieldErrors;
        autosaveStatus: TAutosaveStatus;
        headerIncomplete?: boolean;
        capabilities: IFormBuilderCapabilities;
        processing?: boolean;
        saveLabel: string;
        /** Label tombol status; kosong = tombol status tidak dirender. */
        statusLabel?: string;
        shareEnabled?: boolean;
        shareLoading?: boolean;
        previewDisabled?: boolean;
        canUndo?: boolean;
        canRedo?: boolean;
        visibilityOptions: readonly { value: string; label: string }[];
        siblingForms?: IFormSiblingOption[];
    }>(),
    {
        idPrefix: 'builder',
        fieldErrors: () => ({}),
        headerIncomplete: false,
        processing: false,
        statusLabel: '',
        shareEnabled: false,
        shareLoading: false,
        previewDisabled: false,
        canUndo: false,
        canRedo: false,
        siblingForms: () => [],
    }
);

defineEmits<{
    retryAutosave: [];
    save: [];
    preview: [];
    status: [];
    share: [];
    undo: [];
    redo: [];
    purposeChange: [purpose: TFormPurpose];
}>();

const TAB_META: Record<TFormBuilderTabKey, { label: string; icon: Component }> = {
    editor: { label: FORM_BUILDER_COPY.tabs.editor, icon: PenLine },
    jawaban: { label: FORM_BUILDER_COPY.tabs.answers, icon: ListChecks },
    settings: { label: FORM_BUILDER_COPY.tabs.settings, icon: Settings },
};

const hasAnswersTab = computed<boolean>(() => props.tabs.includes('jawaban'));
const undoEnabled = computed<boolean>(() => props.capabilities.history && props.canUndo);
const redoEnabled = computed<boolean>(() => props.capabilities.history && props.canRedo);

/** Guard nilai tab dari komponen Tabs sebelum menulis model. */
function onTabChange(value: string | number): void {
    if (value !== 'editor' && value !== 'jawaban' && value !== 'settings') return;
    if (!props.tabs.includes(value)) return;

    activeTab.value = value;
}
</script>

<template>
    <Tabs
        :model-value="activeTab"
        data-testid="builder-shell"
        class="flex h-full min-h-0 w-full min-w-0 flex-1 flex-col gap-4"
        :unmount-on-hide="false"
        aria-label="Konten form"
        @update:model-value="onTabChange"
    >
        <div
            v-if="$slots.header"
            data-testid="builder-header"
            class="flex min-w-0 flex-wrap items-center justify-between gap-3"
        >
            <slot name="header" />
        </div>

        <div class="border-border/60 flex flex-wrap items-center justify-between gap-3 border-b pb-3">
            <div data-testid="builder-tabs-group" class="flex min-w-0 flex-wrap items-center gap-3">
                <TabsList class="bg-muted/40 h-auto min-h-10 flex-wrap gap-1 rounded-xl p-1">
                    <TabsTrigger
                        v-for="tab in props.tabs"
                        :key="tab"
                        :value="tab"
                        class="data-[state=active]:bg-card gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium data-[state=active]:shadow-sm"
                    >
                        <component :is="TAB_META[tab].icon" class="size-4 shrink-0" aria-hidden="true" />
                        {{ TAB_META[tab].label }}
                    </TabsTrigger>
                </TabsList>
                <FormBuilderAutosaveStatus
                    :status="props.autosaveStatus"
                    :header-incomplete="props.headerIncomplete"
                    @retry="$emit('retryAutosave')"
                />
            </div>

            <div class="ml-auto flex shrink-0 items-center gap-2">
                <slot name="actions" />
                <FormBuilderPageActions
                    :processing="props.processing"
                    :preview-disabled="props.previewDisabled"
                    :can-undo="undoEnabled"
                    :can-redo="redoEnabled"
                    :status-label="props.statusLabel"
                    :share-enabled="props.shareEnabled"
                    :share-loading="props.shareLoading"
                    :save-label="props.saveLabel"
                    :editor-actions="activeTab !== 'jawaban'"
                    @preview="$emit('preview')"
                    @save="$emit('save')"
                    @status="$emit('status')"
                    @share="$emit('share')"
                    @undo="$emit('undo')"
                    @redo="$emit('redo')"
                />
            </div>
        </div>

        <TabsContent value="editor" class="mt-0 min-h-0 flex-1">
            <slot name="editor" />
        </TabsContent>

        <TabsContent v-if="hasAnswersTab" value="jawaban" class="mt-0 flex min-h-0 flex-1 flex-col overflow-hidden">
            <slot name="answers" />
        </TabsContent>

        <TabsContent value="settings" class="mt-0 min-h-0 flex-1 overflow-y-auto">
            <div class="mx-auto w-full max-w-2xl">
                <FormBuilderSettingsPane
                    v-model:closed-at="closedAt"
                    v-model:visible-for="visibleFor"
                    v-model:form-metadata="formMetadata"
                    v-model:success-content="successContent"
                    :id-prefix="props.idPrefix"
                    :field-errors="props.fieldErrors"
                    :visibility-options="props.visibilityOptions"
                    :sibling-forms="props.siblingForms"
                    @purpose-change="$emit('purposeChange', $event)"
                >
                    <template #schedule><slot name="settings-extra" /></template>
                    <template #referral><slot name="referral" /></template>
                </FormBuilderSettingsPane>
            </div>
        </TabsContent>

        <div
            v-if="activeTab !== 'jawaban' || $slots['mobile-leading']"
            class="border-border/60 mt-auto flex shrink-0 flex-col gap-2 border-t pt-3 sm:hidden"
        >
            <slot name="mobile-leading" />
            <div v-if="activeTab !== 'jawaban'" class="grid grid-cols-2 gap-2">
                <Button
                    type="button"
                    variant="outline"
                    class="border-border/80 bg-background h-11 text-sm font-medium shadow-sm"
                    :disabled="props.previewDisabled || props.processing"
                    aria-label="Pratinjau formulir"
                    @click="$emit('preview')"
                >
                    {{ FORM_BUILDER_COPY.actions.preview }}
                </Button>
                <Button
                    type="button"
                    class="h-11 text-sm font-medium shadow-sm"
                    :disabled="props.processing"
                    @click="$emit('save')"
                >
                    {{ props.saveLabel }}
                </Button>
            </div>
        </div>

        <slot name="dialogs" />
    </Tabs>
</template>
