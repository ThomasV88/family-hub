<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { CircleCheck, Link2Off, ListPlus } from '@lucide/vue';
import PublicLayout from '../../Layouts/PublicLayout.vue';
import UiAlert from '../../Components/ui/UiAlert.vue';
import UiButton from '../../Components/ui/UiButton.vue';
import UiDialog from '../../Components/ui/UiDialog.vue';
import UiEmptyState from '../../Components/ui/UiEmptyState.vue';
import UiList from '../../Components/ui/UiList.vue';
import { useToast } from '../../Components/ui/useToast.js';
import ShoppingItemRow from '../../Shopping/ShoppingItemRow.vue';
import ShoppingProgress from '../../Shopping/ShoppingProgress.vue';
import { failureKey } from '../../Shopping/failure.js';
import { useListPolling } from '../../Shopping/useListPolling.js';
import { useMarkQueue } from '../../Shopping/useMarkQueue.js';

// The public shopping page, opened with a secret link and no sign-in. It shows this one list and lets the link holder start the
// shopping, mark items Bought or Unavailable (tap again to undo) and finish. It never reads the signed-in user, the help texts or
// any other shared prop: the server sends none to this page. A 404 (the link was revoked) ends the page and the polling at once.
const props = defineProps({
    list: { type: Object, required: true },
    items: { type: Array, default: () => [] },
    units: { type: Array, default: () => [] },
    abilities: { type: Object, default: () => ({}) },
    token: { type: String, required: true },
    // Seconds between refreshes of the list while the shopping is not finished.
    pollSeconds: { type: Number, default: 10 },
});
const { t } = useI18n();
const toast = useToast();

const base = computed(() => `/s/${props.token}`);
const gone = ref(false);
const startOpen = ref(false);
const finishOpen = ref(false);
const busy = ref(false);

const open = computed(() => props.list.status === 'open');
const locked = computed(() => props.list.status === 'locked');
const done = computed(() => props.list.status === 'done');
const unitById = computed(() => Object.fromEntries(props.units.map((u) => [u.id, u])));

// A failed request: 404 means the link is gone for good; everything else is a toast, and the page is reloaded once for the
// refusals that mean "the list changed" (never for 429: more requests would only make it worse).
function failed(response) {
    if (response?.status === 404) {
        gone.value = true;

        return;
    }
    toast.show(t(failureKey(response, 'shopping.shared.failed')));
    if ([403, 409].includes(response?.status)) reloadOnce();
}

function reloadOnce() {
    router.reload({
        only: ['list', 'items', 'abilities'],
        preserveScroll: true,
        preserveState: true,
        async: true,
        onHttpException: (response) => { if (response?.status === 404) gone.value = true; return false; },
        onNetworkError: () => {},
    });
}

const marks = useMarkQueue({ url: (itemId) => `${base.value}/items/${itemId}/state`, onFail: (itemId, response) => failed(response) });
const shownItems = computed(() => props.items
    // No picture: the public page never asks for an image route (those are for signed-in members).
    .map((i) => ({ ...i, catalogItemId: null, imageVersion: null, state: marks.overrides[i.id] ?? i.state })));
const count = (state) => shownItems.value.filter((i) => i.state === state).length;
const bought = computed(() => count('bought'));
const unavailable = computed(() => count('unavailable'));
const left = computed(() => count('pending'));
const markable = computed(() => locked.value && props.abilities.mark === true);
const canFinish = computed(() => locked.value && props.abilities.finish === true && shownItems.value.length > 0);
const allDone = computed(() => markable.value && shownItems.value.length > 0 && left.value === 0);

function mark(item, target) {
    marks.mark(item.id, target);
}

useListPolling({
    active: computed(() => !done.value && !gone.value),
    skip: () => marks.busy.value || busy.value || startOpen.value || finishOpen.value,
    seconds: props.pollSeconds,
    // Any 4xx ends the polling for good: a revoked link held open on several phones behind one address must not hammer the server.
    stopOn: (status) => status >= 400 && status < 500,
    onStop: (response) => { if (response?.status === 404) gone.value = true; },
});

function send(method, url, close) {
    if (busy.value) return;
    busy.value = true;
    router[method](url, {}, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => close(),
        onHttpException: (response) => { close(); failed(response); return false; },
        onNetworkError: () => { close(); toast.show(t('shopping.shared.failed')); },
        onFinish: () => { busy.value = false; },
    });
}

function start() {
    send('put', `${base.value}/lock`, () => { startOpen.value = false; });
}

async function finish() {
    // Every mark is sent first, so Finish never races one.
    await marks.drained();
    send('post', `${base.value}/finish`, () => { finishOpen.value = false; });
}
</script>

<template>
    <Head :title="list.name" />
    <PublicLayout :title="list.name">
        <div v-if="gone" data-testid="shared-gone">
            <UiEmptyState :heading-level="2" :icon="Link2Off" :title="t('shopping.shared.gone_title')" :body="t('shopping.shared.gone_body')" />
        </div>
        <div v-else :class="['shared', { 'shared--bar': canFinish }]" data-testid="shared-page">
            <p class="shared__meta" data-testid="shared-meta">
                <span v-if="list.ownerName">{{ t('shopping.shared.shared_by', { name: list.ownerName }) }}</span>
                <span>{{ t('shopping.shared.for_name', { name: list.forName }) }}</span>
                <span v-if="list.storeName">{{ t('shopping.detail.store', { name: list.storeName }) }}</span>
            </p>

            <UiAlert v-if="done" variant="success" data-testid="shared-finished">{{ t('shopping.shared.finished') }}</UiAlert>
            <UiAlert v-else-if="open" variant="info" data-testid="shared-open-note">{{ t('shopping.shared.open_note') }}</UiAlert>
            <UiAlert v-else variant="info" data-testid="shared-locked-note">{{ t('shopping.shared.locked_note') }}</UiAlert>

            <div v-if="abilities.start">
                <UiButton variant="primary" data-testid="shared-start" @click="startOpen = true">{{ t('shopping.shared.start') }}</UiButton>
            </div>

            <ShoppingProgress v-if="locked || done" :bought="bought" :unavailable="unavailable" :left="left" />
            <p v-if="markable" class="visually-hidden" role="status" aria-live="polite">{{ allDone ? t('shopping.progress.all_done') : '' }}</p>

            <UiEmptyState v-if="items.length === 0" :heading-level="2" :icon="ListPlus" :title="t('shopping.shared.empty')" />
            <UiList v-else :aria-label="t('shopping.detail.items_label')">
                <ShoppingItemRow
                    v-for="item in shownItems"
                    :key="item.id"
                    :item="item"
                    :unit="unitById[item.unitId] ?? null"
                    :markable="markable"
                    :busy="Boolean(marks.pending[item.id])"
                    @mark="mark"
                />
            </UiList>

            <div v-if="canFinish" class="shared__bar" data-testid="shared-bar">
                <p v-if="left > 0" class="shared__bar-text" role="status">{{ t('shopping.progress.left', { n: left }, left) }} · {{ t('shopping.shared.pending_hint') }}</p>
                <UiButton variant="primary" :icon="CircleCheck" :disabled="left > 0" data-testid="shared-finish" @click="finishOpen = true">{{ t('shopping.finish.button') }}</UiButton>
            </div>
        </div>

        <UiDialog :open="startOpen" :title="t('shopping.shared.start_title')" :dismissable="!busy" @update:open="(v) => { if (!v) startOpen = false; }">
            <p class="shared__dialog-body">{{ t('shopping.shared.start_body') }}</p>
            <template #footer>
                <UiButton variant="secondary" :disabled="busy" @click="startOpen = false">{{ t('shopping.shared.cancel') }}</UiButton>
                <UiButton variant="primary" :loading="busy" :disabled="busy" data-testid="shared-start-confirm" @click="start">{{ t('shopping.shared.start_confirm') }}</UiButton>
            </template>
        </UiDialog>
        <UiDialog :open="finishOpen" :title="t('shopping.shared.finish_title')" :dismissable="!busy" @update:open="(v) => { if (!v) finishOpen = false; }">
            <p class="shared__dialog-body">{{ t('shopping.shared.finish_body') }}</p>
            <template #footer>
                <UiButton variant="secondary" :disabled="busy" @click="finishOpen = false">{{ t('shopping.shared.cancel') }}</UiButton>
                <UiButton variant="primary" :loading="busy" :disabled="busy" data-testid="shared-finish-confirm" @click="finish">{{ t('shopping.shared.finish_confirm') }}</UiButton>
            </template>
        </UiDialog>
    </PublicLayout>
</template>

<style scoped>
.shared { display: flex; flex-direction: column; gap: var(--space-4); }
.shared__meta { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--text-sm); color: var(--color-text-muted); }
.shared__dialog-body { margin: 0; font-size: var(--text-base); }
.shared__bar {
    position: sticky; inset-block-end: 0; z-index: 20;
    display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4);
    padding: var(--space-3) var(--space-4); padding-block-end: calc(var(--space-3) + env(safe-area-inset-bottom));
    background: var(--color-surface); border-block-start: 1px solid var(--color-border);
}
.shared__bar-text { flex: 1 1 200px; margin: 0; font-weight: 600; }
@media (max-width: 639px) { .shared__bar :deep(.ui-button) { width: 100%; } }
</style>
