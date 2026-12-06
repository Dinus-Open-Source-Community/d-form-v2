import type { Component } from 'vue';
import {
    Type,
    AlignLeft,
    Mail,
    Phone,
    Hash,
    ChevronDown,
    SquareCheck,
    CircleDot,
    ImagePlus,
    Upload,
    Calendar,
    Star,
    Heading as HeadingIcon,
    Banknote,
    TextCursorInput,
    Minus,
} from 'lucide-vue-next';
import type { IFormBuilderFieldTemplate } from '@/types/form-builder';

export interface IFormBuilderPaletteField extends IFormBuilderFieldTemplate {
    icon: Component;
    description: string;
}

export interface IFormBuilderPaletteCategory {
    name: string;
    icon: Component;
    isOpen: boolean;
    fields: IFormBuilderPaletteField[];
}

/** Filter palette fields by their visible label, description, or registered type. */
export function filterFormBuilderPaletteFields(
    fields: IFormBuilderPaletteField[],
    query: string
): IFormBuilderPaletteField[] {
    const normalizedQuery = query.trim().toLowerCase();
    if (normalizedQuery === '') return fields;

    return fields.filter(
        (field) =>
            field.label.toLowerCase().includes(normalizedQuery) ||
            field.description.toLowerCase().includes(normalizedQuery) ||
            field.type.toLowerCase().includes(normalizedQuery)
    );
}

/** Registered types retained for legacy or system flows, not offered as new palette fields. */
export const FORM_BUILDER_PALETTE_EXCLUDED_TYPES: readonly TFormBuilderType[] = [
    'nik',
    'nim',
    'postal_code',
    'time',
    'banner',
    'confirmation',
    'url',
    'address',
    'yes_no',
];

const SOURCE: IFormBuilderPaletteCategory[] = [
    {
        name: 'Text Inputs',
        icon: Type,
        isOpen: true,
        fields: [
            { type: 'short_text', label: 'Short Text', icon: Type, description: 'Single line text' },
            { type: 'long_text', label: 'Long Text', icon: AlignLeft, description: 'Multi-line text area' },
            { type: 'email', label: 'Email', icon: Mail, description: 'Email address input' },
            { type: 'phone', label: 'Phone', icon: Phone, description: 'Phone number input' },
            { type: 'number', label: 'Number', icon: Hash, description: 'Numeric value input' },
        ],
    },
    {
        name: 'Choice',
        icon: ChevronDown,
        isOpen: true,
        fields: [
            { type: 'dropdown', label: 'Dropdown', icon: ChevronDown, description: 'Select from a list' },
            { type: 'checkbox', label: 'Checkbox', icon: SquareCheck, description: 'Multiple selection' },
            { type: 'radio', label: 'Radio', icon: CircleDot, description: 'Single selection' },
        ],
    },
    {
        name: 'Media',
        icon: ImagePlus,
        isOpen: true,
        fields: [
            { type: 'image_upload', label: 'Image Upload', icon: ImagePlus, description: 'Upload an image file' },
            { type: 'file_upload', label: 'File Upload', icon: Upload, description: 'Upload a document' },
        ],
    },
    {
        name: 'Date & Time',
        icon: Calendar,
        isOpen: false,
        fields: [
            { type: 'date', label: 'Date & Time', icon: Calendar, description: 'Choose a date and time' },
            {
                type: 'date',
                label: 'Tanggal Lahir',
                icon: Calendar,
                description: 'Tanggal lahir dengan validasi usia',
                preset: 'birth_date',
            },
            {
                type: 'date',
                label: 'Rentang Tanggal',
                icon: Calendar,
                description: 'Pilih tanggal mulai dan selesai',
                preset: 'date_range',
            },
        ],
    },
    {
        name: 'Content',
        icon: TextCursorInput,
        isOpen: false,
        fields: [
            { type: 'heading', label: 'Heading', icon: HeadingIcon, description: 'Section title' },
            { type: 'price', label: 'Price', icon: Banknote, description: 'Display-only price block' },
            {
                type: 'number',
                label: 'Currency',
                icon: Banknote,
                description: 'Input nominal Rupiah',
                format: 'currency',
            },
            { type: 'image', label: 'Image', icon: ImagePlus, description: 'Display-only image block' },
            { type: 'paragraph', label: 'Paragraph', icon: TextCursorInput, description: 'Descriptive text block' },
            { type: 'divider', label: 'Divider', icon: Minus, description: 'Visual separator line' },
            { type: 'rating', label: 'Star Rating', icon: Star, description: 'Rate with stars' },
        ],
    },
];

/** Flat list of draggable palette entries (search / mobile pickers). */
export const ALL_FORM_BUILDER_FIELD_TEMPLATES: ReadonlyArray<IFormBuilderPaletteField> = SOURCE.flatMap(
    (c) => c.fields
);

export const FORM_VISIBILITY_OPTIONS = [
    { value: 'public', label: 'Public' },
    { value: 'participant', label: 'Participant' },
    { value: 'admin', label: 'Admin' },
] as const;

/** Fresh mutable tree for `ref()` (categories toggle `isOpen` per instance). */
export function cloneFormBuilderPalette(): IFormBuilderPaletteCategory[] {
    return SOURCE.map((c) => ({
        ...c,
        fields: c.fields.map((f) => ({ ...f })),
    }));
}
