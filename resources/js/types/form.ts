/**
 * Shared form / form-fill types (Inertia page props and payloads).
 * Keep page components thin — import from here instead of inlining large `type` blocks.
 */

import type { IBackendField, IFieldOptionEntry, IFormBuilderSection } from '@/types/form-builder';
import type { TReferralPosition } from '@/types/referralPlacement';

/** Access gate for the public form fill route */
export type TFormAccessStatus =
    | 'allowed'
    | 'not_visible'
    | 'form_closed'
    | 'registration_not_open'
    | 'quota_full'
    | 'unsupported_registration_mode'
    | 'pending_team_confirmation'
    | 'invitation_closed'
    | 'already_submitted'
    | 'event_form_already_chosen'
    | 'prerequisite_not_met';

export type TFormPurpose = 'registration' | 'answer_collection' | 'feedback' | 'd_kelas' | 'other';

/** Harga final dari endpoint cek referral; client tidak pernah menghitung diskon sendiri. */
export interface IFormPriceQuote {
    base: number;
    discount_type: 'percentage' | 'fixed' | null;
    discount_value: number | null;
    discount: number;
    final: number;
}

export interface IFormSiblingOption {
    id: string;
    title: string;
}

export interface IFormSession {
    id: string;
    session_date: string;
    label: string | null;
    attendance_count: number;
}

/**
 * Ringkasan form pada sidebar halaman detail acara. Controller `dashboard.events.show`
 * selalu mengirim `is_draft` (draft hanya terlihat oleh pembuat acara).
 */
export interface IEventFormSummary {
    id: string;
    title: string;
    is_draft: boolean;
}

/** Form access row returned by the member event portal detail payload. */
export interface IEventPortalFormSummary {
    id: string;
    title: string;
    description: string | null;
    fill_url: string;
    access_status: TFormAccessStatus;
    can_start: boolean;
    requires_form_title: string | null;
    purpose: TFormPurpose;
}

export interface IFormFillPageEvent {
    id: string;
    slug: string;
    title: string;
}

export interface IFormFillPageForm {
    id: string;
    title: string;
    description: string | null;
    closed_at: string | null;
    banner_url: string | null;
    banner_caption: string | null;
}

/** Values stored in the fill `useForm` map (matches file inputs + multi-select) */
export type TFormFillAnswerValue = string | string[] | File | File[] | null;

export type TFormFillAnswerMap = Record<string, TFormFillAnswerValue>;

/** Canonical answer and display state for a rupiah amount while a participant types. */
export interface IFormCurrencyInputValue {
    canonicalValue: string;
    displayValue: string;
    hasRejectedCharacters: boolean;
}

/** One option rendered on the fill page; searchable dropdowns also retain the stored option ID. */
export type TFormFillOptionRow = {
    type: 'text' | 'image';
    label: string;
    optionId?: string;
    imageSrc?: string;
};

/** One participation slot for a fill field: `null` = the leader/primary answer, `>= 0` = bundle participant. */
export interface IFormFieldParticipationSlot {
    slotIndex: number | null;
    title: string;
}

/** Access-block card copy for the fill page; `success` marks an informational (not error) block. */
export interface IFormFillBlockCopy {
    title: string;
    body: string;
    success?: boolean;
}

/** Field run rendered on the fill page: plain list or a bundle participant group. */
export type TFormFillSegment = { type: 'linear'; fields: IFormField[] } | { type: 'bundleGroup'; fields: IFormField[] };

/** Layout variant for one fill field card row. */
export type TFormFillSlotVariant = 'linear' | 'bundleParticipant';

export interface IFormFillSlotUiInput {
    variant: TFormFillSlotVariant;
    stackIndex: number;
    fieldHasDescription: boolean;
    slotHasTitle: boolean;
    slotIndex: number | null;
}

/** Resolved presentation flags/classes for one fill field card row. */
export interface IFormFillSlotUi {
    showSubtitle: boolean;
    showDescription: boolean;
    headerBorderClass: string;
    cardHeaderSpacingClass: string;
    cardContentSpacingClass: string;
    errorSpacingClass: string;
}

/** Validation rule keys the builder/API contract knows; every key is optional in a persisted bag. */
export type TFormFieldRuleSet = {
    required: boolean;
    in: string;
    mimes: string;
    max_size: string | number;
    min: number;
    max: number;
    min_date: string;
    max_date: string;
};

/** Rules bag nested under `metadata.rules`; known keys stay typed, legacy keys remain readable. */
export type TFormFieldRules = Partial<TFormFieldRuleSet> & Record<string, unknown>;

/** Keys the form builder serializes into `form_fields.metadata`; legacy keys stay valid at runtime. */
export interface IFormFieldMetadata {
    builderType?: string;
    /** Input subtype persisted alongside `builderType` (text, email, tel, number, ...). */
    type?: string;
    placeholder?: string;
    content?: string;
    caption?: string;
    alt?: string;
    imageUrl?: string;
    bannerUrl?: string;
    bannerFileName?: string;
    accepts?: string;
    /** Enables selection of more than one uploaded file. */
    multiple?: boolean;
    /** Maximum number of files when `multiple` is enabled. */
    max_files?: number;
    /** Aggregate upload limit in kilobytes. */
    max_total_size_kb?: number;
    /** MIME types allowed for image/file upload fields. */
    allowed_mime_types?: string[];
    formBanner?: boolean;
    is_multiple?: boolean;
    /** Includes a time input when a date field is rendered. */
    withTime?: boolean;
    /** Stores a date field answer as a start/end pair. */
    range?: boolean;
    /** Enables client-side search for a static single-select dropdown. */
    searchable?: boolean;
    maxStars?: number;
    maxLength?: number;
    /** Harga per submission dalam rupiah; 0 atau absen berarti field biasa. */
    price?: number;
    sectionId?: string;
    optionChoices?: IFieldOptionEntry[];
    rules?: TFormFieldRules;
}

/** Loose JSON-like metadata bag on `IFormField.metadata` (untrusted Inertia payload). */
export type TFormFieldMetadataBag = Record<string, unknown>;

export interface IFormRegistrationMetadata {
    purpose: TFormPurpose;
    requires_form_id: string | null;
    registration_mode: 'single' | 'bundle' | 'team' | null;
    max_team_size: number | null;
    team_size: number | null;
    allow_multiple_submissions: boolean;
    allow_guest_submissions: boolean;
    max_submissions: number;
    sections: IFormBuilderSection[];
    /** `start` | `end` | id field: posisi blok kode referral di halaman isi. */
    referral_position: TReferralPosition;
    /** Check-in per tanggal pertemuan untuk form pendaftaran multi-hari. */
    meeting_schedule_enabled: boolean;
}

/**
 * Create/update metadata payload: the same keys as `IFormRegistrationMetadata`, all always sent
 * so Inertia null-omission cannot wipe unrelated metadata.
 */
export type TFormMetadataPayload = Required<
    Pick<
        IFormRegistrationMetadata,
        | 'purpose'
        | 'requires_form_id'
        | 'registration_mode'
        | 'max_team_size'
        | 'team_size'
        | 'allow_multiple_submissions'
        | 'allow_guest_submissions'
        | 'max_submissions'
        | 'referral_position'
        | 'meeting_schedule_enabled'
    > & {
        sections: IFormBuilderSection[];
    }
>;

/** Payload for creating a form from the dashboard builder */
export interface ICreateDashboardFormPayload {
    title: string;
    description: string;
    success_content: string;
    closed_at: string;
    visible_for: string[];
    banner_url: string;
    banner_caption: string;
    metadata: TFormMetadataPayload | null;
    fields: IBackendField[];
}
