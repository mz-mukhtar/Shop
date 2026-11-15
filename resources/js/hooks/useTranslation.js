import { useCallback, useEffect, useMemo, useState } from 'react';

import am from '../lang/am.json';
import en from '../lang/en.json';
import om from '../lang/om.json';

const dictionaries = { en, am, om };

export const LOCALES = ['en', 'am', 'om'];
export const DEFAULT_LOCALE = 'en';
const STORAGE_KEY = 'ethionext_locale';
const CHANGE_EVENT = 'ethionext:locale-change';

function readStoredLocale() {
    if (typeof window === 'undefined') {
        return DEFAULT_LOCALE;
    }

    let stored;
    try {
        stored = window.localStorage.getItem(STORAGE_KEY);
    } catch {
        return DEFAULT_LOCALE;
    }

    return LOCALES.includes(stored) ? stored : DEFAULT_LOCALE;
}

function interpolate(template, replacements) {
    if (!replacements) {
        return template;
    }

    return template.replace(/\{\{(\w+)\}\}/g, (match, key) => {
        return Object.prototype.hasOwnProperty.call(replacements, key) ? String(replacements[key]) : match;
    });
}

function lookup(dictionary, key) {
    if (typeof dictionary !== 'object' || dictionary === null) {
        return undefined;
    }

    if (Object.prototype.hasOwnProperty.call(dictionary, key)) {
        return dictionary[key];
    }

    return key
        .split('.')
        .reduce((current, segment) => (current && typeof current === 'object' ? current[segment] : undefined), dictionary);
}

export function useTranslation() {
    const [locale, setLocale] = useState(readStoredLocale);

    useEffect(() => {
        const handleLocaleChange = (event) => {
            const next = event?.detail?.locale;

            if (LOCALES.includes(next)) {
                setLocale(next);
            }
        };

        window.addEventListener(CHANGE_EVENT, handleLocaleChange);

        return () => window.removeEventListener(CHANGE_EVENT, handleLocaleChange);
    }, []);

    const changeLocale = useCallback((nextLocale) => {
        if (!LOCALES.includes(nextLocale)) {
            return;
        }

        try {
            window.localStorage.setItem(STORAGE_KEY, nextLocale);
        } catch {
            // The language still changes when browser storage is unavailable.
        }
        setLocale(nextLocale);
        window.dispatchEvent(new CustomEvent(CHANGE_EVENT, { detail: { locale: nextLocale } }));
    }, []);

    const t = useMemo(() => {
        const dictionary = dictionaries[locale] ?? dictionaries[DEFAULT_LOCALE];

        return (key, replacements) => {
            const value = lookup(dictionary, key);

            if (typeof value === 'string') {
                return interpolate(value, replacements);
            }

            return key;
        };
    }, [locale]);

    return { t, locale, changeLocale, locales: LOCALES };
}

export default useTranslation;
