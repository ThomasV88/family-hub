<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { Ban, Check } from '@lucide/vue';
import UiListRow from '../Components/ui/UiListRow.vue';
import UiTag from '../Components/ui/UiTag.vue';
import CatalogImage from './CatalogImage.vue';
import MarkButtons from './MarkButtons.vue';
import { formatQuantity } from './units.js';

// One item of a list. item: { id, name, quantity, unitId, note, state, catalogItemId, imageVersion }; unit: { key, names } or null.
// interactive: a tap opens the edit dialog (open list, allowed person). Otherwise the row is read-only and shows its state:
// Bought as an accent check, Unavailable as a warning tag with an icon (never colour alone, never struck through).
const props = defineProps({
    item: { type: Object, required: true },
    unit: { type: Object, default: null },
    interactive: { type: Boolean, default: false },
    // markable: the responsible person shops on a locked list and sees the Bought / Unavailable buttons instead of the state tag.
    markable: { type: Boolean, default: false },
    busy: { type: Boolean, default: false },
});
const emit = defineEmits(['edit', 'mark']);
const { t, locale } = useI18n();

const quantity = computed(() => formatQuantity(props.item.quantity, props.unit, t, locale.value));
const bought = computed(() => props.item.state === 'bought');
const unavailable = computed(() => props.item.state === 'unavailable');
</script>

<template>
    <UiListRow
        :as="interactive ? 'button' : 'static'"
        :title="interactive ? t('shopping.detail.edit_item', { name: item.name }) : ''"
        :class="['shop-item', { 'shop-item--done': bought || unavailable, 'shop-item--markable': markable }]"
        data-testid="item-row"
        @select="emit('edit', item)"
    >
        <template #leading><CatalogImage kind="catalog" :id="item.catalogItemId" :version="item.imageVersion" :size="48" /></template>
        <span class="shop-item__name">{{ item.name }}</span>
        <template v-if="item.note" #meta><span class="shop-item__note">{{ item.note }}</span></template>
        <template #trailing>
            <span v-if="quantity" class="shop-item__quantity" data-testid="item-quantity">{{ quantity }}</span>
            <MarkButtons v-if="markable" :name="item.name" :state="item.state" :busy="busy" @mark="(target) => emit('mark', item, target)" />
            <span v-else-if="bought" class="shop-item__bought"><Check :size="18" :stroke-width="2" aria-hidden="true" />{{ t('shopping.detail.state_bought') }}</span>
            <UiTag v-else-if="unavailable" variant="warn" :icon="Ban">{{ t('shopping.detail.state_unavailable') }}</UiTag>
        </template>
    </UiListRow>
</template>

<style scoped>
.shop-item { min-height: 56px; }
.shop-item :deep(.ui-row__title) { overflow: visible; white-space: normal; overflow-wrap: anywhere; }
.shop-item :deep(.ui-row__meta) { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.shop-item :deep(.ui-row__trailing) { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: var(--space-2); }
.shop-item--done .shop-item__name { color: var(--color-text-muted); }
.shop-item--markable :deep(.ui-row__trailing) { justify-content: flex-end; }
.shop-item--markable { min-height: 64px; }
/* Phone: the name and picture take the first line, quantity and the two mark buttons a full-width second line, so the
   name is never squeezed to a single character column by the buttons. */
@media (max-width: 599px) {
    /* Any row: when the name would get too narrow, quantity and state drop to a line of their own. */
    .shop-item { flex-wrap: wrap; }
    .shop-item :deep(.ui-row__main) { flex: 1 1 8rem; }
    .shop-item :deep(.ui-row__trailing) { margin-inline-start: auto; }
    .shop-item--markable { row-gap: 0; padding-bottom: var(--space-3); }
    .shop-item--markable :deep(.ui-row__main) { flex: 1 1 0; }
    .shop-item--markable :deep(.ui-row__trailing) { flex: 1 1 100%; flex-wrap: wrap; min-width: 0; gap: var(--space-1) var(--space-2); }
    .shop-item--markable .shop-item__quantity { flex: 1 1 100%; text-align: start; color: var(--color-text-muted); }
    .shop-item--markable :deep(.mark) { flex: 1 1 100%; min-width: 0; }
    .shop-item--markable :deep(.mark__btn) { flex: 1 1 0; min-width: 0; min-height: 48px; padding-inline: var(--space-2); }
}
.shop-item__quantity { font-size: var(--text-sm); font-weight: 600; white-space: nowrap; }
.shop-item__bought { display: inline-flex; align-items: center; gap: var(--space-1); color: var(--color-primary); font-size: var(--text-sm); font-weight: 600; }
.shop-item__note { overflow-wrap: anywhere; }
</style>
