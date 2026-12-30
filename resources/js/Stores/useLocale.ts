import { ref, watch } from 'vue';
import { sharedPageProps } from '@/Lib/page';
import type { Locale } from '@/Types';

export const LOCALE_STORAGE_KEY = 'kima-locale';

export const locale = ref<Locale>('en');
let initialized = false;

function validLocale(value: unknown): value is Locale {
    return value === 'en' || value === 'am';
}

function storedLocale(): Locale | null {
    try {
        const value = localStorage.getItem(LOCALE_STORAGE_KEY);
        if (!value) return null;
        try {
            const parsed = JSON.parse(value) as unknown;
            return validLocale(parsed) ? parsed : null;
        } catch {
            return validLocale(value) ? value : null;
        }
    } catch {
        return null;
    }
}

function applyDocumentLocale(value: Locale): void {
    if (typeof document === 'undefined') return;
    document.documentElement.lang = value;
    document.documentElement.dir = 'ltr';
    document.documentElement.dataset.locale = value;
}

watch(locale, (value) => {
    initialized = true;
    applyDocumentLocale(value);
});

export function initializeLocale(): void {
    if (initialized || typeof window === 'undefined') return;
    initialized = true;
    const serverLocale = sharedPageProps.locale;
    locale.value = storedLocale() ?? (validLocale(serverLocale) ? serverLocale : 'en');
    applyDocumentLocale(locale.value);
}

export function setLocale(next: Locale): void {
    initialized = true;
    locale.value = next;
    applyDocumentLocale(next);
    try {
        localStorage.setItem(LOCALE_STORAGE_KEY, JSON.stringify(next));
    } catch {
        // The selected language still works when browser storage is blocked.
    }
}

export function useLocale() {
    initializeLocale();

    function toggleLocale(): Locale {
        const next = locale.value === 'en' ? 'am' : 'en';
        setLocale(next);
        return next;
    }

    return { locale, setLocale, toggleLocale };
}
