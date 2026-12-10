import { readRuleSet } from '@/lib/formFieldMetadata';
import type { IBuilderField } from '@/types/form-builder';

/** Build field metadata for toggling the birth-date preset and its incompatible settings. */
export function updateBirthDatePresetMetadata(
    current: IBuilderField['metadata'],
    enabled: boolean
): IBuilderField['metadata'] {
    const metadata = { ...current };

    if (enabled) {
        const rules = { ...readRuleSet(current) };
        delete rules.min_date;
        delete rules.max_date;

        metadata.validationPreset = 'birth_date';
        metadata.withTime = false;
        metadata.range = false;
        metadata.multiple = false;
        metadata.rules = rules;
    } else {
        delete metadata.validationPreset;
        delete metadata.minAge;
        delete metadata.maxAge;
    }

    return metadata;
}
