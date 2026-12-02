import { describe, expect, it } from 'vitest';
import { createFormBuilderField } from '@/components/modules/builder/formBuilderFieldFactory';

describe('createFormBuilderField', () => {
    it('creates a date field with the birth-date preset and no time input', () => {
        const field = createFormBuilderField({
            type: 'date',
            label: 'Tanggal Lahir',
            preset: 'birth_date',
        });

        expect(field).toMatchObject({
            type: 'date',
            label: 'Tanggal Lahir',
            metadata: {
                validationPreset: 'birth_date',
                withTime: false,
            },
        });
        expect(field.metadata).not.toHaveProperty('minAge');
        expect(field.metadata).not.toHaveProperty('maxAge');
    });

    it('creates a number field with the Currency format', () => {
        const field = createFormBuilderField({
            type: 'number',
            label: 'Currency',
            format: 'currency',
        });

        expect(field).toMatchObject({
            type: 'number',
            label: 'Currency',
            metadata: {
                rules: { format: 'currency' },
            },
        });
    });

    it('creates dropdown fields as searchable comboboxes', () => {
        const field = createFormBuilderField({
            type: 'dropdown',
            label: 'Dropdown',
        });

        expect(field.metadata.searchable).toBe(true);
        expect(field.options[0]?.id).toBeTruthy();
    });
});
