import { describe, expect, it } from 'vitest';
import { submissionInvitationBadge, submissionRowLocked } from '@/lib/formSubmissionsUi';

describe('submission invitation status', () => {
    it('leaves single registrants without a badge and unlocked', () => {
        expect(submissionInvitationBadge({ registration_role: null })).toBeNull();
        expect(submissionRowLocked({ registration_role: null })).toBe(false);
    });

    it('labels the leader as inviting and keeps the row open', () => {
        expect(submissionInvitationBadge({ registration_role: 'leader' })).toMatchObject({ label: 'Mengundang' });
        expect(submissionRowLocked({ registration_role: 'leader' })).toBe(false);
    });

    it('maps member decisions to their admin labels', () => {
        expect(
            submissionInvitationBadge({ registration_role: 'member', member_confirmation_status: 'accepted' })
        ).toMatchObject({ label: 'Menerima' });
        expect(
            submissionInvitationBadge({ registration_role: 'member', member_confirmation_status: 'rejected' })
        ).toMatchObject({ label: 'Menolak' });
        expect(
            submissionInvitationBadge({ registration_role: 'member', member_confirmation_status: 'pending' })
        ).toMatchObject({ label: 'Belum menjawab' });
        expect(
            submissionInvitationBadge({ registration_role: 'member', member_confirmation_status: 'expired' })
        ).toMatchObject({ label: 'Kedaluwarsa' });
    });

    it('locks every member row that has not accepted', () => {
        expect(submissionRowLocked({ registration_role: 'member', member_confirmation_status: 'accepted' })).toBe(
            false
        );
        expect(submissionRowLocked({ registration_role: 'member', member_confirmation_status: 'pending' })).toBe(true);
        expect(submissionRowLocked({ registration_role: 'member', member_confirmation_status: null })).toBe(true);
    });
});
