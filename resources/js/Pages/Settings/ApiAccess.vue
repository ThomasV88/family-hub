<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import SettingsLayout from '../../Layouts/SettingsLayout.vue';
import UiButton from '../../Components/ui/UiButton.vue';
import UiCard from '../../Components/ui/UiCard.vue';
import UiConfirmDialog from '../../Components/ui/UiConfirmDialog.vue';
import UiDialog from '../../Components/ui/UiDialog.vue';
import UiRadio from '../../Components/ui/UiRadio.vue';
import HelpTip from '../../Components/ui/HelpTip.vue';
import { useToast } from '../../Components/ui/useToast.js';
import { securityFetch } from '../../Security/securityFetch.js';
import TokenForm from '../../Settings/ApiAccess/TokenForm.vue';
import TokenList from '../../Settings/ApiAccess/TokenList.vue';

const props = defineProps({
    sections: { type: Array, default: () => [] },
    tokens: { type: Array, default: () => [] },
    scopeCatalogue: { type: Array, default: () => [] },
    members: { type: Array, default: () => [] },
    ownLevels: { type: Object, default: () => ({}) },
    lifetimes: { type: Array, default: () => ['d30', 'd90', 'y1', 'unlimited'] },
    mode: { type: String, default: 'on' },
});

const { t } = useI18n();
const toast = useToast();

// The one-time token lives only here and is dropped when the dialog closes. It is never put in a prop or the URL.
const shown = ref(null); // { name, token }
const copied = ref(false);
const picked = ref(props.mode);
const askMode = ref(false);
const askAll = ref(false);
const busy = ref(false);

const MODES = ['on', 'sensitive_off', 'off'];

function reload() {
    router.reload({ only: ['tokens', 'mode'], preserveScroll: true, preserveState: true });
}

function onCreated(data) {
    shown.value = { name: data.grant?.name ?? '', token: data.token, holder: data.holder && !data.holder.isSelf ? data.holder.name : '' };
    copied.value = false;
    reload();
}

function closeToken() {
    shown.value = null;
    copied.value = false;
}

async function copy() {
    try {
        await navigator.clipboard.writeText(shown.value.token);
        copied.value = true;
    } catch {
        copied.value = false;
    }
}

async function revoke(row) {
    if (!row || busy.value) return;
    busy.value = true;
    const result = await securityFetch(`/settings/api-access/tokens/${row.id}`, { method: 'DELETE' });
    busy.value = false;
    if (result.ok) {
        toast.show(t('settings.api.toast.revoked'));
        reload();
    } else {
        toast.show(t('settings.api.action_error'));
    }
}

async function disconnectAll() {
    busy.value = true;
    const result = await securityFetch('/settings/api-access/tokens/revoke-all', { method: 'POST' });
    busy.value = false;
    if (result.ok) {
        toast.show(t('settings.api.toast.revoked_all', { count: result.data?.revoked ?? 0 }));
        reload();
    } else {
        toast.show(t('settings.api.action_error'));
    }
}

async function saveMode() {
    busy.value = true;
    const result = await securityFetch('/settings/api-access/mode', { method: 'PUT', replay: true, body: { mode: picked.value } });
    busy.value = false;
    if (result.ok) {
        toast.show(t('settings.api.toast.mode_saved'));
        reload();
    } else if (result.error !== 'cancelled') {
        toast.show(t('settings.api.action_error'));
        picked.value = props.mode;
    }
}
</script>

<template>
    <Head :title="t('settings.section.api_access')" />
    <SettingsLayout :sections="sections" current="api_access" title="settings.section.api_access">
        <div class="api">
            <p class="api__intro">{{ t('settings.api.intro') }}</p>

            <UiCard>
                <TokenForm :catalogue="scopeCatalogue" :members="members" :own-levels="ownLevels" :lifetimes="lifetimes" @created="onCreated" />
            </UiCard>

            <UiCard :title="t('settings.api.list_title')">
                <TokenList :tokens="tokens" :busy="busy" @revoke="revoke" />
            </UiCard>

            <UiCard>
                <p class="api__note">{{ t('settings.api.openapi_note') }}</p>
                <div class="api__actions">
                    <a class="api__download" href="/settings/api-access/openapi.json" download data-openapi-link>{{ t('settings.api.openapi_link') }}</a>
                </div>
            </UiCard>

            <UiCard>
                <fieldset class="api__mode">
                    <legend class="api__legend">{{ t('settings.api.mode_title') }} <HelpTip topic="api.kill_switch" /></legend>
                    <p class="api__note">{{ t('settings.api.mode_intro') }}</p>
                    <UiRadio v-for="m in MODES" :key="m" v-model="picked" name="api-mode" :value="m" :data-mode="m">
                        {{ t(`settings.api.mode.${m}`) }}
                        <span class="api__note">{{ t(`settings.api.mode_hint.${m}`) }}</span>
                    </UiRadio>
                    <div class="api__actions">
                        <UiButton variant="primary" :disabled="busy || picked === mode" @click="askMode = true">{{ t('settings.api.mode_save') }}</UiButton>
                    </div>
                </fieldset>
            </UiCard>

            <UiCard>
                <h2 class="api__legend">{{ t('settings.api.disconnect_title') }} <HelpTip topic="api.disconnect_all" /></h2>
                <p class="api__note">{{ t('settings.api.disconnect_intro') }}</p>
                <div class="api__actions">
                    <UiButton variant="danger" :disabled="busy" @click="askAll = true">{{ t('settings.api.disconnect_all') }}</UiButton>
                </div>
            </UiCard>
        </div>

        <UiDialog :open="shown !== null" :title="t('settings.api.token_title')" :dismissable="false">
            <p v-if="shown?.holder" class="api__note" data-testid="token-for">{{ t('settings.api.token_for', { name: shown.holder }) }}</p>
            <p class="api__note">{{ t('settings.api.token_body', { name: shown?.name ?? '' }) }}</p>
            <p class="api__token" data-testid="one-time-token"><code>{{ shown?.token }}</code></p>
            <p class="api__note" role="status">{{ copied ? t('settings.api.token_copied') : '' }}</p>
            <template #footer>
                <UiButton variant="secondary" @click="copy">{{ t('settings.api.token_copy') }}</UiButton>
                <UiButton variant="primary" @click="closeToken">{{ t('settings.api.token_done') }}</UiButton>
            </template>
        </UiDialog>

        <UiConfirmDialog
            v-model:open="askMode"
            :title="t('settings.api.mode_confirm_title')"
            :body="t(`settings.api.mode_confirm.${picked}`)"
            :confirm-label="t('settings.api.mode_confirm_label')"
            :cancel-label="t('settings.api.mode_keep')"
            @confirm="saveMode"
        />
        <UiConfirmDialog
            v-model:open="askAll"
            :title="t('settings.api.disconnect_confirm_title')"
            :body="t('settings.api.disconnect_confirm_body')"
            :confirm-label="t('settings.api.disconnect_confirm')"
            :cancel-label="t('settings.api.disconnect_keep')"
            @confirm="disconnectAll"
        />
    </SettingsLayout>
</template>

<style scoped>
.api { max-width: 720px; display: flex; flex-direction: column; gap: var(--space-4); }
.api__intro, .api__note { margin: 0; font-size: var(--text-sm); color: var(--color-text-muted); }
.api__download { color: var(--color-primary); font-weight: 600; }
.api__mode { margin: 0; padding: 0; border: 0; min-inline-size: 0; display: flex; flex-direction: column; gap: var(--space-3); }
.api__legend { margin: 0; padding: 0; font-size: var(--text-lg); font-weight: 600; display: flex; align-items: center; gap: var(--space-2); }
.api__actions { display: flex; flex-wrap: wrap; gap: var(--space-3); margin-top: var(--space-2); }
.api__token { margin: 0; padding: var(--space-3); border: 1px solid var(--color-border); border-radius: var(--radius-md); background: var(--color-surface-muted, transparent); }
.api__token code { display: block; overflow-wrap: anywhere; word-break: break-all; user-select: all; font-size: var(--text-sm); }
</style>
