import { expect, test, cleanupOwnerFixture, ownerIdentityForTest, runFixtureCommand } from './support/fixtures';
import { runArtisanCommand } from './support/artisan';
import { readEnvironment } from './support/environment';

function seedBirthDateAnswer(formId: string): void {
    runArtisanCommand([
        'tinker',
        '--execute',
        `$formId='${formId}'; $now=now();` +
            `$field=\\App\\Models\\FormField::where('form_id',$formId)->where('name','birth_date')->firstOrFail();` +
            `$field->input_type='datePicker';` +
            `$field->metadata=['builderType'=>'date','validationPreset'=>'birth_date','rules'=>['required'=>true]];` +
            `$field->save();` +
            `\\Illuminate\\Support\\Facades\\DB::table('form_answers')->insert(['id'=>(string) \\Illuminate\\Support\\Str::orderedUuid(),'form_id'=>$formId,'user_id'=>null,'invited_email'=>'birth-date-answer@example.test','answers'=>json_encode(['birth_date'=>'2000-01-02'], JSON_THROW_ON_ERROR),'is_active'=>1,'created_at'=>$now,'updated_at'=>$now]);`,
    ]);
}

function seedDateRangeAnswer(formId: string): void {
    runArtisanCommand([
        'tinker',
        '--execute',
        `$formId='${formId}'; $now=now();` +
            `$field=\\App\\Models\\FormField::where('form_id',$formId)->where('name','activity_period')->firstOrFail();` +
            `$field->input_type='datePicker';` +
            `$field->metadata=['builderType'=>'date','range'=>true,'rules'=>['required'=>true]];` +
            `$field->save();` +
            `\\Illuminate\\Support\\Facades\\DB::table('form_answers')->insert(['id'=>(string) \\Illuminate\\Support\\Str::orderedUuid(),'form_id'=>$formId,'user_id'=>null,'invited_email'=>'date-range-answer@example.test','answers'=>json_encode(['activity_period'=>['2026-12-01','2026-12-05']], JSON_THROW_ON_ERROR),'is_active'=>1,'created_at'=>$now,'updated_at'=>$now]);`,
    ]);
}

function seedCurrencyAnswer(formId: string): void {
    runArtisanCommand([
        'tinker',
        '--execute',
        `$formId='${formId}'; $now=now();` +
            `$field=\\App\\Models\\FormField::where('form_id',$formId)->where('name','currency_amount')->firstOrFail();` +
            `$field->input_type='input';` +
            `$field->metadata=['builderType'=>'number','type'=>'number','rules'=>['format'=>'currency']];` +
            `$field->save();` +
            `\\Illuminate\\Support\\Facades\\DB::table('form_answers')->insert(['id'=>(string) \\Illuminate\\Support\\Str::orderedUuid(),'form_id'=>$formId,'user_id'=>null,'invited_email'=>'currency-answer@example.test','answers'=>json_encode(['currency_amount'=>1250000], JSON_THROW_ON_ERROR),'is_active'=>1,'created_at'=>$now,'updated_at'=>$now]);`,
    ]);
}

function seedDisplayOnlyAnswer(formId: string): void {
    runArtisanCommand([
        'tinker',
        '--execute',
        `$formId='${formId}'; $now=now(); ` +
            `\\Illuminate\\Support\\Facades\\DB::table('form_fields')->where('form_id',$formId)->where('name','display_heading')->update(['metadata'=>json_encode(['builderType'=>'heading','content'=>'Instructions'], JSON_THROW_ON_ERROR)]); ` +
            `\\Illuminate\\Support\\Facades\\DB::table('form_answers')->insert(['id'=>(string) \\Illuminate\\Support\\Str::orderedUuid(),'form_id'=>$formId,'user_id'=>null,'invited_email'=>'registry-answer@example.test','answers'=>json_encode(['display_heading'=>'Hidden heading answer','answer_field'=>'Visible answer'], JSON_THROW_ON_ERROR),'is_active'=>1,'created_at'=>$now,'updated_at'=>$now]);`,
    ]);
}

test.describe('display-only answers', () => {
    test('keeps display-only fields out of the answer table and detail drawer', async ({ page }, testInfo) => {
        test.setTimeout(180_000);

        const identity = ownerIdentityForTest(testInfo);

        try {
            const fixture = runFixtureCommand({
                marker: identity.marker,
                slug: identity.slug,
                title: `E2E display-only answers ${identity.ownerKey}`,
                forms: [
                    {
                        title: 'Form display-only answers',
                        fields: [
                            { label: 'Instruksi', name: 'display_heading', input_type: 'input', required: false },
                            { label: 'Jawaban', name: 'answer_field', input_type: 'input', required: false },
                        ],
                        submissions: 0,
                    },
                ],
                ownerEmail: readEnvironment().adminEmail,
            });

            const form = fixture.forms[0];
            if (form === undefined) {
                throw new Error('Fixture tidak mengembalikan form display-only.');
            }

            seedDisplayOnlyAnswer(form.formId);

            await page.goto(`/admin/events/${fixture.eventId}/forms/${form.formId}?tab=jawaban`, {
                waitUntil: 'domcontentloaded',
            });

            const answersCard = page.getByTestId('form-answers-card');
            await expect(answersCard.getByRole('columnheader', { name: /Jawaban/ })).toBeVisible({
                timeout: 20_000,
            });
            await expect(answersCard.getByRole('columnheader', { name: /Instruksi/ })).toHaveCount(0);
            await expect(answersCard.getByText('Visible answer')).toBeVisible();
            await expect(answersCard.getByText('Hidden heading answer')).toHaveCount(0);

            await page.getByRole('button', { name: /Lihat detail jawaban/ }).click();
            const detailSheet = page.getByRole('dialog');
            await expect(detailSheet.getByText('Visible answer')).toBeVisible();
            await expect(detailSheet.getByText('Hidden heading answer')).toHaveCount(0);
        } finally {
            cleanupOwnerFixture(identity);
        }
    });

    test('memformat jawaban tanggal lahir sebagai tanggal lokal Indonesia', async ({ page }, testInfo) => {
        const identity = ownerIdentityForTest(testInfo);

        try {
            const fixture = runFixtureCommand({
                marker: identity.marker,
                slug: identity.slug,
                title: `E2E birth date answer ${identity.ownerKey}`,
                forms: [
                    {
                        title: 'Form birth date answer',
                        fields: [
                            { label: 'Tanggal lahir', name: 'birth_date', input_type: 'datePicker', required: true },
                        ],
                        submissions: 0,
                    },
                ],
                ownerEmail: readEnvironment().adminEmail,
            });

            const form = fixture.forms[0];
            if (form === undefined) {
                throw new Error('Fixture tidak mengembalikan form tanggal lahir.');
            }

            seedBirthDateAnswer(form.formId);

            await page.goto(`/admin/events/${fixture.eventId}/forms/${form.formId}?tab=jawaban`, {
                waitUntil: 'domcontentloaded',
            });

            const answersCard = page.getByTestId('form-answers-card');
            await expect(answersCard.getByRole('columnheader', { name: /Tanggal lahir/ })).toBeVisible({
                timeout: 20_000,
            });
            await expect(answersCard.getByText('2 Januari 2000', { exact: true })).toBeVisible();
            await expect(answersCard.getByText('2000-01-02', { exact: true })).toHaveCount(0);
        } finally {
            cleanupOwnerFixture(identity);
        }
    });

    test('memformat jawaban date range sebagai satu rentang yang mudah dibaca', async ({ page }, testInfo) => {
        const identity = ownerIdentityForTest(testInfo);

        try {
            const fixture = runFixtureCommand({
                marker: identity.marker,
                slug: identity.slug,
                title: `E2E date range answer ${identity.ownerKey}`,
                forms: [
                    {
                        title: 'Form date range answer',
                        fields: [
                            {
                                label: 'Periode kegiatan',
                                name: 'activity_period',
                                input_type: 'datePicker',
                                required: true,
                            },
                        ],
                        submissions: 0,
                    },
                ],
                ownerEmail: readEnvironment().adminEmail,
            });

            const form = fixture.forms[0];
            if (form === undefined) {
                throw new Error('Fixture tidak mengembalikan form rentang tanggal.');
            }

            seedDateRangeAnswer(form.formId);

            await page.goto(`/admin/events/${fixture.eventId}/forms/${form.formId}?tab=jawaban`, {
                waitUntil: 'domcontentloaded',
            });

            const answersCard = page.getByTestId('form-answers-card');
            await expect(answersCard.getByRole('columnheader', { name: /Periode kegiatan/ })).toBeVisible({
                timeout: 20_000,
            });
            await expect(answersCard.getByText('Dec 1–5, 2026', { exact: true })).toBeVisible();
            await expect(answersCard.getByText('2026-12-01', { exact: true })).toHaveCount(0);

            await page.getByRole('button', { name: /Lihat detail jawaban/ }).click();
            await expect(page.getByRole('dialog').getByText('Dec 1–5, 2026', { exact: true })).toBeVisible();
        } finally {
            cleanupOwnerFixture(identity);
        }
    });

    test('memformat jawaban Currency sebagai Rupiah tanpa mengubah field Price', async ({ page }, testInfo) => {
        const identity = ownerIdentityForTest(testInfo);

        try {
            const fixture = runFixtureCommand({
                marker: identity.marker,
                slug: identity.slug,
                title: `E2E currency answer ${identity.ownerKey}`,
                forms: [
                    {
                        title: 'Form currency answer',
                        fields: [{ label: 'Nominal', name: 'currency_amount', input_type: 'input', required: true }],
                        submissions: 0,
                    },
                ],
                ownerEmail: readEnvironment().adminEmail,
            });

            const form = fixture.forms[0];
            if (form === undefined) {
                throw new Error('Fixture tidak mengembalikan form Currency.');
            }

            seedCurrencyAnswer(form.formId);

            await page.goto(`/admin/events/${fixture.eventId}/forms/${form.formId}?tab=jawaban`, {
                waitUntil: 'domcontentloaded',
            });

            const answersCard = page.getByTestId('form-answers-card');
            await expect(answersCard.getByRole('columnheader', { name: /Nominal/ })).toBeVisible({
                timeout: 20_000,
            });
            await expect(answersCard.getByText('Rp 1.250.000', { exact: true })).toBeVisible();
            await expect(answersCard.getByText('1250000', { exact: true })).toHaveCount(0);

            await page.getByRole('button', { name: /Lihat detail jawaban/ }).click();
            await expect(page.getByRole('dialog').getByText('Rp 1.250.000', { exact: true })).toBeVisible();
        } finally {
            cleanupOwnerFixture(identity);
        }
    });
});
