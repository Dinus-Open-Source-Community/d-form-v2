import type { Locator, Page, TestInfo } from '@playwright/test';
import { readEnvironment } from './support/environment';
import type { IOwnerIdentity } from './support/marker';
import {
    cleanupOwnerFixture,
    createFormsFixture,
    createOwnerFixture,
    defaultFixtureRequest,
    expect,
    ownerIdentityForTest,
    test,
} from './support/fixtures';

interface IAdminOwnedForm {
    identity: IOwnerIdentity;
    eventId: string;
    formId: string;
}

function createAdminOwnedForm(testInfo: TestInfo): IAdminOwnedForm {
    const identity = ownerIdentityForTest(testInfo);
    const ownerEmail = readEnvironment().adminEmail;
    const owner = createOwnerFixture(identity, ownerEmail);
    const forms = createFormsFixture(owner, {
        ...defaultFixtureRequest(identity, 1, 1, 0),
        ownerEmail,
    });
    const primary = forms[0];

    if (primary === undefined) {
        cleanupOwnerFixture(identity);
        throw new Error('e2e:fixture returned no form.');
    }

    return { identity, eventId: owner.eventId, formId: primary.formId };
}

async function openBuilder(page: Page, form: IAdminOwnedForm): Promise<void> {
    const response = await page.goto(`/admin/events/${form.eventId}/forms/${form.formId}`, {
        waitUntil: 'domcontentloaded',
    });

    expect(response?.status() ?? 0).toBe(200);
    await expect(page.locator('#f-title')).toBeVisible({ timeout: 20_000 });
    await page.waitForFunction((): boolean => {
        const container = document.querySelector('#app');

        return container !== null && Reflect.has(container, '__vue_app__');
    });
}

async function addDropdownField(page: Page): Promise<Locator> {
    await page.getByPlaceholder('Cari komponen…').fill('Dropdown');
    await page
        .getByText('Dropdown', { exact: true })
        .first()
        .dragTo(page.getByTestId('form-builder-canvas'), { targetPosition: { x: 140, y: 120 } });

    const field = page.locator('.fb-field-row').last();
    await expect(field).toBeVisible();

    return field;
}

async function addDateTimeField(page: Page): Promise<Locator> {
    await page.getByPlaceholder('Cari komponen…').fill('Date & Time');

    const paletteField = page
        .locator('aside[aria-label="Component palette"] [draggable="true"]')
        .filter({ hasText: 'Date & Time' });
    await expect(paletteField).toHaveCount(1);
    await paletteField.dragTo(page.getByTestId('form-builder-canvas'), { targetPosition: { x: 140, y: 120 } });

    const field = page.locator('.fb-field-row').last();
    await expect(field).toBeVisible();

    return field;
}

test.describe('form preview dropdown', () => {
    test('memungkinkan memilih opsi di pratinjau tanpa menyimpan jawaban', async ({ page }, testInfo) => {
        const form = createAdminOwnedForm(testInfo);

        try {
            await openBuilder(page, form);
            await addDropdownField(page);

            await page.getByRole('button', { name: 'Pratinjau formulir' }).filter({ visible: true }).first().click();

            const preview = page.getByRole('dialog', { name: 'Pratinjau formulir' });
            const dropdown = preview.getByRole('combobox', { name: 'Dropdown' });

            await expect(preview).toBeVisible();
            await expect(dropdown).toBeEnabled();
            await expect(preview.getByText('Option 1', { exact: true })).toHaveCount(0);
            await dropdown.click();

            const option = preview.getByRole('option', { name: 'Option 1', exact: true });
            await expect(option).toBeVisible();
            const optionLabel = (await option.innerText()).trim();
            await option.click();

            await expect(dropdown).toContainText(optionLabel);
            await expect(preview).toBeVisible();
            await dropdown.click();
            await page.keyboard.press('Escape');
            await expect(preview).toBeHidden();
        } finally {
            cleanupOwnerFixture(form.identity);
        }
    });

    test('menampilkan tanggal dan jam sebagai satu kontrol pada pratinjau', async ({ page }, testInfo) => {
        const form = createAdminOwnedForm(testInfo);

        try {
            await openBuilder(page, form);
            await addDateTimeField(page);
            await page.getByRole('button', { name: 'Pratinjau formulir' }).filter({ visible: true }).first().click();

            const preview = page.getByRole('dialog', { name: 'Pratinjau formulir' });
            const dateTime = preview.getByRole('button', { name: 'Date & Time' });

            await expect(dateTime).toBeVisible();
            await dateTime.click();

            const dateCell = preview.locator('[data-reka-calendar-cell-trigger]:not([disabled])').first();
            await expect(dateCell).toBeVisible();
            await dateCell.click();
            await preview.getByLabel('Jam').fill('23:59');

            await expect(dateTime).toContainText(', 23.59');
            await expect(preview.getByRole('textbox', { name: 'Date & Time' })).toHaveCount(0);
        } finally {
            cleanupOwnerFixture(form.identity);
        }
    });
});
