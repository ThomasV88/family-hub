import { describe, it, expect, vi, afterEach, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { nextTick } from 'vue';
import { expectNoAxeViolations } from '../helpers/axe.js';
import { createAppI18n } from '../../../resources/js/i18n.js';
import { loadMessages } from '../helpers/mount.js';
import { installHelp } from '../helpers/help.js';
import { resetHelp } from '../../../resources/js/Help/helpStore.js';
import { useToast } from '../../../resources/js/Components/ui/useToast.js';

let mockProps = {};
const { forms, routerMock } = vi.hoisted(() => ({ forms: [], routerMock: { delete: vi.fn(), reload: vi.fn(), visit: vi.fn() } }));
vi.mock('@inertiajs/vue3', async () => {
    const { reactive } = await import('vue');
    return {
        router: routerMock,
        usePage: () => ({ props: mockProps }),
        useForm: (data) => {
            const form = reactive({
                ...data,
                processing: false,
                errors: {},
                post: vi.fn(),
                clearErrors() { form.errors = {}; },
                reset() { form.name = ''; },
            });
            forms.push(form);
            return form;
        },
    };
});

import ShareListDialog from '../../../resources/js/Shopping/ShareListDialog.vue';

const LINKS = [
    { id: 1, name: 'Babka', createdAt: '2026-12-01T10:00:00+01:00', lastUsedAt: null, revoked: false },
    { id: 2, name: 'Old Uncle', createdAt: '2026-11-01T10:00:00+01:00', lastUsedAt: '2026-11-02T10:00:00+01:00', revoked: true },
];
let current;
function mountDialog({ locale = 'en', links = LINKS, canCreate = true } = {}) {
    installHelp(locale);
    mockProps = { flash: { data: null } };
    current = mount(ShareListDialog, {
        props: { open: true, list: { id: 7, name: 'Weekly' }, links, canCreate, 'onUpdate:open': () => {} },
        attachTo: document.body,
        global: { plugins: [createAppI18n(locale, loadMessages(locale))] },
    });
    return current;
}
const dialogs = () => [...document.body.querySelectorAll('[role="dialog"]')];
const dialog = () => dialogs()[0];
const create = () => dialog().querySelector('[data-testid="share-create"]');
async function typeName(text) {
    const input = dialog().querySelector('[data-testid="share-name"]');
    input.value = text;
    input.dispatchEvent(new Event('input'));
    await nextTick();
}

beforeEach(() => { forms.length = 0; routerMock.delete.mockClear(); useToast().toasts.splice(0); });
afterEach(() => { current?.unmount(); current = null; document.body.innerHTML = ''; resetHelp(); delete document.documentElement.dataset.theme; });

describe('ShareListDialog', () => {
    it('disables Create while the name is blank and posts to the share-links endpoint', async () => {
        mountDialog();
        expect(create().disabled).toBe(true);
        await typeName('  Babka  ');
        expect(create().disabled).toBe(false);
        dialog().querySelector('form#share-list-form').dispatchEvent(new Event('submit'));
        expect(forms[0].post).toHaveBeenCalledOnce();
        expect(forms[0].post.mock.calls[0][0]).toBe('/shopping/lists/7/share-links');
    });

    it('shows the URL once with a Copy button and the one-time notice naming the person', async () => {
        const writeText = vi.fn().mockResolvedValue();
        Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
        mountDialog();
        await typeName('Babka');
        dialog().querySelector('form#share-list-form').dispatchEvent(new Event('submit'));
        mockProps.flash = { data: { shareLink: { url: 'https://hub.example.test/s/abc', name: 'Babka' } } };
        forms[0].post.mock.calls[0][1].onSuccess();
        await flushPromises();

        expect(dialog().querySelector('[data-testid="share-url"]').value).toBe('https://hub.example.test/s/abc');
        expect(dialog().textContent).toContain('This link for Babka is shown only once.');
        expect(writeText).toHaveBeenCalledWith('https://hub.example.test/s/abc');
        writeText.mockClear();
        dialog().querySelector('[data-testid="share-copy"]').click();
        expect(writeText).toHaveBeenCalledWith('https://hub.example.test/s/abc');
        await flushPromises();
        expect(useToast().toasts.some((x) => x.message === 'Link copied')).toBe(true);
    });

    it('stays silent when the clipboard is not available', async () => {
        Object.defineProperty(navigator, 'clipboard', { value: { writeText: vi.fn().mockRejectedValue(new Error('no')) }, configurable: true });
        mountDialog();
        await typeName('Babka');
        dialog().querySelector('form#share-list-form').dispatchEvent(new Event('submit'));
        mockProps.flash = { data: { shareLink: { url: 'https://hub.example.test/s/abc', name: 'Babka' } } };
        forms[0].post.mock.calls[0][1].onSuccess();
        await flushPromises();
        expect(useToast().toasts).toHaveLength(0);
        expect(dialog().querySelector('[data-testid="share-url"]')).not.toBeNull();
    });

    it('lists the links with their state and offers Revoke only for active ones', () => {
        mountDialog();
        const rows = [...dialog().querySelectorAll('[data-testid="share-link-row"]')];
        expect(rows).toHaveLength(2);
        expect(rows[0].textContent).toContain('Babka');
        expect(rows[0].textContent).toContain('Never used');
        expect(rows[0].textContent).toContain('Active');
        expect(rows[1].textContent).toContain('Revoked');
        expect(rows[1].textContent).toContain('Last used');
        expect(rows[0].querySelector('[data-testid="share-revoke"]')).not.toBeNull();
        expect(rows[1].querySelector('[data-testid="share-revoke"]')).toBeNull();
    });

    it('asks for confirmation before it sends DELETE', async () => {
        mountDialog();
        dialog().querySelector('[data-testid="share-revoke"]').click();
        await flushPromises();
        expect(routerMock.delete).not.toHaveBeenCalled();
        const confirm = dialogs().at(-1);
        expect(confirm.textContent).toContain('Revoke the link for Babka?');
        [...confirm.querySelectorAll('button')].find((b) => b.textContent.trim() === 'Revoke link').click();
        await flushPromises();
        expect(routerMock.delete).toHaveBeenCalledOnce();
        expect(routerMock.delete.mock.calls[0][0]).toBe('/shopping/lists/7/share-links/1');
    });

    it('offers only the link list on a finished list', () => {
        mountDialog({ canCreate: false });
        expect(dialog().querySelector('[data-testid="share-name"]')).toBeNull();
        expect(dialog().querySelector('[data-testid="share-revoke"]')).not.toBeNull();
    });

    it.each(['en', 'sk', 'pl'])('passes the axe check in %s', async (locale) => {
        mountDialog({ locale });
        await expectNoAxeViolations(document.body);
    });
});
