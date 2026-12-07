import { describe, it, expect } from 'vitest';
import { readFileSync } from 'node:fs';

const root = process.cwd();
const LOCALES = ['en', 'sk', 'pl'];
const lang = Object.fromEntries(LOCALES.map((l) => [l, JSON.parse(readFileSync(`${root}/lang/${l}.json`, 'utf8'))]));
const get = (obj, path) => path.split('.').reduce((o, k) => (o && typeof o === 'object' ? o[k] : undefined), obj);
const leaves = (obj, prefix = '') => Object.entries(obj).flatMap(([k, v]) => (v !== null && typeof v === 'object' ? leaves(v, `${prefix}${k}.`) : [`${prefix}${k}`]));
const placeholders = (s) => [...new Set([...s.matchAll(/\{(\w+)\}/g)].map((m) => m[1]))].sort();

const KEYS = [...leaves(get(lang.en, 'settings.api')).map((k) => `settings.api.${k}`), 'settings.section.api_access'];

describe('phase 17 locale parity (lang)', () => {
    it('has the API access keys', () => {
        expect(KEYS.length).toBeGreaterThan(80);
        expect(get(lang.en, 'settings.api.hint.none')).toBeTruthy();
        for (const k of ['holder_label', 'holder_self', 'holder_cannot_sign_in', 'member_access', 'holder_no_access_hint', 'holder_view_only_hint', 'token_for', 'list_for', 'list_created_by', 'list_creator_gone']) {
            expect(KEYS).toContain(`settings.api.${k}`);
        }
    });

    it('every key exists and is non-empty in en, sk and pl, and sk and pl add nothing', () => {
        for (const locale of LOCALES) {
            const missing = KEYS.filter((k) => { const v = get(lang[locale], k); return typeof v !== 'string' || v.trim() === ''; });
            expect({ locale, missing }).toEqual({ locale, missing: [] });
        }
        const en = new Set(leaves(get(lang.en, 'settings.api')));
        for (const locale of ['sk', 'pl']) {
            expect({ locale, extra: leaves(get(lang[locale], 'settings.api')).filter((k) => !en.has(k)) }).toEqual({ locale, extra: [] });
        }
    });

    it('placeholders match and sk and pl are not left in English', () => {
        for (const key of KEYS) {
            const base = placeholders(get(lang.en, key));
            for (const locale of ['sk', 'pl']) {
                expect({ locale, key, p: placeholders(get(lang[locale], key)) }).toEqual({ locale, key, p: base });
                if (['settings.api.module.recipes', 'settings.api.documents', 'settings.api.lifetime.d30'].includes(key)) continue;
                expect({ locale, key, same: get(lang[locale], key) === get(lang.en, key) }).toEqual({ locale, key, same: false });
            }
        }
    });

    it('carries the placeholders the components pass', () => {
        expect(placeholders(get(lang.en, 'settings.api.your_access'))).toEqual(['level']);
        expect(placeholders(get(lang.en, 'settings.api.token_body'))).toEqual(['name']);
        expect(placeholders(get(lang.en, 'settings.api.revoke_body'))).toEqual(['name']);
        expect(placeholders(get(lang.en, 'settings.api.revoke_aria'))).toEqual(['name']);
        expect(placeholders(get(lang.en, 'settings.api.revoked_on'))).toEqual(['date']);
        expect(placeholders(get(lang.en, 'settings.api.toast.revoked_all'))).toEqual(['count']);
    });

    it('translates the service error keys', () => {
        for (const locale of LOCALES) for (const k of ['name', 'scopes_invalid', 'delete_needs_write']) expect(get(lang[locale], `api.tokens.error.${k}`)).toBeTruthy();
    });
});
