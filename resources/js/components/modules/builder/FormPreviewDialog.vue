<script setup lang="ts">
import { computed } from 'vue';
import { X, Send } from 'lucide-vue-next';
import { normalizePublicStorageUrl } from '@/lib/publicStorageUrl';
import FieldRenderer from '@/components/modules/builder/FieldRenderer.vue';
import { Button } from '@/components/ui/button';
import type { IBuilderField } from '@/types/form-builder';

const props = defineProps<{
    open: boolean;
    title?: string;
    description?: string;
    formBannerUrl?: string;
    formBannerCaption?: string;
    fields?: IBuilderField[];
}>();

const emit = defineEmits<{ close: [] }>();

const fieldsSafe = computed(() => props.fields ?? []);

/** Satu jalur normalisasi URL banner yang sama dengan kanvas dan form isian. */
const bannerResolved = computed(() => normalizePublicStorageUrl(props.formBannerUrl ?? ''));

const bannerCaptionTrim = computed(() => (props.formBannerCaption || '').trim());

const titleText = computed(() => props.title || 'Untitled form');

const hasFormDescription = computed(() => Boolean((props.description || '').trim()));
</script>

<template>
    <Teleport to="body">
        <Transition name="preview-fade">
            <div
                v-if="open"
                class="fixed inset-0 z-[110] flex items-center justify-center p-4 sm:p-6"
                role="dialog"
                aria-modal="true"
                aria-label="Form respondent preview"
            >
                <div class="bg-foreground/40 absolute inset-0 backdrop-blur-[2px]" @click="emit('close')" />

                <div
                    class="border-border bg-card relative z-10 flex max-h-[min(92vh,880px)] w-full max-w-3xl flex-col overflow-hidden rounded-2xl border shadow-sm"
                >
                    <div
                        class="border-border from-muted/60 via-card to-primary/5 flex shrink-0 items-start justify-between gap-3 border-b bg-gradient-to-r px-4 py-3 sm:px-5"
                    >
                        <div class="flex h-full w-full items-start">
                            <p class="text-muted-foreground text-base font-extrabold tracking-wider uppercase">
                                Respondent preview
                            </p>
                        </div>
                        <Button
                            radius="icon"
                            variant="ghost"
                            size="icon"
                            class="hover:border-border hover:bg-muted/60 size-9 shrink-0 border border-transparent"
                            type="button"
                            aria-label="Close preview"
                            @click="emit('close')"
                        >
                            <X class="size-4" />
                        </Button>
                    </div>

                    <div class="bg-muted/25 flex-1 overflow-y-auto px-4 py-6 sm:px-6">
                        <div class="mx-auto max-w-3xl">
                            <div
                                v-if="bannerResolved || bannerCaptionTrim"
                                class="border-border bg-card overflow-hidden rounded-2xl border shadow-sm"
                                :class="hasFormDescription ? 'mb-6' : 'mb-4'"
                            >
                                <img
                                    v-if="bannerResolved"
                                    :src="bannerResolved"
                                    alt=""
                                    class="aspect-[3/1] w-full object-cover"
                                />
                                <p
                                    v-if="bannerCaptionTrim"
                                    class="border-border text-muted-foreground border-t px-5 py-4 text-sm leading-relaxed"
                                >
                                    {{ bannerCaptionTrim }}
                                </p>
                            </div>

                            <div
                                class="border-border/70 bg-card/70 dark:bg-card/80 flex flex-col gap-4 rounded-2xl border p-4 shadow-sm ring-1 ring-black/[0.03] backdrop-blur-sm sm:p-5 dark:ring-white/[0.06]"
                            >
                                <div class="min-w-0 flex-1 space-y-1.5">
                                    <h1
                                        class="font-display text-[1.35rem] leading-tight font-bold tracking-tight text-balance sm:text-2xl lg:text-[1.875rem]"
                                    >
                                        {{ titleText }}
                                    </h1>
                                    <p
                                        v-if="hasFormDescription"
                                        class="text-muted-foreground max-w-2xl text-[0.9375rem] leading-relaxed"
                                    >
                                        {{ description }}
                                    </p>
                                </div>
                            </div>

                            <div
                                v-if="fieldsSafe.length === 0"
                                class="app-surface-soft rounded-2xl py-12 text-center"
                                :class="hasFormDescription ? 'mt-6' : 'mt-3'"
                            >
                                <p class="text-foreground text-sm font-semibold">No questions yet</p>
                                <p class="text-muted-foreground mx-auto mt-1.5 max-w-sm text-xs leading-relaxed">
                                    Add fields from the canvas — they’ll show up here exactly as respondents will see
                                    them.
                                </p>
                            </div>

                            <div
                                v-else
                                class="flex flex-col"
                                :class="hasFormDescription ? 'mt-5 gap-3' : 'mt-2 gap-2.5'"
                            >
                                <FieldRenderer v-for="field in fieldsSafe" :key="field.id" :field="field" readonly />
                            </div>

                            <div
                                v-if="fieldsSafe.length > 0"
                                class="border-border flex flex-wrap items-center justify-end gap-3 border-t"
                                :class="hasFormDescription ? 'mt-8 pt-6' : 'mt-5 pt-5'"
                            >
                                <Button variant="outline" type="button" disabled class="opacity-70"> Cancel </Button>
                                <Button type="button" disabled class="gap-2 opacity-90">
                                    <Send class="size-4" />
                                    Submit
                                </Button>
                            </div>
                        </div>
                    </div>

                    <div class="border-border bg-muted/30 shrink-0 border-t px-4 py-3 sm:px-5">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                            <p class="text-muted-foreground text-[11px] leading-relaxed">
                                Preview mode — nothing is saved. Close when you’re happy with the layout.
                            </p>
                            <Button
                                type="button"
                                class="border-border shrink-0 border shadow-xs"
                                @click="emit('close')"
                            >
                                Done
                            </Button>
                        </div>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.preview-fade-enter-active,
.preview-fade-leave-active {
    transition: opacity 0.2s ease;
}
.preview-fade-enter-from,
.preview-fade-leave-to {
    opacity: 0;
}
</style>
