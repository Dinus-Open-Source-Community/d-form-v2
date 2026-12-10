import { describe, expect, it } from 'vitest';
import { normalizeRupiahInput } from '@/lib/formCurrencyInput';

describe('normalizeRupiahInput', () => {
    it('groups unformatted digits while keeping a canonical digit string', () => {
        expect(normalizeRupiahInput('1250000')).toEqual({
            canonicalValue: '1250000',
            displayValue: '1.250.000',
            hasRejectedCharacters: false,
        });
    });

    it('accepts a correctly grouped rupiah value', () => {
        expect(normalizeRupiahInput('1.250.000')).toEqual({
            canonicalValue: '1250000',
            displayValue: '1.250.000',
            hasRejectedCharacters: false,
        });
    });

    it.each(['-1250000', '1.5', '1.250.00', '12abc', '1,5'])(
        'marks invalid currency input %j as rejected',
        (value: string) => {
            expect(normalizeRupiahInput(value).hasRejectedCharacters).toBe(true);
        }
    );

    it('preserves empty input and large integer precision', () => {
        expect(normalizeRupiahInput('').canonicalValue).toBe('');
        expect(normalizeRupiahInput('9223372036854775807').displayValue).toBe('9.223.372.036.854.775.807');
    });
});
