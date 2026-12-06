<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { IBuilderField, IFieldOptionEntry } from '@/types/form-builder';
import type { TFormPurpose } from '@/types/form';
import { normalizePublicStorageUrl } from '@/lib/publicStorageUrl';
import { readMetaBoolean, readRuleSet } from '@/lib/formFieldMetadata';
import { updateBirthDatePresetMetadata } from '@/components/modules/builder/formBuilderDatePreset';
import { updateFormBuilderDateRangeMetadata } from '@/components/modules/builder/formBuilderDateRange';
import {
    convertFormDateBound,
    formDateTimeInputValue,
    serializeFormDateTimeInput,
    type TFormDateTimeBoundEdge,
} from '@/lib/formDateTime';
import { createUuid } from '@/lib/uuid';
import {
    DEFAULT_ALLOWED_MIME_TYPES,
    DEFAULT_UPLOAD_LIMITS,
    formatAllowedMimeTypesAsExtensions,
    normalizeUploadLimit,
    setUploadMultipleMetadata,
    toggleAllowedMimeType,
    UPLOAD_FORMAT_OPTIONS,
} from '@/components/modules/builder/fieldMapping';
import {
    fieldMaxLengthLimits,
    formatMaxLengthNumber,
    maxLengthHint,
    readMaxLengthState,
    sanitizeMaxLengthInput,
    stripNonDigits,
} from '@/lib/fieldMaxLength';
import BuilderImageUploadCard from '@/components/modules/builder/BuilderImageUploadCard.vue';
import DuCourseSyncCard from '@/components/modules/builder/DuCourseSyncCard.vue';
import DuFieldOptionMappingCard from '@/components/modules/builder/DuFieldOptionMappingCard.vue';
import { duFlagState } from '@/components/modules/builder/duFieldMapping';
import { useDuCourseCatalog } from '@/hooks/useDuCourseCatalog';
import { useDuCourseSync } from '@/hooks/useDuCourseSync';
import { useToastNotifications } from '@/hooks/useToastNotifications';
import { routes } from '@/lib/routes';
import { FIELD_TONE_CHIP_CLASS, resolveFieldTypeMeta } from '@/components/modules/builder/fieldTypePresentation';
import { Switch } from '@/components/ui/switch';
import { SimpleSelect, type SimpleSelectOption } from '@/components/ui/simple-select';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Button } from '@/components/ui/button';
import { Info, Plus, X } from 'lucide-vue-next';

const props = withDefaults(
    defineProps<{
        field: IBuilderField;
        /** Endpoint `POST {form}/images`. Kosong = unggah belum tersedia (mis. draf belum siap). */
        uploadUrl?: string;
        /** Tampilkan integrasi redeem DU; hanya builder form asli yang mengaktifkan. */
        allowDuIntegration?: boolean;
        /** D-Kelas memakai field sistem DU; toggle redeem pada field kustom disembunyikan. */
        purpose?: TFormPurpose;
        /** Field yang saat ini memegang flag redeem DU (null = belum ada owner). */
        duOwnerId?: string | null;
        /** Label owner untuk hint; hanya dipakai saat toggle field ini diblokir. */
        duOwnerLabel?: string;
    }>(),
    { uploadUrl: '', allowDuIntegration: false, purpose: 'registration', duOwnerId: null, duOwnerLabel: '' }
);

const emit = defineEmits<{
    (event: 'update:field', field: IBuilderField): void;
}>();

const config = computed(() => resolveFieldTypeMeta(props.field.type));
const isLockedSystemField = computed(
    () => props.field.name === 'du_course_uid' && props.field.metadata?.locked === true
);
const withTime = computed(() => readMetaBoolean(props.field.metadata ?? {}, 'withTime'));
const isBirthDatePreset = computed(() => props.field.metadata?.validationPreset === 'birth_date');
const isDateRange = computed(() => readMetaBoolean(props.field.metadata ?? {}, 'range'));

type TDateTimeRuleKey = 'min_date' | 'max_date';
type TDateAgeKey = 'minAge' | 'maxAge';

/** Integrasi redeem DU hanya untuk field pilihan kustom, bukan field sistem DU. */
const duFieldEligible = computed<boolean>(
    () =>
        props.allowDuIntegration &&
        props.purpose !== 'd_kelas' &&
        !isLockedSystemField.value &&
        (props.field.type === 'dropdown' || props.field.type === 'radio')
);
const duRedeemEnabled = computed<boolean>(() => props.field.metadata?.du_redeem_enabled === true);
const hasFieldOptions = computed<boolean>(() => optionRows().length > 0);
const isDuOwner = computed<boolean>(() => duRedeemEnabled.value || props.field.id === props.duOwnerId);
const hasOtherDuOwner = computed<boolean>(() => props.duOwnerId != null && props.duOwnerId !== props.field.id);
const duFlag = computed(() =>
    duFlagState({
        eligible: duFieldEligible.value,
        isOwner: isDuOwner.value,
        hasOptions: hasFieldOptions.value,
        hasOtherOwner: hasOtherDuOwner.value,
    })
);
/** Toggle tampil untuk semua field pilihan; status disabled menjelaskan alasannya. */
const showDuRedeemToggle = computed<boolean>(() => duFlag.value !== 'hidden');
const duToggleDisabled = computed<boolean>(
    () => duFlag.value === 'disabled-owner' || duFlag.value === 'disabled-no-options'
);
const duToggleHint = computed<string>(() => {
    if (duFlag.value === 'disabled-owner') {
        return `Redeem DU sedang dipakai field ${props.duOwnerLabel}. Matikan di field itu untuk memilih field lain.`;
    }

    if (duFlag.value === 'disabled-no-options') return 'Tambahkan opsi dulu sebelum mengaktifkan Redeem DU.';

    return '';
});
const optionsLocked = computed<boolean>(() => duFieldEligible.value && isDuOwner.value);

const {
    catalog: duCatalog,
    loading: duCatalogLoading,
    error: duCatalogError,
    refresh: refreshDuCatalog,
    ensureLoaded: ensureDuCatalog,
} = useDuCourseCatalog(routes.admin.duCourses.index);
const { syncing: duCatalogSyncing, sync: syncDuCatalog } = useDuCourseSync(routes.admin.duCourses.sync);
const { showErrorToast } = useToastNotifications();

watch(
    () => optionsLocked.value,
    (isMappingVisible) => {
        if (isMappingVisible) void ensureDuCatalog();
    },
    { immediate: true }
);

/** Sync meremajakan cache server lalu memuat ulang katalog; kegagalan sudah ditangani toast. */
async function syncDuCatalogThenRefresh(): Promise<void> {
    const ok = await syncDuCatalog();

    if (ok) await refreshDuCatalog();
}

function setDuRedeemEnabled(enabled: boolean): void {
    updateMeta('du_redeem_enabled', enabled);
}

function onDuRedeemChange(event: Event): void {
    if (!(event.target instanceof HTMLInputElement)) return;

    const shouldEnable = event.target.checked;

    if (!shouldEnable) {
        setDuRedeemEnabled(false);
        return;
    }

    if (hasOtherDuOwner.value) {
        event.target.checked = false;
        showErrorToast(`Matikan Redeem DU di field ${props.duOwnerLabel} dulu.`);
        return;
    }

    if (!hasFieldOptions.value) {
        event.target.checked = false;
        showErrorToast('Tambahkan opsi dulu sebelum mengaktifkan Redeem DU.');
        return;
    }

    setDuRedeemEnabled(true);
}

// --- helpers to mutate without losing reactivity ---
function update<K extends keyof IBuilderField>(key: K, value: IBuilderField[K]) {
    if (isLockedSystemField.value && key !== 'label' && key !== 'description') return;
    emit('update:field', { ...props.field, [key]: value });
}
/** Pilihan format isian; satu daftar dengan pola yang dipakai halaman isi dan backend. */
const FORMAT_OPTIONS: SimpleSelectOption[] = [
    { value: 'none', label: 'Teks bebas' },
    { value: 'number', label: 'Hanya angka' },
    { value: 'tel', label: 'Nomor WhatsApp' },
    { value: 'email', label: 'Email' },
    { value: 'nik', label: 'NIK, 16 angka' },
    { value: 'nim', label: 'NIM, 5 sampai 20 angka' },
    { value: 'postal_code', label: 'Kode pos, 5 angka' },
];
const NUMBER_FORMAT_OPTIONS: SimpleSelectOption[] = [...FORMAT_OPTIONS, { value: 'currency', label: 'Nominal Rupiah' }];

/** Format isian hanya relevan untuk field teks, angka, dan telepon. */
const supportsInputFormat = computed<boolean>(() =>
    ['short_text', 'long_text', 'number', 'phone', 'email'].includes(props.field.type)
);
const inputFormatOptions = computed<SimpleSelectOption[]>(() =>
    props.field.type === 'number' ? NUMBER_FORMAT_OPTIONS : FORMAT_OPTIONS
);

const currentFormat = computed<string>(() => {
    const rules = props.field.metadata?.rules;

    if (rules === null || typeof rules !== 'object') return 'none';

    const format = (rules as Record<string, unknown>).format;

    return typeof format === 'string' && format !== '' ? format : 'none';
});

/** `none` menghapus kunci agar payload tetap bersih, bukan menyimpan penanda kosong. */
function setFormat(value: string): void {
    if (value === 'currency' && props.field.type !== 'number') return;

    const rules: Record<string, unknown> =
        props.field.metadata?.rules !== null && typeof props.field.metadata?.rules === 'object'
            ? { ...(props.field.metadata?.rules as Record<string, unknown>) }
            : {};

    if (value === 'none') {
        delete rules.format;
    } else {
        rules.format = value;
    }

    updateMeta('rules', rules);
}

function updateMeta(key: string, value: unknown) {
    if (isLockedSystemField.value) return;
    const meta = { ...(props.field.metadata || {}) };
    meta[key] = value;
    emit('update:field', { ...props.field, metadata: meta });
}

function setDateTimeMode(enabled: boolean): void {
    const metadata: IBuilderField['metadata'] = { ...(props.field.metadata || {}), withTime: enabled };
    const rules = { ...readRuleSet(props.field.metadata ?? {}) };
    const boundEdges: Array<[TDateTimeRuleKey, TFormDateTimeBoundEdge]> = [
        ['min_date', 'min'],
        ['max_date', 'max'],
    ];

    for (const [key, edge] of boundEdges) {
        const value = rules[key];
        if (typeof value === 'string' && value !== '') {
            rules[key] = convertFormDateBound(value, enabled, edge);
        }
    }

    if (enabled) {
        delete metadata.validationPreset;
        delete metadata.minAge;
        delete metadata.maxAge;
    }

    metadata.rules = rules;
    emit('update:field', { ...props.field, metadata });
}

function setBirthDatePreset(enabled: boolean): void {
    const metadata = updateBirthDatePresetMetadata(props.field.metadata ?? {}, enabled);
    emit('update:field', { ...props.field, metadata });
}

function setDateRangeMode(enabled: boolean): void {
    const metadata = updateFormBuilderDateRangeMetadata(props.field.metadata ?? {}, enabled);
    emit('update:field', { ...props.field, metadata });
}

function birthDateAgeValue(key: TDateAgeKey): string {
    const value = props.field.metadata?.[key];

    if (typeof value === 'number' && Number.isSafeInteger(value) && value >= 0) {
        return String(value);
    }

    if (typeof value === 'string' && /^(0|[1-9]\d*)$/.test(value)) {
        return value;
    }

    return '';
}

function updateBirthDateAge(key: TDateAgeKey, value: string | number): void {
    const raw = String(value).trim();
    const metadata: IBuilderField['metadata'] = { ...(props.field.metadata || {}) };

    if (raw === '') {
        delete metadata[key];
    } else {
        const age = Number(raw);
        if (!/^\d+$/.test(raw) || !Number.isSafeInteger(age)) return;
        const otherKey: TDateAgeKey = key === 'minAge' ? 'maxAge' : 'minAge';
        const otherAge = birthDateAgeValue(otherKey);
        if (otherAge !== '' && (key === 'minAge' ? age > Number(otherAge) : age < Number(otherAge))) return;
        metadata[key] = age;
    }

    emit('update:field', { ...props.field, metadata });
}

function dateTimeBoundValue(key: TDateTimeRuleKey): string {
    const value = readRuleSet(props.field.metadata ?? {})[key];

    return typeof value === 'string' ? formDateTimeInputValue(value) : '';
}

function updateDateTimeBound(key: TDateTimeRuleKey, value: string | number): void {
    const serialized = serializeFormDateTimeInput(String(value));
    if (serialized === null) return;

    const rules = { ...readRuleSet(props.field.metadata ?? {}) };
    if (serialized === '') {
        delete rules[key];
    } else {
        rules[key] = serialized;
    }

    updateMeta('rules', rules);
}

// --- option list helpers (for checkbox / radio / dropdown) ---
const newOption = ref('');

function optionRows(): IFieldOptionEntry[] {
    const raw = props.field.options;
    if (!Array.isArray(raw)) return [];
    const rows = raw as IFieldOptionEntry[];
    // Dropdown is intentionally text-only to avoid unstable image option rendering.
    if (props.field.type === 'dropdown') {
        return rows.map((row) => ({
            ...row,
            type: 'text',
            imageUrl: '',
            label: String(row.label ?? ''),
        }));
    }
    return rows;
}

function emitOptions(next: IFieldOptionEntry[]) {
    emit('update:field', { ...props.field, options: next });
}

function addOption() {
    if (isLockedSystemField.value || optionsLocked.value) return;
    const text = newOption.value;
    emitOptions([...optionRows(), { id: createUuid(), type: 'text', label: text, imageUrl: '' }]);
    newOption.value = '';
}

function removeOption(index: number) {
    if (optionsLocked.value) return;
    const opts = [...optionRows()];
    opts.splice(index, 1);
    emitOptions(opts);
}

function toggleOptionType(index: number) {
    if (props.field.type === 'dropdown' || optionsLocked.value) return;
    const opts = [...optionRows()];
    const cur = opts[index];
    opts[index] = { ...cur, type: cur.type === 'text' ? 'image' : 'text' };
    emitOptions(opts);
}

function setOptionLabel(index: number, label: string) {
    if (optionsLocked.value) return;
    const opts = [...optionRows()];
    opts[index] = { ...opts[index], label: String(label ?? '') };
    emitOptions(opts);
}

function setOptionImageUrl(index: number, url: string) {
    if (optionsLocked.value) return;
    const opts = [...optionRows()];
    opts[index] = { ...opts[index], imageUrl: url.trim() };
    emitOptions(opts);
}

function setOptionImageUrlById(optionId: string, url: string) {
    if (optionsLocked.value) return;
    const opts = [...optionRows()];
    const index = opts.findIndex((row) => row.id === optionId);
    if (index === -1) return;
    opts[index] = { ...opts[index], imageUrl: url.trim() };
    emitOptions(opts);
}

function optionPreviewSrc(opt: IFieldOptionEntry): string {
    return opt.imageUrl ? normalizePublicStorageUrl(opt.imageUrl) : '';
}

function imageBlockSrc(): string {
    const raw = props.field.metadata?.imageUrl;
    return typeof raw === 'string' ? normalizePublicStorageUrl(raw) : '';
}

function clearImageBlock(): void {
    updateMeta('imageUrl', '');
}

const maxLengthLimits = computed(() => fieldMaxLengthLimits(props.field.type));
const maxLengthText = ref<string>(readMaxLengthState(props.field.metadata?.maxLength, maxLengthLimits.value).text);

/** Nilai tersimpan di luar batas tipe (data lama): ditandai, tidak di-clamp otomatis. */
const maxLengthStoredValue = computed((): number | null => {
    const raw = props.field.metadata?.maxLength;
    const parsed = typeof raw === 'number' ? raw : Number.parseInt(stripNonDigits(String(raw ?? '')), 10);

    return Number.isFinite(parsed) && parsed > 0 ? Math.floor(parsed) : null;
});
const maxLengthOutOfRange = computed(
    (): boolean =>
        maxLengthStoredValue.value !== null &&
        (maxLengthStoredValue.value < maxLengthLimits.value.min ||
            maxLengthStoredValue.value > maxLengthLimits.value.max)
);
const maxLengthHelper = computed(
    (): string => `${maxLengthHint(maxLengthLimits.value)}. Kosongkan jika tidak dibatasi.`
);

/** Sinkronkan teks input dengan metadata (mis. saat field lain dipilih). */
watch(
    () => [props.field.id, props.field.metadata?.maxLength],
    () => {
        maxLengthText.value = readMaxLengthState(props.field.metadata?.maxLength, maxLengthLimits.value).text;
    }
);

const showPriceInput = computed<boolean>(
    () => props.field.type === 'price' && (props.purpose === 'registration' || props.purpose === 'd_kelas')
);

const priceText = ref<string>('');

watch(
    () => [props.field.id, props.field.metadata?.price],
    () => {
        const raw = props.field.metadata?.price;
        const parsed = typeof raw === 'number' ? raw : Number.parseInt(stripNonDigits(String(raw ?? '')), 10);

        priceText.value = Number.isFinite(parsed) && parsed > 0 ? String(Math.floor(parsed)) : '';
    },
    { immediate: true }
);

/** Digit saja; kosong menghapus harga sehingga field kembali menjadi field biasa. */
function onPriceInput(value: string | number): void {
    const digits = stripNonDigits(String(value ?? ''));
    priceText.value = digits;

    const metadata = { ...(props.field.metadata || {}) };

    if (digits === '') {
        delete metadata.price;
    } else {
        metadata.price = Number.parseInt(digits, 10);
    }

    emit('update:field', { ...props.field, metadata });
}

/**
 * Input teks (bukan number) agar mobile membuka keypad numerik tanpa spinner.
 * Digit disaring; mengetik melebihi batas berhenti di batas tipe (tidak melompat ke
 * angka lain), kosong menghapus batas. Nilai tersimpan yang di luar batas (data lama)
 * tidak diubah sampai user mengetik.
 */
function onMaxLengthInput(v: string | number) {
    const digits = stripNonDigits(String(v ?? ''));

    if (digits === '') {
        maxLengthText.value = '';

        const meta = { ...(props.field.metadata || {}) };
        delete meta.maxLength;
        emit('update:field', { ...props.field, metadata: meta });
        return;
    }

    const sanitized = sanitizeMaxLengthInput(digits, maxLengthLimits.value);

    if (sanitized === null) return;

    maxLengthText.value = String(sanitized);
    updateMeta('maxLength', sanitized);
}

const hasPlaceholder = computed(() =>
    ['short_text', 'long_text', 'email', 'phone', 'number'].includes(props.field.type)
);
const hasOptions = computed(() => ['dropdown', 'checkbox', 'radio'].includes(props.field.type));
const isContent = computed(() => ['heading', 'paragraph', 'divider', 'image'].includes(props.field.type));
const hasAdvancedFlags = computed(
    () => !['heading', 'price', 'paragraph', 'divider', 'banner', 'image'].includes(props.field.type)
);
const uploadType = computed((): 'image_upload' | 'file_upload' | null =>
    props.field.type === 'image_upload' || props.field.type === 'file_upload' ? props.field.type : null
);
const uploadFormats = computed(() => (uploadType.value === null ? [] : UPLOAD_FORMAT_OPTIONS[uploadType.value]));
const allowedMimeTypes = computed(() => {
    if (uploadType.value === null) return [];
    const raw = props.field.metadata.allowed_mime_types;
    const values = Array.isArray(raw) ? raw.filter((value): value is string => typeof value === 'string') : [];
    const supported = DEFAULT_ALLOWED_MIME_TYPES[uploadType.value].filter((mimeType) => values.includes(mimeType));

    return supported.length > 0 ? supported : [...DEFAULT_ALLOWED_MIME_TYPES[uploadType.value]];
});

function setAllowedMimeType(mimeType: string, enabled: boolean): void {
    const next = toggleAllowedMimeType(allowedMimeTypes.value, mimeType, enabled);
    emit('update:field', {
        ...props.field,
        metadata: {
            ...(props.field.metadata || {}),
            allowed_mime_types: next,
            accepts: formatAllowedMimeTypesAsExtensions(next),
        },
    });
}

function setUploadMultiple(enabled: boolean): void {
    const metadata = setUploadMultipleMetadata(props.field.metadata, enabled);
    emit('update:field', { ...props.field, metadata });
}

function onFormatChange(event: Event, mimeType: string): void {
    if (event.target instanceof HTMLInputElement) {
        setAllowedMimeType(mimeType, event.target.checked);
    }
}

function onMultipleChange(event: Event): void {
    if (event.target instanceof HTMLInputElement) {
        setUploadMultiple(event.target.checked);
    }
}

function setUploadLimit(key: 'max_files' | 'max_total_size_mb', value: string | number): void {
    updateMeta(key, normalizeUploadLimit(key, value));
}

function readUploadLimit(value: unknown): number | string | undefined {
    return typeof value === 'number' || typeof value === 'string' ? value : undefined;
}
</script>

<template>
    <div class="flex flex-col gap-6">
        <div class="flex items-center gap-3">
            <div class="grid size-9 shrink-0 place-items-center rounded-lg" :class="FIELD_TONE_CHIP_CLASS[config.tone]">
                <component :is="config.icon" class="size-4" :stroke-width="2.25" aria-hidden="true" />
            </div>
            <div>
                <h3 class="font-display text-foreground text-base font-bold tracking-tight">Properti field</h3>
                <p class="text-muted-foreground text-xs">Tipe: {{ config.label }}</p>
            </div>
        </div>

        <p v-if="isLockedSystemField" class="text-muted-foreground text-sm">
            Field sistem DU terkunci dan dikelola server.
        </p>

        <hr class="app-divider" />

        <div class="flex flex-col gap-2">
            <Label for="field-editor-label" class="text-sm font-medium">Label</Label>
            <Input
                id="field-editor-label"
                :model-value="field.label"
                placeholder="Misal: Nama lengkap"
                class="h-11 text-sm"
                @update:model-value="(v) => update('label', String(v))"
            />
            <p class="text-muted-foreground text-xs">Judul yang tampil di atas kolom.</p>
        </div>

        <div v-if="!isContent && field.type !== 'price'" class="flex flex-col gap-2">
            <Label for="field-editor-description" class="text-sm font-medium">Teks bantu</Label>
            <Textarea
                id="field-editor-description"
                :model-value="field.description"
                placeholder="Opsional, penjelasan singkat untuk pengisi"
                rows="2"
                class="min-h-[4.5rem] text-sm"
                @update:model-value="(v) => update('description', String(v))"
            />
        </div>

        <div v-if="hasPlaceholder" class="flex flex-col gap-2">
            <Label for="field-editor-placeholder" class="text-sm font-medium">Teks petunjuk (placeholder)</Label>
            <Input
                id="field-editor-placeholder"
                :model-value="field.placeholder ?? ''"
                placeholder="Contoh di kolom pengisi"
                class="h-11 text-sm"
                @update:model-value="(v) => update('placeholder', String(v ?? ''))"
            />
            <p class="text-muted-foreground text-xs">
                Kosong = tidak ada petunjuk. Teks abu-abu hanya contoh di UI, bukan nilai tersimpan.
            </p>
        </div>

        <div v-if="['short_text', 'long_text'].includes(field.type)" class="flex flex-col gap-2">
            <Label for="field-editor-max-length" class="text-sm font-medium">Maks. karakter</Label>
            <Input
                id="field-editor-max-length"
                type="text"
                inputmode="numeric"
                pattern="[0-9]*"
                autocomplete="off"
                :model-value="maxLengthText"
                placeholder="Tanpa batas"
                class="h-11 text-sm"
                :aria-invalid="maxLengthOutOfRange"
                :aria-describedby="maxLengthOutOfRange ? 'f-max-length-error' : undefined"
                @update:model-value="onMaxLengthInput"
            />
            <p class="text-muted-foreground text-xs">{{ maxLengthHelper }}</p>
            <p v-if="maxLengthOutOfRange" id="f-max-length-error" class="text-destructive text-xs">
                Nilai tersimpan ({{ maxLengthStoredValue === null ? '' : formatMaxLengthNumber(maxLengthStoredValue) }})
                di luar batas. Isi ulang maksimal {{ formatMaxLengthNumber(maxLengthLimits.max) }} karakter.
            </p>
        </div>

        <div v-if="showPriceInput" class="flex flex-col gap-1.5">
            <Label for="field-editor-price" class="text-xs font-semibold">Harga (Rp)</Label>
            <Input
                id="field-editor-price"
                type="text"
                inputmode="numeric"
                pattern="[0-9]*"
                autocomplete="off"
                :model-value="priceText"
                placeholder="cth. 95000"
                class="text-xs"
                @update:model-value="onPriceInput"
            />
            <p class="text-muted-foreground text-xs">Satu form hanya boleh punya satu harga.</p>
        </div>

        <div v-if="field.type === 'heading'" class="flex flex-col gap-1.5">
            <Label class="text-xs font-semibold">Isi judul</Label>
            <Input
                :model-value="String(field.metadata?.content ?? '')"
                placeholder="Judul bagian"
                class="text-xs"
                @update:model-value="(v) => updateMeta('content', String(v))"
            />
        </div>
        <div v-if="field.type === 'paragraph'" class="flex flex-col gap-1.5">
            <Label class="text-xs font-semibold">Isi paragraf</Label>
            <Textarea
                :model-value="String(field.metadata?.content ?? '')"
                placeholder="Teks penjelasan…"
                rows="3"
                class="text-xs"
                @update:model-value="(v) => updateMeta('content', String(v))"
            />
        </div>

        <div v-if="field.type === 'image'" class="flex flex-col gap-2">
            <Label class="text-xs font-semibold">Gambar tampilan</Label>
            <BuilderImageUploadCard
                :key="field.id"
                :upload-url="uploadUrl"
                :preview-url="imageBlockSrc()"
                :alt="String(field.metadata?.alt ?? '')"
                idle-label="Unggah gambar"
                @uploaded="(url) => updateMeta('imageUrl', url)"
                @cleared="clearImageBlock"
            />
            <Input
                :model-value="String(field.metadata?.imageUrl ?? '')"
                placeholder="atau tempel URL gambar…"
                class="text-[11px]"
                @update:model-value="(v) => updateMeta('imageUrl', String(v ?? '').trim())"
            />
            <div class="flex flex-col gap-1.5">
                <Label class="text-xs font-semibold">Caption (opsional)</Label>
                <Input
                    :model-value="String(field.metadata?.caption ?? '')"
                    placeholder="Keterangan di bawah gambar…"
                    class="text-xs"
                    @update:model-value="(v) => updateMeta('caption', String(v ?? ''))"
                />
            </div>
            <div class="flex flex-col gap-1.5">
                <Label class="text-xs font-semibold">Alt text (aksesibilitas)</Label>
                <Input
                    :model-value="String(field.metadata?.alt ?? '')"
                    placeholder="Deskripsi singkat gambar…"
                    class="text-xs"
                    @update:model-value="(v) => updateMeta('alt', String(v ?? ''))"
                />
            </div>
        </div>

        <div v-if="field.type === 'rating'" class="flex flex-col gap-1.5">
            <Label class="text-xs font-semibold">Jumlah bintang maksimal</Label>
            <Input
                type="number"
                :model-value="Number(field.metadata?.maxStars ?? 5)"
                min="1"
                max="10"
                class="text-xs"
                @update:model-value="(v) => updateMeta('maxStars', Number(v))"
            />
        </div>

        <fieldset v-if="uploadType !== null" class="flex flex-col gap-3">
            <legend class="text-xs font-semibold">Format yang diizinkan</legend>
            <p class="text-muted-foreground text-xs">Pilih format file yang dapat diunggah.</p>
            <div class="grid grid-cols-2 gap-2">
                <label
                    v-for="format in uploadFormats"
                    :key="format.mimeType"
                    class="border-border bg-muted/20 has-[:checked]:border-primary/50 has-[:checked]:bg-primary/5 flex min-h-11 items-center justify-between gap-3 rounded-lg border px-3 py-2 text-sm transition-colors"
                >
                    <span class="font-medium">{{ format.label }}</span>
                    <span class="flex items-center gap-2">
                        <span class="text-muted-foreground text-[10px] font-semibold">
                            {{ allowedMimeTypes.includes(format.mimeType) ? 'ON' : 'OFF' }}
                        </span>
                        <input
                            type="checkbox"
                            class="peer sr-only"
                            :aria-label="format.label"
                            :checked="allowedMimeTypes.includes(format.mimeType)"
                            :disabled="allowedMimeTypes.length === 1 && allowedMimeTypes.includes(format.mimeType)"
                            @change="(event) => onFormatChange(event, format.mimeType)"
                        />
                        <span
                            aria-hidden="true"
                            class="bg-muted after:bg-background peer-checked:bg-primary peer-focus-visible:ring-ring relative h-5 w-9 rounded-full transition-colors peer-focus-visible:ring-2 peer-focus-visible:ring-offset-2 peer-disabled:opacity-50 after:absolute after:top-0.5 after:left-0.5 after:size-4 after:rounded-full after:shadow-sm after:transition-transform peer-checked:after:translate-x-4"
                        />
                    </span>
                </label>
            </div>
            <p class="text-muted-foreground text-xs">Minimal satu format harus tetap aktif.</p>
            <div v-if="field.type === 'image_upload'" class="flex flex-wrap gap-1.5">
                <span
                    class="border-primary/20 bg-primary/8 text-primary rounded-full border px-2 py-0.5 text-[10px] font-semibold"
                >
                    4:3
                </span>
                <span
                    class="border-border bg-background text-muted-foreground rounded-full border px-2 py-0.5 text-[10px] font-semibold"
                >
                    1200 x 900
                </span>
                <span
                    class="rounded-full border border-amber-500/25 bg-amber-500/10 px-2 py-0.5 text-[10px] font-semibold text-amber-700 dark:text-amber-300"
                >
                    area tengah aman
                </span>
            </div>
            <div
                class="border-border/60 bg-muted/20 flex items-center justify-between gap-4 rounded-xl border px-4 py-3"
            >
                <div>
                    <p class="text-sm font-medium">Izinkan beberapa file</p>
                    <p class="text-muted-foreground text-xs">Pengisi dapat memilih lebih dari satu file.</p>
                </div>
                <label class="flex items-center gap-2 text-xs font-semibold">
                    <span>{{ field.metadata.multiple === true ? 'ON' : 'OFF' }}</span>
                    <input
                        type="checkbox"
                        class="peer sr-only"
                        aria-label="Izinkan beberapa file"
                        :checked="field.metadata.multiple === true"
                        @change="onMultipleChange"
                    />
                    <span
                        aria-hidden="true"
                        class="bg-muted after:bg-background peer-checked:bg-primary peer-focus-visible:ring-ring relative h-5 w-9 rounded-full transition-colors peer-focus-visible:ring-2 peer-focus-visible:ring-offset-2 after:absolute after:top-0.5 after:left-0.5 after:size-4 after:rounded-full after:shadow-sm after:transition-transform peer-checked:after:translate-x-4"
                    />
                </label>
            </div>
            <div v-if="field.metadata.multiple === true" class="grid gap-3 sm:grid-cols-2">
                <label class="text-xs font-medium">
                    Maksimal jumlah file
                    <Input
                        type="number"
                        min="1"
                        :max="DEFAULT_UPLOAD_LIMITS.max_files"
                        step="1"
                        class="mt-1.5 h-10 text-sm"
                        :model-value="normalizeUploadLimit('max_files', readUploadLimit(field.metadata.max_files))"
                        @update:model-value="(value) => setUploadLimit('max_files', value)"
                    />
                </label>
                <label class="text-xs font-medium">
                    Batas total ukuran (MB)
                    <Input
                        type="number"
                        min="1"
                        :max="DEFAULT_UPLOAD_LIMITS.max_total_size_mb"
                        step="1"
                        class="mt-1.5 h-10 text-sm"
                        :model-value="
                            normalizeUploadLimit('max_total_size_mb', readUploadLimit(field.metadata.max_total_size_mb))
                        "
                        @update:model-value="(value) => setUploadLimit('max_total_size_mb', value)"
                    />
                </label>
            </div>
        </fieldset>

        <DuCourseSyncCard v-if="isLockedSystemField" :field="field" @update:field="emit('update:field', $event)" />

        <template v-else>
            <label
                v-if="showDuRedeemToggle"
                class="border-border/60 bg-muted/20 flex min-h-11 items-center justify-between gap-4 rounded-xl border px-4 py-3"
                :class="duToggleDisabled ? 'cursor-not-allowed opacity-70' : 'cursor-pointer'"
            >
                <span class="min-w-0">
                    <span class="text-foreground block text-sm font-medium">Redeem code DU</span>
                    <span class="text-muted-foreground block text-xs">
                        Kaitkan opsi kelas ini dengan course DU. Hanya satu field per form yang bisa aktif.
                    </span>
                    <span v-if="duToggleHint" class="text-muted-foreground mt-1 block text-xs">
                        {{ duToggleHint }}
                    </span>
                </span>
                <span class="flex items-center gap-2">
                    <span class="text-muted-foreground text-[10px] font-semibold">
                        {{ duRedeemEnabled ? 'ON' : 'OFF' }}
                    </span>
                    <input
                        id="field-editor-du-redeem"
                        type="checkbox"
                        class="peer sr-only"
                        aria-label="Redeem code DU"
                        :checked="duRedeemEnabled"
                        :disabled="duToggleDisabled"
                        @change="onDuRedeemChange"
                    />
                    <span
                        aria-hidden="true"
                        class="bg-muted after:bg-background peer-checked:bg-primary peer-focus-visible:ring-ring relative h-5 w-9 rounded-full transition-colors peer-focus-visible:ring-2 peer-focus-visible:ring-offset-2 peer-disabled:opacity-50 after:absolute after:top-0.5 after:left-0.5 after:size-4 after:rounded-full after:shadow-sm after:transition-transform peer-checked:after:translate-x-4"
                    />
                </span>
            </label>

            <div v-if="hasOptions && optionsLocked" class="flex flex-col gap-2">
                <Label class="text-xs font-semibold">Daftar opsi</Label>
                <p class="text-muted-foreground text-[10px]">
                    Opsi terkunci selama redeem code DU aktif. Matikan toggle untuk mengubah opsi.
                </p>
                <ul class="flex flex-col gap-2">
                    <li
                        v-for="(opt, i) in optionRows()"
                        :key="opt.id || i"
                        class="border-border bg-muted/30 text-foreground rounded-xl border px-3 py-2 text-sm break-words"
                    >
                        {{ opt.label }}
                    </li>
                </ul>
            </div>

            <div v-else-if="hasOptions" class="flex flex-col gap-2">
                <Label class="text-xs font-semibold">Daftar opsi</Label>
                <p class="text-muted-foreground text-[10px]">
                    {{
                        field.type === 'dropdown'
                            ? 'Satu baris satu pilihan teks untuk dropdown.'
                            : 'Tiap opsi bisa teks saja atau gambar saja (pakai tombol ganti).'
                    }}
                </p>
                <div class="flex flex-col gap-2">
                    <div
                        v-for="(opt, i) in optionRows()"
                        :key="opt.id || i"
                        class="border-border bg-muted/30 rounded-xl border p-2.5"
                    >
                        <div class="flex items-start gap-2">
                            <div class="flex min-w-0 flex-1 flex-col gap-2">
                                <div class="flex items-center justify-between">
                                    <span class="text-muted-foreground text-[10px] font-bold tracking-wider uppercase">
                                        Opsi {{ i + 1 }} ({{ opt.type === 'text' ? 'teks' : 'gambar' }})
                                    </span>
                                    <button
                                        v-if="field.type !== 'dropdown'"
                                        type="button"
                                        @click="toggleOptionType(i)"
                                        class="text-primary text-[9px] font-bold underline-offset-2 hover:underline"
                                    >
                                        {{ opt.type === 'text' ? 'Pakai gambar' : 'Pakai teks' }}
                                    </button>
                                </div>

                                <div v-if="opt.type === 'text'">
                                    <Input
                                        :model-value="opt.label"
                                        placeholder="Teks opsi"
                                        class="text-xs"
                                        @update:model-value="(v) => setOptionLabel(i, String(v ?? ''))"
                                    />
                                </div>
                                <div v-else class="flex flex-col gap-1.5">
                                    <BuilderImageUploadCard
                                        :upload-url="uploadUrl"
                                        :preview-url="optionPreviewSrc(opt)"
                                        :alt="opt.label"
                                        idle-label="Unggah gambar"
                                        @uploaded="(url) => setOptionImageUrlById(opt.id, url)"
                                        @cleared="setOptionImageUrlById(opt.id, '')"
                                    />
                                    <Input
                                        :model-value="opt.imageUrl"
                                        placeholder="URL gambar"
                                        class="text-[11px]"
                                        @update:model-value="(v) => setOptionImageUrl(i, String(v ?? ''))"
                                    />
                                    <div class="flex flex-wrap gap-1.5">
                                        <span
                                            class="border-primary/20 bg-primary/8 text-primary rounded-full border px-2 py-0.5 text-[10px] font-semibold"
                                        >
                                            1:1
                                        </span>
                                        <span
                                            class="border-border bg-background text-muted-foreground rounded-full border px-2 py-0.5 text-[10px] font-semibold"
                                        >
                                            800 x 800
                                        </span>
                                    </div>
                                    <!-- Keep the option label synced for accessibility fallback. -->
                                    <div class="hidden">
                                        <Input
                                            :model-value="opt.label"
                                            placeholder="Label aksesibilitas"
                                            @update:model-value="(v) => setOptionLabel(i, String(v ?? ''))"
                                        />
                                    </div>
                                </div>
                            </div>

                            <div class="flex shrink-0 flex-col gap-1">
                                <button
                                    type="button"
                                    class="text-muted-foreground hover:bg-destructive/10 hover:text-destructive flex size-8 items-center justify-center transition-colors"
                                    title="Hapus opsi"
                                    @click="removeOption(i)"
                                >
                                    <X class="size-3.5" />
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="mt-1 flex gap-2">
                    <Button
                        variant="outline"
                        size="sm"
                        class="w-full text-xs font-bold"
                        type="button"
                        @click="addOption"
                    >
                        <Plus class="mr-1 size-3.5" />Tambah opsi
                    </Button>
                </div>
            </div>

            <DuFieldOptionMappingCard
                v-if="optionsLocked"
                :field="field"
                :catalog="duCatalog"
                :loading="duCatalogLoading"
                :syncing="duCatalogSyncing"
                :error="duCatalogError"
                @update:field="emit('update:field', $event)"
                @sync="syncDuCatalogThenRefresh"
            />
        </template>

        <div v-if="hasAdvancedFlags && !isLockedSystemField" class="mt-2 space-y-4">
            <hr class="app-divider" />
            <p class="text-foreground text-sm font-semibold">Lanjutan</p>
            <div
                class="border-border/60 bg-muted/20 flex items-center justify-between gap-4 rounded-xl border px-4 py-3"
            >
                <div class="min-w-0">
                    <Label class="text-sm font-medium">Anggota tim bisa ubah (lampiran)</Label>
                    <p class="text-muted-foreground text-xs">
                        Untuk alur tim: undangan bisa mengubah field ini saat konfirmasi.
                    </p>
                </div>
                <Switch :model-value="!!field.is_append" @update:model-value="(v) => update('is_append', Boolean(v))" />
            </div>
            <div
                class="border-border/60 bg-muted/20 flex items-center justify-between gap-4 rounded-xl border px-4 py-3"
            >
                <div class="min-w-0">
                    <Label class="text-sm font-medium">Duplikat per peserta (paket / bundle)</Label>
                    <p class="text-muted-foreground text-xs">
                        Ulang field ini untuk setiap anggota tambahan pada pendaftaran paket.
                    </p>
                </div>
                <Switch
                    :model-value="field.metadata?.duplicatable === true"
                    @update:model-value="(v) => updateMeta('duplicatable', Boolean(v))"
                />
            </div>
            <p class="text-muted-foreground flex items-start gap-1.5 text-[11px] leading-snug">
                <Info class="mt-px size-3 shrink-0" aria-hidden="true" />
                <span class="min-w-0">
                    Berlaku hanya untuk pendaftaran tim atau paket, bukan pendaftaran perorangan.
                </span>
            </p>

            <hr class="app-divider" />

            <div v-if="supportsInputFormat" class="border-border/60 bg-muted/20 space-y-2 rounded-xl border px-4 py-3">
                <Label class="text-sm font-medium">Format isian</Label>
                <p class="text-muted-foreground text-xs">
                    Validasi otomatis isi field ini, berlaku di desktop dan ponsel.
                </p>
                <SimpleSelect
                    :model-value="currentFormat"
                    :options="inputFormatOptions"
                    aria-label="Format isian"
                    @update:model-value="setFormat"
                />
            </div>
        </div>

        <div v-if="field.type === 'date'" class="border-border/60 bg-muted/20 space-y-3 rounded-xl border px-4 py-3">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <Label for="field-editor-birth-date-preset" class="text-sm font-medium">Tanggal lahir</Label>
                    <p class="text-muted-foreground text-xs">Validasi tanggal dan umur berdasarkan kalender WIB.</p>
                </div>
                <Switch
                    id="field-editor-birth-date-preset"
                    :model-value="isBirthDatePreset"
                    :disabled="isDateRange"
                    @update:model-value="(value) => setBirthDatePreset(Boolean(value))"
                />
            </div>

            <div class="flex items-center justify-between gap-4">
                <div>
                    <Label for="field-editor-date-range" class="text-sm font-medium">Rentang tanggal</Label>
                    <p class="text-muted-foreground text-xs">
                        Pengisi memilih tanggal mulai dan selesai dalam satu field.
                    </p>
                </div>
                <Switch
                    id="field-editor-date-range"
                    :model-value="isDateRange"
                    :disabled="withTime || isBirthDatePreset"
                    @update:model-value="(value) => setDateRangeMode(Boolean(value))"
                />
            </div>

            <div v-if="isBirthDatePreset" class="grid gap-3 sm:grid-cols-2">
                <div class="flex flex-col gap-1.5">
                    <Label for="field-editor-min-age" class="text-xs font-medium">Usia minimum</Label>
                    <Input
                        id="field-editor-min-age"
                        type="number"
                        min="0"
                        step="1"
                        :max="birthDateAgeValue('maxAge') || undefined"
                        :model-value="birthDateAgeValue('minAge')"
                        placeholder="Opsional"
                        class="h-10 text-xs"
                        @update:model-value="(value) => updateBirthDateAge('minAge', value)"
                    />
                </div>
                <div class="flex flex-col gap-1.5">
                    <Label for="field-editor-max-age" class="text-xs font-medium">Usia maksimum</Label>
                    <Input
                        id="field-editor-max-age"
                        type="number"
                        :min="birthDateAgeValue('minAge') || '0'"
                        step="1"
                        :model-value="birthDateAgeValue('maxAge')"
                        placeholder="Opsional"
                        class="h-10 text-xs"
                        @update:model-value="(value) => updateBirthDateAge('maxAge', value)"
                    />
                </div>
                <p class="text-muted-foreground text-xs sm:col-span-2">
                    Kosongkan batas yang tidak diperlukan. Batas umur bersifat inklusif.
                </p>
            </div>

            <div class="flex items-center justify-between gap-4">
                <div>
                    <Label for="field-editor-with-time" class="text-sm font-medium">Sertakan jam</Label>
                    <p class="text-muted-foreground text-xs">
                        {{
                            isBirthDatePreset || isDateRange
                                ? 'Tidak dapat digunakan bersama preset tanggal lahir atau rentang tanggal.'
                                : 'Tanggal dan jam disimpan sebagai waktu WIB.'
                        }}
                    </p>
                </div>
                <Switch
                    id="field-editor-with-time"
                    :model-value="withTime"
                    :disabled="isBirthDatePreset || isDateRange"
                    @update:model-value="(value) => setDateTimeMode(Boolean(value))"
                />
            </div>

            <div v-if="withTime" class="grid gap-3">
                <div class="flex flex-col gap-1.5">
                    <Label for="field-editor-min-date" class="text-xs font-medium">Tanggal dan jam minimum</Label>
                    <Input
                        id="field-editor-min-date"
                        type="datetime-local"
                        :model-value="dateTimeBoundValue('min_date')"
                        :max="dateTimeBoundValue('max_date') || undefined"
                        class="h-10 text-xs"
                        @update:model-value="(value) => updateDateTimeBound('min_date', value)"
                    />
                </div>
                <div class="flex flex-col gap-1.5">
                    <Label for="field-editor-max-date" class="text-xs font-medium">Tanggal dan jam maksimum</Label>
                    <Input
                        id="field-editor-max-date"
                        type="datetime-local"
                        :model-value="dateTimeBoundValue('max_date')"
                        :min="dateTimeBoundValue('min_date') || undefined"
                        class="h-10 text-xs"
                        @update:model-value="(value) => updateDateTimeBound('max_date', value)"
                    />
                </div>
                <p class="text-muted-foreground text-xs">
                    Batas berlaku inklusif dan membandingkan tanggal beserta jam.
                </p>
            </div>
        </div>

        <div v-if="!isContent && field.type !== 'price' && !isLockedSystemField" class="mt-2">
            <hr class="app-divider mb-5" />
            <div
                class="border-border/60 bg-muted/20 flex items-center justify-between gap-4 rounded-xl border px-4 py-3"
            >
                <div>
                    <Label class="text-sm font-medium">Wajib diisi</Label>
                    <p class="text-muted-foreground text-xs">Pengguna harus mengisi field ini</p>
                </div>
                <Switch :model-value="!!field.required" @update:model-value="(v) => update('required', Boolean(v))" />
            </div>
        </div>
    </div>
</template>
