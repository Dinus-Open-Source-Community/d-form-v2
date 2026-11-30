import type { Page } from '@playwright/test';
import { readEnvironment } from './support/environment';
import { expect, test } from './support/fixtures';

// Halaman edit mengotorisasi `update` pada event; fixture harus milik admin yang login.
test.use({
    fixtureFormCount: 1,
    fixtureFieldCount: 2,
    fixtureSubmissionCount: 1,
    hasTouch: true,
    fixtureOwnerEmail: readEnvironment().adminEmail,
});

const MOBILE = { width: 375, height: 812 };
const DESKTOP = { width: 1280, height: 900 };

function answersUrl(eventId: string, formId: string): string {
    return `/admin/events/${eventId}/forms/${formId}?tab=jawaban`;
}

async function openAnswers(page: Page, eventId: string, formId: string): Promise<void> {
    await page.goto(answersUrl(eventId, formId), { waitUntil: 'domcontentloaded' });
    await expect(page.getByTestId('form-answer-mobile-list')).toBeAttached({ timeout: 20_000 });
    await page.waitForFunction(
        (): boolean => {
            const container = document.querySelector('#app');

            return container !== null && Reflect.has(container, '__vue_app__');
        },
        undefined,
        { timeout: 20_000 }
    );
}

test.describe('jawaban: hanya daftar di mobile', () => {
    test('mobile menampilkan daftar baris, bukan tabel, dan membuka detail dari baris', async ({
        page,
        fixtureEvent,
        fixtureForm,
    }) => {
        await page.setViewportSize(MOBILE);
        await openAnswers(page, fixtureEvent.eventId, fixtureForm.primary.formId);

        const list = page.getByTestId('form-answer-mobile-list');

        await expect(list).toBeVisible();
        await expect(page.getByRole('listitem', { name: /Lihat detail jawaban nomor/ })).toHaveCount(1);
        await expect(page.locator('main table')).toBeHidden();

        const overflow = await page.evaluate((): number => {
            const root = document.documentElement;

            return root.scrollWidth - root.clientWidth;
        });

        expect(overflow, 'tanpa overflow horizontal di 375px').toBeLessThanOrEqual(1);

        const firstRow = page.getByRole('listitem', { name: /Lihat detail jawaban nomor 1/ });

        await firstRow.click({ position: { x: 180, y: 32 } });
        await expect(page.getByRole('dialog')).toBeVisible();
        await page.keyboard.press('Escape');
        await expect(page.getByRole('dialog')).toHaveCount(0);

        await firstRow.focus();
        await page.keyboard.press('Enter');
        await expect(page.getByRole('dialog')).toBeVisible();
        await page.keyboard.press('Escape');
    });

    test('tombol Export berada di sisi kanan pada mobile', async ({ page, fixtureEvent, fixtureForm }) => {
        await page.setViewportSize(MOBILE);
        await openAnswers(page, fixtureEvent.eventId, fixtureForm.primary.formId);

        const exportButton = page.getByRole('button', { name: /export/i }).first();

        await expect(exportButton).toBeVisible();

        const geometry = await exportButton.evaluate((element: HTMLElement): { center: number; viewport: number } => {
            const rect = element.getBoundingClientRect();

            return { center: rect.left + rect.width / 2, viewport: document.documentElement.clientWidth };
        });

        expect(geometry.center, 'tombol export harus di separuh kanan viewport').toBeGreaterThan(geometry.viewport / 2);
    });

    test('desktop tetap memakai tabel dan menyembunyikan daftar', async ({ page, fixtureEvent, fixtureForm }) => {
        await page.setViewportSize(DESKTOP);
        await openAnswers(page, fixtureEvent.eventId, fixtureForm.primary.formId);

        await expect(page.locator('main table')).toBeVisible();
        await expect(page.getByTestId('form-answer-mobile-list')).toBeHidden();
    });
});

test.describe('jawaban: daftar mobile bisa digulir saat baris banyak', () => {
    test.use({ fixtureSubmissionCount: 15 });

    test('daftar tidak terpotong dan baris terakhir tercapai lewat scroll', async ({
        page,
        fixtureEvent,
        fixtureForm,
    }) => {
        await page.setViewportSize(MOBILE);
        await openAnswers(page, fixtureEvent.eventId, fixtureForm.primary.formId);

        const list = page.getByTestId('form-answer-mobile-list');
        await expect(list).toBeVisible();
        await expect(page.getByRole('listitem', { name: /Lihat detail jawaban nomor/ })).toHaveCount(15);

        // Daftar harus setinggi isinya; kalau mengecil, baris terpotong oleh overflow-hidden.
        const listMetrics = await list.evaluate(
            (element: HTMLElement): { clientHeight: number; scrollHeight: number } => ({
                clientHeight: element.clientHeight,
                scrollHeight: element.scrollHeight,
            })
        );
        expect(listMetrics.scrollHeight, 'daftar tidak boleh terpotong').toBeLessThanOrEqual(
            listMetrics.clientHeight + 1
        );

        const scrollContainer = list.locator('..');
        const containerMetrics = await scrollContainer.evaluate(
            (element: HTMLElement): { clientHeight: number; scrollHeight: number; gutterWidth: number } => ({
                clientHeight: element.clientHeight,
                scrollHeight: element.scrollHeight,
                gutterWidth: element.offsetWidth - element.clientWidth,
            })
        );
        expect(containerMetrics.scrollHeight, 'container gulir harus melebihi tinggi tampak').toBeGreaterThan(
            containerMetrics.clientHeight + 1
        );
        expect(containerMetrics.gutterWidth, 'scrollbar tidak boleh tampak di mobile').toBe(0);

        await scrollContainer.evaluate((element: HTMLElement) => element.scrollTo({ top: element.scrollHeight }));
        await expect(page.getByRole('listitem', { name: /Lihat detail jawaban nomor 15/ })).toBeInViewport();
    });
});

test.describe('jawaban: toolbar mobile rapat dan menu Export utuh', () => {
    test('Export sebaris dengan pencarian, bukan baris kosong sendiri', async ({ page, fixtureEvent, fixtureForm }) => {
        await page.setViewportSize(MOBILE);
        await openAnswers(page, fixtureEvent.eventId, fixtureForm.primary.formId);

        const searchInput = page.getByRole('searchbox', { name: 'Cari jawaban' });
        const exportButton = page.getByRole('button', { name: /export/i }).first();

        const searchBox = await searchInput.boundingBox();
        const exportBox = await exportButton.boundingBox();
        if (searchBox === null || exportBox === null) throw new Error('kotak toolbar tidak terukur');

        const searchCenter = searchBox.y + searchBox.height / 2;
        const exportCenter = exportBox.y + exportBox.height / 2;

        expect(Math.abs(searchCenter - exportCenter), 'Export harus sebaris dengan pencarian').toBeLessThanOrEqual(4);
        expect(exportBox.x, 'Export berada di kanan pencarian').toBeGreaterThanOrEqual(
            searchBox.x + searchBox.width - 1
        );
    });

    test('menu Export berada di dalam viewport mobile', async ({ page, fixtureEvent, fixtureForm }) => {
        await page.setViewportSize(MOBILE);
        await openAnswers(page, fixtureEvent.eventId, fixtureForm.primary.formId);

        await page
            .getByRole('button', { name: /export/i })
            .first()
            .click();

        const menu = page.getByRole('menu');
        await expect(menu).toBeVisible();
        await expect(page.getByRole('menuitem', { name: /ZIP/ })).toBeVisible();
        await expect(page.getByRole('menuitem', { name: /CSV/ })).toBeVisible();

        const menuBox = await menu.boundingBox();
        if (menuBox === null) throw new Error('kotak menu tidak terukur');

        const viewport = page.viewportSize();
        if (viewport === null) throw new Error('viewport tidak terukur');

        expect(menuBox.x, 'menu tidak keluar ke kiri').toBeGreaterThanOrEqual(0);
        expect(menuBox.x + menuBox.width, 'menu tidak keluar ke kanan').toBeLessThanOrEqual(viewport.width);
    });
});

test.describe('jawaban: bilah aksi massal rapi di mobile', () => {
    test.use({ fixtureSubmissionCount: 3 });

    test('tombol aksi muat di dalam bilah dan tidak menimpa daftar', async ({ page, fixtureEvent, fixtureForm }) => {
        await page.setViewportSize(MOBILE);
        await openAnswers(page, fixtureEvent.eventId, fixtureForm.primary.formId);

        await page.getByRole('checkbox', { name: 'Pilih semua jawaban' }).check();

        const clearButton = page.getByRole('button', { name: 'Batalkan pilihan' });
        await expect(clearButton).toBeVisible();

        const barBox = await clearButton.locator('xpath=..').boundingBox();
        if (barBox === null) throw new Error('kotak bilah aksi tidak terukur');

        const buttons = [
            page.getByRole('button', { name: 'Terima', exact: true }),
            page.getByRole('button', { name: 'Tolak', exact: true }),
            clearButton,
        ];

        for (const button of buttons) {
            const box = await button.boundingBox();
            if (box === null) throw new Error('kotak tombol aksi tidak terukur');

            // flex-col + basis-full membuat tombol mengecil lalu meluber ke baris daftar di bawahnya.
            expect(box.height, 'tinggi tombol aksi tidak boleh menyusut').toBeGreaterThanOrEqual(32);
            expect(box.y + box.height, 'tombol aksi harus berada di dalam bilah').toBeLessThanOrEqual(
                barBox.y + barBox.height + 1
            );
        }

        const acceptBox = await buttons[0].boundingBox();
        const rejectBox = await buttons[1].boundingBox();
        if (acceptBox === null || rejectBox === null) throw new Error('kotak tombol aksi tidak terukur');

        expect(Math.abs(acceptBox.y - rejectBox.y), 'Terima dan Tolak berbagi satu baris').toBeLessThanOrEqual(1);
    });
});
