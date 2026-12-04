<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AuthLayout from '../../Layouts/AuthLayout.vue';
import UiButton from '../../Components/ui/UiButton.vue';

// OAuth errors that cannot be sent back to the app (unknown app, bad redirect) or that the member must fix, shown on our own
// domain. `returnUrl` is set only when the server validated the redirect URI; the back link then carries error=access_denied.
const props = defineProps({
    code: { type: String, default: 'server_error' },
    returnUrl: { type: String, default: null },
});

const { t } = useI18n();
const KNOWN = ['invalid_client', 'invalid_redirect', 'invalid_request', 'api_access_required', 'server_error'];
const key = computed(() => (KNOWN.includes(props.code) ? props.code : 'server_error'));
</script>

<template>
    <Head :title="t(`oauth.error.${key}.title`)" />
    <AuthLayout :title="t(`oauth.error.${key}.title`)">
        <p class="oauth-error__text" data-testid="oauth-error-text">{{ t(`oauth.error.${key}.text`) }}</p>
        <div class="oauth-error__actions">
            <UiButton v-if="returnUrl" :href="returnUrl" rel="noreferrer" variant="secondary" data-testid="oauth-error-back">{{ t('oauth.error.back') }}</UiButton>
            <UiButton href="/" variant="primary" data-testid="oauth-error-home">{{ t('oauth.error.home') }}</UiButton>
        </div>
    </AuthLayout>
</template>

<style scoped>
.oauth-error__text { margin: 0 0 var(--space-4); overflow-wrap: anywhere; }
.oauth-error__actions { display: flex; flex-wrap: wrap; gap: var(--space-3); }
</style>
