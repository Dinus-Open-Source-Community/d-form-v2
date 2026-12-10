<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { X, Star, Upload, ImagePlus } from 'lucide-vue-next';
import { optionLabel, optionImageUrl, type IFieldOptionEntry } from '@/components/modules/builder/fieldMapping';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { formatAllowedUploadFormats, formatDefaultUploadFormats } from '@/lib/formUploadFormats';
import { formatFileSize } from '@/lib/fileDisplay';
import { readMetaBoolean, readRuleSet } from '@/lib/formFieldMetadata';
import { normalizePublicStorageUrl } from '@/lib/publicStorageUrl';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { SearchableSelect, type SearchableSelectOption } from '@/components/ui/searchable-select';
import { DatePicker } from '@/components/ui/date-picker';
import FormDateTimePicker from '@/components/core/FormDateTimePicker.vue';
import { Textarea } from '@/components/ui/textarea';
import FormParagraphContent from '@/components/core/FormParagraphContent.vue';
import FormPriceBlock from '@/components/core/FormPriceBlock.vue';
import { formFieldPrice } from '@/lib/formPrice';
import { Checkbox } from '@/components/ui/checkbox';
import { SimpleSelect } from '@/components/ui/simple-select';
import type { TFormFieldRules } from '@/types/form';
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

// Local non-persisted state so stars / radii feel interactive (preview only)
const ratingSelection = ref<Record<string, number>>({});
const dropdownSelection = ref<Record<string, string>>({});
const dateTimeSelection = ref<Record<string, string>>({});
const dateRangeSelection = ref<Record<string, [string, string]>>({});
const previewTitleTarget = ref<HTMLElement | null>(null);

watch(
    () => props.open,
    (open) => {
        if (!open) return;
        dateTimeSelection.value = {};
        dateRangeSelection.value = {};
        const next: Record<string, number> = { ...ratingSelection.value };
        for (const f of fieldsSafe.value) {
            if (f.type === 'rating' && next[f.id] === undefined) {
                next[f.id] = 0;
            }
        }
        ratingSelection.value = next;
    }
);

function dateRangeValue(fieldId: string, endpoint: 'start' | 'end'): string {
    const value = dateRangeSelection.value[fieldId] ?? ['', ''];

    return endpoint === 'start' ? value[0] : value[1];
}

function updateDateRangeValue(fieldId: string, endpoint: 'start' | 'end', value: string): void {
    const current = dateRangeSelection.value[fieldId] ?? ['', ''];
    const next: [string, string] = endpoint === 'start' ? [value, current[1]] : [current[0], value];
    dateRangeSelection.value = { ...dateRangeSelection.value, [fieldId]: next };
}

function metaString(field: IBuilderField, key: string): string {
    const v = field.metadata?.[key];
    return typeof v === 'string' ? v : '';
}

function metaNumber(field: IBuilderField, key: string, fallback: number): number {
    const v = field.metadata?.[key];
    return typeof v === 'number' && !Number.isNaN(v) ? v : fallback;
}

function fieldRules(field: IBuilderField): TFormFieldRules {
    return readRuleSet(field.metadata ?? {});
}

function positiveNumber(value: unknown): number | undefined {
    const parsed =
        typeof value === 'number'
            ? value
            : typeof value === 'string' && value.trim() !== ''
              ? Number(value)
              : Number.NaN;

    return Number.isFinite(parsed) && parsed > 0 ? parsed : undefined;
}

function fieldMaxLength(field: IBuilderField): number | undefined {
    if (!['short_text', 'long_text'].includes(field.type)) return undefined;

    return positiveNumber(fieldRules(field).max) ?? positiveNumber(field.metadata?.maxLength);
}

function fieldRuleNumber(field: IBuilderField, key: 'min' | 'max'): number | undefined {
    const value = fieldRules(field)[key];

    return typeof value === 'number' && Number.isFinite(value) ? value : undefined;
}

function fieldDateTimeBound(field: IBuilderField, key: 'min_date' | 'max_date'): string | undefined {
    const value = fieldRules(field)[key];

    return typeof value === 'string' ? value : undefined;
}

function fieldInputType(field: IBuilderField): string {
    if (field.type === 'phone') return 'tel';
    if (field.type === 'short_text') return 'text';

    return field.type;
}

function uploadFormats(field: IBuilderField): string {
    const allowedMimeTypes = field.metadata?.allowed_mime_types;
    if (Array.isArray(allowedMimeTypes)) {
        const formats = allowedMimeTypes.filter((value): value is string => typeof value === 'string');
        const formatted = formatAllowedUploadFormats(formats);
        if (formatted !== '') return formatted;
    }

    const accepts = metaString(field, 'accepts')
        .split(',')
        .map((format) => format.trim().replace(/^\./, '').toUpperCase())
        .filter((format) => format !== '');
    if (accepts.length > 0) return accepts.join(', ');

    return formatDefaultUploadFormats(field.type === 'image_upload' ? 'image_upload' : 'file_upload');
}

function uploadHint(field: IBuilderField): string {
    const rules = fieldRules(field);
    const parts = [uploadFormats(field)];
    const maxSizeKb = positiveNumber(rules.max_size);
    if (maxSizeKb !== undefined) parts.push(`Maks. ${formatFileSize(maxSizeKb * 1024)}`);

    if (readMetaBoolean(field.metadata ?? {}, 'multiple')) {
        const maxFiles = positiveNumber(field.metadata?.max_files);
        const maxTotalSizeKb = positiveNumber(field.metadata?.max_total_size_kb);
        if (maxFiles !== undefined) parts.push(`Maks. ${maxFiles} berkas`);
        if (maxTotalSizeKb !== undefined) parts.push(`Total maks. ${formatFileSize(maxTotalSizeKb * 1024)}`);
    }

    return parts.filter((part) => part !== '').join(' · ');
}

function closePreview(): void {
    emit('close');
}

function onDialogOpenChange(isOpen: boolean): void {
    if (!isOpen) closePreview();
}

function onDialogOpenAutoFocus(event: Event): void {
    event.preventDefault();
    previewTitleTarget.value?.focus();
}

function optionEntries(field: IBuilderField): IFieldOptionEntry[] {
    return field.options ?? [];
}

function dropdownOptions(field: IBuilderField): SearchableSelectOption[] {
    return optionEntries(field).map((opt, oi) => ({
        value: String(opt.id || `option-${oi}`),
        label: optionLabel(opt),
    }));
}

function isSearchableDropdown(field: IBuilderField): boolean {
    const optionSource = field.metadata.options_source;

    return (
        field.type === 'dropdown' &&
        readMetaBoolean(field.metadata, 'searchable') &&
        (typeof optionSource !== 'string' || optionSource.trim() === '')
    );
}

function choiceThumb(url: string | undefined): string {
    return url ? normalizePublicStorageUrl(url) : '';
}

function optKey(opt: IFieldOptionEntry, i: number): string {
    return `${opt.id || i}`;
}

function ratingStars(field: IBuilderField): number[] {
    const n = Math.min(Math.max(metaNumber(field, 'maxStars', 5), 1), 10);
    return Array.from({ length: n }, (_, i) => i + 1);
}
</script>

<template>
    <Dialog :open="open" @update:open="onDialogOpenChange">
        <DialogContent
            class="border-border bg-background flex max-h-[calc(100dvh-1rem)] w-[calc(100vw-1rem)] max-w-4xl flex-col gap-0 overflow-hidden rounded-xl p-0 sm:w-[calc(100vw-3rem)] sm:max-w-4xl"
            overlay-class="bg-foreground/40 backdrop-blur-[2px]"
            :show-close-button="false"
            @open-auto-focus="onDialogOpenAutoFocus"
            @keydown.esc="closePreview"
        >
            <header class="border-border flex shrink-0 items-start justify-between gap-4 border-b px-4 py-4 sm:px-6">
                <div ref="previewTitleTarget" tabindex="-1" class="min-w-0 space-y-1 outline-none">
                    <DialogTitle class="font-display text-lg font-semibold">Pratinjau formulir</DialogTitle>
                    <DialogDescription class="text-xs sm:text-sm">
                        Periksa tampilan formulir sebelum dibagikan.
                    </DialogDescription>
                </div>
                <DialogClose as-child>
                    <Button
                        variant="ghost"
                        size="icon"
                        type="button"
                        aria-label="Tutup pratinjau"
                        class="size-11 shrink-0"
                    >
                        <X class="size-4" />
                    </Button>
                </DialogClose>
            </header>

            <div class="bg-muted/40 min-h-0 flex-1 overflow-y-auto">
                <div class="mx-auto w-full max-w-2xl px-4 py-6 sm:px-8 sm:py-8">
                    <div
                        v-if="bannerResolved || bannerCaptionTrim"
                        class="border-border bg-card mb-6 overflow-hidden rounded-xl border shadow-xs"
                    >
                        <img
                            v-if="bannerResolved"
                            :src="bannerResolved"
                            alt=""
                            class="aspect-[3/1] w-full object-cover"
                        />
                        <p
                            v-if="bannerCaptionTrim"
                            class="border-border text-muted-foreground border-t px-4 py-3 text-sm leading-relaxed sm:px-5"
                        >
                            {{ bannerCaptionTrim }}
                        </p>
                    </div>

                    <header
                        class="border-border bg-card space-y-2 rounded-xl border px-5 py-5 text-center shadow-xs sm:px-8 sm:py-6"
                    >
                        <h1
                            class="font-display text-2xl leading-tight font-semibold tracking-tight text-balance sm:text-3xl"
                        >
                            {{ titleText }}
                        </h1>
                        <p v-if="hasFormDescription" class="text-muted-foreground text-sm leading-relaxed sm:text-base">
                            {{ description }}
                        </p>
                    </header>

                    <div
                        v-if="fieldsSafe.length === 0"
                        class="border-border bg-card mt-6 rounded-xl border px-5 py-8 shadow-xs"
                    >
                        <p class="text-foreground text-base font-semibold">Belum ada pertanyaan</p>
                        <p class="text-muted-foreground mt-1 max-w-prose text-sm leading-relaxed">
                            Tambahkan field di kanvas builder untuk melihat isi formulir di sini.
                        </p>
                    </div>

                    <div v-else class="mt-6 flex flex-col gap-4">
                        <template v-for="field in fieldsSafe" :key="field.id">
                            <FormPriceBlock
                                v-if="field.type === 'price' && formFieldPrice(field.metadata) > 0"
                                :label="field.label"
                                :base="formFieldPrice(field.metadata)"
                                :quote="null"
                            />

                            <div v-else-if="field.type === 'price'" />

                            <section
                                v-else-if="field.type === 'heading'"
                                class="border-border bg-card rounded-2xl border px-5 py-4 shadow-xs"
                            >
                                <h2
                                    class="font-display text-foreground text-xl font-semibold tracking-tight sm:text-2xl"
                                >
                                    {{ metaString(field, 'content') || field.label }}
                                </h2>
                                <p v-if="field.description" class="text-muted-foreground mt-1 text-sm leading-relaxed">
                                    {{ field.description }}
                                </p>
                            </section>

                            <section
                                v-else-if="field.type === 'paragraph'"
                                class="border-border bg-card rounded-2xl border px-5 py-4 shadow-xs"
                            >
                                <FormParagraphContent
                                    :content="metaString(field, 'content')"
                                    :fallback="field.description || field.label"
                                />
                            </section>

                            <hr v-else-if="field.type === 'divider'" class="app-divider my-2" />

                            <figure
                                v-else-if="field.type === 'image'"
                                class="border-border bg-card overflow-hidden rounded-2xl border shadow-xs"
                            >
                                <img
                                    v-if="choiceThumb(metaString(field, 'imageUrl'))"
                                    :src="choiceThumb(metaString(field, 'imageUrl'))"
                                    :alt="metaString(field, 'alt') || metaString(field, 'caption') || field.label"
                                    class="w-full object-cover"
                                />
                                <figcaption
                                    v-if="field.label || field.description || metaString(field, 'caption').trim()"
                                    class="space-y-1 px-5 py-4"
                                >
                                    <p v-if="field.label" class="text-foreground text-sm font-medium">
                                        {{ field.label }}
                                    </p>
                                    <p v-if="field.description" class="text-muted-foreground text-sm leading-relaxed">
                                        {{ field.description }}
                                    </p>
                                    <p
                                        v-if="metaString(field, 'caption').trim()"
                                        class="text-muted-foreground text-xs leading-relaxed"
                                    >
                                        {{ metaString(field, 'caption') }}
                                    </p>
                                </figcaption>
                            </figure>

                            <section
                                v-else
                                class="border-border bg-card space-y-2.5 rounded-2xl border p-4 shadow-xs sm:p-5"
                            >
                                <div class="space-y-1">
                                    <h2
                                        class="text-foreground flex items-start gap-1 text-sm font-semibold sm:text-base"
                                    >
                                        {{ field.label }}
                                        <span v-if="field.required" class="text-destructive" aria-label="wajib diisi">
                                            *
                                        </span>
                                    </h2>
                                    <p
                                        v-if="field.description"
                                        class="text-muted-foreground text-xs leading-relaxed sm:text-sm"
                                    >
                                        {{ field.description }}
                                    </p>
                                </div>

                                <Input
                                    v-if="['short_text', 'email', 'phone', 'number', 'time'].includes(field.type)"
                                    :id="`preview-field-${field.id}`"
                                    :type="fieldInputType(field)"
                                    :placeholder="field.placeholder ?? ''"
                                    :maxlength="fieldMaxLength(field)"
                                    :min="fieldRuleNumber(field, 'min')"
                                    :max="fieldRuleNumber(field, 'max')"
                                    :required="field.required"
                                    :aria-label="field.label"
                                    :aria-required="field.required || undefined"
                                    disabled
                                    class="bg-muted/20 h-11 text-sm disabled:cursor-default disabled:opacity-100"
                                    tabindex="-1"
                                />

                                <Textarea
                                    v-else-if="field.type === 'long_text'"
                                    :id="`preview-field-${field.id}`"
                                    :placeholder="field.placeholder ?? ''"
                                    :maxlength="fieldMaxLength(field)"
                                    :required="field.required"
                                    :aria-label="field.label"
                                    :aria-required="field.required || undefined"
                                    rows="4"
                                    class="bg-muted/20 resize-y text-sm disabled:cursor-default disabled:opacity-100"
                                    tabindex="-1"
                                />

                                <div v-else-if="field.type === 'dropdown'">
                                    <SearchableSelect
                                        v-if="isSearchableDropdown(field)"
                                        :id="`preview-field-${field.id}`"
                                        :model-value="dropdownSelection[field.id] ?? ''"
                                        :options="dropdownOptions(field)"
                                        :placeholder="field.placeholder?.trim() || 'Pilih salah satu…'"
                                        search-placeholder="Cari opsi"
                                        empty-text="Tidak ada opsi yang cocok."
                                        :aria-label="field.label"
                                        :aria-required="field.required || undefined"
                                        :show-initials="false"
                                        class="bg-muted/20 h-11 w-full text-sm"
                                        @update:model-value="dropdownSelection[field.id] = $event"
                                    />
                                    <SimpleSelect
                                        v-else
                                        :id="`preview-field-${field.id}`"
                                        :model-value="dropdownSelection[field.id] ?? ''"
                                        :options="dropdownOptions(field)"
                                        :placeholder="field.placeholder?.trim() || 'Pilih salah satu…'"
                                        :required="field.required"
                                        :aria-label="field.label"
                                        class="bg-muted/20 h-11 w-full text-sm"
                                        @update:model-value="dropdownSelection[field.id] = $event"
                                    />
                                </div>

                                <div
                                    v-else-if="field.type === 'radio'"
                                    role="radiogroup"
                                    :aria-label="field.label"
                                    class="flex flex-col gap-2"
                                >
                                    <label
                                        v-for="(opt, oi) in optionEntries(field)"
                                        :key="optKey(opt, oi)"
                                        class="border-border bg-card text-foreground flex cursor-default items-center gap-3 rounded-lg border px-3 py-2.5 text-sm"
                                    >
                                        <input
                                            type="radio"
                                            class="accent-primary size-4"
                                            :name="`preview_${field.id}`"
                                            tabindex="-1"
                                        />
                                        <img
                                            v-if="opt.type === 'image' && optionImageUrl(opt)"
                                            :src="choiceThumb(optionImageUrl(opt))"
                                            :alt="opt.label"
                                            class="border-border size-12 shrink-0 rounded-md border object-cover"
                                        />
                                        <span>{{ optionLabel(opt) }}</span>
                                    </label>
                                </div>

                                <div
                                    v-else-if="field.type === 'checkbox'"
                                    role="group"
                                    :aria-label="field.label"
                                    class="flex flex-col gap-2"
                                >
                                    <label
                                        v-for="(opt, oi) in optionEntries(field)"
                                        :key="optKey(opt, oi)"
                                        class="border-border bg-card text-foreground flex cursor-default items-center gap-3 rounded-lg border px-3 py-2.5 text-sm"
                                    >
                                        <Checkbox :id="`pv_${field.id}_${oi}`" class="pointer-events-none opacity-80" />
                                        <img
                                            v-if="opt.type === 'image' && optionImageUrl(opt)"
                                            :src="choiceThumb(optionImageUrl(opt))"
                                            :alt="opt.label"
                                            class="border-border size-12 shrink-0 rounded-md border object-cover"
                                        />
                                        <span>{{ optionLabel(opt) }}</span>
                                    </label>
                                </div>

                                <fieldset
                                    v-else-if="field.type === 'date' && readMetaBoolean(field.metadata ?? {}, 'range')"
                                    role="group"
                                    class="grid gap-3"
                                >
                                    <legend class="text-sm font-medium">{{ field.label }}</legend>
                                    <div class="grid gap-3 sm:grid-cols-2">
                                        <div class="grid gap-1.5">
                                            <label :for="`preview-field-${field.id}-start`" class="text-xs font-medium">
                                                Tanggal mulai
                                            </label>
                                            <DatePicker
                                                :id="`preview-field-${field.id}-start`"
                                                :model-value="dateRangeValue(field.id, 'start')"
                                                :placeholder="field.placeholder?.trim() || 'Pilih tanggal mulai'"
                                                class="text-sm disabled:opacity-100"
                                                @update:model-value="updateDateRangeValue(field.id, 'start', $event)"
                                            />
                                        </div>
                                        <div class="grid gap-1.5">
                                            <label :for="`preview-field-${field.id}-end`" class="text-xs font-medium">
                                                Tanggal selesai
                                            </label>
                                            <DatePicker
                                                :id="`preview-field-${field.id}-end`"
                                                :model-value="dateRangeValue(field.id, 'end')"
                                                :placeholder="field.placeholder?.trim() || 'Pilih tanggal selesai'"
                                                class="text-sm disabled:opacity-100"
                                                @update:model-value="updateDateRangeValue(field.id, 'end', $event)"
                                            />
                                        </div>
                                    </div>
                                </fieldset>

                                <FormDateTimePicker
                                    v-else-if="
                                        field.type === 'date' && readMetaBoolean(field.metadata ?? {}, 'withTime')
                                    "
                                    :id="`preview-field-${field.id}`"
                                    :label="field.label"
                                    :model-value="dateTimeSelection[field.id] ?? ''"
                                    :placeholder="field.placeholder?.trim() || 'Pilih tanggal dan jam'"
                                    :min-date-time="fieldDateTimeBound(field, 'min_date')"
                                    :max-date-time="fieldDateTimeBound(field, 'max_date')"
                                    :required="field.required"
                                    @update:model-value="dateTimeSelection[field.id] = $event"
                                />

                                <DatePicker
                                    v-else-if="field.type === 'date'"
                                    :id="`preview-field-${field.id}`"
                                    model-value=""
                                    :required="field.required"
                                    :aria-label="field.label"
                                    :placeholder="field.placeholder?.trim() || 'Pilih tanggal'"
                                    class="text-sm disabled:opacity-100"
                                />

                                <div v-else-if="field.type === 'rating'" class="space-y-2">
                                    <div role="group" :aria-label="field.label" class="flex flex-wrap gap-1">
                                        <button
                                            v-for="star in ratingStars(field)"
                                            :key="`${field.id}_${star}`"
                                            type="button"
                                            :aria-label="`Pilih ${star} dari ${ratingStars(field).length} bintang`"
                                            :aria-pressed="(ratingSelection[field.id] ?? 0) >= star"
                                            class="focus-visible:ring-ring rounded-md p-2 transition-colors focus-visible:ring-2 focus-visible:outline-none"
                                            @click.stop="ratingSelection[field.id] = star"
                                        >
                                            <Star
                                                class="size-6"
                                                :class="
                                                    (ratingSelection[field.id] ?? 0) >= star
                                                        ? 'fill-amber-400 text-amber-500'
                                                        : 'text-muted-foreground/60'
                                                "
                                            />
                                        </button>
                                    </div>
                                    <p class="text-muted-foreground text-xs">
                                        Skala 1 sampai {{ ratingStars(field).length }}.
                                    </p>
                                </div>

                                <div
                                    v-else-if="field.type === 'image_upload' || field.type === 'file_upload'"
                                    class="border-border bg-muted/20 flex items-start gap-3 rounded-lg border border-dashed p-4"
                                >
                                    <div
                                        class="bg-background text-muted-foreground flex size-9 shrink-0 items-center justify-center rounded-md"
                                    >
                                        <ImagePlus
                                            v-if="field.type === 'image_upload'"
                                            class="size-4"
                                            aria-hidden="true"
                                        />
                                        <Upload v-else class="size-4" aria-hidden="true" />
                                    </div>
                                    <div class="min-w-0 space-y-1">
                                        <p class="text-foreground text-sm font-medium">
                                            {{ field.type === 'image_upload' ? 'Unggahan gambar' : 'Unggahan berkas' }}
                                        </p>
                                        <p class="text-muted-foreground text-xs leading-relaxed">
                                            {{ uploadHint(field) || 'Format unggahan mengikuti pengaturan field.' }}
                                        </p>
                                    </div>
                                </div>

                                <p v-else class="text-muted-foreground text-sm">
                                    Tipe field ini belum tersedia di pratinjau: {{ field.type }}
                                </p>

                                <p v-if="fieldMaxLength(field)" class="text-muted-foreground text-xs">
                                    Maks. {{ fieldMaxLength(field) }} karakter.
                                </p>
                            </section>
                        </template>
                    </div>

                    <div v-if="fieldsSafe.length > 0" class="border-border mt-6 flex justify-end gap-2 border-t pt-5">
                        <Button variant="outline" type="button" disabled class="h-11">Batal</Button>
                        <Button type="button" disabled class="h-11">Kirim</Button>
                    </div>
                </div>
            </div>

            <footer
                class="border-border bg-background flex shrink-0 flex-col gap-3 border-t px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-6"
            >
                <p class="text-muted-foreground text-xs leading-relaxed">
                    Mode pratinjau. Nilai yang dipilih di sini tidak disimpan.
                </p>
                <DialogClose as-child>
                    <Button type="button" class="h-11 shrink-0">Selesai</Button>
                </DialogClose>
            </footer>
        </DialogContent>
    </Dialog>
</template>
