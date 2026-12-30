<script setup lang="ts">
import { computed } from 'vue';
import { Plus } from 'lucide-vue-next';
import type { Product } from '@/Types';
import { useShop } from '@/Stores/useShop';
import { discountPercent, formatMoney, productPrice } from '@/Lib/pricing';
import AppLink from '@/Components/UI/AppLink.vue';
import { t } from '@/Lib/i18n';
import { navigate } from '@/Lib/environment';

const props = defineProps<{ product: Product }>();
const { state, addItem } = useShop();
const price = computed(() => productPrice(props.product, state.currency));
const discount = computed(() => discountPercent(props.product, state.currency));
const remainingStock = computed(() => Math.max(0, props.product.stock - state.items
    .filter((item) => item.product.id === props.product.id)
    .reduce((total, item) => total + item.quantity, 0)));
const requiresOptions = computed(() => props.product.attributes.some((attribute) => attribute.required));
function quickAdd(): void {
    if (requiresOptions.value) {
        navigate(`/products/${props.product.slug}`);
        return;
    }
    addItem(props.product);
}
</script>

<template>
    <article class="group" data-reveal>
        <AppLink :href="`/products/${product.slug}`" class="relative mb-5 block aspect-[4/5] overflow-hidden rounded-xl bg-sand">
            <img :src="product.image" :alt="product.name" class="h-full w-full object-cover transition duration-700 group-hover:scale-105" loading="lazy" />
            <span v-if="discount" class="absolute left-4 top-4 rounded-full bg-gold px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-emerald-dark">-{{ discount }}%</span>
            <span v-if="product.featured" class="absolute right-4 top-4 rounded-full bg-ivory/95 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-emerald-dark">{{ t('Popular') }}</span>
            <button v-if="remainingStock > 0" class="absolute bottom-4 right-4 flex h-11 w-11 translate-y-3 items-center justify-center rounded-full bg-ivory text-emerald-dark opacity-0 shadow-lg transition duration-300 hover:bg-gold group-hover:translate-y-0 group-hover:opacity-100 focus:translate-y-0 focus:opacity-100" :aria-label="requiresOptions ? t('Choose options for {name}', { name: product.name }) : t('Quick add {name}', { name: product.name })" @click.prevent="quickAdd">
                <Plus class="h-5 w-5" :stroke-width="1.7" />
            </button>
        </AppLink>
        <p class="mb-2 text-[11px] font-semibold uppercase tracking-[0.16em] text-gold-dark">{{ product.category }}</p>
        <AppLink :href="`/products/${product.slug}`" class="mb-2 block font-display text-xl leading-snug text-emerald-dark transition hover:text-gold-dark">{{ product.name }}</AppLink>
        <p class="mb-3 line-clamp-2 text-sm leading-relaxed text-charcoal/55">{{ product.shortDescription }}</p>
        <div class="flex items-center justify-between gap-3">
            <span class="font-semibold text-emerald-dark">{{ formatMoney(price, state.currency) }}</span>
            <AppLink :href="`/products/${product.slug}`" class="text-xs font-bold uppercase tracking-wider text-gold-dark underline decoration-gold/40 underline-offset-4">{{ t('View gift') }}</AppLink>
        </div>
    </article>
</template>
