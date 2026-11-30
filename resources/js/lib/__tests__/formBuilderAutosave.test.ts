import { describe, expect, it } from 'vitest';
import {
    buildFormBuilderSettingsPayload,
    buildFormBuilderSettingsValues,
    buildHeaderKeepalivePayload,
    collectChangedSettings,
    isFormBuilderHeaderComplete,
    type IFormBuilderDraftState,
} from '@/lib/formBuilderAutosave';
import { emptyFormRegistrationMetadata } from '@/lib/formRegistrationMetadata';

/** State builder minimal yang valid (header lengkap). */
function completeState(overrides: Partial<IFormBuilderDraftState> = {}): IFormBuilderDraftState {
    return {
        title: 'Form Pendaftaran',
        description: 'Deskripsi singkat',
        successContent: 'Terima kasih',
        closedAt: '2026-12-01T10:00',
        visibleFor: ['public'],
        banner: { bannerUrl: '', caption: '' },
        fields: [],
        metadata: emptyFormRegistrationMetadata(),
        ...overrides,
    };
}

describe('isFormBuilderHeaderComplete', () => {
    const cases: Array<[string, Partial<IFormBuilderDraftState>, boolean]> = [
        ['lengkap', {}, true],
        ['judul kosong', { title: '   ' }, false],
        ['deskripsi kosong', { description: '' }, false],
        ['tanggal tutup kosong', { closedAt: '' }, false],
        ['tanggal tutup hanya spasi', { closedAt: '  ' }, false],
        ['visibilitas kosong', { visibleFor: [] }, false],
        ['semua kosong', { title: '', description: '', closedAt: '', visibleFor: [] }, false],
    ];

    for (const [label, overrides, expected] of cases) {
        it(`header ${label} → ${expected}`, () => {
            expect(isFormBuilderHeaderComplete(completeState(overrides))).toBe(expected);
        });
    }
});

describe('payload kanal settings', () => {
    const valuesOf = (overrides: Partial<IFormBuilderDraftState> = {}) =>
        buildFormBuilderSettingsValues(completeState(overrides));

    it('draf hanya mengirim key yang berbeda dari snapshot tersimpan', () => {
        const saved = valuesOf();

        expect(collectChangedSettings(valuesOf({ title: 'Judul Baru' }), saved)).toEqual({ title: 'Judul Baru' });
        expect(collectChangedSettings(valuesOf(), saved)).toEqual({});
    });

    it('banner blob/data tidak pernah masuk payload dan path server dipertahankan', () => {
        expect(valuesOf({ banner: { bannerUrl: 'blob:http://localhost/1', caption: 'Cap' } }).banner_url).toBeNull();
        expect(valuesOf({ banner: { bannerUrl: 'data:image/png;base64,AAAA', caption: '' } }).banner_url).toBeNull();

        const stored = valuesOf({ banner: { bannerUrl: 'form-images/f-1/banner.png', caption: 'Cap' } });
        expect(stored.banner_url).toBe('form-images/f-1/banner.png');
        expect(stored.banner_caption).toBe('Cap');
    });

    it('perubahan section mengirim metadata saja', () => {
        const saved = valuesOf();
        const next = completeState();
        next.metadata = { ...next.metadata, sections: [{ id: 'section-a', title: 'Bagian A' }] };

        const changed = collectChangedSettings(valuesOf(next), saved);

        expect(Object.keys(changed)).toEqual(['metadata']);
    });

    const urls = { fieldsUrl: '/admin/events/e-1/forms/f-1/fields', settingsUrl: '/admin/events/e-1/forms/f-1' };

    it('keepalive draf hanya mengirim settings yang berubah', () => {
        const payload = buildHeaderKeepalivePayload(completeState({ title: 'Judul Baru' }), urls, {
            isDraft: true,
            savedSettings: valuesOf(),
        });

        expect(payload).toEqual({
            settingsUrl: urls.settingsUrl,
            settings: { title: 'Judul Baru', autosave: true },
        });
    });

    it('keepalive draf tanpa perubahan tidak mengirim settings', () => {
        expect(
            buildHeaderKeepalivePayload(completeState(), urls, { isDraft: true, savedSettings: valuesOf() })
        ).toEqual({});
    });

    it('keepalive published melewatkan settings saat header belum lengkap', () => {
        expect(buildHeaderKeepalivePayload(completeState({ closedAt: '' }), urls, { isDraft: false })).toEqual({});
    });

    it('keepalive published mengirim payload lengkap saat header lengkap', () => {
        const payload = buildHeaderKeepalivePayload(completeState(), urls, { isDraft: false });

        expect(payload.settings?.title).toBe('Form Pendaftaran');
        expect(payload.settings?.autosave).toBeUndefined();
    });
});

describe('buildFormBuilderSettingsPayload (manual save / publish)', () => {
    it('payload publish tidak membawa flag autosave', () => {
        const payload = buildFormBuilderSettingsPayload(completeState(), { publish: true, fields: [] });

        expect(payload.publish).toBe(true);
        expect(payload.autosave).toBeUndefined();
        expect(payload.fields).toEqual([]);
    });

    it('mode autosave menandai payload dan tetap membawa header lengkap', () => {
        const payload = buildFormBuilderSettingsPayload(completeState(), { autosave: true });

        expect(payload.autosave).toBe(true);
        expect(payload.title).toBe('Form Pendaftaran');
        expect(payload.closed_at).toBe('2026-12-01T10:00');
    });

    it('tidak menyalin referensi visibleFor milik state', () => {
        const state = completeState();
        const payload = buildFormBuilderSettingsPayload(state);

        expect(payload.visible_for).not.toBe(state.visibleFor);
    });
});
