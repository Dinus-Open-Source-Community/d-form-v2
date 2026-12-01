import { describe, expect, it } from 'vitest';
import {
    ALL_FORM_BUILDER_FIELD_TEMPLATES,
    FORM_BUILDER_PALETTE_EXCLUDED_TYPES,
} from '@/components/modules/builder/formBuilderPalette';
import { FORM_BUILDER_TYPES } from '@/lib/formBuilderFieldType';

describe('form builder palette type coverage', () => {
    it('accounts for every registered type as palette-visible or intentionally excluded', () => {
        const paletteTypes = ALL_FORM_BUILDER_FIELD_TEMPLATES.map((field) => field.type);
        const expectedPaletteTypes = FORM_BUILDER_TYPES.filter(
            (type) => !FORM_BUILDER_PALETTE_EXCLUDED_TYPES.includes(type)
        );

        expect(new Set(paletteTypes).size).toBe(paletteTypes.length);
        expect([...paletteTypes].sort()).toEqual([...expectedPaletteTypes].sort());
    });
});
