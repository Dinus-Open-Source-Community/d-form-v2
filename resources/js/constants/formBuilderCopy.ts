/**
 * Copy form builder untuk create, edit, dan wizard. Satu sumber agar label tab,
 * aksi, dan toast tidak menyimpang antar entry point.
 */
export const FORM_BUILDER_COPY = {
    tabs: {
        editor: 'Editor',
        answers: 'Jawaban',
        settings: 'Pengaturan Form',
    },
    actions: {
        preview: 'Pratinjau',
        save: 'Simpan',
        publish: 'Terbitkan',
        unpublish: 'Jadikan draf',
        share: 'Bagikan',
        undo: 'Urungkan',
        redo: 'Ulangi',
        createPrimary: 'Simpan & terbitkan',
    },
    toasts: {
        saved: 'Form berhasil disimpan.',
        published: 'Form berhasil diterbitkan.',
        unpublished: 'Form dijadikan draf.',
    },
    autosave: {
        incompleteHeader: 'Lengkapi judul, deskripsi, tanggal tutup, dan visibilitas.',
    },
    pendingUploadMessage: 'Unggah tersedia setelah form disimpan',
    pendingUploadSaveMessage: 'Masih ada gambar yang diunggah. Tunggu sebentar lalu simpan lagi.',
    draftUnavailableMessage: 'Draf form belum bisa disiapkan. Periksa koneksi lalu coba lagi.',
} as const;
