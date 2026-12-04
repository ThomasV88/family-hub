import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';

// Locale parity for the strings of phase 18 (the OAuth consent and error pages, the login hint, the permissions toggle, Settings > Connected apps).
// Plan 18-12 added the connected apps strings.
const root = process.cwd();
const LOCALES = ['en', 'sk', 'pl'];
const lang = Object.fromEntries(LOCALES.map((l) => [l, JSON.parse(readFileSync(`${root}/lang/${l}.json`, 'utf8'))]));
const get = (obj, path) => path.split('.').reduce((o, k) => (o && typeof o === 'object' ? o[k] : undefined), obj);
const leaves = (obj, prefix = '') => Object.entries(obj).flatMap(([k, v]) => (v !== null && typeof v === 'object' ? leaves(v, `${prefix}${k}.`) : [`${prefix}${k}`]));
const placeholders = (s) => [...new Set([...s.matchAll(/\{(\w+)\}/g)].map((m) => m[1]))].sort();

// Brand names and a pure placeholder pattern read the same in every language.
const SAME_OK = new Set(['settings.connected_apps.chip', 'settings.connected_apps.platform.chatgpt', 'settings.connected_apps.platform.claude']);

const KEYS = [
    ...leaves(get(lang.en, 'oauth')).map((k) => `oauth.${k}`),
    'auth.oauth_hint', 'permissions.api_access', 'permissions.api_access_admin',
    'settings.section.connected_apps',
    ...leaves(get(lang.en, 'settings.connected_apps')).map((k) => `settings.connected_apps.${k}`),
    // The API access page's disconnect-all copy now also covers connected assistants (TOK-05).
    'settings.api.disconnect_intro', 'settings.api.disconnect_confirm_body', 'settings.api.disconnect_confirm', 'settings.api.disconnect_keep', 'settings.api.toast.revoked_all',
];

describe('phase 18 locale parity (lang)', () => {
    it('has the consent, error, login and permissions keys', () => {
        expect(KEYS.length).toBeGreaterThan(30);
        for (const code of ['invalid_client', 'invalid_redirect', 'invalid_request', 'api_access_required', 'server_error']) {
            expect(KEYS).toContain(`oauth.error.${code}.text`);
            expect(KEYS).toContain(`oauth.error.${code}.title`);
        }
    });

    it('every key exists and is non-empty in en, sk and pl, and sk and pl add nothing under oauth or connected_apps', () => {
        for (const locale of LOCALES) {
            const missing = KEYS.filter((k) => { const v = get(lang[locale], k); return typeof v !== 'string' || v.trim() === ''; });
            expect({ locale, missing }).toEqual({ locale, missing: [] });
        }
        for (const [path, node] of [['oauth', (l) => l.oauth], ['connected_apps', (l) => l.settings.connected_apps]]) {
            const en = new Set(leaves(node(lang.en)));
            for (const locale of ['sk', 'pl']) {
                expect({ path, locale, extra: leaves(node(lang[locale])).filter((k) => !en.has(k)) }).toEqual({ path, locale, extra: [] });
            }
        }
    });

    it('placeholders match and sk and pl are not left in English', () => {
        for (const key of KEYS) {
            const base = placeholders(get(lang.en, key));
            for (const locale of ['sk', 'pl']) {
                expect({ locale, key, p: placeholders(get(lang[locale], key)) }).toEqual({ locale, key, p: base });
                expect({ locale, key, same: !SAME_OK.has(key) && get(lang[locale], key) === get(lang.en, key) }).toEqual({ locale, key, same: false });
            }
        }
    });

    it('carries the placeholders the components pass', () => {
        expect(placeholders(get(lang.en, 'oauth.title'))).toEqual(['app']);
        expect(placeholders(get(lang.en, 'oauth.signed_in_as'))).toEqual(['member']);
        expect(placeholders(get(lang.en, 'oauth.no_access'))).toEqual(['module']);
        expect(placeholders(get(lang.en, 'oauth.view_only'))).toEqual(['module']);
        expect(placeholders(get(lang.en, 'settings.connected_apps.chip'))).toEqual(['access', 'module']);
        expect(placeholders(get(lang.en, 'settings.connected_apps.holder'))).toEqual(['name']);
        expect(placeholders(get(lang.en, 'settings.connected_apps.returns_to'))).toEqual(['host']);
        expect(placeholders(get(lang.en, 'settings.connected_apps.revoked_on'))).toEqual(['date']);
        expect(placeholders(get(lang.en, 'settings.connected_apps.toast.disconnected_all'))).toEqual(['count']);
    });
});
