import { describe, expect, it } from 'vitest';
import {
    formDateTimeInputValue,
    formDateTimeWithinBounds,
    convertFormDateBound,
    parseFormDateTime,
    serializeFormDateTimeInput,
    serializeFormDateTimeParts,
} from '@/lib/formDateTime';

describe('form date-time contract', () => {
    it('does not serialize a date or time until both parts are valid', () => {
        expect(serializeFormDateTimeParts({ date: '2026-12-31', time: '' })).toBe('');
        expect(serializeFormDateTimeParts({ date: '', time: '23:59' })).toBe('');
        expect(serializeFormDateTimeParts({ date: '2026-02-31', time: '12:00' })).toBe('');
        expect(serializeFormDateTimeParts({ date: '2026-12-31', time: '24:00' })).toBe('');
    });

    it('serializes the complete selection with the WIB offset and keeps 23.59 on the selected day', () => {
        const value = serializeFormDateTimeParts({ date: '2026-12-31', time: '23:59' });

        expect(value).toBe('2026-12-31T23:59:00+07:00');
        expect(parseFormDateTime(value)).toEqual({ date: '2026-12-31', time: '23:59' });
        expect(formDateTimeInputValue(value)).toBe('2026-12-31T23:59');
    });

    it('converts datetime-local boundaries to ISO with +07:00', () => {
        expect(serializeFormDateTimeInput('2026-11-29T19:00')).toBe('2026-11-29T19:00:00+07:00');
        expect(serializeFormDateTimeInput('2026-02-31T19:00')).toBeNull();
        expect(serializeFormDateTimeInput('2026-11-29T24:00')).toBeNull();
    });

    it('preserves date bounds when switching between date-only and datetime modes', () => {
        expect(convertFormDateBound('2026-11-29', true, 'min')).toBe('2026-11-29T00:00:00+07:00');
        expect(convertFormDateBound('2026-11-29', true, 'max')).toBe('2026-11-29T23:59:00+07:00');
        expect(convertFormDateBound('2026-11-29T23:59:00+07:00', false, 'max')).toBe('2026-11-29');
    });

    it('rejects missing dates, times, and offsets other than +07:00', () => {
        expect(parseFormDateTime('2026-11-29')).toBeNull();
        expect(parseFormDateTime('19:30')).toBeNull();
        expect(parseFormDateTime('2026-11-29T19:30:00Z')).toBeNull();
        expect(parseFormDateTime('2026-11-29T19:30:00+08:00')).toBeNull();
    });

    it('compares min and max inclusively through the selected time', () => {
        const bounds = {
            minDateTime: '2026-11-29T19:00:00+07:00',
            maxDateTime: '2026-11-29T20:00:00+07:00',
        };

        expect(formDateTimeWithinBounds({ value: '2026-11-29T19:00:00+07:00', ...bounds })).toBe(true);
        expect(formDateTimeWithinBounds({ value: '2026-11-29T19:30:00+07:00', ...bounds })).toBe(true);
        expect(formDateTimeWithinBounds({ value: '2026-11-29T20:00:00+07:00', ...bounds })).toBe(true);
        expect(formDateTimeWithinBounds({ value: '2026-11-29T18:59:00+07:00', ...bounds })).toBe(false);
        expect(formDateTimeWithinBounds({ value: '2026-11-29T20:01:00+07:00', ...bounds })).toBe(false);
    });
});
