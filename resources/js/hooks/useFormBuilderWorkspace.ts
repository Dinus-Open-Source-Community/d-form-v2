import { ref, computed, nextTick, onMounted, onUnmounted, watch, type Ref } from 'vue';
import { useToastNotifications } from '@/hooks/useToastNotifications';
import { DU_FIELD_DELETE_BLOCKED_MESSAGE } from '@/constants/du';
import { onWindowEvent } from '@/adapters/browser/domEvents';
import { DEFAULT_FORM_SECTION_ID, defaultFormBuilderSections } from '@/lib/formRegistrationMetadata';
import { normalizePublicStorageUrl } from '@/lib/publicStorageUrl';
import {
    initialDragState,
    reduceDragEvent,
    type IFormBuilderDragState,
    type TFormBuilderDragEvent,
} from '@/lib/formBuilderDragState';
import { createUuid } from '@/lib/uuid';
import type { IFormBannerState } from '@/components/modules/builder/formBanner';
import {
    cloneFormBuilderPalette,
    type IFormBuilderPaletteCategory,
    type IFormBuilderPaletteField,
} from '@/components/modules/builder/formBuilderPalette';
import { createFormBuilderField } from '@/components/modules/builder/formBuilderFieldFactory';
import { createFormBuilderFieldList, parseFormBuilderDragPayload } from '@/lib/formBuilderFieldList';
import { referralInsertIndexWithinSection, referralPositionForSectionIndex } from '@/lib/referralPlacement';
import type { IBuilderField, IFormBuilderFieldTemplate, IFormBuilderSection } from '@/types/form-builder';
import type { IFormRegistrationMetadata } from '@/types/form';

export type TFormBuilderInspectorMode = 'settings' | 'field';

export interface IFormBuilderValidationIssue {
    key: 'title' | 'description' | 'closedAt' | 'visibleFor' | 'fields';
    label: string;
}

export interface IFormBuilderWorkspaceModels {
    formTitle: Ref<string>;
    formDescription: Ref<string>;
    closedAt: Ref<string>;
    visibleFor: Ref<string[]>;
    banner: Ref<IFormBannerState>;
    formFields: Ref<IBuilderField[]>;
    formMetadata: Ref<IFormRegistrationMetadata>;
    canvasScrollContainer: Ref<HTMLElement | null>;
}

/** Kategori palette terbuka. `null` = semua tertutup (single-expand). */
export function useFormBuilderWorkspace(models: IFormBuilderWorkspaceModels, options: { onSave: () => void }) {
    const { showErrorToast } = useToastNotifications();
    const categories = ref<IFormBuilderPaletteCategory[]>(cloneFormBuilderPalette());

    /** Single-expand: simpan nama kategori yang terbuka (default semua tertutup). */
    const openCategoryName = ref<string | null>(null);

    const searchQuery = ref<string>('');
    const selectedFieldId = ref<string | null>(null);
    /**
     * Satu sumber kebenaran sesi drag. Semua nilai UI drag diturunkan sebagai computed
     * agar tidak ada jalur reset yang terlewat.
     */
    const dragState = ref<IFormBuilderDragState>(initialDragState);
    /** Pelepas listener terminasi drag (dipasang saat mount, dilepas saat unmount). */
    let releaseDragSessionListeners: (() => void)[] = [];
    const dropIndicatorIndex = computed<number>(() => dragState.value.dropIndicatorIndex);
    const isDraggingOverCanvas = computed<boolean>(() => dragState.value.isOverCanvas);
    const dragSourceId = computed<string | null>(() => dragState.value.sourceFieldId);
    const inspectorMode = ref<TFormBuilderInspectorMode>('settings');
    const showAddSheet = ref<boolean>(false);
    const showMobileEditor = ref<boolean>(false);
    const showPreview = ref<boolean>(false);
    const currentSectionId = ref<string>(DEFAULT_FORM_SECTION_ID);

    const sections = computed<IFormBuilderSection[]>(() => {
        const configured = models.formMetadata.value.sections;
        return configured.length > 0 ? configured : defaultFormBuilderSections();
    });

    const currentSectionIndex = computed<number>(() => {
        const index = sections.value.findIndex((section) => section.id === currentSectionId.value);
        return index >= 0 ? index : 0;
    });

    const activeSectionId = computed<string>(
        () => sections.value[currentSectionIndex.value]?.id ?? DEFAULT_FORM_SECTION_ID
    );

    function sectionIdForField(field: IBuilderField): string {
        const sectionId = field.metadata.sectionId;
        if (
            typeof sectionId === 'string' &&
            sectionId.trim() !== '' &&
            sections.value.some((section) => section.id === sectionId)
        ) {
            return sectionId;
        }
        return sections.value[0]?.id ?? DEFAULT_FORM_SECTION_ID;
    }

    const currentSectionFields = computed<IBuilderField[]>(() =>
        models.formFields.value.filter((field) => sectionIdForField(field) === activeSectionId.value)
    );

    /** Blok kode referral hanya tampil di satu bagian; sisip indeks `null` = tidak di bagian ini. */
    const referralPosition = computed<string>(() => models.formMetadata.value.referral_position);
    const referralInsertIndex = computed<number | null>(() =>
        referralInsertIndexWithinSection(models.formFields.value, currentSectionFields.value, referralPosition.value)
    );
    const isDraggingReferral = ref<boolean>(false);

    function setReferralPosition(localIndex: number): void {
        models.formMetadata.value = {
            ...models.formMetadata.value,
            referral_position: referralPositionForSectionIndex(
                models.formFields.value,
                currentSectionFields.value,
                localIndex
            ),
        };
    }

    function ensureSections(): IFormBuilderSection[] {
        if (models.formMetadata.value.sections.length > 0) return models.formMetadata.value.sections;
        const fallback = defaultFormBuilderSections();
        models.formMetadata.value = { ...models.formMetadata.value, sections: fallback };
        return fallback;
    }

    function addSection(): void {
        const configured = ensureSections();
        const section: IFormBuilderSection = {
            id: createUuid(),
            title: `Bagian ${configured.length + 1}`,
        };
        models.formMetadata.value = {
            ...models.formMetadata.value,
            sections: [...configured, section],
        };
        currentSectionId.value = section.id;
        selectedFieldId.value = null;
        inspectorMode.value = 'settings';
        resetCanvasScroll();
    }

    /** Ganti nama bagian; metadata ikut tersimpan lewat kanal settings. */
    function renameSection(sectionId: string, title: string): void {
        if (sectionId === '') return;

        const configured = ensureSections();
        const next = configured.map((section) => (section.id === sectionId ? { ...section, title } : section));

        models.formMetadata.value = { ...models.formMetadata.value, sections: next };
    }

    /** Hapus satu bagian beserta field di dalamnya; bagian lain tidak berubah. */
    function removeSection(sectionId: string): void {
        const configured = ensureSections();

        if (configured.length <= 1) return;

        const removedIndex = configured.findIndex((section) => section.id === sectionId);

        if (removedIndex === -1) return;

        // Field sumber redeem DU dikunci; menghapus section-nya sama dengan menghapus field.
        const hasDuField = models.formFields.value.some(
            (field) => sectionIdForField(field) === sectionId && field.metadata?.du_redeem_enabled === true
        );

        if (hasDuField) {
            showErrorToast(DU_FIELD_DELETE_BLOCKED_MESSAGE);
            return;
        }

        const nextSections = configured.filter((section) => section.id !== sectionId);

        models.formMetadata.value = { ...models.formMetadata.value, sections: nextSections };
        models.formFields.value = models.formFields.value.filter((field) => field.metadata?.sectionId !== sectionId);

        currentSectionId.value =
            nextSections[Math.max(0, removedIndex - 1)]?.id ?? nextSections[0]?.id ?? DEFAULT_FORM_SECTION_ID;
        selectedFieldId.value = null;
    }

    function goToSection(index: number): void {
        const target = sections.value[index];
        if (!target) return;
        currentSectionId.value = target.id;
        selectedFieldId.value = null;
        inspectorMode.value = 'settings';
        resetCanvasScroll();
    }

    /** Returns the canvas to the beginning after changing the active form section. */
    function resetCanvasScroll(): void {
        void nextTick(() => {
            models.canvasScrollContainer.value?.scrollTo({ top: 0, behavior: 'auto' });
        });
    }

    function assignFieldToSection(field: IBuilderField, sectionId: string): IBuilderField {
        return { ...field, metadata: { ...field.metadata, sectionId } };
    }

    function sectionFieldIndexes(sectionId: string): number[] {
        return models.formFields.value.flatMap((field, index) =>
            sectionIdForField(field) === sectionId ? [index] : []
        );
    }

    function globalInsertIndex(sectionId: string, localIndex: number): number {
        const indexes = sectionFieldIndexes(sectionId);
        const target = indexes[localIndex];
        if (target !== undefined) return target;
        const last = indexes[indexes.length - 1];
        return last === undefined ? models.formFields.value.length : last + 1;
    }

    watch(
        sections,
        (configured) => {
            if (!configured.some((section) => section.id === currentSectionId.value)) {
                currentSectionId.value = configured[0]?.id ?? DEFAULT_FORM_SECTION_ID;
            }
        },
        { immediate: true }
    );

    const filteredCategories = computed(() => {
        const q = searchQuery.value.toLowerCase().trim();
        if (!q) return categories.value;
        // Mode pencarian: tampilkan semua kategori yang cocok (abaikan single-expand).
        return categories.value
            .map((cat) => ({
                ...cat,
                isOpen: true,
                fields: cat.fields.filter(
                    (f) =>
                        f.label.toLowerCase().includes(q) ||
                        f.description.toLowerCase().includes(q) ||
                        f.type.includes(q)
                ),
            }))
            .filter((cat) => cat.fields.length > 0);
    });

    const selectedField = computed<IBuilderField | null>(
        () => models.formFields.value.find((f) => f.id === selectedFieldId.value) ?? null
    );

    const isEmpty = computed<boolean>(() => models.formFields.value.length === 0);
    const isCurrentSectionEmpty = computed<boolean>(() => currentSectionFields.value.length === 0);

    /** Field yang memegang flag redeem DU; dipakai untuk mengunci toggle field lain. */
    const duOwner = computed<IBuilderField | null>(
        () => models.formFields.value.find((field) => field.metadata?.du_redeem_enabled === true) ?? null
    );
    const bannerPreviewSrc = computed<string>(() => normalizePublicStorageUrl(models.banner.value.bannerUrl));

    const validationIssues = computed<IFormBuilderValidationIssue[]>(() => {
        const issues: IFormBuilderValidationIssue[] = [];
        if (!models.formTitle.value.trim()) issues.push({ key: 'title', label: 'Form title' });
        if (!models.formDescription.value.trim()) issues.push({ key: 'description', label: 'Description' });
        if (!models.closedAt.value) issues.push({ key: 'closedAt', label: 'Close date' });
        if (models.visibleFor.value.length === 0) issues.push({ key: 'visibleFor', label: 'Visibility' });
        if (models.formFields.value.length === 0) issues.push({ key: 'fields', label: 'At least one field' });
        return issues;
    });

    function patchBanner(v: IFormBannerState): void {
        Object.assign(models.banner.value, v);
    }

    const fieldList = createFormBuilderFieldList<IBuilderField>({
        store: {
            read: (): IBuilderField[] => models.formFields.value,
            commit: (next: IBuilderField[]): void => {
                models.formFields.value = next;
            },
        },
        createField: createFormBuilderField,
        finalizeCreatedField: (field: IBuilderField): IBuilderField =>
            assignFieldToSection(field, activeSectionId.value),
    });

    function addField(template: IFormBuilderPaletteField, openEditorAfter = false): void {
        const nf = fieldList.appendField(template);
        selectedFieldId.value = nf.id;
        inspectorMode.value = 'field';
        showAddSheet.value = false;
        if (openEditorAfter) showMobileEditor.value = true;
    }

    function selectField(id: string, isMobile = false): void {
        if (selectedFieldId.value === id && !isMobile) {
            selectedFieldId.value = null;
            inspectorMode.value = 'settings';
            return;
        }
        selectedFieldId.value = id;
        inspectorMode.value = 'field';
        if (isMobile) showMobileEditor.value = true;
    }

    function deleteField(id: string): void {
        const target = models.formFields.value.find((field) => field.id === id);

        // Field sumber redeem DU dikunci selama integrasi aktif; matikan flag dulu.
        if (target?.metadata?.du_redeem_enabled === true) {
            showErrorToast(DU_FIELD_DELETE_BLOCKED_MESSAGE);
            return;
        }

        const wasSelected = selectedFieldId.value === id;
        if (!fieldList.deleteField(id)) return;
        if (!wasSelected) return;
        selectedFieldId.value = null;
        inspectorMode.value = 'settings';
        showMobileEditor.value = false;
    }

    /** Buka sheet kelola opsi / pengaturan field dari aksi kartu — jangan toggle-off bila sudah terpilih. */
    function openFieldManage(id: string): void {
        selectedFieldId.value = id;
        inspectorMode.value = 'field';
        showMobileEditor.value = true;
    }

    function duplicateField(id: string): void {
        const copy = fieldList.duplicateField(id);
        if (copy === null) return;

        // Salinan tetap membawa opsi + du_option_map, tetapi flag sumber DU hanya boleh satu.
        if (copy.metadata?.du_redeem_enabled === true) {
            const metadata = { ...copy.metadata };
            delete metadata.du_redeem_enabled;
            fieldList.updateField({ ...copy, metadata });
        }

        selectedFieldId.value = copy.id;
        inspectorMode.value = 'field';
    }

    function updateField(updated: IBuilderField): void {
        if (updated.metadata?.du_redeem_enabled === true) {
            const otherOwner = models.formFields.value.find(
                (field) => field.id !== updated.id && field.metadata?.du_redeem_enabled === true
            );

            // Flag hanya boleh satu owner. Admin harus mematikan owner lama dulu; update ditolak utuh.
            if (otherOwner !== undefined) {
                showErrorToast(`Matikan Redeem DU di field ${otherOwner.label || otherOwner.name} dulu.`);
                return;
            }
        }

        fieldList.updateField(updated);
    }

    function moveField(id: string, direction: -1 | 1): void {
        const indexes = sectionFieldIndexes(activeSectionId.value);
        const localIndex = currentSectionFields.value.findIndex((field) => field.id === id);
        if (localIndex === -1) return;
        const source = indexes[localIndex];
        const target = indexes[localIndex + direction];
        if (source === undefined || target === undefined) return;

        // `moveFieldToIndex` menerima posisi sisip sebelum elemen dilepas. Untuk arah turun,
        // menyisipkan pada indeks tetangga berarti mengembalikan elemen ke posisi asalnya.
        const insertIndex = direction === 1 ? target + 1 : target;

        fieldList.moveFieldToIndex(source, insertIndex);
    }

    function toggleCategory(cat: IFormBuilderPaletteCategory): void {
        openCategoryName.value = openCategoryName.value === cat.name ? null : cat.name;
        // Sinkronkan isOpen agar cocok dengan state yang dipakai item kartu.
        for (const c of categories.value) {
            c.isOpen = c.name === openCategoryName.value;
        }
    }

    /** Satu-satunya jalur transisi state drag; semua handler di bawah memakai ini. */
    function dispatchDrag(event: TFormBuilderDragEvent): void {
        dragState.value = reduceDragEvent(dragState.value, event);
    }

    /** True bila `related` masih di dalam `container` (transisi antar anak kanvas). */
    function isInsideContainer(container: EventTarget | null, related: EventTarget | null): boolean {
        return container instanceof Node && related instanceof Node && container.contains(related);
    }

    /**
     * Transisi internal kanvas: pointer masih di dalam kotak kanvas, `relatedTarget`
     * masih anak kanvas, atau node tujuan sudah dilepas oleh render ulang marker.
     * Event seperti ini tidak boleh mereset marker (penyebab flicker).
     */
    function isInternalCanvasTransition(e: DragEvent): boolean {
        if (isInsideContainer(e.currentTarget, e.relatedTarget)) return true;
        if (e.relatedTarget instanceof Node && !e.relatedTarget.isConnected) return true;
        if (!(e.currentTarget instanceof HTMLElement)) return false;
        const rect = e.currentTarget.getBoundingClientRect();
        return e.clientX >= rect.left && e.clientX <= rect.right && e.clientY >= rect.top && e.clientY <= rect.bottom;
    }

    function onGapDragEnter(index: number): void {
        dispatchDrag({ type: 'gapEnter', index });
    }

    function onCanvasDragEnter(e: DragEvent): void {
        if (isInsideContainer(e.currentTarget, e.relatedTarget)) return;
        dispatchDrag({ type: 'canvasEnter' });
    }

    function onCanvasDragOver(e: DragEvent): void {
        e.preventDefault();
        if (e.dataTransfer) {
            e.dataTransfer.dropEffect = dragState.value.origin === 'palette' ? 'copy' : 'move';
        }
        dispatchDrag({ type: 'canvasOver', isCanvasEmpty: isCurrentSectionEmpty.value });
    }

    function onCanvasDragLeave(e: DragEvent): void {
        if (isInternalCanvasTransition(e)) return;
        dispatchDrag({ type: 'canvasLeave' });
    }

    function onCanvasDrop(e: DragEvent): void {
        e.preventDefault();

        // Blok referral tidak memindahkan field; posisinya disimpan di metadata dan
        // ikut tersimpan lewat kanal settings yang sudah ada.
        if (isDraggingReferral.value) {
            const dropIndex = dragState.value.dropIndicatorIndex;
            isDraggingReferral.value = false;
            dispatchDrag({ type: 'drop' });
            setReferralPosition(dropIndex < 0 ? currentSectionFields.value.length : dropIndex);
            return;
        }

        const dropIndex = dragState.value.dropIndicatorIndex;
        // Tutup sesi sebelum efek samping: kegagalan membuat field (mis. id gagal dibuat)
        // tidak boleh meninggalkan marker/ring di kanvas.
        dispatchDrag({ type: 'drop' });

        const raw = e.dataTransfer?.getData('application/json');
        if (!raw) return;
        const data = parseFormBuilderDragPayload(raw);
        if (data === null) return;
        const insertAt =
            dropIndex < 0
                ? globalInsertIndex(activeSectionId.value, currentSectionFields.value.length)
                : globalInsertIndex(activeSectionId.value, dropIndex);
        if (data.isNew) {
            if (data.type === undefined || data.label === undefined || data.label === '') return;
            const template: IFormBuilderFieldTemplate =
                data.preset === undefined
                    ? { type: data.type, label: data.label }
                    : { type: data.type, label: data.label, preset: data.preset };
            const nf = fieldList.insertNewField(template, insertAt);
            selectedFieldId.value = nf.id;
            inspectorMode.value = 'field';
        } else if (data.id !== undefined) {
            const from = fieldList.indexOf(data.id);
            if (from === -1) return;
            fieldList.moveFieldToIndex(from, insertAt);
            selectedFieldId.value = data.id;
            inspectorMode.value = 'field';
        }
    }

    function onPaletteDragStart(): void {
        dispatchDrag({ type: 'start', origin: 'palette' });
    }

    function onCanvasDragStart(e: DragEvent, field: IBuilderField, index: number): void {
        dispatchDrag({ type: 'start', origin: 'field', sourceFieldId: field.id });
        if (!e.dataTransfer) return;
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('application/json', JSON.stringify({ id: field.id, fromIndex: index, isNew: false }));
    }

    function onDragEnd(): void {
        dispatchDrag({ type: 'end' });
    }

    /**
     * Mulai drag blok referral. Sesi drag yang sedang berjalan tidak ditimpa; flag
     * `isDraggingReferral` sendiri yang menentukan jalur drop di kanvas.
     */
    function onReferralDragStart(e: DragEvent): void {
        if (!dragState.value.isActive) {
            dispatchDrag({ type: 'start', origin: 'field', sourceFieldId: null });
        }
        isDraggingReferral.value = true;
        if (!e.dataTransfer) return;
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', 'referral');
    }

    function onReferralDragEnd(): void {
        isDraggingReferral.value = false;
        dispatchDrag({ type: 'end' });
    }

    /** Geser blok satu langkah; indeks `null` berarti blok di akhir bagian. */
    function moveReferral(direction: -1 | 1): void {
        const section = currentSectionFields.value;
        const currentIndex = referralInsertIndex.value ?? section.length;
        const target = Math.max(0, Math.min(currentIndex + direction, section.length));
        if (target === currentIndex) return;

        setReferralPosition(target);
    }

    /**
     * Terminasi sesi di luar kanvas: dragend (termasuk dari palette), drop di target mana
     * pun, jendela kehilangan fokus, dan Escape. Reset idempotent, jadi event ganda aman.
     */
    function onWindowDragEnd(): void {
        dispatchDrag({ type: 'end' });
    }

    function onWindowDrop(): void {
        dispatchDrag({ type: 'drop' });
    }

    function onWindowBlur(): void {
        dispatchDrag({ type: 'blur' });
    }

    function onWindowKeyDown(e: KeyboardEvent): void {
        if (e.key === 'Escape') dispatchDrag({ type: 'escape' });
    }

    onMounted(() => {
        releaseDragSessionListeners = [
            onWindowEvent('dragend', onWindowDragEnd),
            onWindowEvent('drop', onWindowDrop),
            onWindowEvent('blur', onWindowBlur),
            onWindowEvent('keydown', onWindowKeyDown),
        ];
    });

    onUnmounted(() => {
        for (const release of releaseDragSessionListeners) release();
        releaseDragSessionListeners = [];
    });

    function requestSave(): void {
        if (validationIssues.value.length > 0) {
            showErrorToast(`Field belum lengkap: ${validationIssues.value.map((i) => i.label).join(', ')}`, {
                title: 'Form belum siap disimpan',
            });
            inspectorMode.value = 'settings';
            return;
        }
        options.onSave();
    }

    return {
        categories,
        searchQuery,
        filteredCategories,
        openCategoryName,
        selectedFieldId,
        selectedField,
        dropIndicatorIndex,
        isDraggingOverCanvas,
        dragSourceId,
        inspectorMode,
        showAddSheet,
        showMobileEditor,
        showPreview,
        isEmpty,
        isCurrentSectionEmpty,
        duOwner,
        sections,
        currentSectionFields,
        currentSectionIndex,
        addSection,
        renameSection,
        removeSection,
        goToSection,
        bannerPreviewSrc,
        validationIssues,
        patchBanner,
        addField,
        selectField,
        openFieldManage,
        deleteField,
        duplicateField,
        updateField,
        moveField,
        referralPosition,
        referralInsertIndex,
        isDraggingReferral,
        moveReferral,
        toggleCategory,
        onGapDragEnter,
        onCanvasDragEnter,
        onCanvasDragOver,
        onCanvasDragLeave,
        onCanvasDrop,
        onCanvasDragStart,
        onPaletteDragStart,
        onReferralDragStart,
        onReferralDragEnd,
        onDragEnd,
        requestSave,
    };
}
