import { describe, expect, it } from 'vitest';
import {
    formDateRangeEndpoints,
    formDateRangeError,
    isFormDateRangeAnswer,
    setFormDateRangeEndpoint,
} from '@/lib/formDateRange';

describe('form date range helpers', () => {
    it('reports missing required and incomplete optional ranges', () => {
        expect(formDateRangeError(null, true)).toBe('This field is required.');
        expect(formDateRangeError(null, false)).toBeNull();
        expect(formDateRangeError(['2026-04-01', ''], false)).toBe('Pilih tanggal mulai dan selesai.');
        expect(formDateRangeError(['', '2026-04-30'], false)).toBe('Pilih tanggal mulai dan selesai.');
    });

    it('rejects a finish date before its start and accepts ordered dates', () => {
        expect(formDateRangeError(['2026-04-30', '2026-04-01'], false)).toBe(
            'Tanggal selesai tidak boleh sebelum tanggal mulai.'
        );
        expect(formDateRangeError(['2026-04-01', '2026-04-30'], true)).toBeNull();
    });

    it('reads endpoints from the one array answer and updates only one endpoint', () => {
        expect(formDateRangeEndpoints(['2026-04-01', '2026-04-30'])).toEqual(['2026-04-01', '2026-04-30']);
        expect(isFormDateRangeAnswer(['2026-04-01', '2026-04-30'])).toBe(true);
        expect(isFormDateRangeAnswer(['2026-04-01'])).toBe(false);
        expect(setFormDateRangeEndpoint(null, 'start', '2026-04-01')).toEqual(['2026-04-01', '']);
        expect(setFormDateRangeEndpoint(['2026-04-01', '2026-04-30'], 'end', '')).toEqual(['2026-04-01', '']);
        expect(setFormDateRangeEndpoint(['2026-04-01', ''], 'start', '')).toBeNull();
    });
});
