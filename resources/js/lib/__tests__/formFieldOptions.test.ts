import { describe, expect, it } from 'vitest';
import { makeFormField } from '@/lib/__tests__/formFillFieldFixtures';
import { getFormFieldOptionRows } from '@/lib/formFieldOptions';

describe('formFieldOptions', () => {
    it('preserves stable option IDs for searchable dropdown choices', () => {
        const field = makeFormField({
            name: 'country',
            type: 'select',
            metadata: {
                builderType: 'dropdown',
                searchable: true,
                optionChoices: [
                    { id: 'country-id', type: 'text', label: 'Indonesia' },
                    { id: 'country-jp', type: 'text', label: 'Jepang' },
                ],
            },
        });

        expect(getFormFieldOptionRows(field)).toMatchObject([
            { optionId: 'country-id', label: 'Indonesia' },
            { optionId: 'country-jp', label: 'Jepang' },
        ]);
    });
});
