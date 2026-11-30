import type { Page, TestInfo } from '@playwright/test';
import { runArtisanCommand } from './support/artisan';
import { readEnvironment } from './support/environment';
import {
    cleanupOwnerFixture,
    createFormsFixture,
    createOwnerFixture,
    defaultFixtureRequest,
    expect,
    ownerIdentityForTest,
    test,
} from './support/fixtures';

// Skenario wizard memakai fixture event/form; event harus milik admin yang login agar lolos `update`.
test.use({ fixtureOwnerEmail: readEnvironment().adminEmail });

/**
 * Paritas shell builder untuk halaman create: satu layout, satu daftar tab, satu cluster
 * aksi, dan indikator autosave di grup kiri. Skenario banner reload dan error 422 sudah
 * dimiliki spec autosave; di sini hanya kontrak shell yang belum diuji di tempat lain.
 */

/** Event milik admin yang login (endpoint draf hanya untuk pembuat event). */
function createAdminOwnedEvent(testInfo: TestInfo): { eventId: string; cleanup: () => void } {
    const identity = ownerIdentityForTest(testInfo);
    const owner = createOwnerFixture(identity, readEnvironment().adminEmail);

    return { eventId: owner.eventId, cleanup: (): void => cleanupOwnerFixture(identity) };
}

/** Event + form milik admin yang login; halaman edit mengotorisasi `update` pada event. */
function createAdminOwnedForm(testInfo: TestInfo): { eventId: string; formId: string; cleanup: () => void } {
    const identity = ownerIdentityForTest(testInfo);
    const ownerEmail = readEnvironment().adminEmail;
    const owner = createOwnerFixture(identity, ownerEmail);
    const [primary] = createFormsFixture(owner, {
        ...defaultFixtureRequest(identity, 1, 1, 0),
        ownerEmail,
    });

    if (primary === undefined) {
        cleanupOwnerFixture(identity);
        throw new Error('e2e:fixture returned no form.');
    }

    // Fixture membuat `closed_at = null`; form published harus header lengkap agar
    // indikator autosave tampil sebagai status normal, bukan pesan header belum lengkap.
    runArtisanCommand([
        'tinker',
        '--execute',
        `Illuminate\\Support\\Facades\\DB::table('forms')->where('id', '${primary.formId}')->update(['closed_at' => now()->addDay(), 'visible_for' => json_encode(['public']), 'updated_at' => now()]);`,
    ]);

    return { eventId: owner.eventId, formId: primary.formId, cleanup: (): void => cleanupOwnerFixture(identity) };
}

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

async function openCreatePage(page: Page, eventId: string): Promise<void> {
    await page.goto(`/admin/events/${eventId}/forms/create`, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#f-title')).toBeVisible({ timeout: 20_000 });
    await waitForHydration(page);
}

async function openWizardFormStep(page: Page, eventId: string): Promise<void> {
    await page.goto(`/admin/events/create?step=forms&draftId=${eventId}`, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#f-title')).toBeVisible({ timeout: 20_000 });
    await waitForHydration(page);
}

async function openEditPage(page: Page, eventId: string, formId: string): Promise<void> {
    await page.goto(`/admin/events/${eventId}/forms/${formId}`, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#f-title')).toBeVisible({ timeout: 20_000 });
    await waitForHydration(page);
}

/** Route `forms/draft` memakai limiter `du-sync` (6/menit per user); reset per test. */
function resetDraftThrottleBucket(): void {
    const email = readEnvironment().adminEmail;

    runArtisanCommand([
        'tinker',
        '--execute',
        `$id = \\App\\Models\\User::where('email', '${email}')->value('id'); \\Illuminate\\Support\\Facades\\RateLimiter::clear(md5('du-sync'.$id));`,
    ]);
}

test.describe('paritas shell builder', () => {
    test.beforeEach((): void => {
        resetDraftThrottleBucket();
    });

    test('create memakai shell, tab, dan cluster aksi bersama', async ({ page }) => {
        const owned = createAdminOwnedEvent(test.info());

        try {
            await openCreatePage(page, owned.eventId);

            const shell = page.getByTestId('builder-shell');
            await expect(shell).toBeVisible();

            const tabsGroup = page.getByTestId('builder-tabs-group');
            await expect(tabsGroup.getByRole('tab', { name: 'Editor' })).toBeVisible();
            await expect(tabsGroup.getByRole('tab', { name: /pengaturan form/i })).toBeVisible();
            await expect(tabsGroup.getByRole('tab', { name: /jawaban/i })).toHaveCount(0);

            // Indikator autosave hidup di grup kiri bersama tab.
            await expect(tabsGroup.getByTestId('autosave-status')).toHaveCount(1);

            await expect(
                shell.getByRole('button', { name: 'Simpan & terbitkan' }).filter({ visible: true })
            ).toHaveCount(1);
            await expect(
                shell.getByRole('button', { name: 'Pratinjau formulir' }).filter({ visible: true })
            ).toHaveCount(1);
        } finally {
            owned.cleanup();
        }
    });

    test('step formulir wizard memakai shell, id, dan aksi halaman yang sama', async ({
        page,
        fixtureEvent,
        fixtureForm,
    }) => {
        // `fixtureForm` wajib diminta: step forms hanya hidup saat draft event punya form.
        expect(fixtureForm.primary.formId).not.toBe('');

        await openWizardFormStep(page, fixtureEvent.eventId);

        const shell = page.getByTestId('builder-shell');
        await expect(shell).toBeVisible();

        const tabsGroup = page.getByTestId('builder-tabs-group');
        await expect(tabsGroup.getByRole('tab', { name: 'Editor' })).toBeVisible();
        await expect(tabsGroup.getByRole('tab', { name: /pengaturan form/i })).toBeVisible();
        await expect(tabsGroup.getByRole('tab', { name: /jawaban/i })).toHaveCount(0);
        await expect(tabsGroup.getByTestId('autosave-status')).toHaveCount(1);

        await page.getByRole('tab', { name: /pengaturan form/i }).click();
        await expect(page.locator('#builder-closed-date')).toBeVisible();

        // Navigasi wizard tetap dimiliki halaman; aksi utama memakai cluster layout.
        await expect(page.getByRole('button', { name: 'Kembali ke event' })).toBeVisible();
        await expect(page.getByRole('button', { name: 'Lewati' })).toBeVisible();
        await expect(page.getByRole('button', { name: 'Batalkan' })).toBeVisible();
        await expect(page.getByRole('button', { name: 'Selesai' })).toBeVisible();
    });

    test('pengaturan memakai id builder dan error judul tampil di kanvas', async ({ page }) => {
        const owned = createAdminOwnedEvent(test.info());

        try {
            await openCreatePage(page, owned.eventId);

            await page.getByRole('tab', { name: /pengaturan form/i }).click();
            await expect(page.locator('#builder-closed-date')).toBeVisible();

            await page.getByRole('tab', { name: 'Editor' }).click();
            await page.getByRole('button', { name: 'Simpan & terbitkan' }).click();

            // 422 header kosong: error judul milik kanvas, bukan toast ringkasan server.
            await expect(page.locator('#f-title-error')).toHaveText('Judul form wajib diisi.');
        } finally {
            owned.cleanup();
        }
    });

    test('edit memakai shell, tab Jawaban, dan cluster aksi bersama tanpa request penuh', async ({ page }) => {
        const owned = createAdminOwnedForm(test.info());

        try {
            await openEditPage(page, owned.eventId, owned.formId);

            const shell = page.getByTestId('builder-shell');
            await expect(shell).toBeVisible();

            const tabsGroup = page.getByTestId('builder-tabs-group');
            await expect(tabsGroup.getByRole('tab', { name: 'Editor' })).toBeVisible();
            await expect(tabsGroup.getByRole('tab', { name: /jawaban/i })).toBeVisible();
            await expect(tabsGroup.getByRole('tab', { name: /pengaturan form/i })).toBeVisible();
            await expect(tabsGroup.getByTestId('autosave-status')).toHaveCount(1);

            await expect(shell.getByRole('button', { name: 'Simpan' }).filter({ visible: true })).toHaveCount(1);
            await expect(
                shell.getByRole('button', { name: 'Pratinjau formulir' }).filter({ visible: true })
            ).toHaveCount(1);
            await expect(shell.getByRole('button', { name: 'Bagikan' }).filter({ visible: true })).toHaveCount(1);

            // Hanya tab Jawaban yang meminta server; pindah tab lain tidak memicu request.
            const showRequests: string[] = [];
            page.on('request', (request): void => {
                if (
                    request.method() === 'GET' &&
                    new URL(request.url()).pathname === `/admin/events/${owned.eventId}/forms/${owned.formId}`
                ) {
                    showRequests.push(request.url());
                }
            });

            const typedTitle = 'Judul edit sebelum pindah tab';
            await page.locator('#f-title').fill(typedTitle);

            await page.getByRole('tab', { name: /pengaturan form/i }).click();
            await expect(page.locator('#builder-closed-date')).toBeVisible();
            await expect(page.locator('#f-title')).toHaveValue(typedTitle);

            await page.getByRole('tab', { name: 'Editor' }).click();
            await expect(page.locator('#f-title')).toBeVisible();
            await expect(page.locator('#f-title')).toHaveValue(typedTitle);
            expect(showRequests, 'pindah tab editor/settings tidak memuat ulang halaman').toHaveLength(0);

            await page.getByRole('tab', { name: /jawaban/i }).click();
            await expect(page.getByTestId('form-answers-card')).toBeVisible();
            await expect.poll(() => showRequests.length).toBe(1);
        } finally {
            owned.cleanup();
        }
    });

    test('edit menampilkan error judul di kanvas saat simpan tanpa judul', async ({ page }) => {
        const owned = createAdminOwnedForm(test.info());

        try {
            await openEditPage(page, owned.eventId, owned.formId);

            await page.locator('#f-title').fill('');
            await page.getByRole('button', { name: 'Simpan' }).filter({ visible: true }).click();

            await expect(page.locator('#f-title-error')).toHaveText('Judul form wajib diisi.');
        } finally {
            owned.cleanup();
        }
    });
});
