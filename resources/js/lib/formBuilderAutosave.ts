/**
 * Bentuk data autosave form builder, dipisah per domain:
 * - **Header/settings** (judul, deskripsi, banner, tanggal, visibilitas, metadata)
 *   — draf hanya mengirim key yang berubah; form published mengirim payload lengkap.
 * - **Fields** (daftar field saja) — `POST {form}/fields`, hanya saat daftar berubah.
 *
 * Pemetaan builder → payload backend (`toBackendFields`) tetap di hook pemilik siklus
 * builder karena `lib/` tidak boleh mengimpor layer komponen.
 */

import { cleanStoredImageUrl } from '@/lib/builderImageSanitizer';
import { toFormMetadataPayload } from '@/lib/formRegistrationMetadata';
import type { IBuilderField } from '@/types/form-builder';
import type { IFormRegistrationMetadata } from '@/types/form';

/** Bagian state banner yang ikut payload (cukup dua nilai ini). */
export interface IFormBuilderBannerState {
    bannerUrl: string;
    caption: string;
}

/** Key settings draf yang boleh dikirim terpisah per perubahan. */
export const FORM_BUILDER_SETTINGS_KEYS = [
    'title',
    'description',
    'success_content',
    'closed_at',
    'visible_for',
    'banner_url',
    'banner_caption',
    'metadata',
] as const;

export type TFormBuilderSettingsKey = (typeof FORM_BUILDER_SETTINGS_KEYS)[number];

/** Nilai payload settings dalam bentuk yang siap dikirim ke `PUT {form}`. */
export type TFormBuilderSettingsValues = Record<TFormBuilderSettingsKey, unknown>;

/** State builder yang dibaca tepat saat payload dibangun (bukan salinan reaktif). */
export interface IFormBuilderDraftState {
    title: string;
    description: string;
    successContent: string;
    closedAt: string;
    visibleFor: readonly string[];
    banner: IFormBuilderBannerState;
    fields: readonly IBuilderField[];
    metadata: IFormRegistrationMetadata;
}

export interface IFormBuilderSettingsPayloadOptions {
    /** Payload field backend yang sudah dipetakan pemanggil. */
    fields?: unknown[];
    /** `true` saat tombol simpan ditekan (draf → published). */
    publish?: boolean;
    /** `true` untuk autosave draf: backend memvalidasi hanya key yang dikirim. */
    autosave?: boolean;
}

export interface IFormBuilderAutosaveUrls {
    fieldsUrl: string;
    settingsUrl: string;
}

/** Bentuk payload `pagehide`; struktural sama dengan `IFormSnapshotKeepaliveOptions` adapter. */
export interface IFormBuilderKeepalivePayload {
    fieldsUrl?: string;
    fields?: unknown[];
    settingsUrl?: string;
    settings?: Record<string, unknown>;
}

/** Header dianggap lengkap bila backend (mode full) tidak akan menolak PUT settings. */
export function isFormBuilderHeaderComplete(state: IFormBuilderDraftState): boolean {
    return (
        state.title.trim() !== '' &&
        state.description.trim() !== '' &&
        state.closedAt.trim() !== '' &&
        state.visibleFor.length > 0
    );
}

/**
 * Nilai settings dalam bentuk payload. Satu sumber untuk payload penuh dan payload
 * parsial agar key banner tidak pernah berbeda antar jalur (dan tidak pernah blob/data URL).
 */
export function buildFormBuilderSettingsValues(state: IFormBuilderDraftState): TFormBuilderSettingsValues {
    return {
        title: state.title,
        description: state.description,
        success_content: state.successContent,
        closed_at: state.closedAt,
        visible_for: [...state.visibleFor],
        banner_url: cleanStoredImageUrl(state.banner.bannerUrl) || null,
        banner_caption: state.banner.caption || null,
        metadata: toFormMetadataPayload(state.metadata),
    };
}

/**
 * Key yang nilainya berbeda dari snapshot terakhir yang tersimpan. Hanya key ini yang
 * dikirim saat autosave draf, sehingga metadata/field besar tidak ikut di setiap ketikan.
 */
export function collectChangedSettings(
    current: TFormBuilderSettingsValues,
    saved: Partial<TFormBuilderSettingsValues>
): Partial<TFormBuilderSettingsValues> {
    const changed: Partial<TFormBuilderSettingsValues> = {};

    for (const key of FORM_BUILDER_SETTINGS_KEYS) {
        if (JSON.stringify(current[key]) !== JSON.stringify(saved[key])) {
            changed[key] = current[key];
        }
    }

    return changed;
}

/** Payload `PUT {form}`: settings bertipe, dengan opsi `fields`/`publish`/`autosave`. */
export function buildFormBuilderSettingsPayload(
    state: IFormBuilderDraftState,
    options: IFormBuilderSettingsPayloadOptions = {}
): Record<string, unknown> {
    const payload: Record<string, unknown> = { ...buildFormBuilderSettingsValues(state) };

    if (options.fields !== undefined) {
        payload.fields = options.fields;
    }

    if (options.publish !== undefined) {
        payload.publish = options.publish;
    }

    if (options.autosave !== undefined) {
        payload.autosave = options.autosave;
    }

    return payload;
}

/**
 * Payload kanal settings untuk `pagehide`: draf hanya membawa key yang berubah
 * (plus flag autosave), form published memakai payload lengkap karena mode full
 * mewajibkan seluruh header.
 */
export function buildHeaderKeepalivePayload(
    state: IFormBuilderDraftState,
    urls: IFormBuilderAutosaveUrls,
    options: { isDraft: boolean; savedSettings?: Partial<TFormBuilderSettingsValues> }
): IFormBuilderKeepalivePayload {
    if (options.isDraft) {
        const changed = collectChangedSettings(buildFormBuilderSettingsValues(state), options.savedSettings ?? {});

        if (Object.keys(changed).length === 0) return {};

        return { settingsUrl: urls.settingsUrl, settings: { ...changed, autosave: true } };
    }

    if (!isFormBuilderHeaderComplete(state)) return {};

    return { settingsUrl: urls.settingsUrl, settings: buildFormBuilderSettingsPayload(state) };
}
