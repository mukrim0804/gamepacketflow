import { ref } from 'vue';
import idMessages from './id';
import enMessages from './en';

const SUPPORTED_LOCALES = ['id', 'en'];
const SHARED_COOKIE_NAME = 'mukrim_lang';
const SHARED_ROOT_DOMAIN = 'mukrim.my.id';
const STORAGE_KEY = 'packetflow_locale';
const COOKIE_MAX_AGE = 31536000; // 1 year

const MESSAGES = {
    id: idMessages,
    en: enMessages,
};

function normalizeLocale(value) {
    if (typeof value !== 'string') return null;
    const lower = value.trim().toLowerCase();
    return SUPPORTED_LOCALES.includes(lower) ? lower : null;
}

function readCookie(name) {
    if (typeof document === 'undefined') return null;
    const prefix = `${name}=`;
    const parts = document.cookie ? document.cookie.split(';') : [];
    for (const part of parts) {
        const trimmed = part.trim();
        if (trimmed.startsWith(prefix)) {
            try {
                return decodeURIComponent(trimmed.slice(prefix.length));
            } catch {
                return trimmed.slice(prefix.length);
            }
        }
    }
    return null;
}

function writeSharedCookie(nextLocale) {
    if (typeof document === 'undefined' || typeof window === 'undefined') return;
    const host = window.location.hostname.toLowerCase();
    const isSharedDomain = host === SHARED_ROOT_DOMAIN || host.endsWith(`.${SHARED_ROOT_DOMAIN}`);
    const domainAttr = isSharedDomain ? `; domain=.${SHARED_ROOT_DOMAIN}` : '';
    const secureAttr = window.location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = `${SHARED_COOKIE_NAME}=${nextLocale}; path=/; max-age=${COOKIE_MAX_AGE}; SameSite=Lax${domainAttr}${secureAttr}`;
}

function readLocalStorageLocale() {
    try {
        return normalizeLocale(localStorage.getItem(STORAGE_KEY));
    } catch {
        return null;
    }
}

function saveLocalStorageLocale(nextLocale) {
    try {
        localStorage.setItem(STORAGE_KEY, nextLocale);
    } catch {
        // Ignore storage errors
    }
}

function stripLangQueryParam() {
    if (typeof window === 'undefined' || !window.history?.replaceState) return;
    try {
        const url = new URL(window.location.href);
        if (url.searchParams.has('lang')) {
            url.searchParams.delete('lang');
            const cleanUrl = `${url.pathname}${url.search}${url.hash}`;
            window.history.replaceState({}, '', cleanUrl);
        }
    } catch {
        // Ignore invalid URL environments
    }
}

function resolveInitialLocale() {
    if (typeof window !== 'undefined') {
        const queryLang = normalizeLocale(new URLSearchParams(window.location.search).get('lang'));
        if (queryLang) {
            writeSharedCookie(queryLang);
            saveLocalStorageLocale(queryLang);
            return queryLang;
        }
    }

    const cookieLang = normalizeLocale(readCookie(SHARED_COOKIE_NAME));
    if (cookieLang) {
        saveLocalStorageLocale(cookieLang);
        return cookieLang;
    }

    if (typeof window !== 'undefined') {
        const serverLang =
            normalizeLocale(window.__PACKETFLOW_LOCALE__) ||
            normalizeLocale(window.__PACKETFLOW_CONFIG__?.locale) ||
            normalizeLocale(document?.documentElement?.dataset?.locale) ||
            normalizeLocale(document?.documentElement?.lang);
        if (serverLang) {
            saveLocalStorageLocale(serverLang);
            return serverLang;
        }
    }

    const storedLang = readLocalStorageLocale();
    if (storedLang) {
        return storedLang;
    }

    return 'id';
}

export const locale = ref(resolveInitialLocale());

function resolveMessage(dict, key) {
    return key.split('.').reduce((acc, part) => (acc && typeof acc === 'object' ? acc[part] : undefined), dict);
}

export function t(key, params = {}) {
    const activeDict = MESSAGES[locale.value] || MESSAGES.id;
    let value = resolveMessage(activeDict, key);
    if (value === undefined) {
        value = resolveMessage(MESSAGES.id, key);
    }
    if (typeof value !== 'string') {
        return key;
    }
    return value.replace(/\{(\w+)\}/g, (_, token) =>
        params[token] !== undefined && params[token] !== null ? String(params[token]) : `{${token}}`
    );
}

export function formatNumber(value) {
    const num = Number(value);
    if (Number.isNaN(num)) return String(value ?? '');
    return num.toLocaleString(locale.value === 'en' ? 'en-US' : 'id-ID');
}

function applyDocumentLocale(nextLocale) {
    if (typeof document === 'undefined') return;
    document.documentElement.lang = nextLocale;
    document.documentElement.dataset.locale = nextLocale;
    const appEl = document.getElementById('app');
    if (appEl) {
        appEl.dataset.locale = nextLocale;
    }
    document.title = t('meta.title');
}

// Ensure initial document attributes & title match resolved locale immediately
applyDocumentLocale(locale.value);

export function setLocale(nextLocale, { syncServer = true } = {}) {
    const normalized = normalizeLocale(nextLocale) || 'id';
    locale.value = normalized;
    saveLocalStorageLocale(normalized);
    writeSharedCookie(normalized);
    applyDocumentLocale(normalized);
    stripLangQueryParam();

    if (syncServer && typeof fetch === 'function') {
        fetch(`/lang/${normalized}`, {
            method: 'GET',
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        }).catch(() => {
            // Non-blocking session sync
        });
    }
}

export function toggleLocale() {
    setLocale(locale.value === 'id' ? 'en' : 'id', { syncServer: true });
}

export function useI18n() {
    return {
        locale,
        t,
        setLocale,
        toggleLocale,
        formatNumber,
    };
}
