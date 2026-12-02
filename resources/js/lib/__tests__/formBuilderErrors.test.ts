import { describe, expect, it } from 'vitest';
import { FORM_BUILDER_FIELD_ERROR_KEYS, mapFormBuilderFieldErrors } from '@/lib/formBuilderErrors';
import { FORM_BUILDER_DESCRIPTION_MAX_LENGTH, FORM_BUILDER_TITLE_MAX_LENGTH } from '@/constants/formBuilderLimits';

describe('mapFormBuilderFieldErrors', () => {
    it('mengambil semua key header yang dikenal', () => {
        const mapped = mapFormBuilderFieldErrors({
            title: 'Wajib diisi.',
            description: 'Terlalu panjang.',
            closed_at: 'Tanggal tidak valid.',
            visible_for: 'Pilih minimal satu.',
        });

        expect(mapped).toEqual({
            title: 'Wajib diisi.',
            description: 'Terlalu panjang.',
            closed_at: 'Tanggal tidak valid.',
            visible_for: 'Pilih minimal satu.',
        });
        expect(FORM_BUILDER_FIELD_ERROR_KEYS).toEqual(['title', 'description', 'closed_at', 'visible_for']);
    });

    it('mempertahankan pesan pertama saat nilai berupa array', () => {
        const mapped = mapFormBuilderFieldErrors({
            title: ['Pesan pertama.', 'Pesan kedua.'],
            description: ['Satu-satunya pesan.'],
        });

        expect(mapped).toEqual({ title: 'Pesan pertama.', description: 'Satu-satunya pesan.' });
    });

    it('mengabaikan key asing dan nilai kosong', () => {
        const mapped = mapFormBuilderFieldErrors({
            fields: 'Key asing tidak ikut.',
            title: '',
            description: [],
            closed_at: undefined,
        });

        expect(mapped).toEqual({});
    });

    it('memetakan key bersarang ke field pemiliknya', () => {
        const mapped = mapFormBuilderFieldErrors({
            'visible_for.0': ['Pilih minimal satu opsi visibilitas.', 'Pesan kedua.'],
            'fields.0.label': 'Key di luar header diabaikan.',
        });

        expect(mapped.visible_for).toEqual(expect.stringContaining('minimal satu opsi'));
        expect(Object.keys(mapped)).toEqual(['visible_for']);
    });
});

describe('batas karakter form builder', () => {
    it('judul mengikuti kolom DB varchar(100)', () => {
        expect(FORM_BUILDER_TITLE_MAX_LENGTH).toBe(100);
    });

    it('deskripsi tetap 500 karakter', () => {
        expect(FORM_BUILDER_DESCRIPTION_MAX_LENGTH).toBe(500);
    });
});
