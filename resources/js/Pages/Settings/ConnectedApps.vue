<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { Plug } from '@lucide/vue';
import SettingsLayout from '../../Layouts/SettingsLayout.vue';
import UiButton from '../../Components/ui/UiButton.vue';
import UiCard from '../../Components/ui/UiCard.vue';
import UiConfirmDialog from '../../Components/ui/UiConfirmDialog.vue';
import UiEmptyState from '../../Components/ui/UiEmptyState.vue';
import HelpTip from '../../Components/ui/HelpTip.vue';
import { useToast } from '../../Components/ui/useToast.js';
import { securityFetch } from '../../Security/securityFetch.js';
import AppList from '../../Settings/ConnectedApps/AppList.vue';

// Settings > Connected apps (plan 18-12). Reachable by URL only until plan 18-13 adds the Settings entry and the manual topic.
const props = defineProps({
    sections: { type: Array, default: () => [] },
    apps: { type: Array, default: () => [] },
    isAdmin: { type: Boolean, default: false },
});

const { t } = useI18n();
const toast = useToast();
const busy = ref(false);
const askAll = ref(false);

const active = computed(() => props.apps.filter((a) => !a.revokedAt));
const revoked = computed(() => props.apps.filter((a) => a.revokedAt));

function reload() {
    router.reload({ only: ['apps'], preserveScroll: true, preserveState: true });
}

async function disconnect(row) {
    if (!row || busy.value) return;
    busy.value = true;
    const result = await securityFetch(`/settings/connected-apps/${row.id}`, { method: 'DELETE' });
    busy.value = false;
    if (result.ok) {
        toast.show(t('settings.connected_apps.toast.disconnected'));
        reload();
    } else {
        toast.show(t('settings.connected_apps.action_error'));
    }
}

async function disconnectAll() {
    busy.value = true;
    const result = await securityFetch('/settings/connected-apps/revoke-all', { method: 'POST' });
    busy.value = false;
    if (result.ok) {
        toast.show(t('settings.connected_apps.toast.disconnected_all', { count: result.data?.revoked ?? 0 }));
        reload();
    } else {
        toast.show(t('settings.connected_apps.action_error'));
    }
}
</script>

<template>
    <Head :title="t('settings.section.connected_apps')" />
    <SettingsLayout :sections="sections" current="connected_apps" title="settings.section.connected_apps">
        <div class="ca">
            <p class="ca__intro">{{ isAdmin ? t('settings.connected_apps.intro_admin') : t('settings.connected_apps.intro') }} <HelpTip topic="connected_apps.list" /></p>

            <UiCard v-if="!apps.length">
                <UiEmptyState :heading-level="2" :icon="Plug" :title="t('settings.connected_apps.empty_heading')" :body="t('settings.connected_apps.empty_body')" />
            </UiCard>

            <UiCard v-if="active.length" :title="t('settings.connected_apps.active_title')">
                <AppList :apps="active" :busy="busy" :show-holder="isAdmin" :label="t('settings.connected_apps.list_label')" @disconnect="disconnect" />
            </UiCard>

            <UiCard v-if="revoked.length" :title="t('settings.connected_apps.revoked_title')">
                <AppList :apps="revoked" :busy="busy" :show-holder="isAdmin" :label="t('settings.connected_apps.revoked_list_label')" />
            </UiCard>

            <UiCard v-if="isAdmin">
                <h2 class="ca__legend">{{ t('settings.connected_apps.disconnect_all_title') }} <HelpTip topic="connected_apps.disconnect_all" /></h2>
                <p class="ca__note">{{ t('settings.connected_apps.disconnect_all_intro') }}</p>
                <div class="ca__actions">
                    <UiButton variant="danger" :disabled="busy" @click="askAll = true">{{ t('settings.connected_apps.disconnect_all') }}</UiButton>
                </div>
            </UiCard>
        </div>

        <UiConfirmDialog
            v-model:open="askAll"
            :title="t('settings.connected_apps.disconnect_all_title')"
            :body="t('settings.connected_apps.disconnect_all_body')"
            :confirm-label="t('settings.connected_apps.disconnect_all_confirm')"
            :cancel-label="t('settings.connected_apps.disconnect_all_keep')"
            @confirm="disconnectAll"
        />
    </SettingsLayout>
</template>

<style scoped>
.ca { max-width: 720px; display: flex; flex-direction: column; gap: var(--space-4); }
.ca__intro, .ca__note { margin: 0; font-size: var(--text-sm); color: var(--color-text-muted); }
.ca__legend { margin: 0; padding: 0; font-size: var(--text-lg); font-weight: 600; display: flex; align-items: center; gap: var(--space-2); }
.ca__actions { display: flex; flex-wrap: wrap; gap: var(--space-3); margin-top: var(--space-2); }
</style>
