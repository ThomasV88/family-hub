import { describe, it, expect, vi, afterEach, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { expectNoAxeViolations } from '../helpers/axe.js';
import { createAppI18n } from '../../../resources/js/i18n.js';
import { loadMessages } from '../helpers/mount.js';
import { useToast } from '../../../resources/js/Components/ui/useToast.js';

// usePage is deliberately absent from the mock: the public page must not read it (it would throw).
const { routerMock } = vi.hoisted(() => ({
    routerMock: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn(), visit: vi.fn(), reload: vi.fn(), on: vi.fn() },
}));
vi.mock('@inertiajs/vue3', () => ({ router: routerMock, Head: { render: () => null } }));

import Shared from '../../../resources/js/Pages/Shopping/Shared.vue';

const TOKEN = 'A'.repeat(43);
const UNITS = [{ id: 1, key: 'pcs', names: null }];
const item = (id, extra = {}) => ({ id, name: `Item ${id}`, quantity: '1.00', unitId: 1, note: null, state: 'pending', ...extra });
const LIST = { name: 'Weekly', status: 'locked', storeName: 'Tesco', ownerName: 'Mira', forName: 'Babka', isShopper: false, lockedAt: null, doneAt: null };
const LOCKED = { start: false, mark: true, finish: true };
let current;
function mountPage({ locale = 'en', ...props } = {}) {
    window.matchMedia = (q) => ({ matches: false, media: q, addEventListener() {}, removeEventListener() {}, addListener() {}, removeListener() {} });
    current = mount(Shared, {
        props: { list: LIST, items: [item(1), item(2)], units: UNITS, abilities: LOCKED, token: TOKEN, ...props },
        attachTo: document.body,
        global: { plugins: [createAppI18n(locale, loadMessages(locale))] },
    });
    return current;
}
const dialog = () => document.body.querySelector('[role="dialog"]');
const byId = (id) => current.find(`[data-testid="${id}"]`);
const lastPut = () => routerMock.put.mock.calls.at(-1);

beforeEach(() => { vi.useFakeTimers(); Object.values(routerMock).forEach((f) => f.mockClear()); useToast().toasts.splice(0); });
afterEach(() => { vi.useRealTimers(); current?.unmount(); current = null; document.body.innerHTML = ''; delete document.documentElement.dataset.theme; });

describe('public shopping page', () => {
    it('shows the list, the owner and the name the link is for, without app navigation', () => {
        mountPage();
        expect(current.find('h1').text()).toBe('Weekly');
        expect(byId('shared-meta').text()).toContain('Shared by Mira');
        expect(byId('shared-meta').text()).toContain('For Babka');
        expect(current.findAll('[data-testid="item-row"]')).toHaveLength(2);
        expect(current.find('nav').exists()).toBe(false);
        // No link to anything but the page itself, and no language switcher.
        expect(current.findAll('a').map((a) => a.attributes('href')).filter((h) => h && !h.startsWith('#'))).toEqual([]);
        expect(current.find('select').exists()).toBe(false);
    });

    it('offers Start on an open list and sends PUT after a confirmation', async () => {
        mountPage({ list: { ...LIST, status: 'open' }, abilities: { start: true, mark: false, finish: false } });
        expect(current.findAll('[data-testid="mark-buttons"]')).toHaveLength(0);
        await byId('shared-start').trigger('click');
        await flushPromises();
        expect(routerMock.put).not.toHaveBeenCalled();
        dialog().querySelector('[data-testid="shared-start-confirm"]').click();
        expect(lastPut()[0]).toBe(`/s/${TOKEN}/lock`);
    });

    it('marks an item through the token URL with an absolute state', async () => {
        mountPage();
        await current.findAll('[data-testid="item-row"]')[0].find('[data-testid="mark-bought"]').trigger('click');
        expect(lastPut()[0]).toBe(`/s/${TOKEN}/items/1/state`);
        expect(lastPut()[1]).toEqual({ state: 'bought' });
    });

    it('disables Finish while items are pending and finishes after a confirmation', async () => {
        mountPage();
        expect(byId('shared-finish').attributes('disabled')).toBeDefined();
        current.unmount();
        mountPage({ items: [item(1, { state: 'bought' }), item(2, { state: 'unavailable' })] });
        expect(byId('shared-finish').attributes('disabled')).toBeUndefined();
        await byId('shared-finish').trigger('click');
        await flushPromises();
        expect(dialog().textContent).toContain('Items marked Unavailable stay on the list');
        dialog().querySelector('[data-testid="shared-finish-confirm"]').click();
        await flushPromises();
        expect(routerMock.post.mock.calls[0][0]).toBe(`/s/${TOKEN}/finish`);
    });

    it('shows a finished banner and no controls on a done list', () => {
        mountPage({ list: { ...LIST, status: 'done' }, abilities: { start: false, mark: false, finish: false } });
        expect(byId('shared-finished').exists()).toBe(true);
        expect(current.findAll('[data-testid="mark-buttons"]')).toHaveLength(0);
        expect(byId('shared-finish').exists()).toBe(false);
    });

    it('shows a message when a failed mark comes back (toast region mounted on the public page)', async () => {
        mountPage();
        await current.findAll('[data-testid="item-row"]')[0].find('[data-testid="mark-bought"]').trigger('click');
        lastPut()[2].onHttpException({ status: 429 });
        lastPut()[2].onFinish();
        await flushPromises();
        expect(document.body.textContent).toContain('Too many requests');
        expect(useToast().toasts.length).toBeGreaterThan(0);
    });

    it('switches to the invalid-link state on a 404 and stops polling', async () => {
        mountPage();
        vi.advanceTimersByTime(10_000);
        expect(routerMock.reload).toHaveBeenCalledTimes(1);
        const options = routerMock.reload.mock.calls[0][0];
        expect(options.only).toEqual(['list', 'items']);
        expect(options.async).toBe(true);
        options.onHttpException({ status: 404 });
        await flushPromises();
        expect(byId('shared-gone').text()).toContain('This link is no longer valid');
        vi.advanceTimersByTime(60_000);
        expect(routerMock.reload).toHaveBeenCalledTimes(1);
    });

    it('stops polling for good after a 429', async () => {
        mountPage();
        vi.advanceTimersByTime(10_000);
        routerMock.reload.mock.calls[0][0].onHttpException({ status: 429 });
        await flushPromises();
        vi.advanceTimersByTime(60_000);
        expect(routerMock.reload).toHaveBeenCalledTimes(1);
        expect(byId('shared-page').exists()).toBe(true);
    });

    it('does not poll a finished list and skips a tick while a mark is running', async () => {
        mountPage({ list: { ...LIST, status: 'done' }, abilities: { start: false, mark: false, finish: false } });
        vi.advanceTimersByTime(30_000);
        expect(routerMock.reload).not.toHaveBeenCalled();
        current.unmount();

        mountPage();
        await current.findAll('[data-testid="item-row"]')[0].find('[data-testid="mark-bought"]').trigger('click');
        vi.advanceTimersByTime(10_000);
        expect(routerMock.reload).not.toHaveBeenCalled();
        lastPut()[2].onFinish();
        vi.advanceTimersByTime(10_000);
        expect(routerMock.reload).toHaveBeenCalledTimes(1);
    });

    it.each(['en', 'sk', 'pl'])('passes the axe check in %s', async (locale) => {
        vi.useRealTimers(); // axe needs real timers
        mountPage({ locale });
        await expectNoAxeViolations(document.body);
    });
});
