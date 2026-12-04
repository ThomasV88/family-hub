<script setup>
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import UiButton from '../../Components/ui/UiButton.vue';
import UiConfirmDialog from '../../Components/ui/UiConfirmDialog.vue';
import UiTag from '../../Components/ui/UiTag.vue';

// One list of connected assistants. Rows come from the server as plain arrays:
// { id, name, platform, redirectHost, modules: [{ key, sensitive, read, write }], healthDocuments, delete, createdAt, lastUsedAt, revokedAt, holder?: { id, name } }
defineProps({
    apps: { type: Array, default: () => [] },
    label: { type: String, required: true },
    busy: { type: Boolean, default: false },
    showHolder: { type: Boolean, default: false },
});
const emit = defineEmits(['disconnect']);

const { t, te, locale } = useI18n();
const asking = ref(null);

const date = (iso) => (iso ? new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium' }).format(new Date(iso)) : '');
const platform = (row) => t(te(`settings.connected_apps.platform.${row.platform}`) ? `settings.connected_apps.platform.${row.platform}` : 'settings.connected_apps.platform.other');
const chip = (m) => {
    const module = t(`settings.api.module.${m.key}`);
    const access = t(m.write ? 'settings.connected_apps.access_write' : 'settings.connected_apps.access_read');
    return t(m.sensitive ? 'settings.connected_apps.chip_sensitive' : 'settings.connected_apps.chip', { module, access });
};
</script>

<template>
    <div class="al">
        <ul class="al__list" :aria-label="label">
            <li v-for="row in apps" :key="row.id" class="al__item" :class="{ 'is-revoked': row.revokedAt }" :data-app="row.id">
                <div class="al__head">
                    <h3 class="al__name">{{ row.name }} <span class="al__platform">{{ platform(row) }}</span></h3>
                    <UiTag v-if="row.revokedAt" variant="neutral">{{ t('settings.connected_apps.revoked_on', { date: date(row.revokedAt) }) }}</UiTag>
                    <UiButton
                        v-else
                        variant="secondary"
                        size="sm"
                        :disabled="busy"
                        :aria-label="t('settings.connected_apps.disconnect_aria', { name: row.name })"
                        @click="asking = row"
                    >{{ t('settings.connected_apps.disconnect') }}</UiButton>
                </div>
                <p v-if="showHolder && row.holder" class="al__line" data-holder>{{ t('settings.connected_apps.holder', { name: row.holder.name ?? '' }) }}</p>
                <p v-if="row.redirectHost" class="al__line al__line--muted">{{ t('settings.connected_apps.returns_to', { host: row.redirectHost }) }}</p>
                <ul class="al__chips" :aria-label="t('settings.connected_apps.scopes_label')">
                    <li v-for="m in row.modules" :key="m.key" :data-module="m.key">
                        <UiTag :variant="m.sensitive ? 'warn' : 'neutral'">{{ chip(m) }}</UiTag>
                    </li>
                    <li v-if="row.healthDocuments" data-extra="documents"><UiTag variant="warn">{{ t('settings.connected_apps.health_documents') }}</UiTag></li>
                    <li v-if="row.delete" data-extra="delete"><UiTag variant="danger">{{ t('settings.connected_apps.can_delete') }}</UiTag></li>
                </ul>
                <dl class="al__meta">
                    <div><dt>{{ t('settings.connected_apps.connected') }}</dt><dd>{{ date(row.createdAt) }}</dd></div>
                    <div><dt>{{ t('settings.connected_apps.last_used') }}</dt><dd>{{ row.lastUsedAt ? date(row.lastUsedAt) : t('settings.connected_apps.never') }}</dd></div>
                </dl>
            </li>
        </ul>

        <UiConfirmDialog
            :open="asking !== null"
            :title="t('settings.connected_apps.confirm_title')"
            :body="t('settings.connected_apps.confirm_body', { name: asking?.name ?? '' })"
            :confirm-label="t('settings.connected_apps.confirm')"
            :cancel-label="t('settings.connected_apps.keep')"
            @update:open="(v) => { if (!v) asking = null; }"
            @confirm="emit('disconnect', asking)"
        />
    </div>
</template>

<style scoped>
.al__list { margin: 0; padding: 0; list-style: none; }
.al__item { padding-block: var(--space-4); border-top: 1px solid var(--color-border); display: flex; flex-direction: column; gap: var(--space-2); }
.al__item.is-revoked { color: var(--color-text-muted); }
.al__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.al__name { margin: 0; font-size: var(--text-base); flex: 1 1 10rem; overflow-wrap: anywhere; }
.al__platform { font-weight: 400; font-size: var(--text-sm); color: var(--color-text-muted); }
.al__line { margin: 0; font-size: var(--text-sm); overflow-wrap: anywhere; }
.al__line--muted { color: var(--color-text-muted); }
.al__chips { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.al__meta { display: grid; grid-template-columns: repeat(auto-fit, minmax(9rem, 1fr)); gap: var(--space-2) var(--space-4); margin: 0; font-size: var(--text-sm); }
.al__meta dt { color: var(--color-text-muted); }
.al__meta dd { margin: 0; }
</style>
