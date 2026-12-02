<script setup lang="ts">
import { AutosaveStatus } from '@/components/ui/autosave-status';
import { FORM_BUILDER_COPY } from '@/constants/formBuilderCopy';
import type { TAutosaveStatus } from '@/hooks/useAutosaveSync';

/**
 * Indikator autosave builder: satu tempat untuk status, kegagalan, dan header published
 * yang belum lengkap. Published dengan header tidak lengkap tidak pernah tampil `saved`.
 */
const props = defineProps<{
    status: TAutosaveStatus;
    headerIncomplete: boolean;
}>();

defineEmits<{ retry: [] }>();
</script>

<template>
    <span v-if="props.headerIncomplete" data-testid="autosave-incomplete" class="text-destructive text-xs">
        {{ FORM_BUILDER_COPY.autosave.incompleteHeader }}
    </span>
    <AutosaveStatus v-else :status="props.status" variant="inline" @retry="$emit('retry')" />
</template>
