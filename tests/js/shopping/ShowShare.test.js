import { describe, it, expect, vi, afterEach, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { createAppI18n } from '../../../resources/js/i18n.js';
import { loadMessages } from '../helpers/mount.js';
import { installHelp } from '../helpers/help.js';
import { resetHelp } from '../../../resources/js/Help/helpStore.js';

let mockProps = {};
const { routerMock } = vi.hoisted(() => ({
    routerMock: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn(), visit: vi.fn(), replace: vi.fn(), reload: vi.fn(), on: vi.fn() },
}));
vi.mock('@inertiajs/vue3', async () => {
    const { h, reactive } = await import('vue');
    return {
        usePage: () => ({ props: mockProps, url: '/shopping/lists/5' }),
        router: routerMock,
        Head: { render: () => null },
        Link: { props: ['href'], render() { return h('a', { href: this.href }, this.$slots.default?.()); } },
        useForm: (data) => reactive({ ...data, processing: false, errors: {}, post: vi.fn(), put: vi.fn(), delete: vi.fn(), transform() { return this; }, clearErrors() {}, reset() {} }),
    };
});

import Show from '../../../resources/js/Pages/Shopping/Show.vue';

const ME = 2;
const UNITS = [{ id: 1, key: 'pcs', names: null }];
const item = (id, extra = {}) => ({ id, name: `Item ${id}`, quantity: '1.00', unitId: 1, note: null, state: 'pending', catalogItemId: null, imageVersion: null, ...extra });
const LIST = {
    id: 5, name: 'Weekly', status: 'locked', store: null, storeName: '', shopper: null,
    creator: { id: ME, name: 'Mira' }, responsible: { id: ME, name: 'Mira' }, responsibleFallback: null,
    remindAt: null, reminderPassed: false, reminderSent: false, lockedAt: '2026-11-17T10:00:00+01:00', doneAt: null, source: null,
};
const ABIL = { editItems: false, lock: false, unlock: true, mark: true, finish: true, copy: true, mail: true, delete: false, share: true };

let current;
function mountPage(props = {}) {
    installHelp('en');
    window.innerWidth = 1024;
    mockProps = { locale: 'en', flash: { status: null, toast: null, data: null }, availableLocales: ['sk', 'pl', 'en'], auth: { user: { id: ME, name: 'Mira', email: 'm@example.test', isAdmin: false }, access: { shopping: 'edit' } }, app: { env: 'local', styleGuide: false } };
    window.matchMedia = (q) => ({ matches: false, media: q, addEventListener() {}, removeEventListener() {}, addListener() {}, removeListener() {} });
    current = mount(Show, {
        props: { list: LIST, items: [item(1), item(2)], abilities: ABIL, members: { contributors: [], viewers: [] }, units: UNITS, stores: [], catalog: [], shareLinks: [], ...props },
        attachTo: document.body,
        global: { plugins: [createAppI18n('en', loadMessages('en'))] },
    });
    return current;
}
const shareButton = () => current.find('[data-testid="share-list"]');

beforeEach(() => { vi.useFakeTimers(); Object.values(routerMock).forEach((f) => f.mockClear()); });
afterEach(() => { vi.useRealTimers(); current?.unmount(); current = null; document.body.innerHTML = ''; resetHelp(); delete document.documentElement.dataset.theme; });

describe('share button', () => {
    it('is shown only with the share ability and has an accessible name', () => {
        mountPage();
        expect(shareButton().exists()).toBe(true);
        expect(shareButton().attributes('aria-label')).toBe('Share this list by link');
        current.unmount();
        mountPage({ abilities: { ...ABIL, share: false } });
        expect(shareButton().exists()).toBe(false);
    });

    it('opens the share dialog', async () => {
        mountPage();
        await shareButton().trigger('click');
        await flushPromises();
        expect(document.body.querySelector('[role="dialog"]').textContent).toContain('Share by link');
    });
});

describe('shopper banner', () => {
    it('says who is shopping on a locked list and who shopped on a done one', () => {
        mountPage({ list: { ...LIST, shopper: { name: 'Babka' } } });
        expect(current.find('[data-testid="shopper-banner"]').text()).toContain('Babka is shopping with a link.');
        current.unmount();
        mountPage({ list: { ...LIST, status: 'done', shopper: { name: 'Babka' } } });
        expect(current.find('[data-testid="shopper-banner"]').text()).toContain('Shopped by Babka with a link.');
        current.unmount();
        mountPage();
        expect(current.find('[data-testid="shopper-banner"]').exists()).toBe(false);
    });
});

describe('live progress', () => {
    it('reloads only the list and items every 10 seconds while locked', () => {
        mountPage();
        vi.advanceTimersByTime(10_000);
        expect(routerMock.reload).toHaveBeenCalledTimes(1);
        const options = routerMock.reload.mock.calls[0][0];
        expect(options.only).toEqual(['list', 'items']);
        expect(options.async).toBe(true);
    });

    it('does not poll an open list', () => {
        mountPage({ list: { ...LIST, status: 'open' }, abilities: { ...ABIL, unlock: false, lock: true, mark: false, finish: false } });
        vi.advanceTimersByTime(60_000);
        expect(routerMock.reload).not.toHaveBeenCalled();
    });

    it('skips a tick while a dialog is open', async () => {
        mountPage();
        await shareButton().trigger('click');
        await flushPromises();
        vi.advanceTimersByTime(30_000);
        expect(routerMock.reload).not.toHaveBeenCalled();
    });

    it('stops for good on 404 and on unmount', async () => {
        mountPage();
        vi.advanceTimersByTime(10_000);
        routerMock.reload.mock.calls[0][0].onHttpException({ status: 404 });
        vi.advanceTimersByTime(60_000);
        expect(routerMock.reload).toHaveBeenCalledTimes(1);
        current.unmount();
        current = null;
    });

    it('clears the timer on unmount', () => {
        mountPage();
        current.unmount();
        current = null;
        vi.advanceTimersByTime(60_000);
        expect(routerMock.reload).not.toHaveBeenCalled();
    });
});
