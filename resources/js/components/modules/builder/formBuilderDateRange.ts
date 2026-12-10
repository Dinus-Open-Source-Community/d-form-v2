import { convertFormDateBound, type TFormDateTimeBoundEdge } from '@/lib/formDateTime';
import { readRuleSet } from '@/lib/formFieldMetadata';
import type { IBuilderField } from '@/types/form-builder';

/** Enables date-range mode and removes incompatible date-field settings. */
export function updateFormBuilderDateRangeMetadata(
    current: IBuilderField['metadata'],
    enabled: boolean
): IBuilderField['metadata'] {
    const metadata = { ...current };

    if (!enabled) {
        delete metadata.range;
        return metadata;
    }

    const rules = { ...readRuleSet(current) };
    const boundEdges: Array<[keyof typeof rules, TFormDateTimeBoundEdge]> = [
        ['min_date', 'min'],
        ['max_date', 'max'],
    ];

    for (const [key, edge] of boundEdges) {
        const value = rules[key];
        if (typeof value === 'string' && value !== '') {
            rules[key] = convertFormDateBound(value, false, edge);
        }
    }

    metadata.range = true;
    metadata.withTime = false;
    metadata.multiple = false;
    delete metadata.validationPreset;
    delete metadata.minAge;
    delete metadata.maxAge;
    metadata.rules = rules;

    return metadata;
}
