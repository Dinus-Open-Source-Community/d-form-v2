import type { IBuilderField, IFormBuilderFieldTemplate } from '@/types/form-builder';
import { createShortId, createUuid } from '@/lib/uuid';
import { updateFormBuilderDateRangeMetadata } from '@/components/modules/builder/formBuilderDateRange';

/**
 * New canvas fields (create + edit form) — matches the builder palette / toBackendField mapping.
 */
export function createFormBuilderField(template: IFormBuilderFieldTemplate): IBuilderField {
    const { type, label } = template;
    const defaults: Partial<Record<TFormBuilderType, Partial<IBuilderField>>> = {
        dropdown: {
            options: [{ id: createUuid(), type: 'text', label: 'Option 1' }],
            metadata: { searchable: true },
        },
        checkbox: { options: [{ id: createUuid(), type: 'text', label: 'Choice A' }] },
        radio: { options: [{ id: createUuid(), type: 'text', label: 'Radio 1' }] },
        rating: { metadata: { maxStars: 5 } },
        date: { metadata: { withTime: true } },
        heading: { metadata: { content: 'Section Heading' } },
        price: { metadata: { price: 0 } },
        image: { metadata: { imageUrl: '', caption: '', alt: '' } },
        paragraph: { metadata: { content: 'Description text goes here...' } },
    };
    const base: IBuilderField = {
        id: createUuid(),
        type,
        label: label || 'Untitled Field',
        name: `field_${createShortId(12)}`,
        description: '',
        placeholder: '',
        required: false,
        options: [],
        metadata: {},
        is_append: false,
    };
    const field = { ...base, ...(defaults[type] || {}) };

    if (type === 'date' && template.preset === 'birth_date') {
        field.metadata = { ...field.metadata, validationPreset: 'birth_date', withTime: false };
    }

    if (type === 'date' && template.preset === 'date_range') {
        field.metadata = updateFormBuilderDateRangeMetadata(field.metadata, true);
    }

    if (type === 'number' && template.format === 'currency') {
        field.metadata = { ...field.metadata, rules: { format: 'currency' } };
    }

    return field;
}
