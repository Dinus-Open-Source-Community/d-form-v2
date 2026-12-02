import type { TFormAnswerReviewStatus } from '@/types/registrationStatus';

/** Filter keberadaan kode referral pada satu baris jawaban. */
export type TSubmissionReferralFilter = 'with' | 'without';

/** Filter aktif daftar jawaban; `null` berarti tanpa filter. */
export interface IFormSubmissionQuery {
    search: string | null;
    review_status: TFormAnswerReviewStatus | null;
    referral: TSubmissionReferralFilter | null;
}

/** Metadata satu halaman jawaban; `submissions` berisi satu halaman saja. */
export interface ISubmissionsPagination {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
}
