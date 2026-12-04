<script setup>
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import UiButton from '../../Components/ui/UiButton.vue';
import UiConfirmDialog from '../../Components/ui/UiConfirmDialog.vue';
import UiEmptyState from '../../Components/ui/UiEmptyState.vue';
import UiTag from '../../Components/ui/UiTag.vue';
import { KeyRound } from '@lucide/vue';

defineProps({
    // [{ id, holder, holderId, createdBy, name, scopes, lifetime, created_at, last_used_at, expires_at, revoked_at }]
    tokens: { type: Array, default: () => [] },
    busy: { type: Boolean, default: false },
});
const emit = defineEmits(['revoke']);

const { t, locale } = useI18n();
const asking = ref(null);

const date = (iso) => (iso ? new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium' }).format(new Date(iso)) : '');
// Hidden when the creator is the holder; "former member" when the creator account is gone.
const creatorLine = (row) => {
    if (row.createdBy == null) return t('settings.api.list_creator_gone');
    return row.createdBy === row.holder ? '' : t('settings.api.list_created_by', { name: row.createdBy });
};
const expired = (row) => !row.revoked_at && row.expires_at && new Date(row.expires_at).getTime() <= Date.now();
</script>

<template>
    <div class="tl">
        <UiEmptyState v-if="!tokens.length" :heading-level="3" :icon="KeyRound" :title="t('settings.api.empty_heading')" :body="t('settings.api.empty_body')" />
        <ul v-else class="tl__list" :aria-label="t('settings.api.list_label')">
            <li v-for="row in tokens" :key="row.id" class="tl__item" :class="{ 'is-revoked': row.revoked_at }" :data-token="row.id">
                <div class="tl__head">
                    <h3 class="tl__name">{{ row.name }}</h3>
                    <UiTag v-if="row.revoked_at" variant="neutral">{{ t('settings.api.revoked_on', { date: date(row.revoked_at) }) }}</UiTag>
                    <UiTag v-else-if="expired(row)" variant="warn">{{ t('settings.api.expired') }}</UiTag>
                    <UiButton
                        v-if="!row.revoked_at"
                        variant="secondary"
                        size="sm"
                        :disabled="busy"
                        :aria-label="t('settings.api.revoke_aria', { name: row.name })"
                        @click="asking = row"
                    >{{ t('settings.api.revoke') }}</UiButton>
                </div>
                <p class="tl__who">
                    <span data-holder>{{ t('settings.api.list_for', { name: row.holder ?? '' }) }}</span>
                    <span v-if="creatorLine(row)" data-creator>{{ creatorLine(row) }}</span>
                </p>
                <ul class="tl__scopes" :aria-label="t('settings.api.col_scopes')">
                    <li v-for="scope in row.scopes" :key="scope" class="tl__scope"><code>{{ scope }}</code></li>
                </ul>
                <dl class="tl__meta">
                    <div><dt>{{ t('settings.api.col_lifetime') }}</dt><dd>{{ t(`settings.api.lifetime.${row.lifetime}`) }}</dd></div>
                    <div><dt>{{ t('settings.api.col_created') }}</dt><dd>{{ date(row.created_at) }}</dd></div>
                    <div><dt>{{ t('settings.api.col_last_used') }}</dt><dd>{{ row.last_used_at ? date(row.last_used_at) : t('settings.api.never') }}</dd></div>
                    <div><dt>{{ t('settings.api.col_expires') }}</dt><dd>{{ row.expires_at ? date(row.expires_at) : t('settings.api.never') }}</dd></div>
                </dl>
            </li>
        </ul>

        <UiConfirmDialog
            :open="asking !== null"
            :title="t('settings.api.revoke_title')"
            :body="t('settings.api.revoke_body', { name: asking?.name ?? '' })"
            :confirm-label="t('settings.api.revoke_confirm')"
            :cancel-label="t('settings.api.revoke_keep')"
            @update:open="(v) => { if (!v) asking = null; }"
            @confirm="emit('revoke', asking)"
        />
    </div>
</template>

<style scoped>
.tl__list { margin: 0; padding: 0; list-style: none; }
.tl__item { padding-block: var(--space-4); border-top: 1px solid var(--color-border); display: flex; flex-direction: column; gap: var(--space-2); }
.tl__item.is-revoked { color: var(--color-text-muted); }
.tl__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.tl__name { margin: 0; font-size: var(--text-base); flex: 1 1 10rem; overflow-wrap: anywhere; }
.tl__who { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; font-size: var(--text-sm); }
.tl__who [data-creator] { color: var(--color-text-muted); }
.tl__scopes { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.tl__scope code { font-size: var(--text-sm); padding: 2px var(--space-2); border: 1px solid var(--color-border); border-radius: var(--radius-sm); overflow-wrap: anywhere; }
.tl__meta { display: grid; grid-template-columns: repeat(auto-fit, minmax(9rem, 1fr)); gap: var(--space-2) var(--space-4); margin: 0; font-size: var(--text-sm); }
.tl__meta dt { color: var(--color-text-muted); }
.tl__meta dd { margin: 0; overflow-wrap: anywhere; }
</style>
