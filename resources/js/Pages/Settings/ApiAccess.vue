<script setup>
import { Head } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import SettingsLayout from '../../Layouts/SettingsLayout.vue';

defineProps({ sections: { type: Array, default: () => [] } });
const { t } = useI18n();
</script>

<template>
    <Head :title="t('settings.section.api_access')" />
    <SettingsLayout :sections="sections" current="api_access" title="settings.section.api_access" />
</template>
