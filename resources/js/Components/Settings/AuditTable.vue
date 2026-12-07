<script setup>
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { HeartPulse, ShieldAlert, ShieldCheck } from '@lucide/vue';
import UiTable from '../ui/UiTable.vue';
import UiTag from '../ui/UiTag.vue';
import UiButton from '../ui/UiButton.vue';

const props = defineProps({
    entries: { type: Array, default: () => [] },
    pagination: { type: Object, default: () => ({ page: 1, lastPage: 1, total: 0 }) },
});
const emit = defineEmits(['page']);

const { t, locale } = useI18n();
const root = ref(null);

const columns = computed(() => [
    { key: 'when', label: t('audit.col.when') },
    { key: 'member', label: t('audit.col.member') },
    { key: 'event', label: t('audit.col.event') },
    { key: 'details', label: t('audit.col.details') },
    { key: 'ip', label: t('audit.col.ip') },
]);

const formatter = computed(() => new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium', timeStyle: 'short' }));
const when = (iso) => formatter.value.format(new Date(iso));

const DANGER = ['login_failed', 'lockout', 'second_factor_failed'];
const variant = (row) => (DANGER.includes(row.event) ? 'danger' : 'neutral');
const tagIcon = (row) => (row.event === 'second_factor_failed' ? ShieldAlert : row.group === 'security' ? ShieldCheck : row.event?.startsWith('medical_') ? HeartPulse : null);

// Medical meta is opaque enums only; anything outside the allowlist prints nothing.
const MEDICAL_META = {
    change: ['granted', 'revoked', 'level', 'linked', 'unlinked', 'self_access_on', 'self_access_off'],
    scope: ['person', 'specialty', 'emergency'],
    format: ['html', 'json', 'md'],
    value: ['on', 'off'],
    type: ['person', 'visit', 'medication', 'allergy', 'vaccination', 'document'],
};
const medicalPhrase = (field, value) => (MEDICAL_META[field].includes(value) ? t(`audit.detail.medical_${field}_${value}`) : '');
const joinPhrases = (base, ...parts) => [base, ...parts.filter(Boolean)].join(': ');
const eventLabel = (row) => (row.event === 'access_denied' ? t('audit.event.access_denied') : t(`audit.event.${row.group}`));

// AI agent and bulk-run meta is opaque keys and numbers; anything outside the allowlists maps to nothing.
const AGENT_NAMES = { codex: 'OpenAI Codex', copilot: 'GitHub Copilot' };
const AGENT_FIELDS = ['enabled', 'position', 'model'];
const BULK_ACTIONS = ['dry_run', 'started', 'paused', 'resumed', 'cancelled', 'completed'];
const BULK_SCOPES = ['no_proposal', 'no_text', 'last_failed', 'all'];
// A stored window in seconds as "1 hour" / "90 minutes"; a value that is not a plain positive number shows nothing.
function durationPhrase(value) {
    const n = Number(value);
    if (!Number.isFinite(n) || n <= 0) return '';
    return n % 3600 === 0 ? t('settings.security.duration_hours', { n: n / 3600 }, n / 3600) : t('settings.security.duration_minutes', { n: Math.round(n / 60) }, Math.round(n / 60));
}
const isOn = (v) => v === true || v === 1 || v === '1' || v === 'on' || v === 'true';
function agentSettingDetail(meta) {
    const field = AGENT_FIELDS.includes(meta.field) ? meta.field : null;
    let value = meta.value ?? '';
    if (field === 'enabled') value = t(isOn(meta.value) ? 'settings.ai_agents.on' : 'settings.ai_agents.off');
    else if (field === 'model' && value === '') value = t('settings.ai_calls.default_model');
    return t('audit.detail.ai_agent_setting_changed', {
        agent: AGENT_NAMES[meta.agent] ?? '',
        field: field ? t(`audit.detail.ai_agent_field_${field}`) : '',
        value: String(value),
    });
}
function bulkRunDetail(meta) {
    const action = BULK_ACTIONS.includes(meta.action) ? meta.action : 'started';
    return t(`audit.detail.ai_bulk_run_changed_${action}`, {
        scope: BULK_SCOPES.includes(meta.scope) ? t(`settings.ai_bulk.scope_${meta.scope}`) : '',
        count: Number.isFinite(Number(meta.count)) ? String(Number(meta.count)) : '0',
    });
}

// Upload batch events record an opaque action and a count; anything outside the allowlist falls back to "created".
const BATCH_ACTIONS = ['created', 'rescan', 'continued', 'removed', 'deleted', 'expired'];
function uploadBatchDetail(meta) {
    const action = BATCH_ACTIONS.includes(meta.action) ? meta.action : 'created';
    return t(`audit.detail.medical_upload_batch_changed_${action}`, {
        count: Number.isFinite(Number(meta.count)) ? String(Number(meta.count)) : '0',
    });
}

// Help text edits record the topic key and the language codes, never the text; unknown codes print nothing.
const HELP_LOCALES = ['sk', 'pl', 'en'];
function helpTextDetail(meta) {
    const locales = String(meta.locales ?? '').split(',').filter((l) => HELP_LOCALES.includes(l)).join(', ');
    const key = /^[a-z0-9._-]{1,120}$/.test(String(meta.key ?? '')) ? String(meta.key) : '';
    return t('audit.detail.help_text_changed', { key, locales });
}

// Consent rows through an API token: only these kinds (and on/off for the per-person setting) print text.
const CONSENT_KINDS = ['recipes_ai_notice', 'health_ai_notice', 'health_ocr_notice'];
function consentDetail(row, meta) {
    let key = null;
    if (CONSENT_KINDS.includes(meta.kind)) key = meta.kind;
    else if (meta.kind === 'health_ai_consent' && (meta.value === 'on' || meta.value === 'off')) key = `health_ai_consent_${meta.value}`;
    if (!key) return '';
    const text = t(`audit.detail.api_consent_recorded_${key}`);
    return row.creatorLabel ? `${text} (${t('audit.detail.api_call_creator', { creator: row.creatorLabel })})` : text;
}

const moduleName = (key) => (key ? t(`permissions.module.${key}`) : '');
const levelName = (key) => (key ? t(`permissions.level.${key}`) : '');

function details(row) {
    const meta = row.meta ?? {};
    const module = moduleName(row.module);
    const name = row.targetLabel ?? '';
    switch (row.event) {
        case 'health_read':
        case 'finance_read':
            return t('audit.detail.read', { module });
        case 'health_write':
        case 'finance_write':
            return t('audit.detail.write', { module });
        case 'permission_changed':
            return t('audit.detail.permission', { module, name, from: levelName(meta.from), to: levelName(meta.to) });
        case 'login_success':
            return t('audit.detail.login');
        case 'access_denied':
            return t('audit.detail.access_denied', { module });
        case 'invite_created':
            return t('audit.detail.invite_created', { email: meta.email ?? '', preset: meta.preset ?? '' });
        case 'invite_resent':
        case 'invite_revoked':
            return t(`audit.detail.${row.event}`, { email: meta.email ?? '' });
        case 'finance_visibility_changed':
            return t(`audit.detail.finance_visibility_${meta.change === 'removed' ? 'removed' : 'added'}`, { name });
        case 'finance_admin_self_added':
            return t('audit.detail.finance_admin_self_added');
        case 'finance_category_changed':
            return t('audit.detail.finance_category_deleted');
        case 'session_revoked':
            return t('audit.detail.session_revoked', { name, device: meta.device ?? '' });
        case 'session_revoked_all':
            return t('audit.detail.session_revoked_all', { name });
        case 'two_factor_enabled':
            return t('audit.detail.totp_enabled');
        case 'two_factor_disabled':
            return t('audit.detail.totp_disabled');
        case 'passkey_added':
        case 'passkey_renamed':
        case 'passkey_removed':
            return t(`audit.detail.${row.event}`);
        case 'second_factor_failed':
            return t('audit.detail.challenge_failed');
        case 'recovery_code_used':
            return t('audit.detail.recovery_used');
        case 'recovery_codes_regenerated':
            return t('audit.detail.recovery_regenerated');
        case 'second_factor_reset':
            return t('audit.detail.admin_reset', { name });
        case 'security_policy_changed':
            if (meta.setting === 'security.idle_seconds' || meta.setting === 'security.confirm_window_seconds') {
                return t(meta.setting === 'security.idle_seconds' ? 'audit.detail.timings_idle' : 'audit.detail.timings_confirm', { duration: durationPhrase(meta.value) });
            }
            return t(`audit.detail.requirement_${meta.value === true || meta.value === 1 || meta.value === '1' ? 'on' : 'off'}`);
        case 'reauth_confirmed':
            return t('audit.detail.reauth_confirmed');
        case 'help_text_changed':
            return helpTextDetail(meta);
        case 'child_created':
            return t('audit.detail.child_created', { name });
        case 'child_converted':
            return t('audit.detail.child_converted', { name });
        case 'profile_changed_by_other':
            // The meta holds only which part changed (photo or name), never the name text.
            return t(`audit.detail.profile_changed_${['photo', 'name'].includes(meta.field) ? meta.field : 'other'}`, { name });
        case 'medical_access_changed':
            return joinPhrases(t('audit.detail.medical_access_changed'), medicalPhrase('change', meta.change));
        case 'medical_exported':
            return joinPhrases(t('audit.detail.medical_exported'), medicalPhrase('scope', meta.scope), medicalPhrase('format', meta.format));
        case 'medical_consent_changed':
            return joinPhrases(t('audit.detail.medical_consent_changed'), medicalPhrase('value', meta.value));
        case 'medical_archived':
        case 'medical_restored':
            return joinPhrases(t(`audit.detail.${row.event}`), medicalPhrase('type', meta.type));
        case 'medical_subject_created':
        case 'medical_subject_deleted':
        case 'medical_admin_self_added':
        case 'medical_text_removed':
            // Ids only in the meta; nothing but the fixed label is shown.
            return t(`audit.detail.${row.event}`);
        case 'shopping_list_mailed': {
            // Only the number of recipients is stored and shown, never an address.
            const n = Number.isFinite(Number(meta.recipient_count)) ? Math.max(0, Math.trunc(Number(meta.recipient_count))) : 0;
            return t('audit.detail.shopping_list_mailed', { n }, n);
        }
        case 'ai_agent_setting_changed':
            return agentSettingDetail(meta);
        case 'ai_bulk_run_changed':
            return bulkRunDetail(meta);
        case 'medical_upload_batch_changed':
            return uploadBatchDetail(meta);
        case 'api_call':
            return row.creatorLabel ? t('audit.detail.api_call_creator', { creator: row.creatorLabel }) : t('audit.detail.api_call');
        case 'api_consent_recorded':
            return consentDetail(row, meta);
        case 'api_tokens_revoked_on_demotion':
            return t('audit.detail.api_tokens_revoked_on_demotion', { count: Number.isFinite(Number(meta.count)) ? String(Number(meta.count)) : '0' });
        default:
            return t(`audit.detail.${row.event}`);
    }
}

function focusCaption() {
    const caption = root.value?.querySelector('caption');
    if (caption) {
        caption.setAttribute('tabindex', '-1');
        caption.focus();
    }
}
defineExpose({ focusCaption });
</script>

<template>
    <div ref="root" class="audit-table">
        <UiTable :caption="t('audit.caption')" caption-hidden :columns="columns" :rows="entries">
            <template #cell-when="{ row }">
                <time :datetime="row.occurredAt">{{ when(row.occurredAt) }}</time>
            </template>
            <template #cell-member="{ row }">{{ row.actorLabel ?? '-' }}</template>
            <template #cell-event="{ row }"><UiTag :variant="variant(row)" :icon="tagIcon(row)">{{ eventLabel(row) }}</UiTag></template>
            <template #cell-details="{ row }">{{ details(row) }}</template>
            <template #cell-ip="{ row }"><span class="audit-table__ip">{{ row.ip ?? '-' }}</span></template>
        </UiTable>
        <nav v-if="pagination.lastPage > 1" class="audit-table__pager" :aria-label="t('audit.caption')">
            <UiButton :disabled="pagination.page <= 1" @click="emit('page', pagination.page - 1)">{{ t('audit.prev') }}</UiButton>
            <span class="audit-table__page">{{ t('audit.page', { n: pagination.page, total: pagination.lastPage }) }}</span>
            <UiButton :disabled="pagination.page >= pagination.lastPage" @click="emit('page', pagination.page + 1)">{{ t('audit.next') }}</UiButton>
        </nav>
    </div>
</template>

<style scoped>
.audit-table__ip { font-family: var(--font-mono, ui-monospace, monospace); font-size: var(--text-sm); }
.audit-table__pager { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); margin-top: var(--space-4); }
.audit-table__page { color: var(--color-text-muted); font-size: var(--text-sm); }
</style>
