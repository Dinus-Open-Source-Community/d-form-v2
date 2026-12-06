export type TFieldOptionType = 'text' | 'image';

export interface IFieldOptionEntry {
    id: string;
    type: TFieldOptionType;
    label: string;
    imageUrl?: string;
}

export type TFormBuilderPalettePreset = 'birth_date' | 'date_range';
export type TFormBuilderPaletteFormat = 'currency';

export interface IFormBuilderFieldTemplate {
    type: TFormBuilderType;
    label: string;
    preset?: TFormBuilderPalettePreset;
    format?: TFormBuilderPaletteFormat;
}

/** A persisted form section used by the dashboard builder and public form flow. */
export interface IFormBuilderSection {
    id: string;
    title: string;
}

export interface IBuilderField {
    id: string;
    type: TFormBuilderType;
    label: string;
    description: string;
    name: string;
    placeholder: string;
    required: boolean;
    options: IFieldOptionEntry[];
    metadata: Record<string, unknown>;
    /** Field may be edited by invited members (team flow); persisted as `form_fields.is_append`. */
    is_append?: boolean;
}

/** Pesan error header form builder, satu key per field yang tampil di UI. */
export type TFormBuilderFieldErrors = Partial<Record<'title' | 'description' | 'closed_at' | 'visible_for', string>>;

export type TBackendFieldType = 'input' | 'select' | 'textarea' | 'datePicker' | 'fileUpload' | 'checkbox' | 'radio';

export interface IBackendField {
    id: string;
    type: TBackendFieldType;
    label: string;
    description: string | null;
    name: string;
    order: number;
    metadata: Record<string, unknown>;
    is_append?: boolean;
}

/** Titik masuk halaman form builder; menentukan hidrasi dan intent simpan yang tersedia. */
export type TFormBuilderEntryMode = 'create' | 'edit' | 'wizard';

/** Aksi simpan pengguna; satu intent = satu jalur request. */
export type TFormBuilderSaveIntent = 'save' | 'publish' | 'unpublish' | 'flush';

export type TFormBuilderTabKey = 'editor' | 'jawaban' | 'settings';

/** Fitur yang ditampilkan per entry point; halaman mengisi sesuai mode. */
export interface IFormBuilderCapabilities {
    answers: boolean;
    publish: boolean;
    share: boolean;
    schedule: boolean;
    referral: boolean;
    history: boolean;
    draftBootstrap: boolean;
}

/** Endpoint builder; `null` berarti form belum punya id (draf belum siap). */
export interface IFormBuilderEndpoints {
    fieldsUrl: string | null;
    settingsUrl: string | null;
    imageUploadUrl: string | null;
}
