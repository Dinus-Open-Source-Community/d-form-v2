import { describe, expect, it } from 'vitest';
import { updateFormBuilderDateRangeMetadata } from '@/components/modules/builder/formBuilderDateRange';

describe('updateFormBuilderDateRangeMetadata', () => {
    it('converts datetime bounds and clears incompatible date modes when enabling range', () => {
        const metadata = {
            withTime: true,
            validationPreset: 'birth_date',
            minAge: 18,
            maxAge: 120,
            multiple: true,
            rules: {
                required: true,
                min_date: '2026-04-01T00:00:00+07:00',
                max_date: '2026-04-30T23:59:00+07:00',
            },
        };

        const updated = updateFormBuilderDateRangeMetadata(metadata, true);

        expect(updated).toMatchObject({
            range: true,
            withTime: false,
            multiple: false,
            rules: {
                required: true,
                min_date: '2026-04-01',
                max_date: '2026-04-30',
            },
        });
        expect(updated).not.toHaveProperty('validationPreset');
        expect(updated).not.toHaveProperty('minAge');
        expect(updated).not.toHaveProperty('maxAge');
        expect(metadata.withTime).toBe(true);
    });

    it('removes range mode when disabled without changing unrelated metadata', () => {
        const updated = updateFormBuilderDateRangeMetadata({ range: true, placeholder: 'Periode' }, false);

        expect(updated).toEqual({ placeholder: 'Periode' });
    });
});
