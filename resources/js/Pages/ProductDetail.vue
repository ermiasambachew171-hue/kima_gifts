<script setup lang="ts">
import IconLabel from '@/Components/UI/IconLabel.vue';
import { computed, ref } from 'vue';
import StoreLayout from '@/Components/Layout/StoreLayout.vue';
import AppLink from '@/Components/UI/AppLink.vue';
import ProductCard from '@/Components/ProductCard.vue';
import StarRating from '@/Components/UI/StarRating.vue';
import { usePageTitle } from '@/Composables/usePageTitle';
import { findProduct, productOccasionLabel, products } from '@/Lib/data';
import { t, type TranslationReplacement } from '@/Lib/i18n';
import { useShop } from '@/Stores/useShop';
import { compareAtPrice, discountPercent, formatMoney, productPrice, selectedOptionsPrice } from '@/Lib/pricing';

const slug = window.location.pathname.split('/').filter(Boolean).pop();
const product = computed(() => findProduct(slug));
usePageTitle(computed(() => product.value?.name ?? 'Gift not found'));
const { state, addItem, selectionCount } = useShop();
const selectedImage = ref(product.value?.image ?? product.value?.gallery[0] ?? '');
const quantity = ref(1);
const selected = ref<Record<string, number>>({});
const error = ref('');
const errorReplacements = ref<Record<string, TranslationReplacement>>({});
function showError(message: string, replacements: Record<string, TranslationReplacement> = {}): void {
    error.value = message;
    errorReplacements.value = replacements;
}
const openSection = ref('details');
const unitPrice = computed(() => product.value ? productPrice(product.value, state.currency) + selectedOptionsPrice(product.value, selected.value, state.currency) : 0);
const compare = computed(() => product.value ? compareAtPrice(product.value, state.currency) : null);
const discount = computed(() => product.value ? discountPercent(product.value, state.currency) : 0);
const related = computed(() => {
    if (!product.value) return [];
    const others = products().filter((item) => item.id !== product.value?.id);
    return others.filter((item) => item.categorySlug === product.value?.categorySlug)
        .concat(others.filter((item) => item.categorySlug !== product.value?.categorySlug)).slice(0, 4);
});
const inStock = computed(() => !!product.value && product.value.stock > 0);
const assurances = [
    { title: 'Carefully packed', icon: 'check' },
    { title: 'Nationwide delivery', icon: 'arrow-up-right' },
    { title: 'Secure payment', icon: 'diamond' },
] as const;

function chooseDefaultOptions(): void {
    product.value?.attributes.forEach((attribute) => {
        if (attribute.required && attribute.options[0]) selected.value[attribute.id] = attribute.options[0].id;
    });
}
chooseDefaultOptions();

function addToBag(): void {
    if (!product.value) return;
    const missing = product.value.attributes.find((attribute) => attribute.required && !selected.value[attribute.id]);
    if (missing) {
        const attributeId = missing.id;
        showError('Please choose {attribute}.', {
            attribute: () => (product.value?.attributes.find((attribute) => attribute.id === attributeId)?.name ?? missing.name).toLowerCase(),
        });
        return;
    }
    if (!inStock.value) { showError('This gift is currently out of stock.'); return; }
    const requested = quantity.value;
    const added = addItem(product.value, requested, selected.value);
    if (!added) showError('No additional stock is available for this gift in your bag.');
    else if (added !== requested) {
        const key = added === 1
            ? 'Only {added} additional unit was added because of the current stock limit.'
            : 'Only {added} additional units were added because of the current stock limit.';
        showError(key, { added });
    } else showError('');
}
</script>

<template><StoreLayout>
    <section v-if="!product" class="section-space bg-ivory"><div class="site-container max-w-2xl rounded-2xl border border-dashed border-charcoal/20 bg-white px-6 py-20 text-center"><span class="text-4xl text-gold"><IconLabel icon="heart" /></span><h1 class="mt-5 font-display text-4xl text-emerald-dark">{{ t("This gift isn’t available.") }}</h1><p class="mt-4 text-sm leading-7 text-charcoal/55">{{ t("It may have been removed or unpublished. Explore the current collection to find another thoughtful gift.") }}</p><AppLink href="/gifts" class="btn-forest mt-7"><IconLabel :text='t("Browse current gifts →")' icon="arrow-right" /></AppLink></div></section>
    <template v-else>
        <div class="border-b border-charcoal/10 bg-white"><nav class="site-container flex items-center gap-2 overflow-x-auto whitespace-nowrap py-4 text-xs text-charcoal/50" :aria-label="t('Breadcrumb')"><AppLink href="/" class="hover:text-gold-dark">{{ t("Home") }}</AppLink><span>/</span><AppLink href="/gifts" class="hover:text-gold-dark">{{ t("Gifts") }}</AppLink><span>/</span><AppLink :href="`/gifts?category=${product.categorySlug}`" class="hover:text-gold-dark">{{ product.category }}</AppLink><span>/</span><span class="text-emerald-dark">{{ product.name }}</span></nav></div>
        <section class="bg-ivory py-10 lg:py-16"><div class="site-container grid gap-10 lg:grid-cols-2 lg:gap-16">
            <div class="min-w-0 self-start lg:sticky lg:top-24" data-hero><div class="relative aspect-square overflow-hidden rounded-2xl bg-sand shadow-sm"><img :src="selectedImage || product.image" :alt="product.name" class="h-full w-full object-cover" /><span v-if="discount" class="absolute left-5 top-5 rounded-full bg-gold px-4 py-2 text-xs font-bold uppercase tracking-wider text-emerald-dark">{{ t('Save {discount}%', { discount }) }}</span></div><div v-if="product.gallery.length > 1" class="mt-4 grid grid-cols-4 gap-3"><button v-for="image in product.gallery" :key="image" class="aspect-square overflow-hidden rounded-xl border-2 bg-sand transition" :class="selectedImage === image ? 'border-gold' : 'border-transparent opacity-70 hover:opacity-100'" :aria-label="t('View {name} image', { name: product.name })" @click="selectedImage = image"><img :src="image" alt="" class="h-full w-full object-cover" /></button></div></div>
            <div class="lg:py-4" data-hero><p class="eyebrow">{{ product.category }}</p><h1 class="mt-4 font-display text-4xl font-medium leading-tight text-emerald-dark sm:text-5xl lg:text-[56px]">{{ product.name }}</h1><div class="mt-4"><StarRating :rating="product.rating" :reviews="product.reviews" /></div><p class="mt-6 text-base leading-8 text-charcoal/65">{{ product.shortDescription }}</p><div class="mt-6 flex flex-wrap items-baseline gap-3"><span class="font-display text-3xl font-semibold text-emerald-dark">{{ formatMoney(unitPrice, state.currency) }}</span><span v-if="compare" class="text-lg text-charcoal/35 line-through">{{ formatMoney(compare, state.currency) }}</span><span class="rounded-full px-3 py-1 text-xs font-semibold" :class="inStock ? 'bg-emerald/10 text-emerald' : 'bg-red-50 text-red-700'">{{ inStock ? t('{stock} in stock', { stock: product.stock }) : t('Currently out of stock') }}</span></div><p class="mt-2 text-xs leading-5 text-charcoal/45">{{ t("Gift price only, tax included. Optional packages, artists, add-ons, and delivery are itemized separately in the same bag.") }}</p>
                <div class="my-7 h-px bg-charcoal/10" />
                <div v-for="attribute in product.attributes" :key="attribute.id" class="mb-6"><div class="mb-3 flex items-center justify-between"><span class="field-label mb-0" :id="`attribute-label-${attribute.id}`">{{ attribute.name }} <span v-if="attribute.required" class="required">*</span></span><span class="text-xs text-charcoal/40">{{ attribute.required ? t('Required') : t('Optional') }}</span></div><div class="grid gap-2 sm:grid-cols-2" role="group" :aria-labelledby="`attribute-label-${attribute.id}`"><button v-for="option in attribute.options" :key="option.id" type="button" class="rounded-xl border px-4 py-3 text-left transition" :class="Number(selected[attribute.id]) === option.id ? 'border-gold bg-gold/10 ring-1 ring-gold' : 'border-charcoal/15 bg-white hover:border-gold/60'" :aria-pressed="Number(selected[attribute.id]) === option.id" @click="selected[attribute.id] = option.id"><span class="flex items-center justify-between gap-3 text-sm font-semibold text-emerald-dark"><span>{{ option.label }}</span><span v-if="Number(selected[attribute.id]) === option.id" class="text-gold-dark"><IconLabel icon="check" /></span></span><span v-if="state.currency === 'USD' ? option.extraPriceUsd : option.extraPriceEtb" class="mt-1 block text-xs text-charcoal/50">+ {{ formatMoney(state.currency === 'USD' ? option.extraPriceUsd : option.extraPriceEtb, state.currency) }}</span></button></div></div>
                <p v-if="error" class="my-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ t(error, errorReplacements) }}</p>
                <div class="flex flex-col gap-3 sm:flex-row"><div class="flex h-12 items-center justify-between rounded-full border border-charcoal/20 bg-white px-2 sm:w-32"><button class="icon-btn" :aria-label="t('Decrease quantity')" :disabled="quantity <= 1" @click="quantity = Math.max(1, quantity - 1)"><IconLabel icon="minus" /></button><span class="text-sm font-bold">{{ quantity }}</span><button class="icon-btn" :aria-label="t('Increase quantity')" :disabled="quantity >= product.stock" @click="quantity = Math.min(product.stock, quantity + 1)"><IconLabel icon="plus" /></button></div><button class="btn-gold h-12 flex-1" :disabled="!inStock" @click="addToBag">{{ t('Add gift only · {price}', { price: formatMoney(unitPrice * quantity, state.currency) }) }}</button></div>
                <div class="mt-4 rounded-xl border border-charcoal/10 bg-white p-4"><div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><div><p class="text-sm font-bold text-emerald-dark">{{ t("One bag for gifts and surprises") }}</p><p class="mt-1 text-xs leading-5 text-charcoal/50">{{ t("The button above adds only this gift. Open the bag for the full itemized total.") }}</p></div><button type="button" class="btn-outline shrink-0" @click="state.cartOpen = true">{{ t("Review bag") }}<span v-if="selectionCount"> · {{ selectionCount }}</span></button></div><AppLink href="/surprise-packages" class="mt-3 inline-block text-xs font-bold text-gold-dark underline underline-offset-4"><IconLabel :text='t("Optional: customize a surprise package →")' icon="arrow-right" /></AppLink></div>
                <div class="mt-7 grid grid-cols-3 gap-3 border-t border-charcoal/10 pt-6 text-center"><div v-for="item in assurances" :key="item.title"><span class="mx-auto flex h-8 w-8 items-center justify-center rounded-full bg-gold/15 text-gold-dark"><IconLabel :icon="item.icon" /></span><p class="mt-2 text-[11px] font-semibold leading-snug text-charcoal/60">{{ t(item.title) }}</p></div></div>
            </div>
        </div></section>
        <section class="border-y border-charcoal/10 bg-white"><div class="site-container max-w-4xl py-10"><div class="flex gap-8 border-b border-charcoal/10"><button v-for="section in [{id:'details',label:'Gift Details'},{id:'delivery',label:'Delivery'},{id:'care',label:'Our Promise'}]" :key="section.id" class="border-b-2 px-1 pb-4 text-sm font-bold transition" :class="openSection === section.id ? 'border-gold text-emerald-dark' : 'border-transparent text-charcoal/45'" @click="openSection = section.id">{{ t(section.label) }}</button></div><div class="py-7 text-sm leading-8 text-charcoal/65"><template v-if="openSection === 'details'"><p>{{ product.description }}</p><ul class="mt-4 grid gap-2 sm:grid-cols-2"><li v-for="occasion in product.occasions" :key="occasion" class="flex gap-2"><span class="text-gold-dark"><IconLabel icon="check" /></span> {{ t('Perfect for {occasion}', { occasion: productOccasionLabel(product, occasion).toLowerCase() }) }}</li></ul></template><p v-else-if="openSection === 'delivery'">{{ t("Delivery is available to configured Ethiopian cities. Choose an available date and time window at checkout. You’ll receive tracking updates and consented photo or video proof after delivery.") }}</p><p v-else>{{ t("Every Kima order is quality checked and packed by our team. If something isn’t right, contact us within 24 hours of delivery and we’ll make it right.") }}</p></div></div></section>
        <section v-if="related.length" class="section-space bg-ivory"><div class="site-container"><div class="mb-10 flex items-end justify-between"><div><p class="eyebrow">{{ t("You may also love") }}</p><h2 class="mt-3 font-display text-4xl text-emerald-dark">{{ t("Complete the moment") }}</h2></div><AppLink href="/gifts" class="hidden text-sm font-bold text-gold-dark sm:block"><IconLabel :text='t("View all →")' icon="arrow-right" /></AppLink></div><div class="grid grid-cols-2 gap-5 lg:grid-cols-4"><ProductCard v-for="item in related" :key="item.id" :product="item" /></div></div></section>
    </template>
</StoreLayout></template>
