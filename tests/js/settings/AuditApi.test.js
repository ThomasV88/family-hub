import { describe, it, expect, afterEach } from 'vitest';
import { mount } from '@vue/test-utils';
import { readFileSync } from 'node:fs';
import { createAppI18n } from '../../../resources/js/i18n.js';
import AuditTable from '../../../resources/js/Components/Settings/AuditTable.vue';

const load = (l) => JSON.parse(readFileSync(`${process.cwd()}/lang/${l}.json`, 'utf8'));
let current;
const mountTable = (entries, locale = 'en') => {
    current = mount(AuditTable, { props: { entries }, attachTo: document.body, global: { plugins: [createAppI18n(locale, load(locale))] } });
    return current;
};
afterEach(() => { current?.unmount(); current = null; document.body.innerHTML = ''; });

const base = { occurredAt: '2026-05-12T10:00:00+00:00', actorLabel: 'Peter', group: 'security', module: null, targetLabel: null, meta: {}, ip: '203.0.113.7' };

describe('Audit table API rows', () => {
    it('shows the creator next to a call made with another member token', () => {
        mountTable([{ ...base, id: 1, event: 'api_call', creatorLabel: 'Anna' }]);
        expect(current.text()).toContain('Used the API with a token created by Anna');
    });

    it('shows the plain label without a creator', () => {
        mountTable([{ ...base, id: 1, event: 'api_call' }]);
        expect(current.text()).toContain('Used the API');
        expect(current.text()).not.toContain('created by');
    });

    it('renders consent rows by kind and prints nothing for unknown kinds', () => {
        mountTable([
            { ...base, id: 1, event: 'api_consent_recorded', meta: { kind: 'recipes_ai_notice', value: 'ack' } },
            { ...base, id: 2, event: 'api_consent_recorded', meta: { kind: 'health_ai_consent', value: 'off' } },
            { ...base, id: 3, event: 'api_consent_recorded', meta: { kind: 'evil<b>', value: 'on' } },
        ]);
        const rows = current.findAll('tbody tr');
        expect(rows[0].text()).toContain('Acknowledged the recipe AI notice through an API token');
        expect(rows[1].text()).toContain('Turned the AI setting for a person in Health off through an API token');
        expect(rows[2].text()).not.toContain('evil');
        expect(rows[2].text()).not.toContain('audit.detail');
    });

    it('renders the demotion count with a numeric guard', () => {
        mountTable([{ ...base, id: 1, event: 'api_tokens_revoked_on_demotion', meta: { count: 4 } }, { ...base, id: 2, event: 'api_tokens_revoked_on_demotion', meta: { count: 'x<i>' } }]);
        const rows = current.findAll('tbody tr');
        expect(rows[0].text()).toContain(': 4');
        expect(rows[1].text()).toContain(': 0');
    });

    it('has the labels in en, sk and pl', () => {
        for (const l of ['en', 'sk', 'pl']) {
            const d = load(l).audit.detail;
            for (const k of ['api_call_creator', 'api_consent_recorded_recipes_ai_notice', 'api_consent_recorded_health_ai_consent_on', 'api_consent_recorded_health_ai_consent_off', 'api_consent_recorded_health_ai_notice', 'api_consent_recorded_health_ocr_notice', 'api_tokens_revoked_on_demotion']) {
                expect(d[k]).toBeTruthy();
                expect(d[k]).not.toBe(k);
            }
            current?.unmount();
            mountTable([{ ...base, id: 1, event: 'api_call', creatorLabel: 'Anna' }], l);
            expect(current.text()).toContain('Anna');
        }
    });
});
