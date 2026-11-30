import { getFieldError, type TValidationErrors } from '@/lib/error-message';
import type { TFormBuilderFieldErrors } from '@/types/form-builder';

/**
 * Urutan key error header form builder; error pertama pada urutan ini menentukan tab yang difokuskan.
 */
export const FORM_BUILDER_FIELD_ERROR_KEYS: readonly (keyof TFormBuilderFieldErrors)[] = [
    'title',
    'description',
    'closed_at',
    'visible_for',
];

/**
 * Peta bag validasi 422 ke error header builder. Key asing dan pesan kosong dibuang,
 * sehingga workspace dan settings pane cukup membaca key yang mereka tampilkan.
 * Key bersarang (`visible_for.0`) dipetakan ke field pemiliknya agar error array
 * tetap tampil dan memindahkan tab.
 */
export function mapFormBuilderFieldErrors(errors: TValidationErrors): TFormBuilderFieldErrors {
    const mapped: TFormBuilderFieldErrors = {};

    for (const key of FORM_BUILDER_FIELD_ERROR_KEYS) {
        const exact = getFieldError(errors, key);
        if (exact !== undefined) {
            mapped[key] = exact;
            continue;
        }

        const nestedKey = Object.keys(errors).find((candidate) => candidate.startsWith(`${key}.`));
        if (nestedKey === undefined) continue;

        const nested = getFieldError(errors, nestedKey);
        if (nested !== undefined) mapped[key] = nested;
    }

    return mapped;
}
