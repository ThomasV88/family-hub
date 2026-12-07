<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AuthLayout from '../../Layouts/AuthLayout.vue';
import UiAlert from '../../Components/ui/UiAlert.vue';
import UiButton from '../../Components/ui/UiButton.vue';
import UiCheckbox from '../../Components/ui/UiCheckbox.vue';
import HelpTip from '../../Components/ui/HelpTip.vue';
import {
    canDelete,
    groupModules,
    hasModuleScope,
    initialSelection,
    scopesToSubmit,
    toggleScope,
} from '../../Oauth/consentScopes.js';

// The consent screen of the OAuth authorization flow (plan 18-08 builds the props; the contract is fixed there).
// Only registry data is shown: the app name is the display name from our client registry, never anything the app sent.
// A refused write (423, stale confirmation) is handled by the central stale gate: the dialog opens over this page and the
// very same request is replayed after the member confirms.
const props = defineProps({
    client: { type: Object, required: true }, // { name, platform, redirectHost }
    modules: { type: Array, required: true },
    extras: { type: Object, required: true },
    authToken: { type: String, required: true },
    member: { type: Object, required: true }, // { name }
    approveUrl: { type: String, required: true },
    denyUrl: { type: String, required: true },
});

const { t } = useI18n();

const selected = ref(initialSelection(props.modules, props.extras));
const allowDelete = ref(false);
const submitting = ref(false);

const groups = computed(() => groupModules(props.modules));
const moduleName = (key) => t(`settings.api.module.${key}`);
const checked = (scope) => selected.value.includes(scope);
const deleteEnabled = computed(() => canDelete(selected.value, props.modules));
const canAllow = computed(() => hasModuleScope(selected.value, props.modules));

function hint(m) {
    if (m.level === 'none') return t('oauth.no_access', { module: moduleName(m.key) });
    if (!m.write.available) return t('oauth.view_only', { module: moduleName(m.key) });
    return '';
}

function toggle(scope, on) {
    selected.value = toggleScope(selected.value, props.modules, scope, on);
    if (!canDelete(selected.value, props.modules)) allowDelete.value = false;
}
function toggleExtra(scope, on) {
    selected.value = on ? [...new Set([...selected.value, scope])] : selected.value.filter((s) => s !== scope);
}

function approve() {
    if (submitting.value || !canAllow.value) return;
    submitting.value = true;
    router.post(
        props.approveUrl,
        { auth_token: props.authToken, scopes: scopesToSubmit(selected.value, props.modules, props.extras, allowDelete.value) },
        { onFinish: () => { submitting.value = false; } },
    );
}
function deny() {
    if (submitting.value) return;
    submitting.value = true;
    router.delete(props.denyUrl, { data: { auth_token: props.authToken }, onFinish: () => { submitting.value = false; } });
}
</script>

<template>
    <Head :title="t('oauth.title', { app: client.name })" />
    <AuthLayout :title="t('oauth.title', { app: client.name })" :footnote="t('oauth.footer')">
        <p class="consent__who" data-testid="consent-member">{{ t('oauth.signed_in_as', { member: member.name }) }}</p>

        <div class="consent__host-box">
            <div class="help-head">
                <span class="consent__host-label">{{ t('oauth.return_label') }}</span>
                <HelpTip topic="oauth.redirect_host" :label="t('oauth.return_label')" />
            </div>
            <p class="consent__host" data-testid="consent-host">{{ client.redirectHost }}</p>
        </div>

        <form novalidate @submit.prevent="approve">
            <section class="consent__section" aria-labelledby="consent-everyday">
                <div class="help-head">
                    <h2 id="consent-everyday" class="consent__heading">{{ t('oauth.everyday') }}</h2>
                    <HelpTip topic="oauth.scopes" :label="t('oauth.scopes_group')" />
                </div>
                <fieldset v-for="m in groups.normal" :key="m.key" class="consent__module" :data-module="m.key">
                    <legend class="consent__name">{{ moduleName(m.key) }}</legend>
                    <div class="consent__boxes">
                        <UiCheckbox
                            :model-value="checked(m.read.scope)"
                            :disabled="!m.read.available || submitting"
                            :data-scope="m.read.scope"
                            @update:model-value="toggle(m.read.scope, $event)"
                        >{{ t('oauth.read') }}</UiCheckbox>
                        <UiCheckbox
                            :model-value="checked(m.write.scope)"
                            :disabled="!m.write.available || submitting"
                            :data-scope="m.write.scope"
                            @update:model-value="toggle(m.write.scope, $event)"
                        >{{ t('oauth.write') }}</UiCheckbox>
                    </div>
                    <p v-if="hint(m)" class="consent__hint">{{ hint(m) }}</p>
                </fieldset>
            </section>

            <section class="consent__section consent__section--sensitive" aria-labelledby="consent-sensitive">
                <div class="help-head">
                    <h2 id="consent-sensitive" class="consent__heading">{{ t('oauth.sensitive_title') }}</h2>
                    <HelpTip topic="oauth.sensitive" :label="t('oauth.sensitive_title')" />
                </div>
                <p class="consent__hint">{{ t('oauth.sensitive_text') }}</p>
                <fieldset v-for="m in groups.sensitive" :key="m.key" class="consent__module" :data-module="m.key">
                    <legend class="consent__name">{{ moduleName(m.key) }}</legend>
                    <div class="consent__boxes">
                        <UiCheckbox
                            :model-value="checked(m.read.scope)"
                            :disabled="!m.read.available || submitting"
                            :data-scope="m.read.scope"
                            @update:model-value="toggle(m.read.scope, $event)"
                        >{{ t('oauth.read') }}</UiCheckbox>
                        <UiCheckbox
                            :model-value="checked(m.write.scope)"
                            :disabled="!m.write.available || submitting"
                            :data-scope="m.write.scope"
                            @update:model-value="toggle(m.write.scope, $event)"
                        >{{ t('oauth.write') }}</UiCheckbox>
                    </div>
                    <p v-if="hint(m)" class="consent__hint">{{ hint(m) }}</p>
                </fieldset>
                <div class="consent__extra">
                    <UiCheckbox
                        :model-value="checked(extras.healthDocuments.scope)"
                        :disabled="!extras.healthDocuments.available || submitting"
                        :data-scope="extras.healthDocuments.scope"
                        @update:model-value="toggleExtra(extras.healthDocuments.scope, $event)"
                    >{{ t('oauth.health_documents') }}</UiCheckbox>
                </div>
            </section>

            <section class="consent__section" aria-labelledby="consent-delete">
                <div class="help-head">
                    <h2 id="consent-delete" class="consent__heading">{{ t('oauth.delete_label') }}</h2>
                    <HelpTip topic="oauth.delete" :label="t('oauth.delete_label')" />
                </div>
                <UiAlert variant="warning">{{ t('oauth.delete_warning') }}</UiAlert>
                <div class="consent__extra">
                    <UiCheckbox v-model="allowDelete" :disabled="!deleteEnabled || submitting" :data-scope="extras.delete.scope">
                        {{ t('oauth.delete_label') }}
                    </UiCheckbox>
                </div>
            </section>

            <div class="consent__actions">
                <UiButton variant="secondary" :disabled="submitting" data-testid="consent-deny" @click="deny">{{ t('oauth.deny') }}</UiButton>
                <UiButton type="submit" variant="primary" :disabled="!canAllow || submitting" :loading="submitting" data-testid="consent-allow">{{ t('oauth.allow') }}</UiButton>
            </div>
        </form>
    </AuthLayout>
</template>

<style scoped>
.consent__who { margin: 0 0 var(--space-3); color: var(--color-text-muted); overflow-wrap: anywhere; }
.consent__host-box { margin-bottom: var(--space-4); padding: var(--space-3); border: 1px solid var(--color-border); border-radius: var(--radius-md); background: var(--color-bg); }
.consent__host-label { font-size: var(--text-sm); color: var(--color-text-muted); }
.consent__host { margin: var(--space-1) 0 0; font-family: var(--font-mono, ui-monospace, monospace); font-size: var(--text-lg, 1.125rem); font-weight: 600; overflow-wrap: anywhere; }
.consent__section { margin-block: var(--space-4); }
.consent__section--sensitive { padding: var(--space-3); border: 1px solid var(--color-border); border-radius: var(--radius-md); }
.consent__heading { margin: 0; font-size: var(--text-base); font-weight: 600; }
.consent__module { min-width: 0; margin: var(--space-3) 0 0; padding: 0; border: 0; }
.consent__name { padding: 0; font-weight: 600; overflow-wrap: anywhere; }
.consent__boxes { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); margin-top: var(--space-1); }
.consent__boxes :deep(.ui-choice) { min-height: 36px; }
.consent__hint { margin: var(--space-1) 0 0; font-size: var(--text-sm); color: var(--color-text-muted); overflow-wrap: anywhere; }
.consent__extra { margin-top: var(--space-3); }
.consent__extra :deep(.ui-choice) { min-height: 36px; }
.consent__actions { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: var(--space-3); margin-top: var(--space-5); }
</style>
