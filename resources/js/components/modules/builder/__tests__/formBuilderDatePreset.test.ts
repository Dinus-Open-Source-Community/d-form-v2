import { describe, expect, it } from 'vitest';
import { updateBirthDatePresetMetadata } from '@/components/modules/builder/formBuilderDatePreset';

describe('updateBirthDatePresetMetadata', () => {
    it('clears datetime bounds and preserves unrelated rules when enabling birth-date mode', () => {
        const metadata = {
            withTime: true,
            rules: {
                required: true,
                min_date: '2026-01-01T00:00:00+07:00',
                max_date: '2026-12-31T23:59:00+07:00',
            },
        };

        const updated = updateBirthDatePresetMetadata(metadata, true);

        expect(updated).toMatchObject({
            validationPreset: 'birth_date',
            withTime: false,
            rules: { required: true },
        });
        expect(updated.rules).not.toHaveProperty('min_date');
        expect(updated.rules).not.toHaveProperty('max_date');
        expect(metadata.rules).toHaveProperty('min_date');
        expect(metadata.rules).toHaveProperty('max_date');
    });
});
