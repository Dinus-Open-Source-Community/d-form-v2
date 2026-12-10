import type { TFormFillAnswerValue } from '@/types/form';

export type TFormDateRangeEndpoint = 'start' | 'end';

/** Runtime guard for the server contract's two-string date-range pair. */
export function isFormDateRangeAnswer(value: unknown): value is [string, string] {
    return (
        Array.isArray(value) &&
        value.length === 2 &&
        value.every((item: unknown): item is string => typeof item === 'string')
    );
}

/** Returns the two string endpoints from a date-range answer, or empty endpoints. */
export function formDateRangeEndpoints(value: TFormFillAnswerValue | undefined): [string, string] {
    if (!Array.isArray(value)) return ['', ''];

    const start = value[0];
    const end = value[1];

    return [typeof start === 'string' ? start : '', typeof end === 'string' ? end : ''];
}

/** Validates required, paired, and chronologically ordered `YYYY-MM-DD` endpoints. */
export function formDateRangeError(value: TFormFillAnswerValue | undefined, required: boolean): string | null {
    const [start, end] = formDateRangeEndpoints(value);

    if (start === '' && end === '') return required ? 'This field is required.' : null;
    if (start === '' || end === '') return 'Pilih tanggal mulai dan selesai.';
    if (end < start) return 'Tanggal selesai tidak boleh sebelum tanggal mulai.';

    return null;
}

/** Updates one endpoint while keeping the answer under a single field key. */
export function setFormDateRangeEndpoint(
    value: TFormFillAnswerValue | undefined,
    endpoint: TFormDateRangeEndpoint,
    nextValue: string
): [string, string] | null {
    const [currentStart, currentEnd] = formDateRangeEndpoints(value);
    const start = endpoint === 'start' ? nextValue : currentStart;
    const end = endpoint === 'end' ? nextValue : currentEnd;

    return start === '' && end === '' ? null : [start, end];
}
