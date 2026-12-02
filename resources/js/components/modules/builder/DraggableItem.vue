<script setup lang="ts">
import { ref } from 'vue';
import type { TIconComponent } from '@/types/icons';
import type { TFormBuilderPaletteFormat, TFormBuilderPalettePreset } from '@/types/form-builder';
import { GripVertical } from 'lucide-vue-next';

const props = withDefaults(
    defineProps<{
        type: string;
        label: string;
        icon?: TIconComponent;
        description?: string;
        format?: TFormBuilderPaletteFormat;
        preset?: TFormBuilderPalettePreset;
    }>(),
    { description: '' }
);

const isDragging = ref(false);

/** Emit dipakai pemilik kanvas untuk memulai/mengakhiri sesi drag; tidak ada state global di sini. */
const emit = defineEmits<{
    dragStart: [e: DragEvent];
    dragEnd: [];
}>();

const onDragStart = (event: DragEvent) => {
    if (!event.dataTransfer || !(event.target instanceof Element)) return;

    event.dataTransfer.effectAllowed = 'copy';
    event.dataTransfer.setData(
        'application/json',
        JSON.stringify({
            type: props.type,
            label: props.label,
            isNew: true,
            ...(props.format === undefined ? {} : { format: props.format }),
            ...(props.preset === undefined ? {} : { preset: props.preset }),
        })
    );
    event.dataTransfer.setDragImage(event.target, event.target.clientWidth / 2, 20);
    isDragging.value = true;
    emit('dragStart', event);
};

const onDragEnd = () => {
    isDragging.value = false;
    emit('dragEnd');
};
</script>

<template>
    <div
        class="group bg-card relative flex cursor-grab items-center gap-3 rounded-xl border px-3 py-2.5 shadow-xs transition-[border-color,background-color,box-shadow,opacity] duration-200 ease-[cubic-bezier(0.22,1,0.36,1)] select-none active:cursor-grabbing"
        :class="
            isDragging
                ? 'border-primary/60 bg-primary/10 ring-primary/25 opacity-80 shadow-md ring-2'
                : 'border-border hover:border-primary/35 hover:bg-accent'
        "
        draggable="true"
        @dragstart="onDragStart"
        @dragend="onDragEnd"
    >
        <GripVertical
            class="text-muted-foreground/50 group-hover:text-primary size-4 shrink-0 transition-colors"
            aria-hidden="true"
        />
        <div class="min-w-0 flex-1">
            <p class="text-foreground truncate text-sm font-medium">{{ label }}</p>
            <p v-if="description" class="text-muted-foreground mt-0.5 truncate text-xs leading-snug">
                {{ description }}
            </p>
        </div>
        <span
            class="text-primary max-w-[6.5rem] truncate text-[10px] font-semibold opacity-0 transition-opacity duration-200 group-hover:opacity-100"
        >
            → kanvas
        </span>
    </div>
</template>
