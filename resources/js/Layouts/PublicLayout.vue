<script setup>
import { useI18n } from 'vue-i18n';
import BrandLogo from '../Components/BrandLogo.vue';
import ThemeSwitch from '../Components/ThemeSwitch.vue';
import UiToastRegion from '../Components/ui/UiToastRegion.vue';

// Frame of the public pages opened with a secret link (no sign-in): skip link, brand, one h1, main landmark. Deliberately no
// navigation, no language switcher (changing the language needs the signed-in session and CSRF) and no link to another page
// of the app. The toast region is mounted here because it lives in AppShell otherwise.
defineProps({
    // The page's single h1.
    title: { type: String, required: true },
});

const { t } = useI18n();
</script>

<template>
    <div class="pub-frame">
        <a href="#main-content" class="pub-skip">{{ t('nav.skip') }}</a>
        <main id="main-content" tabindex="-1" class="pub-main">
            <div class="pub-brand"><BrandLogo :alt="t('app.name')" :height="40" /></div>
            <h1 class="pub-title">{{ title }}</h1>
            <slot />
            <div class="pub-switches"><ThemeSwitch /></div>
        </main>
        <UiToastRegion />
    </div>
</template>

<style scoped>
.pub-frame { min-height: 100dvh; background: var(--color-bg); color: var(--color-text); }
.pub-skip {
    position: absolute;
    inset-inline-start: var(--space-2);
    inset-block-start: var(--space-2);
    z-index: 100;
    padding: var(--space-2) var(--space-4);
    border-radius: var(--radius-md);
    background: var(--color-surface);
    color: var(--color-primary);
    font-weight: 600;
    transform: translateY(-200%);
}
.pub-skip:focus { transform: none; }
.pub-main {
    display: flex;
    flex-direction: column;
    gap: var(--space-4);
    max-width: 840px;
    margin-inline: auto;
    padding: var(--space-4);
    padding-block-end: var(--space-12);
}
.pub-main:focus { outline: none; }
.pub-brand { display: flex; justify-content: center; }
.pub-title { margin: 0; font-size: var(--text-2xl); font-weight: 600; line-height: 1.2; overflow-wrap: anywhere; }
.pub-switches { display: flex; justify-content: center; }
</style>
