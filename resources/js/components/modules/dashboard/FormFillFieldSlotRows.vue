<script setup lang="ts">
import { computed, onUnmounted, ref, type UnwrapNestedRefs } from 'vue';
import { CardContent, CardHeader } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { DatePicker } from '@/components/ui/date-picker';
import { SearchableSelect } from '@/components/ui/searchable-select';
import FormDateTimePicker from '@/components/core/FormDateTimePicker.vue';
import { Textarea } from '@/components/ui/textarea';
import { Checkbox } from '@/components/ui/checkbox';
import { StyledSelect } from '@/components/ui/styled-select';
import FileUploadCard, { type TFileUploadState } from '@/components/core/FileUploadCard.vue';
import FormFillUploadField from '@/components/modules/dashboard/FormFillUploadField.vue';
import { Info, Check, Star } from 'lucide-vue-next';
import TimeSelect24 from '@/components/core/TimeSelect24.vue';
import { formatParagraphContentToHtml } from '@/lib/formParagraphContent';
import {
    FIELD_INPUT_PATTERNS,
    isFieldInputSubtype,
    isValidFieldInput,
    sanitizeFieldInput,
    type TFieldInputSubtype,
} from '@/lib/fieldInputPatterns';
import { normalizeRupiahInput } from '@/lib/formCurrencyInput';
import { formFillSlotUi } from '@/lib/formFillSlotUi';
import { readMetaBoolean, readRuleSet } from '@/lib/formFieldMetadata';
import { formDateRangeEndpoints, setFormDateRangeEndpoint } from '@/lib/formDateRange';
import { DEFAULT_MULTIPLE_UPLOAD_MAX_FILES, DEFAULT_MULTIPLE_UPLOAD_MAX_TOTAL_SIZE_KB } from '@/lib/uploadValidation';
import type { TFormFillPageContext } from '@/hooks/useFormFillPage';
import type { IFormFieldParticipationSlot, TFormFillSlotVariant } from '@/types/form';

const props = withDefaults(
    defineProps<{
        ctx: UnwrapNestedRefs<TFormFillPageContext>;
        field: IFormField;
        participationSlot: IFormFieldParticipationSlot;
        storageKey: string;
        /** 'linear' = legacy one field / card; 'bundleParticipant' = stacked in per-person card */
        variant: TFormFillSlotVariant;
        stackIndex?: number;
        imageUploadFillReadyFn: (key: string) => boolean;
    }>(),
    { stackIndex: 0 }
);

const emit = defineEmits<{
    openLightbox: [src: string | undefined, title: string];
}>();

const ui = computed(() =>
    formFillSlotUi({
        variant: props.variant,
        stackIndex: props.stackIndex,
        fieldHasDescription: Boolean(props.field.description),
        slotHasTitle: Boolean(props.participationSlot.title),
        slotIndex: props.participationSlot.slotIndex,
    })
);

const descriptionHtml = computed(() =>
    props.field.description ? formatParagraphContentToHtml(props.field.description) : ''
);

const isDateRangeField = computed(
    () =>
        (props.ctx.builderType(props.field) === 'date' || props.field.type === 'datePicker') &&
        readMetaBoolean(props.ctx.metadata(props.field), 'range')
);
const dateRangeEndpoints = computed(() => formDateRangeEndpoints(props.ctx.answerForm[props.storageKey]));
const dateRangeError = computed(() => (isDateRangeField.value ? props.ctx.fieldError(props.storageKey) : undefined));

/** Field yang jawabannya berkas: kartu unggah menggantikan dropzone lama. */
const isFileField = computed(() =>
    ['file_upload', 'image_upload', 'fileUpload'].includes(props.ctx.builderType(props.field))
);

/** Field kelas sistem DU: pilihan kelas tampil sebagai kartu centang, bukan dropdown. */
const isDuClassField = computed<boolean>(
    () => props.field.name === 'du_course_uid' || props.ctx.metadata(props.field).options_source === 'du_catalog'
);

const isSearchableDropdown = computed<boolean>(() => {
    const metadata = props.ctx.metadata(props.field);
    const optionSource = metadata.options_source;

    return (
        props.ctx.builderType(props.field) === 'dropdown' &&
        props.field.type === 'select' &&
        !props.ctx.isMultipleSelect(props.field) &&
        readMetaBoolean(metadata, 'searchable') &&
        !isDuClassField.value &&
        (typeof optionSource !== 'string' || optionSource.trim() === '')
    );
});

const searchableDropdownOptions = computed(() =>
    props.ctx
        .getOptionRows(props.field)
        .flatMap((row) => (row.optionId ? [{ value: row.optionId, label: row.label }] : []))
);

const isDateTimeField = computed(
    () =>
        !isDateRangeField.value &&
        (props.ctx.builderType(props.field) === 'date' || props.field.type === 'datePicker') &&
        readMetaBoolean(props.ctx.metadata(props.field), 'withTime')
);

const isBirthDateField = computed(() => props.ctx.metadata(props.field).validationPreset === 'birth_date');
const birthDateError = computed(() => (isBirthDateField.value ? props.ctx.fieldError(props.storageKey) : undefined));
const isCurrencyField = computed<boolean>(
    () =>
        props.ctx.builderType(props.field) === 'number' &&
        readRuleSet(props.ctx.metadata(props.field)).format === 'currency'
);
const currencyInputDisplayValue = computed(() => normalizeRupiahInput(textAnswer(props.storageKey)).displayValue);
const currencyFieldError = computed(() => (isCurrencyField.value ? props.ctx.fieldError(props.storageKey) : undefined));
const currencyInputErrorMessage = computed(
    () => currencyFieldError.value ?? 'Nominal harus berupa angka bulat tanpa huruf, tanda minus, atau desimal.'
);

function dateTimeRule(key: 'min_date' | 'max_date'): string | undefined {
    const value = readRuleSet(props.ctx.metadata(props.field))[key];

    return typeof value === 'string' ? value : undefined;
}

/** Berkas yang menunggu submit; nilai awal field file selalu `null`. */
const selectedFile = computed<File | null>(() => {
    const value = props.ctx.answerForm[props.storageKey];

    return typeof File !== 'undefined' && value instanceof File ? value : null;
});

const isMultipleUpload = computed(() => readMetaBoolean(props.ctx.metadata(props.field), 'multiple'));

const selectedFiles = computed<File[]>(() => {
    const value = props.ctx.answerForm[props.storageKey];
    if (typeof File === 'undefined' || !Array.isArray(value)) return [];

    return value.filter((item): item is File => item instanceof File);
});

const multipleFilePreviewUrls = computed(() => props.ctx.multiFilePreviewUrls[props.storageKey] ?? []);

const multipleUploadLimits = computed(() => {
    const metadata = props.ctx.metadata(props.field);

    return {
        maxFiles: positiveIntegerLimit(metadata.max_files, DEFAULT_MULTIPLE_UPLOAD_MAX_FILES),
        maxTotalSizeKb: positiveNumberLimit(metadata.max_total_size_kb, DEFAULT_MULTIPLE_UPLOAD_MAX_TOTAL_SIZE_KB),
    };
});

/** Progres milik visit submit yang sama, jadi angkanya nyata dan bisa dibatalkan. */
const fileCardState = computed<TFileUploadState>(() => {
    if (props.ctx.answerForm.processing && (selectedFile.value || selectedFiles.value.length > 0)) return 'uploading';
    if (props.ctx.fieldError(props.storageKey)) return 'error';

    return selectedFile.value || selectedFiles.value.length > 0 ? 'completed' : 'idle';
});

const multipleFileRowState = computed<TFileUploadState>(() => {
    if (props.ctx.answerForm.processing && selectedFiles.value.length > 0) return 'uploading';

    return selectedFiles.value.length > 0 ? 'completed' : 'idle';
});

const multipleFileRowErrorMessages = computed(() =>
    selectedFiles.value.map((_file, index) => props.ctx.fieldError(`${props.storageKey}.${index}`) ?? '')
);

const multipleFileRowStates = computed<TFileUploadState[]>(() =>
    selectedFiles.value.map((_file, index) =>
        multipleFileRowErrorMessages.value[index] ? 'error' : multipleFileRowState.value
    )
);

const fileCardIdleLabel = computed(() =>
    props.ctx.builderType(props.field) === 'image_upload' ? 'Pilih foto' : 'Pilih berkas'
);

/** Pratinjau hanya dari object URL yang dikelola hook upload (tanpa base64). */
const filePreviewUrl = computed(() => (fillReady() ? props.ctx.filePreviewUrls[props.storageKey] : ''));

const uploadAllowedFormats = computed<readonly string[] | undefined>(() => {
    const metadata = props.ctx.metadata(props.field);
    const declaredMimeTypes = metadata.allowed_mime_types;
    if (Array.isArray(declaredMimeTypes)) {
        const formats = declaredMimeTypes.filter((mimeType): mimeType is string => typeof mimeType === 'string');
        return formats.length > 0 ? formats : undefined;
    }

    const rules = metadata.rules;
    if (typeof rules !== 'object' || rules === null || !('mimes' in rules) || typeof rules.mimes !== 'string') {
        return undefined;
    }

    const formats = rules.mimes
        .split(',')
        .map((format) => format.trim())
        .filter((format) => format !== '');
    return formats.length > 0 ? formats : undefined;
});

const uploadAcceptValue = computed(() => {
    const declaredMimeTypes = props.ctx.metadata(props.field).allowed_mime_types;
    if (Array.isArray(declaredMimeTypes)) {
        const mimeTypes = declaredMimeTypes.filter((mimeType): mimeType is string => typeof mimeType === 'string');
        if (mimeTypes.length > 0) return mimeTypes.join(',');
    }

    return props.ctx.acceptValue(props.field);
});

function textAnswer(name: string): string {
    const value = props.ctx.answerForm[name];
    return typeof value === 'string' ? value : '';
}

function setTextAnswer(name: string, value: string | number): void {
    props.ctx.setAnswer(name, String(value));
}

function setDateRangeEndpoint(endpoint: 'start' | 'end', value: string): void {
    props.ctx.setAnswer(
        props.storageKey,
        setFormDateRangeEndpoint(props.ctx.answerForm[props.storageKey], endpoint, value)
    );
    props.ctx.answerForm.clearErrors(props.storageKey);
}

/**
 * Pemetaan dari tipe builder. Dipakai lebih dulu karena field lama menyimpan
 * `metadata.type` generik (`text`) walau jenis sebenarnya `phone` atau `number`.
 */
const STRICT_SUBTYPE_BY_BUILDER_TYPE: Readonly<Record<string, TFieldInputSubtype>> = {
    number: 'number',
    phone: 'tel',
    email: 'email',
    nik: 'nik',
    nim: 'nim',
    postal_code: 'postal_code',
};

/** Subtype yang punya pola ketat; selain ini input memakai perilaku lama. */
function explicitFormat(field: IFormField): TFieldInputSubtype | null {
    const rules = field.metadata?.rules;

    if (rules === null || typeof rules !== 'object') return null;

    const format = (rules as Record<string, unknown>).format;

    return typeof format === 'string' && isFieldInputSubtype(format) ? format : null;
}

const strictSubtype = computed<TFieldInputSubtype | null>(() => {
    const explicit = explicitFormat(props.field);

    if (explicit !== null) return explicit;

    const byBuilderType = STRICT_SUBTYPE_BY_BUILDER_TYPE[props.ctx.builderType(props.field)];

    if (byBuilderType !== undefined) return byBuilderType;

    const subtype = String(props.ctx.getInputSubtype(props.field));

    return isFieldInputSubtype(subtype) ? subtype : null;
});

const strictPattern = computed(() => (strictSubtype.value === null ? null : FIELD_INPUT_PATTERNS[strictSubtype.value]));

/** Petunjuk aturan tim dan paket ditampilkan ke peserta, bukan hanya di builder. */
const ruleHints = computed<string[]>(() => {
    const hints: string[] = [];

    if (props.field.is_append === true) {
        hints.push('Anggota tim bisa mengubah field ini saat konfirmasi');
    }

    if (props.field.metadata?.duplicatable === true) {
        hints.push('Diulang untuk setiap anggota paket');
    }

    return hints;
});

const strictInvalid = computed<boolean>(() => {
    if (isCurrencyField.value) return Boolean(currencyFieldError.value);
    if (strictSubtype.value === null) return false;

    return !isValidFieldInput(strictSubtype.value, textAnswer(props.storageKey));
});

/** Karakter yang tidak cocok dibuang sebelum masuk model, bukan hanya ditolak saat submit. */
const blockedNotice = ref(false);
let blockedNoticeTimer: ReturnType<typeof setTimeout> | null = null;

/** Tampilkan alasan penolakan sesaat, karena karakter yang dibuang tidak terlihat oleh pengguna. */
function flagBlockedCharacter(): void {
    blockedNotice.value = true;

    if (blockedNoticeTimer !== null) clearTimeout(blockedNoticeTimer);

    blockedNoticeTimer = setTimeout((): void => {
        blockedNotice.value = false;
    }, 2200);
}

function inputEventFrom(event: Event): InputEvent | null {
    return typeof InputEvent !== 'undefined' && event instanceof InputEvent ? event : null;
}

function shouldRejectCurrencyInput(value: string, event: InputEvent | null): boolean {
    const hasRejectedCharacters = normalizeRupiahInput(value).hasRejectedCharacters;

    if (
        event?.inputType === 'insertText' &&
        event.data !== null &&
        /[^0-9]/.test(event.data) &&
        (event.data.length === 1 || hasRejectedCharacters)
    ) {
        return true;
    }

    if (event?.inputType.startsWith('delete') === true) return false;
    if (event?.inputType === 'insertText' && event.data !== null && /^\d$/.test(event.data)) return false;

    return hasRejectedCharacters;
}

function cursorPositionAfterDigits(value: string, digitCount: number): number {
    if (digitCount <= 0) return 0;

    let digitsSeen = 0;
    for (let index = 0; index < value.length; index += 1) {
        if (!/\d/.test(value[index] ?? '')) continue;
        digitsSeen += 1;
        if (digitsSeen === digitCount) return index + 1;
    }

    return value.length;
}

function updateCurrencyInputDisplay(
    input: HTMLInputElement,
    displayValue: string,
    digitCountBeforeCursor: number
): void {
    input.value = displayValue;
    const caretPosition = cursorPositionAfterDigits(displayValue, digitCountBeforeCursor);
    input.setSelectionRange(caretPosition, caretPosition);
}

/**
 * Dipanggil dari event input native, bukan dari v-model: nilai DOM dipaksa sama dengan
 * hasil sanitasi. Tanpa ini, ketikan yang seluruhnya dibuang (mis. "asas") tidak mengubah
 * model sehingga DOM tetap menampilkan huruf sementara payload terkirim kosong.
 */
function onStrictInputEvent(event: Event): void {
    const input = event.target as HTMLInputElement;
    const subtype = strictSubtype.value;
    const inputEvent = inputEventFrom(event);

    if (isCurrencyField.value) {
        const rawValue = input.value;
        const cursorIndex = input.selectionStart ?? rawValue.length;
        const digitCountBeforeCursor = rawValue.slice(0, cursorIndex).replace(/\D/g, '').length;

        if (shouldRejectCurrencyInput(rawValue, inputEvent)) {
            const previousValue = textAnswer(props.storageKey);
            const previousDisplayValue = normalizeRupiahInput(previousValue).displayValue;
            updateCurrencyInputDisplay(
                input,
                previousDisplayValue,
                Math.min(digitCountBeforeCursor, previousValue.length)
            );
            flagBlockedCharacter();
            return;
        }

        const normalized = normalizeRupiahInput(rawValue);
        updateCurrencyInputDisplay(input, normalized.displayValue, digitCountBeforeCursor);
        props.ctx.setAnswer(props.storageKey, normalized.canonicalValue);

        if (normalized.canonicalValue !== '') {
            props.ctx.answerForm.clearErrors(props.storageKey);
        }

        return;
    }

    if (subtype === null) {
        setTextAnswer(props.storageKey, input.value);

        if (input.value.trim() !== '') {
            props.ctx.answerForm.clearErrors(props.storageKey);
        }

        return;
    }

    const sanitized = sanitizeFieldInput(subtype, input.value);

    if (sanitized !== input.value) {
        input.value = sanitized;
        flagBlockedCharacter();
    }

    setTextAnswer(props.storageKey, sanitized);

    // Error server lama harus hilang begitu isian menjadi sah, supaya border merah
    // dan pesan required tidak tertinggal di kartu yang sudah diperbaiki pengguna.
    if (sanitized !== '' && isValidFieldInput(subtype, sanitized)) {
        props.ctx.answerForm.clearErrors(props.storageKey);
    }
}

onUnmounted((): void => {
    if (blockedNoticeTimer !== null) clearTimeout(blockedNoticeTimer);
});

function fillReady(): boolean {
    return props.imageUploadFillReadyFn(props.storageKey);
}

function positiveIntegerLimit(value: unknown, fallback: number): number {
    if (typeof value !== 'number' || !Number.isFinite(value) || value <= 0) return fallback;

    return Math.max(1, Math.floor(value));
}

function positiveNumberLimit(value: unknown, fallback: number): number {
    return typeof value === 'number' && Number.isFinite(value) && value > 0 ? value : fallback;
}

function openLightbox(): void {
    emit('openLightbox', props.ctx.filePreviewUrls[props.storageKey], props.ctx.fileAnswerName(props.storageKey));
}

/**
 * Menyimpan berkas pilihan kartu lewat jalur yang sama dengan input file lama
 * (`applyFileSelection`): validasi klien, object URL pratinjau, dan nilai form identik.
 * Galat lama dibersihkan hanya setelah berkas lolos agar kartu keluar dari state error.
 */
async function pickFile(file: File): Promise<void> {
    const accepted = await props.ctx.applyFileSelection(props.storageKey, file, {
        allowedFormats: uploadAllowedFormats.value,
    });
    if (accepted) props.ctx.answerForm.clearErrors(props.storageKey);
}

async function pickFiles(files: File[]): Promise<void> {
    const accepted = await props.ctx.applyFileSelection(props.storageKey, files, {
        multiple: true,
        allowedFormats: uploadAllowedFormats.value,
        maxFiles: multipleUploadLimits.value.maxFiles,
        maxTotalSizeKb: multipleUploadLimits.value.maxTotalSizeKb,
    });
    if (accepted) props.ctx.answerForm.clearErrors(props.storageKey);
}
</script>

<template>
    <CardHeader :class="[ui.headerBorderClass, ui.cardHeaderSpacingClass]">
        <label
            :id="`${storageKey}-label`"
            :for="isDateRangeField ? undefined : storageKey"
            class="text-foreground flex flex-col items-start gap-0.5 text-sm font-semibold tracking-[-0.005em]"
        >
            <span class="flex items-start gap-1">
                {{ field.label }}
                <span v-if="ctx.isRequired(field)" class="text-destructive">*</span>
            </span>
            <span v-if="ui.showSubtitle" class="text-muted-foreground text-xs font-normal">{{
                participationSlot.title
            }}</span>
        </label>
        <p
            v-if="ui.showDescription"
            class="text-muted-foreground text-xs"
            :class="variant === 'bundleParticipant' ? 'mt-0 leading-snug' : 'leading-relaxed'"
            v-html="descriptionHtml"
        />
        <div v-if="ruleHints.length > 0" class="mt-1 space-y-1">
            <p
                v-for="hint in ruleHints"
                :key="hint"
                class="text-muted-foreground flex items-start gap-1.5 text-[11px] leading-snug"
            >
                <Info class="mt-px size-3 shrink-0" aria-hidden="true" />
                <span class="min-w-0">{{ hint }}</span>
            </p>
        </div>
    </CardHeader>
    <CardContent :class="ui.cardContentSpacingClass">
        <template
            v-if="
                ['short_text', 'email', 'phone', 'number', 'nik', 'nim', 'postal_code', 'input'].includes(
                    ctx.builderType(field)
                ) && !ctx.isMultipleSelect(field)
            "
        >
            <Input
                :id="storageKey"
                :type="strictSubtype === 'email' ? 'email' : strictSubtype === 'tel' ? 'tel' : 'text'"
                :inputmode="strictPattern?.inputMode"
                :placeholder="ctx.getPlaceholder(field)"
                :maxlength="ctx.maxLengthForField(field) ?? strictPattern?.maxLength"
                :aria-invalid="strictInvalid || (isCurrencyField && blockedNotice)"
                :aria-describedby="
                    strictInvalid || (isCurrencyField && blockedNotice) ? `${storageKey}-pattern-error` : undefined
                "
                :model-value="isCurrencyField ? currencyInputDisplayValue : textAnswer(storageKey)"
                @input="onStrictInputEvent"
            />
            <p
                v-if="strictInvalid || blockedNotice"
                :id="`${storageKey}-pattern-error`"
                class="text-destructive mt-1 text-xs"
                aria-live="polite"
            >
                {{ isCurrencyField ? currencyInputErrorMessage : strictPattern?.message }}
            </p>
            <p
                v-if="ctx.maxLengthForField(field)"
                class="text-muted-foreground mt-1 text-right text-[10px] tabular-nums"
            >
                {{ textAnswer(storageKey).length }} / {{ ctx.maxLengthForField(field) }}
            </p>
        </template>

        <div v-else-if="ctx.builderType(field) === 'rating'" class="flex flex-col gap-2">
            <div class="flex gap-1.5">
                <button
                    v-for="rating in Number(ctx.metadata(field).maxStars ?? 5)"
                    :key="rating"
                    type="button"
                    class="p-1"
                    @click="ctx.setAnswer(storageKey, String(rating))"
                >
                    <Star
                        class="size-7 transition-colors"
                        :class="
                            Number(ctx.answerForm[storageKey] || 0) >= rating
                                ? 'fill-amber-400 text-amber-400'
                                : 'text-muted-foreground/50'
                        "
                    />
                </button>
            </div>
            <p class="text-muted-foreground text-xs">Choose one rating.</p>
        </div>

        <template
            v-else-if="
                ctx.builderType(field) === 'long_text' ||
                ctx.builderType(field) === 'address' ||
                field.type === 'textarea'
            "
        >
            <Textarea
                :id="storageKey"
                :placeholder="ctx.getPlaceholder(field)"
                :maxlength="ctx.maxLengthForField(field) ?? undefined"
                :model-value="textAnswer(storageKey)"
                @update:model-value="setTextAnswer(storageKey, $event)"
                rows="4"
            />
            <p
                v-if="ctx.maxLengthForField(field)"
                class="text-muted-foreground mt-1 text-right text-[10px] tabular-nums"
            >
                {{ textAnswer(storageKey).length }} / {{ ctx.maxLengthForField(field) }}
            </p>
        </template>

        <TimeSelect24
            v-else-if="ctx.builderType(field) === 'time'"
            :model-value="textAnswer(storageKey)"
            @update:model-value="setTextAnswer(storageKey, $event)"
        />

        <fieldset
            v-if="isDateRangeField"
            role="group"
            :aria-labelledby="`${storageKey}-label`"
            :aria-describedby="dateRangeError ? `${storageKey}-range-error` : undefined"
            class="grid gap-3"
        >
            <legend class="sr-only">{{ field.label }}</legend>
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="grid gap-1.5">
                    <label :for="`${storageKey}-start`" class="text-xs font-medium">Tanggal mulai</label>
                    <DatePicker
                        :id="`${storageKey}-start`"
                        :model-value="dateRangeEndpoints[0]"
                        class="min-h-11"
                        :aria-invalid="Boolean(dateRangeError)"
                        @update:model-value="setDateRangeEndpoint('start', $event)"
                    />
                </div>
                <div class="grid gap-1.5">
                    <label :for="`${storageKey}-end`" class="text-xs font-medium">Tanggal selesai</label>
                    <DatePicker
                        :id="`${storageKey}-end`"
                        :model-value="dateRangeEndpoints[1]"
                        class="min-h-11"
                        :aria-invalid="Boolean(dateRangeError)"
                        @update:model-value="setDateRangeEndpoint('end', $event)"
                    />
                </div>
            </div>
            <p
                v-if="dateRangeError"
                :id="`${storageKey}-range-error`"
                class="text-destructive text-xs font-medium"
                role="alert"
            >
                {{ dateRangeError }}
            </p>
        </fieldset>

        <FormDateTimePicker
            v-else-if="isDateTimeField"
            :id="storageKey"
            :label="field.label"
            :model-value="textAnswer(storageKey)"
            :min-date-time="dateTimeRule('min_date')"
            :max-date-time="dateTimeRule('max_date')"
            :required="ctx.isRequired(field)"
            :aria-invalid="Boolean(ctx.fieldError(storageKey))"
            @update:model-value="ctx.setAnswer(storageKey, $event)"
        />

        <div
            v-else-if="isBirthDateField"
            role="group"
            :aria-labelledby="`${storageKey}-label`"
            :aria-describedby="birthDateError ? `${storageKey}-error` : undefined"
        >
            <DatePicker
                :id="storageKey"
                :model-value="textAnswer(storageKey)"
                class="min-h-11"
                :aria-invalid="Boolean(birthDateError)"
                @update:model-value="setTextAnswer(storageKey, $event)"
            />
            <p
                v-if="birthDateError"
                :id="`${storageKey}-error`"
                class="text-destructive mt-1.5 text-xs font-medium"
                role="alert"
            >
                {{ birthDateError }}
            </p>
        </div>

        <DatePicker
            v-else-if="ctx.builderType(field) === 'date' || field.type === 'datePicker'"
            :id="storageKey"
            :model-value="textAnswer(storageKey)"
            class="min-h-11"
            @update:model-value="setTextAnswer(storageKey, $event)"
        />

        <div v-else-if="ctx.isCheckboxLike(field)" class="flex flex-col gap-1.5">
            <label
                v-for="row in ctx.getOptionRows(field)"
                :key="row.label"
                class="border-border bg-card text-foreground hover:border-primary/30 hover:bg-muted/40 flex cursor-pointer items-center gap-3 rounded-xl border px-3 py-2 text-sm font-medium shadow-xs transition-[border-color,background-color] duration-200 ease-[cubic-bezier(0.22,1,0.36,1)]"
            >
                <Checkbox
                    :id="`${storageKey}-${row.label}`"
                    :model-value="ctx.isCheckboxSelected(storageKey, row.label)"
                    @update:model-value="
                        (value: boolean | 'indeterminate') =>
                            ctx.onCheckboxToggle(storageKey, row.label, value === true)
                    "
                />
                <div
                    v-if="row.type === 'image' && row.imageSrc"
                    class="border-border size-16 shrink-0 overflow-hidden rounded-md border"
                >
                    <img :src="row.imageSrc" alt="" class="size-full object-cover" />
                </div>
                <span v-else>{{ row.label }}</span>
            </label>
        </div>

        <div v-else-if="ctx.isRadioLike(field)" class="flex flex-col gap-1.5">
            <label
                v-for="row in ctx.getOptionRows(field)"
                :key="row.label"
                class="border-border bg-card text-foreground hover:border-primary/30 hover:bg-muted/40 flex cursor-pointer items-center gap-3 rounded-xl border px-3 py-2 text-sm font-medium shadow-xs transition-[border-color,background-color] duration-200 ease-[cubic-bezier(0.22,1,0.36,1)]"
            >
                <input
                    type="radio"
                    :name="`${field.name}-${participationSlot.slotIndex ?? 'lead'}`"
                    :value="row.label"
                    :checked="textAnswer(storageKey) === row.label"
                    class="accent-primary size-4"
                    @change="() => ctx.setAnswer(storageKey, row.label)"
                />
                <div
                    v-if="row.type === 'image' && row.imageSrc"
                    class="border-border size-16 shrink-0 overflow-hidden rounded-md border"
                >
                    <img :src="row.imageSrc" alt="" class="size-full object-cover" />
                </div>
                <span v-else>{{ row.label }}</span>
            </label>
        </div>

        <div
            v-else-if="isDuClassField"
            role="radiogroup"
            :aria-label="field.label"
            class="flex max-h-96 flex-col gap-2 overflow-y-auto pr-1"
        >
            <label
                v-for="row in ctx.getOptionRows(field)"
                :key="row.label"
                class="has-[:focus-visible]:ring-ring/30 flex cursor-pointer items-center justify-between gap-3 rounded-xl border px-3 py-3 text-sm transition-colors has-[:focus-visible]:ring-[3px]"
                :class="
                    textAnswer(storageKey) === row.label
                        ? 'border-primary bg-primary/10 text-foreground'
                        : 'border-border bg-card text-foreground hover:border-primary/40 hover:bg-muted/40'
                "
            >
                <input
                    type="radio"
                    class="sr-only"
                    :name="`${storageKey}-du-class`"
                    :value="row.label"
                    :checked="textAnswer(storageKey) === row.label"
                    @change="() => ctx.setAnswer(storageKey, row.label)"
                />
                <span class="min-w-0 font-medium break-words">{{ row.label }}</span>
                <Check
                    class="size-4 shrink-0"
                    :class="textAnswer(storageKey) === row.label ? 'text-primary opacity-100' : 'opacity-0'"
                    aria-hidden="true"
                />
            </label>
        </div>

        <SearchableSelect
            v-else-if="isSearchableDropdown"
            :id="storageKey"
            :model-value="textAnswer(storageKey)"
            :options="searchableDropdownOptions"
            :placeholder="ctx.getPlaceholder(field) || 'Select an option'"
            search-placeholder="Cari opsi"
            empty-text="Tidak ada opsi yang cocok."
            :aria-label="field.label"
            :aria-invalid="ctx.fieldError(storageKey) ? true : undefined"
            :show-initials="false"
            class="h-11 min-h-11"
            @update:model-value="setTextAnswer(storageKey, $event)"
        />

        <StyledSelect
            v-else-if="
                (ctx.builderType(field) === 'dropdown' || field.type === 'select') && !ctx.isMultipleSelect(field)
            "
            :id="storageKey"
            :model-value="textAnswer(storageKey)"
            :options="ctx.getOptionRows(field)"
            :placeholder="ctx.getPlaceholder(field) || 'Select an option'"
            :aria-label="field.label"
            class="h-11 min-h-11"
            @update:model-value="setTextAnswer(storageKey, $event)"
        />

        <div v-else-if="isFileField" class="space-y-1.5">
            <FormFillUploadField
                v-if="isMultipleUpload"
                :files="selectedFiles"
                :preview-urls="fillReady() ? multipleFilePreviewUrls : []"
                :image="ctx.builderType(field) === 'image_upload'"
                :accept="uploadAcceptValue"
                :hint="ctx.fileHint(field)"
                :row-state="multipleFileRowState"
                :row-states="multipleFileRowStates"
                :row-error-messages="multipleFileRowErrorMessages"
                :field-error="ctx.fieldError(storageKey) ?? ''"
                :max-files="multipleUploadLimits.maxFiles"
                :max-total-size-kb="multipleUploadLimits.maxTotalSizeKb"
                :progress="ctx.submitProgress"
                :disabled="ctx.answerForm.processing"
                @select-files="pickFiles"
                @remove-file="ctx.removeFileUpload(storageKey, $event)"
            />
            <FileUploadCard
                v-else
                :state="fileCardState"
                :idle-label="fileCardIdleLabel"
                :hint="ctx.fileHint(field)"
                :accept="uploadAcceptValue"
                :file-name="selectedFile?.name ?? ''"
                :file-size="selectedFile?.size ?? 0"
                :mime="selectedFile?.type ?? ''"
                :progress="ctx.submitProgress"
                :preview-url="filePreviewUrl"
                :error-message="ctx.fieldError(storageKey) ?? ''"
                :disabled="ctx.answerForm.processing"
                @pick="pickFile"
                @cancel="ctx.cancelSubmit"
                @remove="ctx.clearFileUpload(storageKey)"
            />
            <button
                v-if="filePreviewUrl"
                type="button"
                class="text-muted-foreground hover:text-foreground focus-visible:ring-ring/30 rounded-md text-xs underline-offset-2 outline-none hover:underline focus-visible:ring-[3px]"
                @click="openLightbox"
            >
                Lihat ukuran penuh
            </button>
        </div>
    </CardContent>
</template>
