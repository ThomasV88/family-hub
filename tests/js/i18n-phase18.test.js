import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';

// Locale parity for the strings of phase 18 (the OAuth consent and error pages, the login hint, the permissions toggle).
// Plan 18-12 extends KEYS with the connected apps strings.
const root = process.cwd();
const LOCALES = ['en', 'sk', 'pl'];
const lang = Object.fromEntries(LOCALES.map((l) => [l, JSON.parse(readFileSync(`${root}/lang/${l}.json`, 'utf8'))]));
const get = (obj, path) => path.split('.').reduce((o, k) => (o && typeof o === 'object' ? o[k] : undefined), obj);
const leaves = (obj, prefix = '') => Object.entries(obj).flatMap(([k, v]) => (v !== null && typeof v === 'object' ? leaves(v, `${prefix}${k}.`) : [`${prefix}${k}`]));
const placeholders = (s) => [...new Set([...s.matchAll(/\{(\w+)\}/g)].map((m) => m[1]))].sort();

const KEYS = [...leaves(get(lang.en, 'oauth')).map((k) => `oauth.${k}`), 'auth.oauth_hint', 'permissions.api_access', 'permissions.api_access_admin'];

describe('phase 18 locale parity (lang)', () => {
    it('has the consent, error, login and permissions keys', () => {
        expect(KEYS.length).toBeGreaterThan(30);
        for (const code of ['invalid_client', 'invalid_redirect', 'invalid_request', 'api_access_required', 'server_error']) {
            expect(KEYS).toContain(`oauth.error.${code}.text`);
            expect(KEYS).toContain(`oauth.error.${code}.title`);
        }
    });

    it('every key exists and is non-empty in en, sk and pl, and sk and pl add nothing under oauth', () => {
        for (const locale of LOCALES) {
            const missing = KEYS.filter((k) => { const v = get(lang[locale], k); return typeof v !== 'string' || v.trim() === ''; });
            expect({ locale, missing }).toEqual({ locale, missing: [] });
        }
        const en = new Set(leaves(lang.en.oauth));
        for (const locale of ['sk', 'pl']) {
            expect({ locale, extra: leaves(lang[locale].oauth).filter((k) => !en.has(k)) }).toEqual({ locale, extra: [] });
        }
    });

    it('placeholders match and sk and pl are not left in English', () => {
        for (const key of KEYS) {
            const base = placeholders(get(lang.en, key));
            for (const locale of ['sk', 'pl']) {
                expect({ locale, key, p: placeholders(get(lang[locale], key)) }).toEqual({ locale, key, p: base });
                expect({ locale, key, same: get(lang[locale], key) === get(lang.en, key) }).toEqual({ locale, key, same: false });
            }
        }
    });

    it('carries the placeholders the components pass', () => {
        expect(placeholders(get(lang.en, 'oauth.title'))).toEqual(['app']);
        expect(placeholders(get(lang.en, 'oauth.signed_in_as'))).toEqual(['member']);
        expect(placeholders(get(lang.en, 'oauth.no_access'))).toEqual(['module']);
        expect(placeholders(get(lang.en, 'oauth.view_only'))).toEqual(['module']);
    });
});
