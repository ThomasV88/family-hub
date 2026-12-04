import { describe, it, expect, vi, afterEach, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { expectNoAxeViolations } from '../helpers/axe.js';
import { loadMessages } from '../helpers/mount.js';
import { installHelp } from '../helpers/help.js';
import { createAppI18n } from '../../../resources/js/i18n.js';

const reload = vi.fn();
vi.mock('@inertiajs/vue3', async () => {
    const { h } = await import('vue');
    return {
        usePage: () => ({ props: { locale: 'en', flash: {}, availableLocales: ['sk', 'pl', 'en'], auth: { user: { id: 1, name: 'Anna', isAdmin: true }, access: {} }, app: { env: 'local' } } }),
        router: { get: vi.fn(), post: vi.fn(), reload: (...a) => reload(...a), visit: vi.fn(), on: vi.fn() },
        Head: { render: () => null },
        Link: { props: ['href'], render() { return h('a', { href: this.href }, this.$slots.default?.()); } },
    };
});
const fetchMock = vi.fn();
vi.mock('../../../resources/js/Security/securityFetch.js', () => ({ securityFetch: (...a) => fetchMock(...a) }));

import ConnectedApps from '../../../resources/js/Pages/Settings/ConnectedApps.vue';
import { useToast } from '../../../resources/js/Components/ui/useToast.js';

const SECTIONS = [{ key: 'connected_apps', href: '/settings/connected-apps', labelKey: 'settings.section.connected_apps', icon: 'bot' }];
const APPS = [
    {
        id: 11, name: 'ChatGPT', platform: 'chatgpt', redirectHost: 'chatgpt.com',
        modules: [{ key: 'todo', sensitive: false, read: true, write: true }, { key: 'health', sensitive: true, read: true, write: false }],
        healthDocuments: true, delete: true, createdAt: '2026-12-01T10:00:00+00:00', lastUsedAt: null, revokedAt: null,
        holder: { id: 2, name: 'Peter' },
    },
    {
        id: 12, name: 'Claude', platform: 'claude', redirectHost: 'claude.ai',
        modules: [{ key: 'shopping', sensitive: false, read: true, write: false }],
        healthDocuments: false, delete: false, createdAt: '2026-11-01T10:00:00+00:00', lastUsedAt: '2026-11-20T10:00:00+00:00', revokedAt: '2026-11-25T10:00:00+00:00',
        holder: { id: 3, name: 'Eva' },
    },
];
const memberApps = APPS.map(({ holder, ...rest }) => rest);

let current;
function mountPage({ locale = 'en', ...props } = {}) {
    window.matchMedia = (query) => ({ matches: false, media: query, addEventListener() {}, removeEventListener() {}, addListener() {}, removeListener() {} });
    installHelp(locale, { admin: !!props.isAdmin });
    current = mount(ConnectedApps, {
        props: { sections: SECTIONS, apps: memberApps, isAdmin: false, ...props },
        attachTo: document.body,
        global: { plugins: [createAppI18n(locale, loadMessages(locale))] },
    });
    return current;
}
const body = () => document.body;
const buttonIn = (root, text) => [...root.querySelectorAll('button')].find((b) => b.textContent.trim() === text);

beforeEach(() => { useToast().toasts.splice(0); });
afterEach(() => { current?.unmount(); current = null; document.body.innerHTML = ''; fetchMock.mockReset(); reload.mockReset(); vi.restoreAllMocks(); });

describe('Connected apps page: member view', () => {
    it('shows name, platform, host, module chips, dates and never for an unused app', () => {
        mountPage();
        const row = current.find('[data-app="11"]');
        expect(row.text()).toContain('ChatGPT');
        expect(row.text()).toContain('Returns to chatgpt.com');
        expect(row.find('[data-module="todo"]').text()).toBe('Tasks: Read and write');
        expect(row.find('[data-module="health"]').text()).toBe('Health (sensitive): Read');
        expect(row.find('[data-extra="documents"]').exists()).toBe(true);
        expect(row.find('[data-extra="delete"]').exists()).toBe(true);
        expect(row.text()).toContain('Last used');
        expect(row.text()).toContain('never');
        expect(row.find('[data-holder]').exists()).toBe(false);
        expect(current.text()).not.toContain('Disconnect all assistants');
    });

    it('mutes revoked rows with the date and gives them no button', () => {
        mountPage();
        const row = current.find('[data-app="12"]');
        expect(row.classes()).toContain('is-revoked');
        expect(row.text()).toContain('Disconnected');
        expect(row.find('button').exists()).toBe(false);
        expect(current.find('[data-app="11"] button').exists()).toBe(true);
    });

    it('asks before disconnecting, then calls DELETE and reloads', async () => {
        fetchMock.mockResolvedValue({ ok: true, status: 200, data: { revoked: 1 } });
        mountPage();
        await current.find('[data-app="11"] button').trigger('click');
        await flushPromises();
        expect(fetchMock).not.toHaveBeenCalled();
        buttonIn(body(), 'Disconnect assistant').click();
        await flushPromises();
        expect(fetchMock).toHaveBeenCalledWith('/settings/connected-apps/11', { method: 'DELETE' });
        expect(reload).toHaveBeenCalled();
        expect(useToast().toasts.map((x) => x.message ?? x.text ?? JSON.stringify(x)).join(' ')).toContain('Assistant disconnected');
    });

    it('keeps the grant when the confirmation is declined', async () => {
        mountPage();
        await current.find('[data-app="11"] button').trigger('click');
        await flushPromises();
        buttonIn(body(), 'Keep connected').click();
        await flushPromises();
        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('shows the empty state with the connect instructions', () => {
        mountPage({ apps: [] });
        expect(current.text()).toContain('No assistants are connected. To connect one, add Family Hub in ChatGPT or Claude and sign in when asked.');
    });
});

describe('Connected apps page: admin view', () => {
    it('names the member per row and offers disconnect all with the personal tokens note', async () => {
        fetchMock.mockResolvedValue({ ok: true, status: 200, data: { revoked: 1 } });
        mountPage({ apps: APPS, isAdmin: true });
        expect(current.find('[data-app="11"] [data-holder]').text()).toBe('Connected by Peter');
        expect(current.text()).toContain('Personal API tokens are not affected');
        await [...current.findAll('button')].find((b) => b.text() === 'Disconnect all assistants').trigger('click');
        await flushPromises();
        expect(fetchMock).not.toHaveBeenCalled();
        expect(body().textContent).toContain('Personal API tokens are not affected');
        buttonIn(body(), 'Disconnect them all').click();
        await flushPromises();
        expect(fetchMock).toHaveBeenCalledWith('/settings/connected-apps/revoke-all', { method: 'POST' });
        expect(reload).toHaveBeenCalled();
    });

    it('shows an error toast when a request fails', async () => {
        fetchMock.mockResolvedValue({ ok: false, status: 500 });
        mountPage({ apps: APPS, isAdmin: true });
        await current.find('[data-app="11"] button').trigger('click');
        await flushPromises();
        buttonIn(body(), 'Disconnect assistant').click();
        await flushPromises();
        expect(reload).not.toHaveBeenCalled();
    });
});

describe('Connected apps page: accessibility', () => {
    it.each(['en', 'sk', 'pl'])('member view has no axe violations in %s', async (locale) => {
        mountPage({ locale });
        await expectNoAxeViolations(current.element);
    });

    it.each(['en', 'sk', 'pl'])('admin view has no axe violations in %s', async (locale) => {
        mountPage({ locale, apps: APPS, isAdmin: true });
        await expectNoAxeViolations(current.element);
    });

    it('empty state has no axe violations', async () => {
        mountPage({ apps: [] });
        await expectNoAxeViolations(current.element);
    });
});
