<script setup lang="ts">
import { Eye, Redo2, Share2, Undo2 } from 'lucide-vue-next';
import { Button } from '@/components/ui/button';
import { FORM_BUILDER_COPY } from '@/constants/formBuilderCopy';

/**
 * Cluster aksi builder untuk desktop. Tombol muncul sesuai capability halaman;
 * aksi mobile ada di bar bawah layout, bukan di komponen ini.
 */
const props = withDefaults(
    defineProps<{
        processing: boolean;
        previewDisabled: boolean;
        canUndo: boolean;
        canRedo: boolean;
        /** Label tombol status (`Terbitkan`/`Jadikan draf`); kosong = tombol disembunyikan. */
        statusLabel: string;
        shareEnabled: boolean;
        shareLoading: boolean;
        saveLabel: string;
        /** `false` di tab Jawaban: undo, pratinjau, dan simpan disembunyikan; share/status tetap. */
        editorActions?: boolean;
    }>(),
    { editorActions: true }
);

defineEmits<{
    preview: [];
    save: [];
    status: [];
    share: [];
    undo: [];
    redo: [];
}>();
</script>

<template>
    <div class="hidden items-center gap-2 sm:flex">
        <template v-if="props.editorActions">
            <Button
                type="button"
                variant="outline"
                size="sm"
                class="size-9 shrink-0 px-0"
                :disabled="!props.canUndo || props.processing"
                :aria-label="FORM_BUILDER_COPY.actions.undo"
                @click="$emit('undo')"
            >
                <Undo2 class="size-4" aria-hidden="true" />
            </Button>
            <Button
                type="button"
                variant="outline"
                size="sm"
                class="size-9 shrink-0 px-0"
                :disabled="!props.canRedo || props.processing"
                :aria-label="FORM_BUILDER_COPY.actions.redo"
                @click="$emit('redo')"
            >
                <Redo2 class="size-4" aria-hidden="true" />
            </Button>
        </template>
        <Button
            v-if="props.shareEnabled || props.shareLoading"
            type="button"
            variant="outline"
            size="sm"
            class="px-2.5 text-xs font-medium sm:px-3 sm:text-sm"
            :disabled="props.shareLoading || !props.shareEnabled"
            aria-haspopup="dialog"
            @click="$emit('share')"
        >
            <Share2 class="mr-1.5 size-4" aria-hidden="true" />
            {{ FORM_BUILDER_COPY.actions.share }}
        </Button>
        <Button
            v-if="props.statusLabel !== ''"
            type="button"
            variant="outline"
            size="sm"
            class="px-2.5 text-xs font-medium sm:px-3 sm:text-sm"
            :disabled="props.processing"
            @click="$emit('status')"
        >
            {{ props.statusLabel }}
        </Button>
        <template v-if="props.editorActions">
            <Button
                type="button"
                variant="outline"
                size="sm"
                class="border-border/80 bg-background/90 px-3 text-sm font-medium shadow-sm"
                :disabled="props.previewDisabled || props.processing"
                aria-label="Pratinjau formulir"
                @click="$emit('preview')"
            >
                <Eye class="size-4 shrink-0" aria-hidden="true" />
                <span>{{ FORM_BUILDER_COPY.actions.preview }}</span>
            </Button>
            <Button
                type="button"
                size="sm"
                class="px-3 text-sm font-medium shadow-sm sm:px-4"
                :disabled="props.processing"
                @click="$emit('save')"
            >
                {{ props.saveLabel }}
            </Button>
        </template>
    </div>
</template>
