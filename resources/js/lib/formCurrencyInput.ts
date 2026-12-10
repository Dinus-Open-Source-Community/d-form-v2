import type { IFormCurrencyInputValue } from '@/types/form';

function isValidRupiahGrouping(value: string): boolean {
    if (!value.includes('.')) return /^\d*$/.test(value);

    const groups = value.split('.');
    const leadingGroup = groups[0] ?? '';

    return /^\d{1,3}$/.test(leadingGroup) && groups.slice(1).every((group: string): boolean => /^\d{3}$/.test(group));
}

/**
 * Keeps a rupiah answer as digits and derives its grouped display without numeric conversion.
 * Dots are accepted only as complete Indonesian thousands groups.
 */
export function normalizeRupiahInput(value: string): IFormCurrencyInputValue {
    const canonicalValue = value.replace(/\D/g, '');

    return {
        canonicalValue,
        displayValue: canonicalValue.replace(/\B(?=(\d{3})+(?!\d))/g, '.'),
        hasRejectedCharacters: /[^0-9.]/.test(value) || !isValidRupiahGrouping(value),
    };
}
