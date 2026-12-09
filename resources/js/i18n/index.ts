import { ref, type Ref } from 'vue';
import type { Locale } from '@/types/packetflow';
import idMessages, { type DeepStringSchema, type MessageSchema, type MessageTree } from './id';
import enMessages from './en';

// Compile-time bidirectional key parity guarantee between id.ts and en.ts
type AssertExactParity<A, B> = A extends DeepStringSchema<B>
    ? B extends DeepStringSchema<A>
        ? true
        : never
    : never;

const _assertLocaleParity: AssertExactParity<typeof idMessages, typeof enMessages> = true;
void _assertLocaleParity;

const SUPPORTED_LOCALES: readonly Locale[] = ['id', 'en'];
const SHARED_COOKIE_NAME = 'mukrim_lang';
const SHARED_ROOT_DOMAIN = 'mukrim.my.id';
const STORAGE_KEY = 'packetflow_locale';
const COOKIE_MAX_AGE = 31536000; // 1 year

const MESSAGES: Record<Locale, MessageSchema> = {
    id: idMessages,
    en: enMessages,
};

function isLocale(value: string): value is Locale {
    return (SUPPORTED_LOCALES as readonly string[]).includes(value);
}

function normalizeLocale(value: unknown): Locale | null {
    if (typeof value !== 'string') return null;
    const lower = value.trim().toLowerCase();
    return isLocale(lower) ? lower : null;
}

function readCookie(name: string): string | null {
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

function writeSharedCookie(nextLocale: Locale): void {
    if (typeof document === 'undefined' || typeof window === 'undefined') return;
    const host = window.location.hostname.toLowerCase();
    const isSharedDomain = host === SHARED_ROOT_DOMAIN || host.endsWith(`.${SHARED_ROOT_DOMAIN}`);
    const domainAttr = isSharedDomain ? `; domain=.${SHARED_ROOT_DOMAIN}` : '';
    const secureAttr = window.location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = `${SHARED_COOKIE_NAME}=${nextLocale}; path=/; max-age=${COOKIE_MAX_AGE}; SameSite=Lax${domainAttr}${secureAttr}`;
}

function readLocalStorageLocale(): Locale | null {
    try {
        return normalizeLocale(localStorage.getItem(STORAGE_KEY));
    } catch {
        return null;
    }
}

function saveLocalStorageLocale(nextLocale: Locale): void {
    try {
        localStorage.setItem(STORAGE_KEY, nextLocale);
    } catch {
        // Ignore storage errors
    }
}

function stripLangQueryParam(): void {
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

function resolveInitialLocale(): Locale {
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

export const locale: Ref<Locale> = ref<Locale>(resolveInitialLocale());

function resolveMessage(dict: MessageTree, key: string): string | undefined {
    let current: string | MessageTree | undefined = dict;
    for (const part of key.split('.')) {
        if (current && typeof current === 'object' && part in current) {
            current = current[part];
        } else {
            return undefined;
        }
    }
    return typeof current === 'string' ? current : undefined;
}

export function t(key: string, params: Record<string, string | number | null | undefined> = {}): string {
    const activeDict = MESSAGES[locale.value] || MESSAGES.id;
    let value = resolveMessage(activeDict, key);
    if (value === undefined) {
        value = resolveMessage(MESSAGES.id, key);
    }
    if (typeof value !== 'string') {
        return key;
    }
    return value.replace(/\{(\w+)\}/g, (_, token: string) =>
        params[token] !== undefined && params[token] !== null ? String(params[token]) : `{${token}}`
    );
}

export function formatNumber(value: number | string | null | undefined): string {
    const num = Number(value);
    if (Number.isNaN(num)) return String(value ?? '');
    return num.toLocaleString(locale.value === 'en' ? 'en-US' : 'id-ID');
}

function applyDocumentLocale(nextLocale: Locale): void {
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

export interface SetLocaleOptions {
    syncServer?: boolean;
}

export function setLocale(nextLocale: string, { syncServer = true }: SetLocaleOptions = {}): void {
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

export function toggleLocale(): void {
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
