<script setup>
import { computed, ref, watch } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { Copy } from '@lucide/vue';
import UiAlert from '../Components/ui/UiAlert.vue';
import UiButton from '../Components/ui/UiButton.vue';
import UiConfirmDialog from '../Components/ui/UiConfirmDialog.vue';
import UiDialog from '../Components/ui/UiDialog.vue';
import UiField from '../Components/ui/UiField.vue';
import UiInput from '../Components/ui/UiInput.vue';
import UiTag from '../Components/ui/UiTag.vue';
import { useToast } from '../Components/ui/useToast.js';
import { httpHandlers } from './failure.js';
import { formatListDate } from './listStatus.js';

// Share a list by a public link. The owner types the name of the person, gets a /s/{token} URL once (the server keeps only a hash,
// so it cannot be shown again) and can see and revoke every link of the list. list: { id, name }; links: the `shareLinks` prop of
// Shopping/Show ({ id, name, createdAt, lastUsedAt, revoked }).
const props = defineProps({
    open: { type: Boolean, default: false },
    list: { type: Object, default: null },
    links: { type: Array, default: () => [] },
    // False on a finished list: only the revoke part is offered.
    canCreate: { type: Boolean, default: true },
});
const emit = defineEmits(['update:open']);
const { t, locale } = useI18n();
const toast = useToast();

const form = useForm({ name: '' });
const result = ref(null);
const input = ref(null);
const failed = ref('');
const revokeTarget = ref(null);
const revokeOpen = ref(false);
const initialFocus = () => (result.value ? null : (input.value?.$el?.querySelector?.('input') ?? null));
const nameError = computed(() => (form.errors?.name ? t(form.errors.name) : ''));
const blank = computed(() => form.name.trim() === '');

watch(() => props.open, (open) => {
    // Closing forgets the URL, so a later open starts at the form again.
    if (!open) return;
    result.value = null;
    failed.value = '';
    form.reset();
    form.clearErrors();
});

async function copy(url) {
    try {
        await navigator.clipboard.writeText(url);
        toast.show(t('shopping.share.copied'));
    } catch {
        // Clipboard unavailable: the field is selectable so the link can still be copied by hand.
    }
}

function submit() {
    if (blank.value || form.processing || !props.list) return;
    failed.value = '';
    form.post(`/shopping/lists/${props.list.id}/share-links`, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            const link = usePage().props.flash?.data?.shareLink;
            if (link) {
                result.value = link;
                copy(link.url);
            }
        },
        ...httpHandlers((key) => { failed.value = t(key === 'shopping.error.save_failed' ? 'shopping.share.failed' : key); }),
    });
}

function askRevoke(link) {
    revokeTarget.value = link;
    revokeOpen.value = true;
}

function revoke() {
    const link = revokeTarget.value;
    if (!link || !props.list) return;
    router.delete(`/shopping/lists/${props.list.id}/share-links/${link.id}`, {
        preserveScroll: true,
        preserveState: true,
        ...httpHandlers((key) => { failed.value = t(key === 'shopping.error.save_failed' ? 'shopping.share.failed' : key); }),
    });
}

const when = (iso) => formatListDate(iso, locale.value, { time: true });
</script>

<template>
    <UiDialog :open="open" :title="t('shopping.share.title')" :initial-focus="initialFocus" @update:open="emit('update:open', $event)">
        <div class="share">
            <div aria-live="polite">
                <UiAlert v-if="failed" variant="danger" data-testid="share-error">{{ failed }}</UiAlert>
            </div>

            <div v-if="result && canCreate" class="share__result" data-testid="share-result">
                <UiAlert variant="warning" live>{{ t('shopping.share.once', { name: result.name }) }}</UiAlert>
                <UiField :label="t('shopping.share.link_label')">
                    <UiInput :model-value="result.url" readonly data-testid="share-url" @focus="$event.target.select?.()" />
                </UiField>
                <UiButton variant="secondary" :icon="Copy" data-testid="share-copy" @click="copy(result.url)">{{ t('shopping.share.copy') }}</UiButton>
            </div>
            <form v-else-if="canCreate" id="share-list-form" class="share__form" novalidate @submit.prevent="submit">
                <UiField :label="t('shopping.share.name_label')" :hint="t('shopping.share.name_hint')" :error="nameError" help="shopping.share" required>
                    <UiInput ref="input" v-model="form.name" maxlength="60" autocomplete="off" data-testid="share-name" />
                </UiField>
            </form>

            <section class="share__links" :aria-label="t('shopping.share.links_heading')">
                <h3 class="share__heading">{{ t('shopping.share.links_heading') }}</h3>
                <p v-if="links.length === 0" class="share__none" data-testid="share-none">{{ t('shopping.share.none') }}</p>
                <ul v-else class="share__list">
                    <li v-for="link in links" :key="link.id" class="share__row" data-testid="share-link-row">
                        <div class="share__info">
                            <span class="share__name">{{ link.name }}</span>
                            <span class="share__meta">{{ t('shopping.share.created', { date: when(link.createdAt) }) }} · {{ link.lastUsedAt ? t('shopping.share.last_used', { date: when(link.lastUsedAt) }) : t('shopping.share.never') }}</span>
                        </div>
                        <UiTag :variant="link.revoked ? 'neutral' : 'success'">{{ link.revoked ? t('shopping.share.revoked') : t('shopping.share.active') }}</UiTag>
                        <UiButton v-if="!link.revoked" variant="secondary" size="sm" :aria-label="t('shopping.share.revoke_label', { name: link.name })" data-testid="share-revoke" @click="askRevoke(link)">{{ t('shopping.share.revoke') }}</UiButton>
                    </li>
                </ul>
            </section>
        </div>
        <template #footer>
            <template v-if="result || !canCreate">
                <UiButton variant="primary" data-testid="share-done" @click="emit('update:open', false)">{{ t('shopping.share.done') }}</UiButton>
            </template>
            <template v-else>
                <UiButton variant="ghost" @click="emit('update:open', false)">{{ t('shopping.share.done') }}</UiButton>
                <UiButton type="submit" form="share-list-form" variant="primary" :loading="form.processing" :disabled="blank || form.processing" data-testid="share-create">{{ t('shopping.share.create') }}</UiButton>
            </template>
        </template>
    </UiDialog>
    <UiConfirmDialog
        v-model:open="revokeOpen"
        :title="t('shopping.share.revoke_title', { name: revokeTarget?.name ?? '' })"
        :body="t('shopping.share.revoke_body')"
        :confirm-label="t('shopping.share.revoke_confirm')"
        :cancel-label="t('shopping.share.revoke_cancel')"
        @confirm="revoke"
    />
</template>

<style scoped>
.share { display: flex; flex-direction: column; gap: var(--space-4); }
.share__form, .share__result { display: flex; flex-direction: column; gap: var(--space-3); }
.share__result :deep(.ui-button) { align-self: flex-start; }
.share__heading { margin: 0; font-size: var(--text-base); font-weight: 600; }
.share__links { display: flex; flex-direction: column; gap: var(--space-2); }
.share__none { margin: 0; font-size: var(--text-sm); color: var(--color-text-muted); }
.share__list { display: flex; flex-direction: column; margin: 0; padding: 0; list-style: none; }
.share__row { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); padding-block: var(--space-2); }
.share__row + .share__row { border-block-start: 1px solid var(--color-border); }
.share__info { display: flex; flex: 1 1 200px; flex-direction: column; min-width: 0; }
.share__name { font-weight: 600; overflow-wrap: anywhere; }
.share__meta { font-size: var(--text-sm); color: var(--color-text-muted); }
</style>
