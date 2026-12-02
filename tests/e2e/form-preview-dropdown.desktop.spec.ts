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

async function addDatePaletteField(page: Page, label: string): Promise<Locator> {
    await page.getByPlaceholder('Cari komponen…').fill(label);

    const paletteField = page
        .locator('aside[aria-label="Component palette"] [draggable="true"]')
        .filter({ hasText: label });
    await expect(paletteField).toHaveCount(1);
    await paletteField.dragTo(page.getByTestId('form-builder-canvas'), { targetPosition: { x: 140, y: 120 } });

    const field = page.locator('.fb-field-row').last();
    await expect(field).toBeVisible();

    return field;
}

async function addCurrencyPaletteField(page: Page): Promise<Locator> {
    await page.getByPlaceholder('Cari komponen…').fill('Currency');

    const paletteField = page
        .locator('aside[aria-label="Component palette"] [draggable="true"]')
        .filter({ hasText: 'Currency' });
    await expect(paletteField).toHaveCount(1);
    await paletteField.dragTo(page.getByTestId('form-builder-canvas'), { targetPosition: { x: 140, y: 120 } });

    const field = page.locator('.fb-field-row').last();
    await expect(field).toBeVisible();

    return field;
}

async function addDateTimeField(page: Page): Promise<Locator> {
    return addDatePaletteField(page, 'Date & Time');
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

    test('canvas dropdown membuka combobox dan pencarian tanpa menghalangi editor field', async ({
        page,
    }, testInfo) => {
        const form = createAdminOwnedForm(testInfo);

        try {
            await openBuilder(page, form);
            const field = await addDropdownField(page);
            const dropdown = field.getByRole('combobox', { name: 'Dropdown' });

            await dropdown.click();
            const search = page.getByRole('searchbox', { name: 'Cari opsi' });
            await expect(search).toBeFocused();
            await search.fill('Option 2');
            await expect(page.getByRole('option', { name: /Option 1/ })).toHaveCount(0);
            await expect(page.getByRole('option', { name: /Option 2/ })).toBeVisible();
            await search.press('ArrowDown');
            await search.press('Enter');
            await expect(dropdown).toContainText('Option 2');

            await field.getByRole('button', { name: /^Ubah field/ }).click();
            const editor = page.getByRole('dialog');
            await expect(editor.getByRole('switch', { name: 'Pencarian opsi' })).toHaveCount(0);
            await expect(editor).toBeVisible();
            await editor.getByRole('button', { name: 'Selesai' }).click();
            await page.getByRole('button', { name: 'Pratinjau formulir' }).filter({ visible: true }).first().click();

            const preview = page.getByRole('dialog', { name: 'Pratinjau formulir' });
            const previewDropdown = preview.getByRole('combobox', { name: 'Dropdown' });

            await previewDropdown.click();
            const previewSearch = preview.getByRole('searchbox', { name: 'Cari opsi' });
            await previewSearch.fill('Option 1');
            await expect(previewSearch).toBeVisible();
            await expect(preview.getByRole('option', { name: /Option 2/ })).toHaveCount(0);
            await expect(preview.getByRole('option', { name: /Option 1/ })).toBeVisible();
            await previewSearch.press('Escape');
            await expect(preview.getByRole('option')).toHaveCount(0);
            await expect(preview).toBeVisible();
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

    test('menyimpan preset tanggal lahir dan batas umur opsional di metadata field', async ({
        page,
        fixtureEvent,
        fixtureForm,
    }) => {
        await openBuilder(page, {
            identity: fixtureEvent,
            eventId: fixtureEvent.eventId,
            formId: fixtureForm.primary.formId,
        });
        await addDateTimeField(page);

        const fieldEditor = page.getByRole('button', { name: /^Ubah field/ }).last();
        await fieldEditor.click();

        const drawer = page.getByRole('dialog');
        const dateTimeSwitch = drawer.getByRole('switch', { name: 'Sertakan jam' });

        await dateTimeSwitch.click();
        await expect(dateTimeSwitch).toHaveAttribute('aria-checked', 'true');

        const birthDateSwitch = drawer.getByRole('switch', { name: 'Tanggal lahir' });
        await birthDateSwitch.click();
        await expect(birthDateSwitch).toHaveAttribute('aria-checked', 'true');
        await expect(dateTimeSwitch).toHaveAttribute('aria-checked', 'false');

        await drawer.getByLabel('Usia minimum').fill('18');
        await drawer.getByLabel('Usia maksimum').fill('120');
        await drawer.getByRole('button', { name: 'Selesai' }).click();
        await expect(page.getByTestId('autosave-status')).toContainText('Tersimpan', { timeout: 20_000 });

        await page.reload({ waitUntil: 'domcontentloaded' });
        await page.waitForFunction((): boolean => {
            const container = document.querySelector('#app');

            return container !== null && Reflect.has(container, '__vue_app__');
        });
        await page
            .getByRole('button', { name: /^Ubah field/ })
            .last()
            .click();

        const persistedEditor = page.getByRole('dialog');
        await expect(persistedEditor.getByRole('switch', { name: 'Tanggal lahir' })).toHaveAttribute(
            'aria-checked',
            'true'
        );
        await expect(persistedEditor.getByLabel('Usia minimum')).toHaveValue('18');
        await expect(persistedEditor.getByLabel('Usia maksimum')).toHaveValue('120');
        await expect(persistedEditor.getByRole('switch', { name: 'Sertakan jam' })).toHaveAttribute(
            'aria-checked',
            'false'
        );
    });

    test('menambahkan field tanggal lahir dari palette dengan preset aktif', async ({
        page,
        fixtureEvent,
        fixtureForm,
    }) => {
        await openBuilder(page, {
            identity: fixtureEvent,
            eventId: fixtureEvent.eventId,
            formId: fixtureForm.primary.formId,
        });
        const birthDateField = await addDatePaletteField(page, 'Tanggal Lahir');

        await expect(birthDateField).toContainText('Tanggal Lahir');
        await page
            .getByRole('button', { name: /^Ubah field/ })
            .last()
            .click();

        const editor = page.getByRole('dialog');
        await expect(editor.getByRole('switch', { name: 'Tanggal lahir' })).toHaveAttribute('aria-checked', 'true');
        await expect(editor.getByRole('switch', { name: 'Sertakan jam' })).toHaveAttribute('aria-checked', 'false');
        await expect(editor.getByLabel('Usia minimum')).toHaveValue('');
        await expect(editor.getByLabel('Usia maksimum')).toHaveValue('');
        await editor.getByRole('button', { name: 'Selesai' }).click();

        await expect(page.getByTestId('autosave-status')).toContainText('Tersimpan', { timeout: 20_000 });
        await page.reload({ waitUntil: 'domcontentloaded' });
        await page.waitForFunction((): boolean => {
            const container = document.querySelector('#app');

            return container !== null && Reflect.has(container, '__vue_app__');
        });
        await page
            .getByRole('button', { name: /^Ubah field/ })
            .last()
            .click();

        const persistedEditor = page.getByRole('dialog');
        await expect(persistedEditor.getByRole('switch', { name: 'Tanggal lahir' })).toHaveAttribute(
            'aria-checked',
            'true'
        );
        await expect(persistedEditor.getByRole('switch', { name: 'Sertakan jam' })).toHaveAttribute(
            'aria-checked',
            'false'
        );
    });

    test('menambahkan Currency dari kategori Content dan mempertahankan formatnya setelah reload', async ({
        page,
        fixtureEvent,
        fixtureForm,
    }) => {
        await openBuilder(page, {
            identity: fixtureEvent,
            eventId: fixtureEvent.eventId,
            formId: fixtureForm.primary.formId,
        });
        const currencyField = await addCurrencyPaletteField(page);

        await expect(currencyField).toContainText('Currency');
        await page
            .getByRole('button', { name: /^Ubah field/ })
            .last()
            .click();

        const editor = page.getByRole('dialog');
        const formatSelect = editor.getByRole('combobox', { name: 'Format isian' });
        await expect(formatSelect).toContainText('Nominal Rupiah');
        await editor.getByRole('button', { name: 'Selesai' }).click();
        await expect(page.getByTestId('autosave-status')).toContainText('Tersimpan', { timeout: 20_000 });

        await page.reload({ waitUntil: 'domcontentloaded' });
        await page.waitForFunction((): boolean => {
            const container = document.querySelector('#app');

            return container !== null && Reflect.has(container, '__vue_app__');
        });
        await page
            .getByRole('button', { name: /^Ubah field/ })
            .last()
            .click();

        const persistedEditor = page.getByRole('dialog');
        await expect(persistedEditor.getByRole('combobox', { name: 'Format isian' })).toContainText('Nominal Rupiah');
    });

    test('menghapus batas tanggal dan jam yang tidak berlaku saat preset tanggal lahir diaktifkan', async ({
        page,
        fixtureEvent,
        fixtureForm,
    }) => {
        await openBuilder(page, {
            identity: fixtureEvent,
            eventId: fixtureEvent.eventId,
            formId: fixtureForm.primary.formId,
        });
        await addDateTimeField(page);
        await page
            .getByRole('button', { name: /^Ubah field/ })
            .last()
            .click();

        const editor = page.getByRole('dialog');
        const withTimeSwitch = editor.getByRole('switch', { name: 'Sertakan jam' });

        await withTimeSwitch.click();
        const minimumBound = editor.getByLabel('Tanggal dan jam minimum');
        const maximumBound = editor.getByLabel('Tanggal dan jam maksimum');
        await minimumBound.fill('2026-01-01T10:00');
        await maximumBound.fill('2026-12-31T12:00');

        await editor.getByRole('switch', { name: 'Tanggal lahir' }).click();
        await expect(withTimeSwitch).toHaveAttribute('aria-checked', 'false');
        await editor.getByRole('switch', { name: 'Tanggal lahir' }).click();
        await withTimeSwitch.click();

        await expect(minimumBound).toHaveValue('');
        await expect(maximumBound).toHaveValue('');
    });
});
