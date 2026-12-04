import { describe, it, expect, vi, afterEach, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { expectNoAxeViolations } from '../helpers/axe.js';
import { loadMessages } from '../helpers/mount.js';
import { installHelp } from '../helpers/help.js';
import { createAppI18n } from '../../../resources/js/i18n.js';

const router = vi.hoisted(() => ({ post: vi.fn(), delete: vi.fn(), visit: vi.fn() }));
vi.mock('@inertiajs/vue3', async () => {
    const { h } = await import('vue');
    return {
        router,
        usePage: () => ({ props: { locale: 'en', flash: {}, auth: { user: { id: 1 } }, availableLocales: ['sk', 'pl', 'en'] } }),
        Head: { render: () => null },
        Link: { props: ['href'], render() { return h('a', { href: this.href }, this.$slots.default?.()); } },
    };
});

import Authorize from '../../../resources/js/Pages/Oauth/Authorize.vue';
import OauthError from '../../../resources/js/Pages/Oauth/Error.vue';
import { canDelete, hasSensitive, initialSelection, needsReauth, scopesToSubmit, toggleScope } from '../../../resources/js/Oauth/consentScopes.js';
import { gate, installStaleGate, resetStaleGate, setHosted, setIdentity } from '../../../resources/js/Security/staleGate.js';

const box = (scope, def, available = true) => ({ scope, default: def, available });
const mod = (key, sensitive, level, rd, wd, ra = true, wa = true) => ({
    key, sensitive, level, read: box(`${key}:read`, rd && ra, ra), write: box(`${key}:write`, wd && wa, wa),
});
const MODULES = [
    mod('todo', false, 'edit', true, true),
    mod('shopping', false, 'edit', true, true),
    mod('recipes', false, 'none', true, true, false, false),
    mod('wishlist', false, 'edit', true, true),
    mod('finance', true, 'view', false, false, true, false),
    mod('health', true, 'edit', false, false),
];
const EXTRAS = { healthDocuments: box('health:documents', false), delete: { scope: 'delete', default: false } };
const PROPS = {
    client: { name: 'Claude', platform: 'claude', redirectHost: 'claude.ai' },
    modules: MODULES,
    extras: EXTRAS,
    authToken: 'tok-1',
    member: { name: 'Anna' },
    approveUrl: '/oauth/authorize',
    denyUrl: '/oauth/authorize',
};

let current;
function mountPage(component = Authorize, props = PROPS, locale = 'en') {
    installHelp(locale);
    current = mount(component, { props, attachTo: document.body, global: { plugins: [createAppI18n(locale, loadMessages(locale))] } });
    return current;
}
afterEach(() => { current?.unmount(); current = null; document.body.innerHTML = ''; vi.clearAllMocks(); resetStaleGate(); });

const scope = (s) => current.find(`input[data-scope="${s}"]`);
const allow = () => current.find('[data-testid=consent-allow]');
const deny = () => current.find('[data-testid=consent-deny]');

describe('consentScopes', () => {
    it('starts from the default flags and never ticks delete or an unavailable box', () => {
        expect(initialSelection(MODULES, EXTRAS).sort()).toEqual(['shopping:read', 'shopping:write', 'todo:read', 'todo:write', 'wishlist:read', 'wishlist:write']);
    });
    it('write implies read, unticking read unticks write', () => {
        expect(toggleScope([], MODULES, 'todo:write', true).sort()).toEqual(['todo:read', 'todo:write']);
        expect(toggleScope(['todo:read', 'todo:write'], MODULES, 'todo:read', false)).toEqual([]);
        expect(toggleScope(['todo:read', 'todo:write'], MODULES, 'todo:write', false)).toEqual(['todo:read']);
    });
    it('delete needs a write, sensitive detection, and the submit list', () => {
        expect(canDelete(['todo:read'], MODULES)).toBe(false);
        expect(canDelete(['todo:read', 'todo:write'], MODULES)).toBe(true);
        expect(hasSensitive(['todo:read'], MODULES, EXTRAS)).toBe(false);
        expect(hasSensitive(['finance:read'], MODULES, EXTRAS)).toBe(true);
        expect(hasSensitive(['health:documents'], MODULES, EXTRAS)).toBe(true);
        expect(needsReauth(['todo:read'], MODULES, EXTRAS, false)).toBe(false);
        expect(needsReauth(['todo:read', 'todo:write'], MODULES, EXTRAS, true)).toBe(true);
        expect(scopesToSubmit(['todo:read', 'recipes:read'], MODULES, EXTRAS, true)).toEqual(['todo:read']);
        expect(scopesToSubmit(['todo:read', 'todo:write'], MODULES, EXTRAS, true)).toEqual(['todo:read', 'todo:write', 'delete']);
    });
});

describe('Authorize', () => {
    it('shows the member, the app from the registry and the redirect host', () => {
        mountPage();
        expect(current.find('h1').text()).toBe('Connect Claude to FamilyHUB?');
        expect(current.find('[data-testid=consent-member]').text()).toBe('Signed in as Anna');
        expect(current.find('[data-testid=consent-host]').text()).toBe('claude.ai');
        expect(current.text()).toContain('Settings > Connected apps');
    });

    it('ticks everyday modules, leaves sensitive, health documents and delete unticked', () => {
        mountPage();
        for (const s of ['todo:read', 'todo:write', 'shopping:read', 'wishlist:write']) expect(scope(s).element.checked, s).toBe(true);
        for (const s of ['finance:read', 'finance:write', 'health:read', 'health:write', 'health:documents', 'delete']) expect(scope(s).element.checked, s).toBe(false);
        const sensitive = current.find('.consent__section--sensitive');
        expect(sensitive.find('[data-scope="finance:read"]').exists()).toBe(true);
        expect(sensitive.find('[data-scope="health:documents"]').exists()).toBe(true);
        expect(current.find('.consent__section--sensitive [data-scope="todo:read"]').exists()).toBe(false);
    });

    it('disables unavailable boxes with the reason', () => {
        mountPage();
        expect(scope('recipes:read').element.disabled).toBe(true);
        expect(scope('recipes:write').element.disabled).toBe(true);
        expect(current.text()).toContain('You have no access to Recipes.');
        expect(scope('finance:write').element.disabled).toBe(true);
        expect(current.text()).toContain('You can only view Finances.');
    });

    it('keeps delete disabled until a write box is ticked, and unticks it when writes go', async () => {
        mountPage();
        await scope('todo:write').setValue(false);
        await scope('shopping:write').setValue(false);
        await scope('wishlist:write').setValue(false);
        expect(scope('delete').element.disabled).toBe(true);
        await scope('todo:write').setValue(true);
        expect(scope('delete').element.disabled).toBe(false);
        await scope('delete').setValue(true);
        await scope('todo:write').setValue(false);
        expect(scope('delete').element.checked).toBe(false);
    });

    it('disables Allow when nothing is ticked', async () => {
        mountPage();
        for (const s of ['todo', 'shopping', 'wishlist']) await scope(`${s}:read`).setValue(false);
        expect(allow().element.disabled).toBe(true);
    });

    it('posts the auth token and the ticked scopes to approveUrl', async () => {
        mountPage();
        await scope('finance:read').setValue(true);
        await current.find('form').trigger('submit');
        expect(router.post).toHaveBeenCalledTimes(1);
        const [url, data] = router.post.mock.calls[0];
        expect(url).toBe('/oauth/authorize');
        expect(data.auth_token).toBe('tok-1');
        expect([...data.scopes].sort()).toEqual(['finance:read', 'shopping:read', 'shopping:write', 'todo:read', 'todo:write', 'wishlist:read', 'wishlist:write']);
    });

    it('sends delete only when ticked', async () => {
        mountPage();
        await scope('delete').setValue(true);
        await current.find('form').trigger('submit');
        expect(router.post.mock.calls[0][1].scopes).toContain('delete');
    });

    it('Deny calls delete on denyUrl with the auth token', async () => {
        mountPage();
        await deny().trigger('click');
        expect(router.delete).toHaveBeenCalledWith('/oauth/authorize', expect.objectContaining({ data: { auth_token: 'tok-1' } }));
        expect(router.post).not.toHaveBeenCalled();
    });

    it('disables both buttons while submitting', async () => {
        mountPage();
        await current.find('form').trigger('submit');
        await flushPromises();
        expect(allow().element.disabled).toBe(true);
        expect(deny().element.disabled).toBe(true);
        router.post.mock.calls[0][2].onFinish();
        await flushPromises();
        expect(deny().element.disabled).toBe(false);
    });

    it('a 423 on approve opens the stale gate dialog instead of failing', async () => {
        // The central gate wraps router.visit; post goes through it, the page needs no code of its own.
        const visit = vi.fn();
        const fake = { visit };
        installStaleGate(fake);
        setHosted(true);
        setIdentity(() => 1);
        router.post.mockImplementation((url, data, options) => fake.visit(url, { ...options, method: 'post', data }));
        mountPage();
        await current.find('form').trigger('submit');
        const options = visit.mock.calls[0][1];
        options.onHttpException({ status: 423, data: { error: 'confirm_required', methods: { password: true } } });
        await flushPromises();
        expect(gate.open).toBe(true);
    });

    it.each(['en', 'sk', 'pl'])('has no axe violations in %s', async (locale) => {
        mountPage(Authorize, PROPS, locale);
        await expectNoAxeViolations(current.element);
    });
});

describe('Oauth/Error', () => {
    it.each([
        ['invalid_client', 'This app is not registered with FamilyHUB.'],
        ['invalid_redirect', 'This app asked to return to an address FamilyHUB does not allow.'],
        ['invalid_request', 'The connection request was incomplete or changed. Start connecting again from the app.'],
        ['api_access_required', 'Your family admin has not enabled AI assistants for your account. Ask them to turn on API access for you in Settings > Members.'],
        ['server_error', 'FamilyHUB could not complete the connection. Try again from the app in a moment.'],
    ])('explains %s', (code, text) => {
        mountPage(OauthError, { code, returnUrl: null });
        expect(current.find('[data-testid=oauth-error-text]').text()).toBe(text);
        expect(current.find('[data-testid=oauth-error-back]').exists()).toBe(false);
        expect(current.find('[data-testid=oauth-error-home]').attributes('href')).toBe('/');
    });

    it('shows the back link only with a returnUrl, with rel noreferrer', () => {
        mountPage(OauthError, { code: 'api_access_required', returnUrl: 'https://claude.ai/cb?error=access_denied&state=x' });
        const back = current.find('[data-testid=oauth-error-back]');
        expect(back.attributes('href')).toBe('https://claude.ai/cb?error=access_denied&state=x');
        expect(back.attributes('rel')).toBe('noreferrer');
    });

    it.each(['en', 'sk', 'pl'])('has no axe violations in %s', async (locale) => {
        mountPage(OauthError, { code: 'api_access_required', returnUrl: 'https://claude.ai/cb' }, locale);
        await expectNoAxeViolations(current.element);
    });
});
