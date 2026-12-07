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

import ApiAccess from '../../../resources/js/Pages/Settings/ApiAccess.vue';
import TokenForm from '../../../resources/js/Settings/ApiAccess/TokenForm.vue';
import { buildScopes, groupModules, hasWrite, levelHint, toggleScope, unlimitedSensitive } from '../../../resources/js/Settings/ApiAccess/scopes.js';
import { useToast } from '../../../resources/js/Components/ui/useToast.js';

const CATALOGUE = [
    { module: 'todo', sensitive: false, scopes: ['todo:read', 'todo:write'] },
    { module: 'shopping', sensitive: false, scopes: ['shopping:read', 'shopping:write'] },
    { module: 'recipes', sensitive: false, scopes: ['recipes:read', 'recipes:write'] },
    { module: 'wishlist', sensitive: false, scopes: ['wishlist:read', 'wishlist:write'] },
    { module: 'finance', sensitive: true, scopes: ['finance:read', 'finance:write'] },
    { module: 'health', sensitive: true, scopes: ['health:read', 'health:write', 'health:documents'] },
];
const LEVELS = { todo: 'edit', shopping: 'view', recipes: 'none', wishlist: 'edit', finance: 'none', health: 'none' };
const MEMBERS = [
    { id: 1, name: 'Anna', isSelf: true, canHold: true, levels: LEVELS },
    { id: 2, name: 'Peter', isSelf: false, canHold: true, levels: { todo: 'view', shopping: 'none', recipes: 'edit', wishlist: 'none', finance: 'none', health: 'none' } },
    { id: 3, name: 'Kid', isSelf: false, canHold: false, levels: { todo: 'none', shopping: 'none', recipes: 'none', wishlist: 'none', finance: 'none', health: 'none' } },
];
const SECTIONS = [{ key: 'api_access', href: '/settings/api-access', labelKey: 'settings.section.api_access', icon: 'bot' }];
const TOKENS = [
    { id: 1, holder: 'Anna', name: 'Home script', scopes: ['todo:read', 'todo:write'], lifetime: 'd90', created_at: '2026-12-01T10:00:00+00:00', last_used_at: null, expires_at: null, revoked_at: null },
    { id: 2, holder: 'Anna', name: 'Old', scopes: ['todo:read'], lifetime: 'd30', created_at: '2026-11-01T10:00:00+00:00', last_used_at: '2026-11-02T10:00:00+00:00', expires_at: '2026-12-01T10:00:00+00:00', revoked_at: '2026-11-20T10:00:00+00:00' },
];

let current;
function mountPage({ locale = 'en', ...props } = {}) {
    window.matchMedia = (query) => ({ matches: false, media: query, addEventListener() {}, removeEventListener() {}, addListener() {}, removeListener() {} });
    installHelp(locale);
    current = mount(ApiAccess, {
        props: { sections: SECTIONS, tokens: TOKENS, scopeCatalogue: CATALOGUE, ownLevels: LEVELS, lifetimes: ['d30', 'd90', 'y1', 'unlimited'], mode: 'on', ...props },
        attachTo: document.body,
        global: { plugins: [createAppI18n(locale, loadMessages(locale))] },
    });
    return current;
}
const box = (scope) => current.find(`input[data-scope="${scope}"]`);
const body = () => document.body;
const buttonIn = (root, text) => [...root.querySelectorAll('button')].find((b) => b.textContent.trim() === text);

beforeEach(() => { useToast().toasts.splice(0); });
afterEach(() => { current?.unmount(); current = null; document.body.innerHTML = ''; fetchMock.mockReset(); reload.mockReset(); vi.restoreAllMocks(); });

describe('scopes.js', () => {
    it('groups, implies read, builds and warns', () => {
        expect(groupModules(CATALOGUE).sensitive.map((m) => m.module)).toEqual(['finance', 'health']);
        expect(toggleScope([], 'todo:write', true).sort()).toEqual(['todo:read', 'todo:write']);
        expect(toggleScope(['todo:read', 'todo:write'], 'todo:read', false)).toEqual([]);
        expect(hasWrite(['todo:read'])).toBe(false);
        expect(buildScopes(['todo:write'], true)).toEqual(['todo:write', 'delete']);
        expect(buildScopes(['todo:read'], true)).toEqual(['todo:read']);
        expect(unlimitedSensitive(['health:read'], 'unlimited', CATALOGUE)).toBe(true);
        expect(unlimitedSensitive(['health:read'], 'y1', CATALOGUE)).toBe(false);
        expect(unlimitedSensitive(['todo:read'], 'unlimited', CATALOGUE)).toBe(false);
        expect(levelHint('todo:read', LEVELS)).toBe('');
        expect(levelHint('recipes:read', LEVELS)).toBe('none');
        expect(levelHint('shopping:write', LEVELS)).toBe('view_only');
    });
});

describe('API access page: form', () => {
    it('starts with nothing ticked, health and finance included', () => {
        mountPage();
        for (const m of CATALOGUE) for (const s of m.scopes) expect(box(s).element.checked, s).toBe(false);
        expect(current.find('[data-testid="unlimited-warning"]').exists()).toBe(false);
    });

    it('ticking Write ticks Read, and Allow deleting waits for a Write', async () => {
        mountPage();
        expect(box('delete').element.disabled).toBe(true);
        await box('todo:write').setValue(true);
        expect(box('todo:read').element.checked).toBe(true);
        expect(box('delete').element.disabled).toBe(false);
        await box('todo:write').setValue(false);
        expect(box('delete').element.disabled).toBe(true);
    });

    it('warns only for an unlimited lifetime with a sensitive scope', async () => {
        mountPage();
        await current.find('select').setValue('unlimited');
        expect(current.find('[data-testid="unlimited-warning"]').exists()).toBe(false);
        await box('finance:read').setValue(true);
        const warning = current.find('[data-testid="unlimited-warning"]');
        expect(warning.exists()).toBe(true);
        expect(warning.attributes('role')).toBe('alert');
        await current.find('select').setValue('y1');
        expect(current.find('[data-testid="unlimited-warning"]').exists()).toBe(false);
    });

    it('shows the admin own level per module and the no-access hint', async () => {
        mountPage();
        expect(current.find('[data-module="todo"] .tf__level').text()).toBe('Your access: edit');
        expect(current.find('[data-hint="todo"]').exists()).toBe(false);
        expect(current.find('[data-hint="recipes"]').text()).toBe('You have no access here, so this token cannot use it.');
        expect(current.find('[data-hint="shopping"]').text()).toContain('can only view');
    });

    it('sends exactly the ticked scopes plus delete and shows the token once', async () => {
        fetchMock.mockResolvedValue({ ok: true, status: 201, data: { grant: { id: 9, name: 'Script' }, token: 'aaa.bbb.ccc' } });
        mountPage();
        await current.find('input[type="text"], input:not([type])').setValue('Script');
        await box('todo:write').setValue(true);
        await box('delete').setValue(true);
        await current.find('select').setValue('d90');
        await current.find('form').trigger('submit');
        await flushPromises();
        const [url, opts] = fetchMock.mock.calls[0];
        expect(url).toBe('/settings/api-access/tokens');
        expect(opts.body).toMatchObject({ name: 'Script', lifetime: 'd90' });
        expect([...opts.body.scopes].sort()).toEqual(['delete', 'todo:read', 'todo:write']);
        expect(opts.replay).toBe(true);
        expect(body().querySelector('[data-testid="one-time-token"]').textContent).toContain('aaa.bbb.ccc');
        expect(body().textContent).toContain('cannot be shown again');
        buttonIn(body(), 'I have saved it').click();
        await flushPromises();
        expect(body().textContent).not.toContain('aaa.bbb.ccc');
        expect(reload).toHaveBeenCalled();
    });

    it('refuses an empty name or no scope without a request', async () => {
        mountPage();
        await current.find('form').trigger('submit');
        expect(fetchMock).not.toHaveBeenCalled();
        expect(current.text()).toContain('Give the token a name');
    });
});

describe('API access page: token for another member', () => {
    const holder = () => current.findAll('select')[0];

    it('lists members, defaults to the admin and disables members who cannot sign in', () => {
        mountPage({ members: MEMBERS });
        const options = holder().findAll('option');
        expect(options.map((o) => o.text())).toEqual(['Me (Anna)', 'Peter', 'Kid (cannot sign in)']);
        expect(holder().element.value).toBe('1');
        expect(options[2].element.disabled).toBe(true);
        expect(options[1].element.disabled).toBe(false);
    });

    it("shows the chosen member's live level and updates it when the member changes", async () => {
        mountPage({ members: MEMBERS });
        expect(current.find('[data-module="todo"] .tf__level').text()).toBe('Your access: edit');
        await holder().setValue('2');
        expect(current.find('[data-module="todo"] .tf__level').text()).toBe('Access of Peter: view');
        expect(current.find('[data-module="recipes"] .tf__level').text()).toBe('Access of Peter: edit');
        expect(current.find('[data-module="shopping"] .tf__level').text()).toBe('Access of Peter: none');
    });

    it('hints only for ticked scopes: no access and view only', async () => {
        mountPage({ members: MEMBERS });
        await holder().setValue('2');
        expect(current.find('[data-hint="shopping"]').exists()).toBe(false);
        await box('shopping:read').setValue(true);
        expect(current.find('[data-hint="shopping"]').text()).toBe('This member has no access to Shopping: the token will be refused there.');
        await box('todo:write').setValue(true);
        expect(current.find('[data-hint="todo"]').text()).toBe('This member can only view Tasks: writes will be refused.');
        await holder().setValue('1');
        expect(current.find('[data-hint="todo"]').exists()).toBe(false);
    });

    it('sends holder_id and names the holder in the one-time dialog', async () => {
        fetchMock.mockResolvedValue({ ok: true, status: 201, data: { grant: { id: 9, name: 'Script' }, token: 'aaa.bbb.ccc' } });
        mountPage({ members: MEMBERS });
        await holder().setValue('2');
        await current.find('input[type="text"], input:not([type])').setValue('Script');
        await box('todo:read').setValue(true);
        await current.find('form').trigger('submit');
        await flushPromises();
        expect(fetchMock.mock.calls[0][1].body.holder_id).toBe(2);
        expect(body().querySelector('[data-testid="token-for"]').textContent).toBe('Token for Peter');
        expect(body().querySelector('[data-testid="one-time-token"]').textContent).toContain('aaa.bbb.ccc');
    });

    it('does not name a holder when the token is for the admin', async () => {
        fetchMock.mockResolvedValue({ ok: true, status: 201, data: { grant: { id: 9, name: 'Script' }, token: 'aaa.bbb.ccc' } });
        mountPage({ members: MEMBERS });
        await current.find('input[type="text"], input:not([type])').setValue('Script');
        await box('todo:read').setValue(true);
        await current.find('form').trigger('submit');
        await flushPromises();
        expect(fetchMock.mock.calls[0][1].body.holder_id).toBe(1);
        expect(body().querySelector('[data-testid="token-for"]')).toBeNull();
    });

    it('still warns for unlimited and sensitive when the token is for someone else', async () => {
        mountPage({ members: MEMBERS });
        await holder().setValue('2');
        await current.findAll('select')[1].setValue('unlimited');
        await box('health:read').setValue(true);
        expect(current.find('[data-testid="unlimited-warning"]').exists()).toBe(true);
    });

    it('shows holder and creator per token, hides the creator when equal, and a gone creator', () => {
        mountPage({
            members: MEMBERS,
            tokens: [
                { ...TOKENS[0], holder: 'Peter', holderId: 2, createdBy: 'Anna' },
                { ...TOKENS[0], id: 5, holder: 'Anna', holderId: 1, createdBy: 'Anna' },
                { ...TOKENS[0], id: 6, holder: 'Peter', holderId: 2, createdBy: null },
            ],
        });
        const one = current.find('[data-token="1"]');
        expect(one.find('[data-holder]').text()).toBe('For Peter');
        expect(one.find('[data-creator]').text()).toBe('Created by Anna');
        expect(current.find('[data-token="5"] [data-creator]').exists()).toBe(false);
        expect(current.find('[data-token="6"] [data-creator]').text()).toBe('Created by a former member');
        expect(one.findAll('button').map((b) => b.text())).toContain('Revoke');
    });

    it.each(['en', 'sk', 'pl'])('has no axe violations with the member picker in %s', async (locale) => {
        mountPage({ locale, members: MEMBERS });
        await holder().setValue('2');
        await box('shopping:read').setValue(true);
        await expectNoAxeViolations(current.element);
    });
});

describe('API access page: list and switches', () => {
    it('lists tokens with holder, scopes, lifetime and dates, and mutes revoked ones', () => {
        mountPage();
        const first = current.find('[data-token="1"]');
        expect(first.text()).toContain('Home script');
        expect(first.text()).toContain('Anna');
        expect(first.text()).toContain('todo:write');
        expect(first.text()).toContain('90 days');
        expect(first.text()).toContain('never'); // last used and expiry
        expect(first.findAll('button').map((b) => b.text())).toContain('Revoke');
        const old = current.find('[data-token="2"]');
        expect(old.classes()).toContain('is-revoked');
        expect(old.text()).toContain('Revoked');
        expect(old.findAll('button')).toHaveLength(0);
    });

    it('revokes one token after confirmation', async () => {
        fetchMock.mockResolvedValue({ ok: true, status: 200, data: { revoked: 1 } });
        mountPage();
        await current.find('[data-token="1"] button').trigger('click');
        await flushPromises();
        expect(fetchMock).not.toHaveBeenCalled();
        buttonIn(body(), 'Revoke token').click();
        await flushPromises();
        expect(fetchMock).toHaveBeenCalledWith('/settings/api-access/tokens/1', { method: 'DELETE' });
    });

    it('reflects the mode and saves a change after confirmation', async () => {
        fetchMock.mockResolvedValue({ ok: true, status: 200, data: { mode: 'off' } });
        mountPage({ mode: 'sensitive_off' });
        expect(current.find('input[data-mode="sensitive_off"]').element.checked).toBe(true);
        await current.find('input[data-mode="off"]').setValue(true);
        await [...current.findAll('button')].find((b) => b.text() === 'Save').trigger('click');
        await flushPromises();
        expect(fetchMock).not.toHaveBeenCalled();
        buttonIn(body(), 'Change API access').click();
        await flushPromises();
        expect(fetchMock).toHaveBeenCalledWith('/settings/api-access/mode', { method: 'PUT', replay: true, body: { mode: 'off' } });
    });

    it('asks before disconnecting everything', async () => {
        fetchMock.mockResolvedValue({ ok: true, status: 200, data: { revoked: 2 } });
        mountPage();
        await [...current.findAll('button')].find((b) => b.text() === 'Disconnect all').trigger('click');
        await flushPromises();
        expect(fetchMock).not.toHaveBeenCalled();
        buttonIn(body(), 'Revoke all and disconnect').click();
        await flushPromises();
        expect(fetchMock).toHaveBeenCalledWith('/settings/api-access/tokens/revoke-all', { method: 'POST' });
    });
});

describe('API access page: accessibility and languages', () => {
    it.each(['en', 'sk', 'pl'])('has no axe violations in %s', async (locale) => {
        mountPage({ locale });
        await expectNoAxeViolations(current.element);
    });

    it('the token form has no axe violations', async () => {
        installHelp('en');
        current = mount(TokenForm, { props: { catalogue: CATALOGUE, ownLevels: LEVELS }, attachTo: document.body, global: { plugins: [createAppI18n('en', loadMessages('en'))] } });
        await expectNoAxeViolations(current.element);
    });
});
