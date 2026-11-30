import { ref, type Ref } from 'vue';
import { replaceHistoryQuery } from '@/adapters/browser/historyQuery';
import { readWindow } from '@/adapters/browser/environment';
import { FORM_BUILDER_FIELD_ERROR_KEYS } from '@/lib/formBuilderErrors';
import type { TFormBuilderFieldErrors, TFormBuilderTabKey } from '@/types/form-builder';

/** Tab pemilik setiap error header: judul/deskripsi di kanvas, sisanya di pengaturan. */
const TAB_OF_FIELD_ERROR: Record<keyof TFormBuilderFieldErrors, TFormBuilderTabKey> = {
    title: 'editor',
    description: 'editor',
    closed_at: 'settings',
    visible_for: 'settings',
};

export interface IUseFormBuilderTabsOptions {
    allowed: readonly TFormBuilderTabKey[];
    /** Tab awal eksplisit; default `?tab=` (bila `syncQuery`) lalu `editor`. */
    initial?: TFormBuilderTabKey | null;
    /** Sinkronkan `?tab=` lewat `history.replaceState`, bukan navigasi Inertia. */
    syncQuery?: boolean;
    /** Dipanggil sekali saat tab Jawaban pertama kali dibuka (muat data jawaban). */
    onAnswersRequested?: () => void;
}

export interface IUseFormBuilderTabsResult {
    activeTab: Ref<TFormBuilderTabKey>;
    /** Tab yang boleh dirender layout, sesuai capability entry point. */
    allowedTabs: readonly TFormBuilderTabKey[];
    selectTab: (tab: TFormBuilderTabKey) => void;
    focusFirstErrorTab: (errors: TFormBuilderFieldErrors) => void;
}

/** Guard runtime untuk nilai `?tab=` dari URL. */
function isTabKey(value: string | null): value is TFormBuilderTabKey {
    return value === 'editor' || value === 'jawaban' || value === 'settings';
}

/**
 * Tab builder: daftar tab berasal dari capability, `?tab=` disinkronkan tanpa request,
 * dan error 422 memindahkan tab ke pemilik error pertama.
 */
export function useFormBuilderTabs(options: IUseFormBuilderTabsOptions): IUseFormBuilderTabsResult {
    const allowed = new Set<TFormBuilderTabKey>(options.allowed);

    function queryTab(): TFormBuilderTabKey | null {
        if (options.syncQuery !== true) return null;

        const browserWindow = readWindow();
        if (browserWindow === null) return null;

        const value = new URLSearchParams(browserWindow.location.search).get('tab');

        return isTabKey(value) ? value : null;
    }

    const requested = options.initial ?? queryTab() ?? 'editor';
    const activeTab = ref<TFormBuilderTabKey>(allowed.has(requested) ? requested : 'editor');
    let answersRequested = false;

    function selectTab(tab: TFormBuilderTabKey): void {
        if (!allowed.has(tab)) return;

        activeTab.value = tab;
        if (options.syncQuery === true) replaceHistoryQuery({ tab });

        if (tab !== 'jawaban' || answersRequested) return;
        answersRequested = true;
        options.onAnswersRequested?.();
    }

    function focusFirstErrorTab(errors: TFormBuilderFieldErrors): void {
        for (const key of FORM_BUILDER_FIELD_ERROR_KEYS) {
            if (errors[key] === undefined) continue;

            selectTab(TAB_OF_FIELD_ERROR[key]);

            return;
        }
    }

    // Deep-link `?tab=jawaban` langsung membuka tab Jawaban: muat datanya sekali.
    if (activeTab.value === 'jawaban') selectTab('jawaban');

    return { activeTab, allowedTabs: options.allowed, selectTab, focusFirstErrorTab };
}
