<script setup lang="ts">
import FormSettingsPanel from './FormSettingsPanel.vue';
import { toggleVisibilitySelection } from '@/lib/formVisibility';
import type { TFormBuilderFieldErrors } from '@/types/form-builder';
import type { IFormRegistrationMetadata, IFormSiblingOption, TFormPurpose } from '@/types/form';

/**
 * Pane pengaturan builder: satu wrapper panel settings untuk create, edit, dan wizard,
 * dengan slot fitur yang hanya dimiliki sebagian entry (`schedule`, `referral`).
 */
const closedAt = defineModel<string>('closedAt', { required: true });
const visibleFor = defineModel<string[]>('visibleFor', { required: true });
const formMetadata = defineModel<IFormRegistrationMetadata>('formMetadata', { required: true });
const successContent = defineModel<string>('successContent', { required: true });

const props = withDefaults(
    defineProps<{
        idPrefix: string;
        fieldErrors?: TFormBuilderFieldErrors;
        visibilityOptions: readonly { value: string; label: string }[];
        siblingForms?: IFormSiblingOption[];
    }>(),
    {
        fieldErrors: () => ({}),
        siblingForms: () => [],
    }
);

defineEmits<{
    purposeChange: [purpose: TFormPurpose];
}>();

/** Panel pengaturan hanya punya model `visibleFor`; toggle memakai helper bersama. */
function toggleVisibility(value: string, checked: boolean): void {
    visibleFor.value = toggleVisibilitySelection(visibleFor.value, value, checked);
}
</script>

<template>
    <div class="space-y-4">
        <FormSettingsPanel
            v-model:closed-at="closedAt"
            v-model:visible-for="visibleFor"
            v-model:form-metadata="formMetadata"
            v-model:success-content="successContent"
            :id-prefix="props.idPrefix"
            :field-errors="props.fieldErrors"
            :visibility-options="props.visibilityOptions"
            :sibling-forms="props.siblingForms"
            @toggle-visibility="toggleVisibility"
            @purpose-change="$emit('purposeChange', $event)"
        />
        <slot name="schedule" />
        <slot name="referral" />
    </div>
</template>
