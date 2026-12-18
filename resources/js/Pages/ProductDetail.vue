<script setup lang="ts">
import { computed, ref } from 'vue';
import StoreLayout from '@/Components/Layout/StoreLayout.vue';
import AppLink from '@/Components/UI/AppLink.vue';
import ProductCard from '@/Components/ProductCard.vue';
import StarRating from '@/Components/UI/StarRating.vue';
import { usePageTitle } from '@/Composables/usePageTitle';
import { findProduct, products } from '@/Lib/data';
import { useShop } from '@/Stores/useShop';
import { compareAtPrice, discountPercent, formatMoney, productPrice, selectedOptionsPrice } from '@/Lib/pricing';

const slug = window.location.pathname.split('/').filter(Boolean).pop();
const product = computed(() => findProduct(slug) ?? products()[0]!);
usePageTitle(computed(() => product.value.name));
const { state, addItem } = useShop();
const selectedImage = ref(product.value.image);
const quantity = ref(1);
const selected = ref<Record<string, number>>({});
const error = ref('');
const openSection = ref('details');
const unitPrice = computed(() => productPrice(product.value, state.currency) + selectedOptionsPrice(product.value, selected.value, state.currency));
const compare = computed(() => compareAtPrice(product.value, state.currency));
const discount = computed(() => discountPercent(product.value, state.currency));
const related = computed(() => products().filter((item) => item.id !== product.value.id && item.categorySlug === product.value.categorySlug).concat(products().filter((item) => item.id !== product.value.id && item.categorySlug !== product.value.categorySlug)).slice(0, 4));

function chooseDefaultOptions() {
    product.value.attributes.forEach((attribute) => { if (attribute.required && attribute.options[0]) selected.value[attribute.id] = attribute.options[0].id; });
}
chooseDefaultOptions();

function addToBag() {
    const missing = product.value.attributes.find((attribute) => attribute.required && !selected.value[attribute.id]);
    if (missing) { error.value = `Please choose ${missing.name.toLowerCase()}.`; return; }
    error.value = '';
    addItem(product.value, quantity.value, selected.value);
}
</script>

<template><StoreLayout>
    <div class="border-b border-charcoal/10 bg-white"><nav class="site-container flex items-center gap-2 overflow-x-auto whitespace-nowrap py-4 text-xs text-charcoal/50" aria-label="Breadcrumb"><AppLink href="/" class="hover:text-gold-dark">Home</AppLink><span>/</span><AppLink href="/products" class="hover:text-gold-dark">Gifts</AppLink><span>/</span><AppLink :href="`/products?category=${product.categorySlug}`" class="hover:text-gold-dark">{{ product.category }}</AppLink><span>/</span><span class="text-emerald-dark">{{ product.name }}</span></nav></div>
    <section class="bg-ivory py-10 lg:py-16"><div class="site-container grid gap-10 lg:grid-cols-2 lg:gap-16">
        <div data-hero><div class="relative aspect-square overflow-hidden rounded-2xl bg-sand shadow-sm"><img :src="selectedImage" :alt="product.name" class="h-full w-full object-cover" /><span v-if="discount" class="absolute left-5 top-5 rounded-full bg-gold px-4 py-2 text-xs font-bold uppercase tracking-wider text-emerald-dark">Save {{ discount }}%</span><button class="absolute bottom-5 right-5 flex h-11 w-11 items-center justify-center rounded-full bg-ivory/90 text-emerald-dark shadow-md" aria-label="Add to favorites">♡</button></div><div class="mt-4 grid grid-cols-4 gap-3"><button v-for="image in product.gallery" :key="image" class="aspect-square overflow-hidden rounded-xl border-2 bg-sand transition" :class="selectedImage === image ? 'border-gold' : 'border-transparent opacity-70 hover:opacity-100'" :aria-label="`View ${product.name} image`" @click="selectedImage = image"><img :src="image" alt="" class="h-full w-full object-cover" /></button></div></div>
        <div class="lg:py-4" data-hero><p class="eyebrow">{{ product.category }}</p><h1 class="mt-4 font-display text-4xl font-medium leading-tight text-emerald-dark sm:text-5xl lg:text-[56px]">{{ product.name }}</h1><div class="mt-4"><StarRating :rating="product.rating" :reviews="product.reviews" /></div><p class="mt-6 text-base leading-8 text-charcoal/65">{{ product.shortDescription }}</p><div class="mt-6 flex flex-wrap items-baseline gap-3"><span class="font-display text-3xl font-semibold text-emerald-dark">{{ formatMoney(unitPrice, state.currency) }}</span><span v-if="compare" class="text-lg text-charcoal/35 line-through">{{ formatMoney(compare, state.currency) }}</span><span class="rounded-full bg-emerald/10 px-3 py-1 text-xs font-semibold text-emerald">In stock</span></div><p class="mt-2 text-xs text-charcoal/45">Tax included. Delivery and surprise options calculated at checkout.</p>
            <div class="my-7 h-px bg-charcoal/10" />
            <div v-for="attribute in product.attributes" :key="attribute.id" class="mb-6"><div class="mb-3 flex items-center justify-between"><label class="field-label mb-0" :for="`attribute-${attribute.id}`">{{ attribute.name }} <span v-if="attribute.required" class="required">*</span></label><span class="text-xs text-charcoal/40">{{ attribute.required ? 'Required' : 'Optional' }}</span></div><div class="grid gap-2 sm:grid-cols-2"><button v-for="option in attribute.options" :key="option.id" type="button" class="rounded-xl border px-4 py-3 text-left transition" :class="Number(selected[attribute.id]) === option.id ? 'border-gold bg-gold/10 ring-1 ring-gold' : 'border-charcoal/15 bg-white hover:border-gold/60'" @click="selected[attribute.id] = option.id"><span class="flex items-center justify-between gap-3 text-sm font-semibold text-emerald-dark"><span>{{ option.label }}</span><span v-if="Number(selected[attribute.id]) === option.id" class="text-gold-dark">✓</span></span><span v-if="state.currency === 'USD' ? option.extraPriceUsd : option.extraPriceEtb" class="mt-1 block text-xs text-charcoal/50">+ {{ formatMoney(state.currency === 'USD' ? option.extraPriceUsd : option.extraPriceEtb, state.currency) }}</span></button></div></div>
            <div v-if="!product.attributes.length" class="mb-6 rounded-xl border border-charcoal/10 bg-white p-4"><label class="field-label" for="gift-note">Gift note <span class="font-normal text-charcoal/40">(optional)</span></label><textarea id="gift-note" class="field min-h-20 resize-none" placeholder="Write something from the heart…" /></div>
            <p v-if="error" class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ error }}</p>
            <div class="flex flex-col gap-3 sm:flex-row"><div class="flex h-12 items-center justify-between rounded-full border border-charcoal/20 bg-white px-2 sm:w-32"><button class="icon-btn" aria-label="Decrease quantity" @click="quantity = Math.max(1, quantity - 1)">−</button><span class="text-sm font-bold">{{ quantity }}</span><button class="icon-btn" aria-label="Increase quantity" @click="quantity = Math.min(product.stock, quantity + 1)">+</button></div><button class="btn-gold h-12 flex-1" @click="addToBag">Add to Gift Bag · {{ formatMoney(unitPrice * quantity, state.currency) }}</button></div>
            <div class="mt-7 grid grid-cols-3 gap-3 border-t border-charcoal/10 pt-6 text-center"><div v-for="item in [{title:'Carefully packed',icon:'✓'},{title:'Nationwide delivery',icon:'↗'},{title:'Secure payment',icon:'◇'}]" :key="item.title"><span class="mx-auto flex h-8 w-8 items-center justify-center rounded-full bg-gold/15 text-gold-dark">{{ item.icon }}</span><p class="mt-2 text-[11px] font-semibold leading-snug text-charcoal/60">{{ item.title }}</p></div></div>
        </div>
    </div></section>
    <section class="border-y border-charcoal/10 bg-white"><div class="site-container max-w-4xl py-10"><div class="flex gap-8 border-b border-charcoal/10"><button v-for="section in [{id:'details',label:'Gift Details'},{id:'delivery',label:'Delivery'},{id:'care',label:'Our Promise'}]" :key="section.id" class="border-b-2 px-1 pb-4 text-sm font-bold transition" :class="openSection === section.id ? 'border-gold text-emerald-dark' : 'border-transparent text-charcoal/45'" @click="openSection = section.id">{{ section.label }}</button></div><div class="py-7 text-sm leading-8 text-charcoal/65"><template v-if="openSection === 'details'"><p>{{ product.description }}</p><ul class="mt-4 grid gap-2 sm:grid-cols-2"><li v-for="occasion in product.occasions" :key="occasion" class="flex gap-2"><span class="text-gold-dark">✓</span> Perfect for {{ occasion.toLowerCase() }}</li></ul></template><p v-else-if="openSection === 'delivery'">We deliver throughout Addis Ababa and to major cities across Ethiopia. Choose your preferred date and time window at checkout. You’ll receive tracking updates and photo proof after delivery.</p><p v-else>Every Kima order is quality checked and packed by our team. If something isn’t right, contact us within 24 hours of delivery and we’ll make it right.</p></div></div></section>
    <section v-if="related.length" class="section-space bg-ivory"><div class="site-container"><div class="mb-10 flex items-end justify-between"><div><p class="eyebrow">You may also love</p><h2 class="mt-3 font-display text-4xl text-emerald-dark">Complete the moment</h2></div><AppLink href="/products" class="hidden text-sm font-bold text-gold-dark sm:block">View all →</AppLink></div><div class="grid grid-cols-2 gap-5 lg:grid-cols-4"><ProductCard v-for="item in related" :key="item.id" :product="item" /></div></div></section>
</StoreLayout></template>
