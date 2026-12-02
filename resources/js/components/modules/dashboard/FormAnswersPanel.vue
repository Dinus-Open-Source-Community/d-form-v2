<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { currentOrigin } from '@/adapters/browser/navigation';
import { onDocumentEvent } from '@/adapters/browser/domEvents';
import { matchesMediaQuery } from '@/adapters/browser/mediaQuery';
import { readFieldMetadata, readMetaBuilderType, readMetaText, readMetadataBag } from '@/lib/formFieldMetadata';
import {
    answerPreview,
    formSubmissionReviewActionLabel,
    formSubmissionReviewIsPending,
    humanizeSubmissionKey,
    submissionInvitationBadge,
    submissionReviewBadge,
    submissionRowLocked,
} from '@/lib/formSubmissionsUi';
import { duIssuanceBadge } from '@/lib/duSubmissionUi';
import { formatDateTime } from '@/lib/dateTime';
import { userAvatarSeed } from '@/lib/userAvatarFallback';
import { routes } from '@/lib/routes';
import AppPagination from '@/components/core/AppPagination.vue';
import EmptyState from '@/components/core/EmptyState.vue';
import UserAvatarFallback from '@/components/core/UserAvatarFallback.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Check, ClipboardList, Download, Eye, FileArchive, FileSpreadsheet, FileText, X } from 'lucide-vue-next';
import { isDisplayOnlyBuilderType } from '@/lib/formFieldContract';
import type { IBackendField } from '@/types/form-builder';
import BulkFormAnswerReviewDialog from '@/components/modules/dashboard/BulkFormAnswerReviewDialog.vue';
import FormAnswerDetailSheet from '@/components/modules/dashboard/FormAnswerDetailSheet.vue';
import FormAnswerMobileList from '@/components/modules/dashboard/FormAnswerMobileList.vue';
import FormAnswerToolbar from '@/components/modules/dashboard/FormAnswerToolbar.vue';
import { usePaginationNavigation } from '@/hooks/usePaginationNavigation';
import { useFormSubmissionFilters } from '@/hooks/useFormSubmissionFilters';
import { useFormSubmissionReview } from '@/hooks/useFormSubmissionReview';
import { useFormSubmissionBulkReview } from '@/hooks/useFormSubmissionBulkReview';
import {
    FORM_ANSWER_BULK_REVIEW_MAX_SELECTION,
    FORM_ANSWER_TABLE_FIXED_COLUMNS,
    FORM_ANSWER_TABLE_MAX_COLUMNS,
} from '@/constants/formAnswerReview';
import type { IDuCourseOption } from '@/types/du';
import type { IFormSubmissionQuery, ISubmissionsPagination } from '@/types/formSubmissions';
import type { TFormPurpose } from '@/types/form';

/**
 * Tab Jawaban halaman edit form: tabel desktop, daftar mobile, toolbar filter,
 * export, bulk review, dan drawer detail. Komponen ini tidak mengambil data awal;
 * daftar jawaban datang dari props halaman yang dimuat saat tab pertama dibuka.
 */
const props = withDefaults(
    defineProps<{
        submissions?: IFormSubmission[];
        submissionsCount?: number;
        submissionsPagination?: ISubmissionsPagination;
        fields: IBackendField[];
        referralEnabled: boolean;
        /** Filter aktif dari query string. */
        query: IFormSubmissionQuery;
        /** ID yang boleh dipilih lewat "pilih semua" lintas halaman. */
        selectableSubmissionIds?: readonly string[];
        bulkSelectableTotal?: number;
        bulkSelectableLimit?: number;
        /** URL unduhan jawaban: `csv` per field, `zip` per pengirim beserta berkas. */
        exportUrls: { csv: string; zip: string };
        eventId: string;
        formId: string;
        purpose: TFormPurpose;
        /** True bila form sudah pernah menerima jawaban (beda dari hasil filter kosong). */
        hasSubmissions?: boolean;
        /** Katalog course DU aktif untuk drawer jawaban; kosong untuk form tanpa integrasi DU. */
        duCatalog?: IDuCourseOption[];
        /** True untuk form mode tim: tampilkan kolom status undangan anggota. */
        invitationStatusVisible?: boolean;
    }>(),
    {
        submissions: () => [],
        selectableSubmissionIds: () => [],
        bulkSelectableTotal: 0,
        bulkSelectableLimit: 0,
        hasSubmissions: false,
        duCatalog: () => [],
        invitationStatusVisible: false,
    }
);

/** Status buka menu Export di tab jawaban; dikendalikan eksplisit dari trigger native. */
const isExportMenuOpen = ref(false);
const exportTriggerRef = ref<InstanceType<typeof Button> | null>(null);

/** Buka/tutup menu Export. */
function toggleExportMenu(): void {
    if (isExportMenuOpen.value) {
        isExportMenuOpen.value = false;
        return;
    }
    isExportMenuOpen.value = true;
}

/** Elemen trigger untuk anchor posisi menu; tanpa DropdownMenuTrigger tidak ada anchor otomatis. */
const exportTriggerElement = computed<HTMLElement | undefined>(() => {
    const element = exportTriggerRef.value?.$el;
    return element instanceof HTMLElement ? element : undefined;
});

/** Fokus kembali ke trigger Export; tanpa DropdownMenuTrigger tidak ada komponen yang mengurusnya. */
function focusExportTrigger(): void {
    exportTriggerElement.value?.focus();
}

/** Sinkronkan status buka menu Export dan pulihkan fokus trigger saat menu ditutup. */
function onExportMenuOpenChange(open: boolean): void {
    isExportMenuOpen.value = open;
    if (!open) focusExportTrigger();
}

/** Tutup menu Export: dipakai item menu dan tombol Escape. */
function closeExportMenu(): void {
    if (!isExportMenuOpen.value) return;
    isExportMenuOpen.value = false;
    focusExportTrigger();
}

/** Escape menutup menu Export; Reka tidak menanganinya di komponen ini. */
function onExportMenuEscape(event: KeyboardEvent): void {
    if (event.key !== 'Escape' || !isExportMenuOpen.value) return;
    event.stopPropagation();
    closeExportMenu();
}

/** Klik di luar menu dan trigger menutup menu; Reka tidak menutupnya di komponen ini. */
function onExportMenuPointerDown(event: PointerEvent): void {
    if (!isExportMenuOpen.value) return;

    const path = event.composedPath();
    const trigger = exportTriggerElement.value;
    if (trigger !== undefined && path.includes(trigger)) return;

    const insideMenu = path.some((node) => node instanceof HTMLElement && node.getAttribute('role') === 'menu');
    if (!insideMenu) closeExportMenu();
}

let releaseExportDismiss: (() => void) | null = null;

/** Pasang listener tutup menu hanya selama menu terbuka, lepas saat menu tertutup. */
watch(isExportMenuOpen, (open: boolean): void => {
    releaseExportDismiss?.();
    if (!open) {
        releaseExportDismiss = null;
        return;
    }

    const releaseKeydown = onDocumentEvent('keydown', onExportMenuEscape);
    const releasePointerDown = onDocumentEvent('pointerdown', onExportMenuPointerDown);
    releaseExportDismiss = () => {
        releaseKeydown();
        releasePointerDown();
    };
});

/** Jawaban terurut mengikuti urutan field di builder; sisa key (legacy) di akhir. */
const answerKeys = computed(() => {
    const orderMap = new Map<string, number>();
    props.fields.forEach((f) => orderMap.set(f.name, f.order));

    /** Display-only (banner/heading/paragraph/divider/image) bukan jawaban. */
    const displayOnlyNames = new Set(
        props.fields
            .filter((f) => {
                const builderType = readMetaBuilderType(readFieldMetadata(f));
                return f.name === 'form_banner' || isDisplayOnlyBuilderType(builderType);
            })
            .map((f) => f.name)
    );

    const keys = new Set<string>();
    props.fields.forEach((f) => {
        if (!displayOnlyNames.has(f.name)) keys.add(f.name);
    });
    for (const submission of props.submissions) {
        Object.keys(submission.answers ?? {}).forEach((key) => {
            if (!displayOnlyNames.has(key)) keys.add(key);
        });
    }

    return [...keys].sort((a, b) => {
        const hasA = orderMap.has(a);
        const hasB = orderMap.has(b);
        if (hasA && hasB) return (orderMap.get(a) ?? 0) - (orderMap.get(b) ?? 0);
        if (hasA) return -1;
        if (hasB) return 1;
        return a.localeCompare(b);
    });
});

/** Nilai `type` aktual untuk field berkas/foto: API `fileUpload`, builder `file_upload`/`image_upload`. */
const FILE_FIELD_TYPE_NAMES: ReadonlySet<string> = new Set(['fileUpload', 'file_upload', 'image_upload']);

function backendFieldBuilderType(field: IBackendField): string {
    return readMetaBuilderType(readMetadataBag(field.metadata)) ?? '';
}

/** True bila field adalah unggahan berkas/foto (banner dikecualikan — bukan jawaban). */
function isFileBackendField(field: IBackendField): boolean {
    if (field.name === 'form_banner' || backendFieldBuilderType(field) === 'banner') return false;
    if (FILE_FIELD_TYPE_NAMES.has(field.type)) return true;
    return FILE_FIELD_TYPE_NAMES.has(backendFieldBuilderType(field));
}

const fileFieldNames = computed(() => new Set(props.fields.filter(isFileBackendField).map((f) => f.name)));

/** Kolom Kode DU hanya muncul bila minimal satu baris halaman ini punya data DU. */
const duColumnVisible = computed<boolean>(() => props.submissions.some((submission) => submission.du != null));

/**
 * Slot kolom field: batas tabel dikurangi kolom tetap, kolom Referral bila aktif,
 * dan kolom Kode DU bila tampil. Kolom field mengikuti urutan builder; sisanya
 * hanya terlihat di drawer detail.
 */
const fieldColumnBudget = computed<number>(
    () =>
        FORM_ANSWER_TABLE_MAX_COLUMNS -
        FORM_ANSWER_TABLE_FIXED_COLUMNS -
        (props.referralEnabled ? 1 : 0) -
        (duColumnVisible.value ? 1 : 0)
);

const answerColumnKeys = computed(() => answerKeys.value.filter((key) => !fileFieldNames.value.has(key)));

/** Kolom field yang tampil di tabel, sudah dipotong sesuai batas kolom. */
const tableAnswerKeys = computed(() => answerColumnKeys.value.slice(0, fieldColumnBudget.value));

const submissionRows = computed<IFormSubmission[]>(() => props.submissions);
/** ID eligible untuk "pilih semua" lintas halaman; fallback array kosong agar hook tetap aman. */
const bulkSelectableIds = computed<readonly string[]>(() => props.selectableSubmissionIds);
/** Offset nomor baris agar halaman kedua mulai dari 21, bukan 1. */
const rowNumberOffset = computed<number>(() => {
    const pagination = props.submissionsPagination;
    if (!pagination) return 0;
    return (pagination.current_page - 1) * pagination.per_page;
});
/** Tampilkan keterangan batas hanya saat total eligible melebihi jumlah ID yang bisa dipilih. */
const showsBulkSelectionLimit = computed<boolean>(() => {
    const limit = props.bulkSelectableLimit;
    return limit > 0 && props.bulkSelectableTotal > bulkSelectableIds.value.length;
});
/** Bulk review ditolak server untuk D-Kelas (422): kontrolnya disembunyikan, guard server tetap berlaku. */
const bulkReviewEnabled = computed<boolean>(() => props.purpose !== 'd_kelas');

const { goToPage: goToSubmissionPage, changePerPage: changeSubmissionPerPage } = usePaginationNavigation();
/** Filter daftar jawaban; state chip dipakai langsung oleh toolbar. */
const {
    search: answerSearch,
    reviewStatus: answerReviewStatus,
    referral: answerReferral,
    isLoading: answerFiltersLoading,
    hasActiveFilters: hasActiveAnswerFilters,
    resetFilters: resetAnswerFilters,
} = useFormSubmissionFilters({
    query: props.query,
    perPage: props.submissionsPagination?.per_page ?? 20,
});

/** Kolom tabel jawaban; dipakai colspan baris kosong agar header tetap utuh. */
const answersTableColspan = computed<number>(() => {
    let count = 4; // Pengirim, Status review, Dikirim, Aksi
    if (bulkReviewEnabled.value) count += 1;
    if (props.referralEnabled) count += 1;
    if (duColumnVisible.value) count += 1;
    if (props.invitationStatusVisible) count += 1;

    return count + tableAnswerKeys.value.length;
});

/** Bedakan belum ada jawaban sama sekali dari hasil filter yang kosong. */
const answersEmptyKind = computed<'empty' | 'filter' | 'search'>(() => {
    if (!props.hasSubmissions) return 'empty';

    return answerSearch.value.trim() === '' ? 'filter' : 'search';
});

const answersEmptyStateProps = computed(() => ({
    kind: answersEmptyKind.value,
    query: answerSearch.value,
    title: props.hasSubmissions ? undefined : 'Belum ada jawaban',
    description: props.hasSubmissions
        ? undefined
        : 'Saat ada yang mengisi dan mengirim formulir ini, daftar jawaban akan muncul di sini beserta status review-nya.',
}));
const {
    selectedSubmissionIds,
    selectedCount,
    selectableSelectionState,
    ineligibleSelectedCount,
    isSubmitting: isBulkReviewSubmitting,
    actionStatus: bulkReviewActionStatus,
    actionError: bulkReviewActionError,
    isConfirmOpen: isBulkReviewConfirmOpen,
    pendingDecision: bulkReviewPendingDecision,
    isSelected: isSubmissionSelected,
    setSelectableSelection,
    setSubmissionSelection,
    clearSelection,
    requestBulkReview,
    setDialogOpen: setBulkReviewDialogOpen,
    confirmBulkReview,
    cancelBulkReview,
} = useFormSubmissionBulkReview({
    eventId: props.eventId,
    formId: props.formId,
    submissions: submissionRows,
    selectableSubmissionIds: bulkSelectableIds,
    reloadOnly: ['submissions'],
});
const submissionLabelMap = computed(() => {
    const map: Record<string, string> = {};
    props.fields.forEach((f) => {
        map[f.name] = f.label;
    });
    return map;
});
const humanizeKey = (key: string): string => humanizeSubmissionKey(submissionLabelMap.value, key);
const answerPreviewOf = (value: unknown): string => answerPreview(value);

/** Nama file polos untuk sel lampiran — tanpa link, tanpa membuka tab baru. */
function fileNameOf(value: unknown): string {
    const raw = typeof value === 'string' ? value.trim() : '';
    if (!raw) return 'Lampiran';
    try {
        const path = new URL(raw, currentOrigin()).pathname;
        const last = path.split('/').filter(Boolean).pop() ?? '';
        return decodeURIComponent(last) || 'Lampiran';
    } catch {
        const last = raw.split('/').filter(Boolean).pop() ?? '';
        return last || 'Lampiran';
    }
}

/** Field builder dipetakan ke bentuk IFormField untuk pratinjau jawaban di drawer. */
const detailFields = computed<IFormField[]>(() =>
    props.fields.map((f) => ({
        id: f.id,
        type: f.type,
        label: f.label,
        description: f.description,
        name: f.name,
        order: f.order,
        metadata: f.metadata ?? {},
    }))
);

// ── Detail drawer + review jawaban ──
const selectedSubmission = ref<IFormSubmission | null>(null);
const isDetailOpen = ref(false);

const duCatalog = computed<IDuCourseOption[]>(() => props.duCatalog);
const duMappingUrl = computed<string>(() => routes.admin.events.forms.duFieldMap(props.eventId, props.formId));
const duIssueUrl = computed<string>(() => {
    const submission = selectedSubmission.value;

    return submission === null ? '' : routes.admin.events.forms.duIssuance(props.eventId, props.formId, submission.id);
});

/**
 * Mapping DU tersimpan untuk semua jawaban dengan opsi yang sama, jadi daftar
 * dimuat ulang dan jawaban terpilih disegarkan dari payload server.
 */
function onDuChanged(): void {
    router.reload({
        only: ['submissions'],
        onSuccess: (): void => {
            const current = selectedSubmission.value;

            if (current === null) return;

            selectedSubmission.value = props.submissions.find((submission) => submission.id === current.id) ?? current;
        },
    });
}

const { isReviewing: isSubmissionReviewing, reviewSubmission } = useFormSubmissionReview({
    eventId: props.eventId,
    formId: props.formId,
    reloadOnly: ['submissions'],
    onReviewed: (submissionId: string): void => {
        const next = props.submissions.find((candidate) => candidate.id === submissionId) ?? null;
        if (next && selectedSubmission.value?.id === submissionId) {
            selectedSubmission.value = next;
        }
    },
});

function openSubmissionDetail(submission: IFormSubmission): void {
    selectedSubmission.value = submission;
    isDetailOpen.value = true;
}

function isRowInteractiveTarget(target: EventTarget | null): boolean {
    return (
        target instanceof Element &&
        target.closest('button, a, input, [role="checkbox"], [data-row-interactive]') !== null
    );
}

function onSubmissionRowClick(event: MouseEvent, submission: IFormSubmission): void {
    if (submissionRowLocked(submission) || isRowInteractiveTarget(event.target)) return;
    openSubmissionDetail(submission);
}

function onSubmissionRowKeydown(event: KeyboardEvent, submission: IFormSubmission): void {
    if (event.target !== event.currentTarget || (event.key !== 'Enter' && event.key !== ' ')) return;
    event.preventDefault();
    if (submissionRowLocked(submission)) return;
    openSubmissionDetail(submission);
}

function onDetailReview(payload: { action: 'accept' | 'reject'; submission: IFormSubmission }): void {
    reviewSubmission(payload.action, payload.submission);
}

function acceptLabel(submission: IFormSubmission): string {
    return formSubmissionReviewActionLabel(
        'accept',
        isSubmissionReviewing(submission.id),
        submission.user?.name ?? 'pengirim'
    );
}

function rejectLabel(submission: IFormSubmission): string {
    return formSubmissionReviewActionLabel(
        'reject',
        isSubmissionReviewing(submission.id),
        submission.user?.name ?? 'pengirim'
    );
}
</script>

<template>
    <!-- Identitas section berdiri sendiri, terpisah dari kartu tabel. -->
    <div class="mb-2 flex min-w-0 shrink-0 items-center gap-2.5">
        <ClipboardList class="text-primary size-5 shrink-0" aria-hidden="true" />
        <div class="min-w-0">
            <h2 class="font-display text-foreground text-base font-semibold tracking-[-0.01em]">Daftar jawaban</h2>
            <p class="text-muted-foreground text-xs">
                Total {{ props.submissionsCount ?? submissionRows.length }} jawaban masuk.
            </p>
        </div>
    </div>

    <div
        data-testid="form-answers-card"
        class="app-surface flex min-h-0 flex-1 flex-col overflow-hidden rounded-2xl p-0"
    >
        <FormAnswerToolbar
            v-model:search="answerSearch"
            v-model:review-status="answerReviewStatus"
            v-model:referral="answerReferral"
            :referral-enabled="props.referralEnabled"
            :has-active-filters="hasActiveAnswerFilters"
            @reset="resetAnswerFilters"
        >
            <template #actions>
                <!-- Unduhan jawaban: FileArchive mewakili paket ZIP, FileSpreadsheet mewakili CSV tabular. -->
                <!-- Trigger native: toggle DropdownMenuTrigger tidak membuka menu di halaman ini, jadi status buka dikendalikan ref. -->
                <DropdownMenu :open="isExportMenuOpen" @update:open="onExportMenuOpenChange">
                    <Button
                        ref="exportTriggerRef"
                        type="button"
                        variant="outline"
                        size="sm"
                        class="border-border/80 bg-background/90 text-sm font-medium shadow-sm"
                        aria-haspopup="menu"
                        :aria-expanded="isExportMenuOpen"
                        aria-label="Export jawaban"
                        @click="toggleExportMenu"
                    >
                        <Download class="size-4 shrink-0" aria-hidden="true" />
                        Export
                    </Button>
                    <DropdownMenuContent align="end" :side-offset="4" :reference="exportTriggerElement" class="w-60">
                        <DropdownMenuItem as-child>
                            <a
                                :href="props.exportUrls.zip"
                                download
                                class="flex min-h-[44px] w-full cursor-pointer items-center gap-2"
                                @click="closeExportMenu"
                            >
                                <FileArchive class="text-muted-foreground size-4 shrink-0" aria-hidden="true" />
                                Download dengan file (ZIP)
                            </a>
                        </DropdownMenuItem>
                        <DropdownMenuItem as-child>
                            <a
                                :href="props.exportUrls.csv"
                                download
                                class="flex min-h-[44px] w-full cursor-pointer items-center gap-2"
                                @click="closeExportMenu"
                            >
                                <FileSpreadsheet class="text-muted-foreground size-4 shrink-0" aria-hidden="true" />
                                Download biasa (CSV)
                            </a>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </template>
        </FormAnswerToolbar>

        <div
            v-if="bulkReviewEnabled && selectedCount > 0"
            class="border-border/60 bg-primary/[0.04] flex flex-wrap items-center gap-2 border-b px-4 py-3 sm:flex-nowrap sm:gap-3 sm:px-5"
        >
            <span
                class="text-muted-foreground mr-auto basis-full text-sm font-medium tabular-nums sm:mr-1 sm:basis-auto"
            >
                {{ selectedCount }} dipilih
            </span>
            <Button
                type="button"
                variant="outline"
                size="sm"
                class="h-10 min-w-0 flex-1 px-3 text-sm font-medium sm:flex-none"
                :disabled="
                    isBulkReviewSubmitting ||
                    ineligibleSelectedCount > 0 ||
                    selectedCount > FORM_ANSWER_BULK_REVIEW_MAX_SELECTION
                "
                @click="requestBulkReview('accepted')"
            >
                Terima
            </Button>
            <Button
                type="button"
                variant="outline"
                size="sm"
                class="border-destructive/35 text-destructive hover:bg-destructive/10 hover:text-destructive h-10 min-w-0 flex-1 px-3 text-sm font-medium sm:flex-none"
                :disabled="
                    isBulkReviewSubmitting ||
                    ineligibleSelectedCount > 0 ||
                    selectedCount > FORM_ANSWER_BULK_REVIEW_MAX_SELECTION
                "
                @click="requestBulkReview('rejected')"
            >
                Tolak
            </Button>
            <Button
                type="button"
                variant="ghost"
                size="sm"
                class="h-10 basis-full px-2 text-sm font-medium sm:basis-auto"
                :disabled="isBulkReviewSubmitting"
                @click="clearSelection"
            >
                Batalkan pilihan
            </Button>
            <p v-if="ineligibleSelectedCount > 0" class="text-muted-foreground basis-full text-xs leading-relaxed">
                {{ ineligibleSelectedCount }} jawaban terpilih tidak bisa diproses massal.
            </p>
            <p
                v-else-if="selectedCount > FORM_ANSWER_BULK_REVIEW_MAX_SELECTION"
                class="text-muted-foreground basis-full text-xs leading-relaxed"
            >
                Pilih maksimal {{ FORM_ANSWER_BULK_REVIEW_MAX_SELECTION }} jawaban sekaligus.
            </p>
            <p v-if="showsBulkSelectionLimit" class="text-muted-foreground basis-full text-xs leading-relaxed">
                Maksimal {{ props.bulkSelectableLimit }} jawaban per proses; pilih semua mengambil
                {{ props.bulkSelectableLimit }} terbaru.
            </p>
            <span class="sr-only" role="status" aria-live="polite" aria-atomic="true">
                {{ selectedCount > 0 ? `${selectedCount} dipilih` : 'Tidak ada jawaban dipilih' }}
            </span>
        </div>

        <BulkFormAnswerReviewDialog
            :open="isBulkReviewConfirmOpen"
            :selected-count="selectedCount"
            :decision="bulkReviewPendingDecision"
            :loading="isBulkReviewSubmitting"
            :error="bulkReviewActionError"
            @confirm="confirmBulkReview"
            @cancel="cancelBulkReview"
            @update:open="setBulkReviewDialogOpen"
        />
        <p class="sr-only" role="status" aria-live="polite" aria-atomic="true">
            <template v-if="bulkReviewActionStatus === 'success'">Review massal berhasil.</template>
            <template v-else-if="bulkReviewActionStatus === 'error'">{{ bulkReviewActionError }}</template>
            <template v-else-if="bulkReviewActionStatus === 'submitting'">Review massal sedang diproses.</template>
        </p>

        <div
            class="hidden min-h-0 flex-1 md:block [&>div]:h-full"
            :aria-busy="answerFiltersLoading ? 'true' : undefined"
            :class="answerFiltersLoading ? 'opacity-60' : undefined"
        >
            <!-- Hanya isi tabel yang bergulir: header menempel, halaman tidak ikut bergeser. -->
            <Table>
                <TableHeader class="bg-muted [&_th]:bg-muted [&_th]:sticky [&_th]:top-0 [&_th]:z-10">
                    <TableRow class="hover:bg-transparent">
                        <TableHead v-if="bulkReviewEnabled" class="h-10 w-11 px-4">
                            <Checkbox
                                :model-value="selectableSelectionState"
                                aria-label="Pilih semua jawaban"
                                @update:model-value="setSelectableSelection"
                            />
                        </TableHead>
                        <TableHead
                            class="text-muted-foreground h-10 w-[210px] px-4 text-[10px] font-semibold tracking-[0.14em] uppercase"
                        >
                            Pengirim
                        </TableHead>
                        <TableHead
                            class="text-muted-foreground h-10 w-[124px] px-4 text-[10px] font-semibold tracking-[0.14em] uppercase"
                        >
                            Status review
                        </TableHead>
                        <TableHead
                            v-if="props.invitationStatusVisible"
                            class="text-muted-foreground h-10 w-[132px] px-4 text-[10px] font-semibold tracking-[0.14em] uppercase"
                        >
                            Status undangan
                        </TableHead>
                        <TableHead
                            v-if="props.referralEnabled"
                            class="text-muted-foreground h-10 w-[176px] px-4 text-center text-[10px] font-semibold tracking-[0.14em] uppercase"
                        >
                            Referral
                        </TableHead>
                        <TableHead
                            v-if="duColumnVisible"
                            class="text-muted-foreground h-10 w-[160px] px-4 text-center text-[10px] font-semibold tracking-[0.14em] uppercase"
                        >
                            Kode DU
                        </TableHead>
                        <TableHead
                            v-for="key in tableAnswerKeys"
                            :key="key"
                            class="text-muted-foreground h-10 max-w-[200px] min-w-[104px] px-4 text-[10px] font-semibold tracking-[0.14em] uppercase"
                        >
                            {{ humanizeKey(key) }}
                        </TableHead>
                        <TableHead
                            class="text-muted-foreground h-10 w-[96px] px-4 text-[10px] font-semibold tracking-[0.14em] uppercase"
                        >
                            Dikirim
                        </TableHead>
                        <TableHead
                            class="text-muted-foreground h-10 w-[104px] px-1.5 text-center text-[10px] font-semibold tracking-[0.14em] uppercase"
                        >
                            Aksi
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-if="submissionRows.length === 0" class="hover:bg-transparent">
                        <TableCell :colspan="answersTableColspan" class="p-0">
                            <EmptyState v-bind="answersEmptyStateProps" :surface="false" class="px-4 py-10">
                                <Button
                                    v-if="props.hasSubmissions"
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    class="h-10"
                                    @click="resetAnswerFilters"
                                >
                                    Hapus filter
                                </Button>
                            </EmptyState>
                        </TableCell>
                    </TableRow>
                    <template v-else>
                        <TableRow
                            v-for="(submission, index) in submissionRows"
                            :key="submission.id"
                            :tabindex="submissionRowLocked(submission) ? -1 : 0"
                            :aria-label="
                                submissionRowLocked(submission)
                                    ? undefined
                                    : `Lihat detail jawaban dari ${submission.user?.name ?? 'pengirim'}`
                            "
                            :class="[
                                'group border-border/60 focus-visible:ring-ring/70 border-b transition-colors focus-visible:ring-2 focus-visible:outline-none',
                                submissionRowLocked(submission) ? 'cursor-default' : 'hover:bg-muted/40 cursor-pointer',
                            ]"
                            @click="onSubmissionRowClick($event, submission)"
                            @keydown="onSubmissionRowKeydown($event, submission)"
                        >
                            <TableCell v-if="bulkReviewEnabled" class="px-4 py-2">
                                <Checkbox
                                    :model-value="isSubmissionSelected(submission.id)"
                                    :aria-label="`Pilih jawaban nomor ${rowNumberOffset + index + 1} dari ${submission.user?.name ?? 'pengirim'}`"
                                    @update:model-value="setSubmissionSelection(submission.id, $event)"
                                />
                            </TableCell>
                            <TableCell class="px-4 py-2">
                                <div class="flex items-center gap-2.5">
                                    <UserAvatarFallback
                                        :src="submission.user?.avatar ?? null"
                                        :seed="userAvatarSeed(submission.user)"
                                        avatar-class="size-8 shrink-0 rounded-lg border border-border"
                                        fallback-round-class="rounded-lg"
                                    />
                                    <div class="w-[152px] min-w-0">
                                        <p class="text-foreground truncate text-sm font-medium">
                                            {{ submission.user?.name ?? 'Tanpa nama' }}
                                        </p>
                                        <p class="text-muted-foreground truncate text-[11px]">
                                            {{ submission.user?.email ?? '—' }}
                                        </p>
                                    </div>
                                </div>
                            </TableCell>
                            <TableCell class="px-4 py-2">
                                <Badge
                                    variant="outline"
                                    :class="[
                                        'font-medium whitespace-nowrap',
                                        submissionReviewBadge(submission.review_status).class,
                                    ]"
                                >
                                    {{ submissionReviewBadge(submission.review_status).label }}
                                </Badge>
                            </TableCell>
                            <TableCell v-if="props.invitationStatusVisible" class="px-4 py-2">
                                <Badge
                                    v-if="submissionInvitationBadge(submission)"
                                    variant="outline"
                                    :class="[
                                        'font-medium whitespace-nowrap',
                                        submissionInvitationBadge(submission)?.class,
                                    ]"
                                >
                                    {{ submissionInvitationBadge(submission)?.label }}
                                </Badge>
                                <span v-else class="text-muted-foreground/70 text-xs">—</span>
                            </TableCell>
                            <TableCell v-if="props.referralEnabled" class="px-4 py-2.5 text-center">
                                <span
                                    v-if="submission.referral?.code"
                                    :title="submission.referral.code"
                                    class="border-border/70 bg-muted/50 text-foreground inline-block max-w-full truncate rounded-md border px-1.5 py-0.5 align-middle font-mono text-[11px] font-semibold"
                                >
                                    {{ submission.referral.code }}
                                </span>
                                <Badge
                                    v-else
                                    variant="outline"
                                    class="text-muted-foreground/70 font-medium whitespace-nowrap"
                                >
                                    Tanpa referral
                                </Badge>
                            </TableCell>
                            <TableCell v-if="duColumnVisible" class="px-4 py-2.5 text-center">
                                <span
                                    v-if="
                                        submission.du &&
                                        submission.du.issuance?.status === 'issued' &&
                                        submission.du.issuance.code
                                    "
                                    :title="submission.du.issuance.code"
                                    class="border-border/70 bg-muted/50 text-foreground inline-block max-w-full truncate rounded-md border px-1.5 py-0.5 align-middle font-mono text-[11px] font-semibold"
                                >
                                    {{ submission.du.issuance.code }}
                                </span>
                                <Badge
                                    v-else-if="submission.du && duIssuanceBadge(submission.du)"
                                    variant="outline"
                                    :class="[
                                        'font-medium whitespace-nowrap',
                                        duIssuanceBadge(submission.du)?.className,
                                    ]"
                                >
                                    {{ duIssuanceBadge(submission.du)?.label }}
                                </Badge>
                                <span v-else class="text-muted-foreground/70 text-xs" aria-label="Tanpa data DU"
                                    >—</span
                                >
                            </TableCell>
                            <TableCell
                                v-for="key in tableAnswerKeys"
                                :key="key"
                                class="text-muted-foreground max-w-[200px] px-4 py-2.5 text-xs leading-relaxed"
                            >
                                <span
                                    v-if="fileFieldNames.has(key)"
                                    class="flex min-w-0 items-center gap-1.5"
                                    :title="fileNameOf(submission.answers?.[key])"
                                >
                                    <FileText class="text-muted-foreground size-3.5 shrink-0" aria-hidden="true" />
                                    <span class="text-foreground/85 line-clamp-1 font-normal break-all">
                                        {{ fileNameOf(submission.answers?.[key]) }}
                                    </span>
                                </span>
                                <span
                                    v-else
                                    class="text-foreground/85 line-clamp-2 break-words"
                                    :title="answerPreviewOf(submission.answers?.[key])"
                                >
                                    {{ answerPreviewOf(submission.answers?.[key]) }}
                                </span>
                            </TableCell>
                            <TableCell class="text-muted-foreground px-4 py-2">
                                <span class="block text-[11px] whitespace-nowrap">{{
                                    formatDateTime({
                                        value: submission.submitted_at,
                                        variant: 'date-medium',
                                    })
                                }}</span>
                                <span
                                    class="text-muted-foreground/80 block text-[10px] whitespace-nowrap tabular-nums"
                                    >{{
                                        formatDateTime({
                                            value: submission.submitted_at,
                                            variant: 'time-short',
                                        })
                                    }}</span
                                >
                            </TableCell>
                            <TableCell class="border-border/60 px-1.5 py-2 text-center whitespace-nowrap">
                                <div
                                    v-if="!submissionRowLocked(submission)"
                                    class="flex items-center justify-center gap-0.5"
                                >
                                    <Button
                                        v-if="formSubmissionReviewIsPending(submission)"
                                        type="button"
                                        variant="ghost"
                                        size="icon-sm"
                                        class="text-success hover:bg-success/10 hover:text-success focus-visible:ring-success/40 rounded-md"
                                        :aria-label="acceptLabel(submission)"
                                        :disabled="isSubmissionReviewing(submission.id)"
                                        @click="reviewSubmission('accept', submission)"
                                    >
                                        <Check class="size-4" aria-hidden="true" />
                                    </Button>
                                    <Button
                                        v-if="formSubmissionReviewIsPending(submission)"
                                        type="button"
                                        variant="ghost"
                                        size="icon-sm"
                                        class="text-destructive hover:bg-destructive/10 hover:text-destructive focus-visible:ring-destructive/40 rounded-md"
                                        :aria-label="rejectLabel(submission)"
                                        :disabled="isSubmissionReviewing(submission.id)"
                                        @click="reviewSubmission('reject', submission)"
                                    >
                                        <X class="size-4" aria-hidden="true" />
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon-sm"
                                        class="hover:bg-primary/10 hover:text-primary rounded-md"
                                        :aria-label="
                                            formSubmissionReviewActionLabel(
                                                'detail',
                                                false,
                                                submission.user?.name ?? 'pengirim'
                                            )
                                        "
                                        @click="openSubmissionDetail(submission)"
                                    >
                                        <Eye class="size-4" aria-hidden="true" />
                                    </Button>
                                </div>
                                <span v-else class="text-muted-foreground/70 text-xs">—</span>
                            </TableCell>
                        </TableRow>
                    </template>
                </TableBody>
            </Table>
        </div>

        <div v-if="submissionRows.length === 0" class="md:hidden">
            <EmptyState v-bind="answersEmptyStateProps" :surface="false" class="p-4">
                <Button
                    v-if="props.hasSubmissions"
                    type="button"
                    variant="outline"
                    size="sm"
                    class="h-10"
                    @click="resetAnswerFilters"
                >
                    Hapus filter
                </Button>
            </EmptyState>
        </div>

        <div
            v-if="submissionRows.length > 0"
            class="flex min-h-0 flex-1 scrollbar-none flex-col gap-4 overflow-y-auto p-3 md:hidden"
        >
            <div
                v-if="bulkReviewEnabled"
                class="border-border/60 bg-muted/20 flex items-center gap-2 rounded-lg border px-3 py-2"
            >
                <Checkbox
                    :model-value="selectableSelectionState"
                    aria-label="Pilih semua jawaban"
                    @update:model-value="setSelectableSelection"
                />
                <span class="text-muted-foreground text-xs">Pilih semua jawaban</span>
            </div>
            <FormAnswerMobileList
                :submissions="submissionRows"
                :selected-submission-ids="selectedSubmissionIds"
                :selectable="bulkReviewEnabled"
                :invitation-status-visible="props.invitationStatusVisible"
                @detail="openSubmissionDetail"
                @select="setSubmissionSelection"
            />
        </div>

        <AppPagination
            v-if="props.submissionsPagination"
            class="border-border/60 shrink-0 border-t px-4 py-3 sm:px-5"
            :current-page="props.submissionsPagination.current_page"
            :last-page="props.submissionsPagination.last_page"
            :total="props.submissionsPagination.total"
            :per-page="props.submissionsPagination.per_page"
            :per-page-options="[10, 20, 50, 100]"
            @page-change="goToSubmissionPage"
            @per-page-change="changeSubmissionPerPage"
        />
    </div>

    <FormAnswerDetailSheet
        v-model:open="isDetailOpen"
        :submission="selectedSubmission"
        :answer-keys="answerKeys"
        :fields="detailFields"
        :humanize-key="humanizeKey"
        :is-submission-reviewing="isSubmissionReviewing"
        :du-catalog="duCatalog"
        :du-mapping-url="duMappingUrl"
        :du-issue-url="duIssueUrl"
        @review="onDetailReview"
        @du-changed="onDuChanged"
    />
</template>
