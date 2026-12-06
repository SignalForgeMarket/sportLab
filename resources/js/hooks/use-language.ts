import { useCallback, useSyncExternalStore } from 'react';

export type Language = 'en' | 'es';

const STORAGE_KEY = 'analysis_language';
const listeners = new Set<() => void>();

function browserLanguage(): Language {
    if (typeof navigator === 'undefined') {
        return 'en';
    }

    return navigator.language.toLowerCase().startsWith('es') ? 'es' : 'en';
}

function read(): Language {
    if (typeof window === 'undefined') {
        return 'en';
    }

    const stored = window.localStorage.getItem(STORAGE_KEY);

    return stored === 'es' || stored === 'en' ? stored : browserLanguage();
}

function subscribe(listener: () => void): () => void {
    listeners.add(listener);

    return () => listeners.delete(listener);
}

/**
 * The interface language (English or Spanish), kept in the browser. An
 * explicit choice wins; otherwise the browser language decides.
 */
export function useLanguage(): {
    language: Language;
    setLanguage: (next: Language) => void;
} {
    const language = useSyncExternalStore<Language>(
        subscribe,
        read,
        () => 'en',
    );
    const setLanguage = useCallback((next: Language) => {
        window.localStorage.setItem(STORAGE_KEY, next);
        listeners.forEach((listener) => listener());
    }, []);

    return { language, setLanguage };
}
