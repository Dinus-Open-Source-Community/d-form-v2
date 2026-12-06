import type { Page } from '@playwright/test';
import { expect, test } from './support/fixtures';

test.use({
    viewport: { width: 1440, height: 900 },
    fixtureFormCount: 1,
    fixtureFieldCount: 1,
});

async function waitForHydration(page: Page): Promise<void> {
    await page.waitForFunction(
        (): boolean => {
            const container = document.querySelector('#app');

            return container !== null && Reflect.has(container, '__vue_app__');
        },
        undefined,
        { timeout: 20_000 }
    );
}

test.describe('form builder palette search', () => {
    test('adds the date range preset as one date field', async ({ page, fixtureEvent, fixtureForm }) => {
        await page.goto(`/admin/events/${fixtureEvent.eventId}/forms/${fixtureForm.primary.formId}`, {
            waitUntil: 'domcontentloaded',
        });
        await expect(page.locator('#f-title')).toBeVisible({ timeout: 20_000 });
        await waitForHydration(page);

        const palette = page.locator('aside[aria-label="Component palette"]');
        await palette.getByRole('button', { name: /Date & Time/ }).click();

        const canvas = page.getByTestId('form-builder-canvas');
        await palette
            .locator('[draggable="true"]')
            .filter({ hasText: 'Rentang Tanggal' })
            .dragTo(canvas, { targetPosition: { x: 140, y: 120 } });

        const dateRangeRow = page.locator('.fb-field-row').filter({ hasText: 'Rentang Tanggal' });
        await expect(dateRangeRow).toBeVisible();
        await dateRangeRow.click();
        await expect(page.getByRole('switch', { name: 'Rentang tanggal' })).toHaveAttribute('aria-checked', 'true');
    });

    test('searches fields inside an expanded category and preserves global search', async ({
        page,
        fixtureEvent,
        fixtureForm,
    }) => {
        await page.goto(`/admin/events/${fixtureEvent.eventId}/forms/${fixtureForm.primary.formId}`, {
            waitUntil: 'domcontentloaded',
        });
        await expect(page.locator('#f-title')).toBeVisible({ timeout: 20_000 });
        await waitForHydration(page);

        const palette = page.locator('aside[aria-label="Component palette"]');
        const globalSearch = palette.getByPlaceholder('Cari komponen…');
        const categorySearch = palette.getByRole('searchbox', {
            name: 'Cari komponen di kategori Choice',
        });
        const choiceCategory = palette.getByRole('button', { name: /Choice/ });
        const radioField = palette.getByText('Radio', { exact: true });
        const dropdownField = palette.getByText('Dropdown', { exact: true });

        await expect(globalSearch).toBeVisible();
        await expect(categorySearch).toHaveCount(0);
        await choiceCategory.click();
        await expect(categorySearch).toBeVisible();
        await expect(radioField).toBeVisible();
        await expect(dropdownField).toBeVisible();

        await categorySearch.fill('Radio');
        await expect(radioField).toBeVisible();
        await expect(dropdownField).toHaveCount(0);
        await expect(globalSearch).toHaveValue('');

        await page.getByTestId('form-builder-canvas').scrollIntoViewIfNeeded();
        await palette
            .locator('[draggable="true"]')
            .filter({ hasText: 'Radio' })
            .dragTo(page.getByTestId('form-builder-canvas'), { targetPosition: { x: 140, y: 120 } });
        await expect(page.locator('.fb-field-row')).toHaveCount(2);

        await categorySearch.fill('no matching component');
        await expect(palette.getByText('Tidak ada komponen yang cocok di kategori ini.')).toBeVisible();
        await expect(radioField).toHaveCount(0);

        await categorySearch.fill('');
        await expect(radioField).toBeVisible();
        await expect(dropdownField).toBeVisible();

        await globalSearch.fill('Image Upload');
        await expect(categorySearch).toBeHidden();
        await expect(palette.getByText('Image Upload', { exact: true })).toBeVisible();
    });
});
