import { describe, expect, it } from 'vitest';
import {
    ALL_FORM_BUILDER_FIELD_TEMPLATES,
    FORM_BUILDER_PALETTE_EXCLUDED_TYPES,
    filterFormBuilderPaletteFields,
} from '@/components/modules/builder/formBuilderPalette';
import { FORM_BUILDER_TYPES } from '@/lib/formBuilderFieldType';

describe('form builder palette', () => {
    it('accounts for every registered type as palette-visible or intentionally excluded', () => {
        const paletteKeys = ALL_FORM_BUILDER_FIELD_TEMPLATES.map((field) => `${field.type}:${field.label}`);
        const paletteTypes = [...new Set(ALL_FORM_BUILDER_FIELD_TEMPLATES.map((field) => field.type))];
        const expectedPaletteTypes = FORM_BUILDER_TYPES.filter(
            (type) => !FORM_BUILDER_PALETTE_EXCLUDED_TYPES.includes(type)
        );

        expect(new Set(paletteKeys).size).toBe(paletteKeys.length);
        expect([...paletteTypes].sort()).toEqual([...expectedPaletteTypes].sort());
    });

    it('offers a dedicated birth date component in the palette', () => {
        expect(
            ALL_FORM_BUILDER_FIELD_TEMPLATES.some(
                (field) => field.type === 'date' && field.label === 'Tanggal Lahir' && field.preset === 'birth_date'
            )
        ).toBe(true);
    });

    it('offers a date range as a date preset without registering another builder type', () => {
        expect(
            ALL_FORM_BUILDER_FIELD_TEMPLATES.some(
                (field) => field.type === 'date' && field.label === 'Rentang Tanggal' && field.preset === 'date_range'
            )
        ).toBe(true);
    });

    it('offers Currency as a number input in the Content category', () => {
        expect(
            ALL_FORM_BUILDER_FIELD_TEMPLATES.some(
                (field) => field.type === 'number' && field.label === 'Currency' && field.format === 'currency'
            )
        ).toBe(true);
    });

    it('filters fields by label, description, or type without case sensitivity', () => {
        const choiceFields = ALL_FORM_BUILDER_FIELD_TEMPLATES.filter((field) =>
            ['dropdown', 'checkbox', 'radio'].includes(field.type)
        );

        expect(filterFormBuilderPaletteFields(choiceFields, 'RADIO').map((field) => field.label)).toEqual(['Radio']);
        expect(filterFormBuilderPaletteFields(choiceFields, 'multiple selection').map((field) => field.label)).toEqual([
            'Checkbox',
        ]);
        expect(filterFormBuilderPaletteFields(choiceFields, 'dropdown').map((field) => field.label)).toEqual([
            'Dropdown',
        ]);
        expect(filterFormBuilderPaletteFields(choiceFields, '  ').map((field) => field.label)).toEqual([
            'Dropdown',
            'Checkbox',
            'Radio',
        ]);
    });
});
