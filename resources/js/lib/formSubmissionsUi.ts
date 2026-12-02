/** Nama field submission → label tampil; fallback buang prefix `field_` dan ubah `_` jadi spasi. */
export function humanizeSubmissionKey(fieldLabelMap: Record<string, string>, value: string): string {
    return fieldLabelMap[value] || value.replace(/^field_/, '').replace(/_/g, ' ');
}

import { normalizePublicStorageUrl } from '@/lib/publicStorageUrl';
import {
    FORM_ANSWER_REVIEW_STATUS_BADGES,
    MEMBER_CONFIRMATION_STATUS_BADGES,
    BUNDLE_GROUP_REVIEW_STATUS_BADGES,
    INVITATION_STATUS_LABELS,
    LEADER_INVITATION_BADGE,
    registrationRoleLabel as registrationRoleLabelFromMap,
} from '@/lib/registrationStatusUi';
import type {
    IStatusPresentation,
    TBundleGroupReviewStatus,
    TFormAnswerReviewStatus,
    TMemberConfirmationStatus,
    TRegistrationRole,
} from '@/types/registrationStatus';

/** Ringkas jawaban form jadi satu baris teks; array digabung koma, objek → placeholder. */
export function answerPreview(value: unknown): string {
    if (Array.isArray(value)) return value.map(String).join(', ');
    if (typeof value === 'string') return value;
    if (value === null || value === undefined) return '—';
    if (typeof value === 'number' || typeof value === 'boolean') return String(value);
    return 'Jawaban terstruktur';
}

/** URL publik file jawaban dari path storage; `null` bila bukan string atau kosong. */
export function submissionFileUrl(value: unknown): string | null {
    if (typeof value !== 'string') {
        return null;
    }
    const t = value.trim();
    if (!t) {
        return null;
    }
    return normalizePublicStorageUrl(t);
}

/** Badge status undangan satu baris jawaban; `null` untuk pendaftar tunggal (tanpa undangan). */
export function submissionInvitationBadge(sub: {
    registration_role?: 'leader' | 'member' | null;
    member_confirmation_status?: TMemberConfirmationStatus | null;
}): IStatusPresentation | null {
    if (sub.registration_role === 'leader') {
        return LEADER_INVITATION_BADGE;
    }
    if (sub.registration_role !== 'member') {
        return null;
    }

    const status = sub.member_confirmation_status ?? 'pending';

    return { label: INVITATION_STATUS_LABELS[status], class: MEMBER_CONFIRMATION_STATUS_BADGES[status].class };
}

/** Baris anggota tim yang belum menerima undangan: tidak bisa dibuka detailnya atau direview. */
export function submissionRowLocked(sub: {
    registration_role?: 'leader' | 'member' | null;
    member_confirmation_status?: TMemberConfirmationStatus | null;
}): boolean {
    return sub.registration_role === 'member' && sub.member_confirmation_status !== 'accepted';
}

/** Matches {@see App\Enums\FormAnswerReviewStatus} — pending answers can be reviewed. */
export function formSubmissionReviewIsPending(submission: {
    review_status?: 'pending' | 'accepted' | 'rejected' | null;
}): boolean {
    return submission.review_status == null || submission.review_status === 'pending';
}

/** Returns the accessible name for a submission review or detail action. */
export function formSubmissionReviewActionLabel(
    action: 'accept' | 'reject' | 'detail',
    isReviewing: boolean,
    senderName: string
): string {
    if (isReviewing) return `Memproses jawaban dari ${senderName}`;
    if (action === 'accept') return `Terima jawaban dari ${senderName}`;
    if (action === 'reject') return `Tolak jawaban dari ${senderName}`;
    return `Lihat detail jawaban dari ${senderName}`;
}

/** Label + kelas untuk badge status review (Bahasa Indonesia). */
export function submissionReviewBadge(status: TFormAnswerReviewStatus | null | undefined): {
    label: string;
    class: string;
} {
    return FORM_ANSWER_REVIEW_STATUS_BADGES[status ?? 'pending'];
}

/** Label untuk status konfirmasi anggota (Bahasa Indonesia). */
export function memberConfirmationStatusLabel(status: TMemberConfirmationStatus | null | undefined): string {
    return status === null || status === undefined ? '—' : MEMBER_CONFIRMATION_STATUS_BADGES[status].label;
}

/** Badge classes untuk status konfirmasi anggota. */
export function memberConfirmationStatusBadge(status: TMemberConfirmationStatus | null | undefined): {
    label: string;
    class: string;
} {
    return MEMBER_CONFIRMATION_STATUS_BADGES[status ?? 'pending'];
}

/** Label untuk status review group. */
export function groupReviewStatusLabel(status: TBundleGroupReviewStatus): string {
    return BUNDLE_GROUP_REVIEW_STATUS_BADGES[status].label;
}

/** Badge classes untuk status review group. */
export function groupReviewStatusBadge(status: TBundleGroupReviewStatus): {
    label: string;
    class: string;
} {
    return BUNDLE_GROUP_REVIEW_STATUS_BADGES[status];
}

/** Label untuk role registrasi. */
export function registrationRoleLabel(role: TRegistrationRole | null | undefined): string {
    return registrationRoleLabelFromMap(role);
}
