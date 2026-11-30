import type { Page, TestInfo } from '@playwright/test';
import { readEnvironment } from './support/environment';
import type { IOwnerIdentity } from './support/marker';
import {
    cleanupOwnerFixture,
    createFormsFixture,
    createOwnerFixture,
    expect,
    ownerIdentityForTest,
    test,
    type IFixtureRequest,
    type IFixtureTeamMemberRequest,
} from './support/fixtures';

interface ITeamFormFixture {
    identity: IOwnerIdentity;
    eventId: string;
    formId: string;
}

const TEAM_MEMBERS: IFixtureTeamMemberRequest[] = [
    { name: 'Anggota Menerima', status: 'accepted' },
    { name: 'Anggota Menolak', status: 'rejected' },
    { name: 'Anggota Belum', status: 'pending' },
];

/** Form mode tim milik admin: ketua = submission pemilik, tiga anggota dengan status undangan berbeda. */
function createTeamForm(testInfo: TestInfo): ITeamFormFixture {
    const identity = ownerIdentityForTest(testInfo);
    const ownerEmail = readEnvironment().adminEmail;
    const owner = createOwnerFixture(identity, ownerEmail);
    const request: IFixtureRequest = {
        marker: identity.marker,
        slug: identity.slug,
        title: `E2E fixture ${identity.ownerKey}`,
        ownerEmail,
        forms: [
            {
                title: 'Form tim',
                fields: [{ label: 'Field 1', name: 'field_1', input_type: 'input', required: true }],
                submissions: 1,
                purpose: 'registration',
                registrationMode: 'team',
                teamMembers: TEAM_MEMBERS,
            },
        ],
    };
    const forms = createFormsFixture(owner, request);
    const primary = forms[0];

    if (primary === undefined) {
        cleanupOwnerFixture(identity);
        throw new Error('e2e:fixture returned no form.');
    }

    return { identity, eventId: owner.eventId, formId: primary.formId };
}

async function openAnswersTab(page: Page, fixture: ITeamFormFixture): Promise<void> {
    await page.goto(`/admin/events/${fixture.eventId}/forms/${fixture.formId}?tab=jawaban`, {
        waitUntil: 'domcontentloaded',
    });
    await expect(page.getByTestId('form-answers-card').getByRole('table')).toBeVisible({ timeout: 20_000 });
}

test('kolom status undangan menampilkan empat status dan baris anggota terkunci tidak membuka detail', async ({
    page,
}, testInfo) => {
    test.setTimeout(60_000);

    const fixture = createTeamForm(testInfo);

    try {
        await openAnswersTab(page, fixture);

        const card = page.getByTestId('form-answers-card');
        const table = card.getByRole('table');

        await expect(card.getByRole('columnheader', { name: 'Status undangan' })).toBeVisible();
        await expect(table.getByText('Mengundang', { exact: true })).toBeVisible();
        await expect(table.getByText('Menerima', { exact: true })).toBeVisible();
        await expect(table.getByText('Menolak', { exact: true })).toBeVisible();
        await expect(table.getByText('Belum menjawab', { exact: true })).toBeVisible();

        const rejectedRow = table.getByRole('row').filter({ hasText: 'Anggota Menolak' });

        await expect(rejectedRow).toBeVisible();
        await rejectedRow.getByText('Anggota Menolak').click();
        await expect(page.getByRole('dialog')).toHaveCount(0);

        const acceptedRow = table.getByRole('row').filter({ hasText: 'Anggota Menerima' });

        await expect(acceptedRow).toBeVisible();
        await acceptedRow.getByText('Anggota Menerima').click();
        await expect(page.getByRole('dialog')).toBeVisible();
    } finally {
        cleanupOwnerFixture(fixture.identity);
    }
});
