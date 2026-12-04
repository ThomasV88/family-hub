<script setup>
import { computed, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import UiAlert from '../../Components/ui/UiAlert.vue';
import UiButton from '../../Components/ui/UiButton.vue';
import UiCheckbox from '../../Components/ui/UiCheckbox.vue';
import UiField from '../../Components/ui/UiField.vue';
import UiInput from '../../Components/ui/UiInput.vue';
import UiSelect from '../../Components/ui/UiSelect.vue';
import HelpTip from '../../Components/ui/HelpTip.vue';
import { securityFetch } from '../../Security/securityFetch.js';
import { buildScopes, groupModules, hasWrite, isRead, isWrite, levelHint, toggleScope, unlimitedSensitive } from './scopes.js';

const props = defineProps({
    // [{ module, sensitive, scopes: [...] }] in the published order.
    catalogue: { type: Array, required: true },
    // [{ id, name, isSelf, canHold, levels: { module: 'none' | 'view' | 'edit' } }]: who a token can be for, with live levels.
    members: { type: Array, default: () => [] },
    // module => level of the admin: used when no member list is passed.
    ownLevels: { type: Object, default: () => ({}) },
    lifetimes: { type: Array, default: () => ['d30', 'd90', 'y1', 'unlimited'] },
});
const emit = defineEmits(['created']);

const { t } = useI18n();
const uid = useId();
const name = ref('');
const selected = ref([]); // nothing ticked on mount: health and finance start off
const lifetime = ref('d30');
const holderId = ref(props.members.find((m) => m.isSelf)?.id ?? null);
const allowDelete = ref(false);
const busy = ref(false);
const nameError = ref('');
const scopesError = ref('');
const failed = ref('');

const groups = computed(() => groupModules(props.catalogue));
const canDelete = computed(() => hasWrite(selected.value));
const warn = computed(() => unlimitedSensitive(selected.value, lifetime.value, props.catalogue));
const lifetimeOptions = computed(() => props.lifetimes.map((value) => ({ value, label: t(`settings.api.lifetime.${value}`) })));

const holder = computed(() => props.members.find((m) => String(m.id) === String(holderId.value)) ?? null);
const isSelf = computed(() => !holder.value || holder.value.isSelf);
const levels = computed(() => (holder.value ? holder.value.levels : props.ownLevels) ?? {});
const holderOptions = computed(() =>
    props.members.map((m) => ({
        value: m.id,
        label: m.isSelf ? t('settings.api.holder_self', { name: m.name }) : m.canHold ? m.name : t('settings.api.holder_cannot_sign_in', { name: m.name }),
        disabled: !m.canHold,
    })),
);
const holderError = ref('');

const has = (scope) => selected.value.includes(scope);
const scopeLabel = (scope) => (isRead(scope) ? t('settings.api.read') : isWrite(scope) ? t('settings.api.write') : t('settings.api.documents'));
const moduleName = (mod) => t(`settings.api.module.${mod}`);
const levelText = (mod) => t(`settings.api.level.${levels.value?.[mod] ?? 'none'}`);
const accessText = (mod) =>
    isSelf.value ? t('settings.api.your_access', { level: levelText(mod) }) : t('settings.api.member_access', { name: holder.value.name, level: levelText(mod) });
// A hint shows for a module only when one of its boxes is ticked: the token will be refused there.
const hintText = (mod, scopes) => {
    const ticked = scopes.filter(has);
    for (const scope of scopes) {
        const hint = levelHint(scope, levels.value);
        if (!hint || (!isSelf.value && !ticked.includes(scope))) continue;
        if (isSelf.value) return t(`settings.api.hint.${hint}`);
        return t(hint === 'none' ? 'settings.api.holder_no_access_hint' : 'settings.api.holder_view_only_hint', { module: moduleName(mod) });
    }
    return '';
};

function tick(scope, on) {
    selected.value = toggleScope(selected.value, scope, on);
    if (!hasWrite(selected.value)) allowDelete.value = false;
    scopesError.value = '';
}

function reasonText(key, fallback) {
    return typeof key === 'string' && key.startsWith('api.') ? t(key) : fallback;
}

async function submit() {
    if (busy.value) return;
    nameError.value = '';
    scopesError.value = '';
    failed.value = '';
    holderError.value = '';
    const trimmed = name.value.trim();
    if (!trimmed || trimmed.length > 60) {
        nameError.value = t('api.tokens.error.name');
        return;
    }
    if (!selected.value.length) {
        scopesError.value = t('api.tokens.error.scopes_invalid');
        return;
    }
    busy.value = true;
    const result = await securityFetch('/settings/api-access/tokens', {
        method: 'POST',
        replay: true,
        cache: 'no-store',
        body: { name: trimmed, scopes: buildScopes(selected.value, allowDelete.value && canDelete.value), lifetime: lifetime.value, ...(holder.value ? { holder_id: holder.value.id } : {}) },
    });
    busy.value = false;
    if (result.ok) {
        emit('created', { ...result.data, holder: holder.value });
        name.value = '';
        selected.value = [];
        allowDelete.value = false;
        lifetime.value = 'd30';
        holderId.value = props.members.find((m) => m.isSelf)?.id ?? null;
        return;
    }
    if (result.error === 'cancelled') return;
    const errors = result.errors ?? result.data?.errors ?? {};
    nameError.value = reasonText(errors.name?.[0] ?? errors.name, '');
    scopesError.value = reasonText(errors.scopes?.[0] ?? errors.scopes, '');
    holderError.value = reasonText(errors.holder_id?.[0] ?? errors.holder_id, '');
    if (!nameError.value && !scopesError.value && !holderError.value) failed.value = t('settings.api.create_error');
}
</script>

<template>
    <form class="tf" novalidate :aria-labelledby="`${uid}-title`" @submit.prevent="submit">
        <h2 :id="`${uid}-title`" class="tf__title">{{ t('settings.api.create_title') }}</h2>
        <p class="tf__intro">{{ t('settings.api.create_intro') }}</p>

        <UiField v-if="members.length" :label="t('settings.api.holder_label')" :error="holderError" help="api.holder">
            <UiSelect v-model="holderId" :options="holderOptions" />
        </UiField>

        <UiField :label="t('settings.api.name_label')" :hint="t('settings.api.name_hint')" :error="nameError" help="api.token_name" required>
            <UiInput v-model="name" maxlength="60" autocomplete="off" />
        </UiField>

        <fieldset class="tf__group">
            <legend class="tf__legend">{{ t('settings.api.scopes_legend') }} <HelpTip topic="api.scopes" /></legend>
            <p class="tf__note">{{ t('settings.api.scopes_intro') }}</p>
            <div v-for="m in groups.normal" :key="m.module" class="tf__row" :data-module="m.module">
                <div class="tf__module">
                    <span class="tf__module-name">{{ moduleName(m.module) }}</span>
                    <span class="tf__level">{{ accessText(m.module) }}</span>
                </div>
                <div class="tf__boxes">
                    <UiCheckbox
                        v-for="scope in m.scopes"
                        :key="scope"
                        :model-value="has(scope)"
                        :data-scope="scope"
                        :aria-label="`${moduleName(m.module)}: ${scopeLabel(scope)}`"
                        @update:model-value="tick(scope, $event)"
                    >{{ scopeLabel(scope) }}</UiCheckbox>
                </div>
                <p v-if="hintText(m.module, m.scopes)" class="tf__hint" :data-hint="m.module">{{ hintText(m.module, m.scopes) }}</p>
            </div>

            <div class="tf__sensitive">
                <h3 class="tf__sensitive-title">{{ t('settings.api.sensitive_title') }} <HelpTip topic="api.sensitive_scopes" /></h3>
                <p class="tf__note">{{ t('settings.api.sensitive_intro') }}</p>
                <div v-for="m in groups.sensitive" :key="m.module" class="tf__row" :data-module="m.module">
                    <div class="tf__module">
                        <span class="tf__module-name">{{ moduleName(m.module) }}</span>
                        <span class="tf__level">{{ accessText(m.module) }}</span>
                    </div>
                    <div class="tf__boxes">
                        <UiCheckbox
                            v-for="scope in m.scopes"
                            :key="scope"
                            :model-value="has(scope)"
                            :data-scope="scope"
                            :aria-label="`${moduleName(m.module)}: ${scopeLabel(scope)}`"
                            @update:model-value="tick(scope, $event)"
                        >{{ scopeLabel(scope) }}</UiCheckbox>
                    </div>
                    <p v-if="hintText(m.module, m.scopes)" class="tf__hint" :data-hint="m.module">{{ hintText(m.module, m.scopes) }}</p>
                </div>
            </div>
            <p v-if="scopesError" class="tf__error" role="alert">{{ scopesError }}</p>
        </fieldset>

        <div class="tf__delete">
            <UiCheckbox v-model="allowDelete" data-scope="delete" :disabled="!canDelete">{{ t('settings.api.delete_label') }}</UiCheckbox>
            <HelpTip topic="api.delete_grant" />
            <p class="tf__note">{{ t('settings.api.delete_hint') }}</p>
        </div>

        <UiField :label="t('settings.api.lifetime_label')" help="api.lifetime">
            <UiSelect v-model="lifetime" :options="lifetimeOptions" />
        </UiField>

        <div v-if="warn" role="alert" data-testid="unlimited-warning">
            <UiAlert variant="warning">{{ t('settings.api.unlimited_warning') }}</UiAlert>
        </div>
        <p v-if="failed" class="tf__error" role="alert">{{ failed }}</p>

        <UiButton type="submit" variant="primary" :loading="busy" :disabled="busy">{{ t('settings.api.create') }}</UiButton>
    </form>
</template>

<style scoped>
.tf { display: flex; flex-direction: column; gap: var(--space-4); }
.tf__title { margin: 0; font-size: var(--text-lg); }
.tf__intro, .tf__note { margin: 0; font-size: var(--text-sm); color: var(--color-text-muted); }
.tf__group { margin: 0; padding: 0; border: 0; min-inline-size: 0; display: flex; flex-direction: column; gap: var(--space-3); }
.tf__legend { padding: 0; font-weight: 600; display: flex; align-items: center; gap: var(--space-2); }
.tf__row { display: flex; flex-direction: column; gap: var(--space-2); padding-block: var(--space-3); border-top: 1px solid var(--color-border); }
.tf__module { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2) var(--space-4); }
.tf__module-name { font-weight: 600; }
.tf__level { font-size: var(--text-sm); color: var(--color-text-muted); }
.tf__boxes { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); }
.tf__hint { margin: 0; font-size: var(--text-sm); color: var(--color-text-muted); overflow-wrap: anywhere; }
.tf__sensitive { display: flex; flex-direction: column; gap: var(--space-2); margin-top: var(--space-2); padding-top: var(--space-3); border-top: 1px solid var(--color-border); }
.tf__sensitive-title { margin: 0; font-size: var(--text-base); display: flex; align-items: center; gap: var(--space-2); }
.tf__delete { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.tf__delete .tf__note { flex-basis: 100%; }
.tf__error { margin: 0; font-size: var(--text-sm); color: var(--color-danger); }
</style>
