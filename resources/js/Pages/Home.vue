<script setup lang="ts">
import IconLabel from '@/Components/UI/IconLabel.vue';
import RatingStars from '@/Components/UI/RatingStars.vue';
import { computed, reactive, ref } from 'vue';
import { Camera, Gift, PackageOpen, ShieldCheck } from 'lucide-vue-next';
import StoreLayout from '@/Components/Layout/StoreLayout.vue';
import AppLink from '@/Components/UI/AppLink.vue';
import SectionHeader from '@/Components/UI/SectionHeader.vue';
import ProductCard from '@/Components/ProductCard.vue';
import StarRating from '@/Components/UI/StarRating.vue';
import FormField from '@/Components/UI/FormField.vue';
import AppSelect from '@/Components/UI/AppSelect.vue';
import { usePageTitle } from '@/Composables/usePageTitle';
import { artists, artistServiceLabel, categories, moments, occasionCollections, packageServiceLabel, packages, products } from '@/Lib/data';
import { navigate } from '@/Lib/environment';
import { t } from '@/Lib/i18n';
import { formatMoney } from '@/Lib/pricing';
import { useShop } from '@/Stores/useShop';

usePageTitle('');
const { state } = useShop();
const featured = computed(() => products().filter((product) => product.featured).slice(0, 4));
const heroProduct = computed(() => featured.value[0] ?? products()[0]);
const featuredArtists = computed(() => artists());
const gallery = computed(() => moments().slice(0, 3));
const activeArtist = ref(0);
const activeTestimonial = ref(0);
const currentArtist = computed(() => featuredArtists.value[activeArtist.value]);
const currentTestimonial = computed(() => gallery.value[activeTestimonial.value]);
const occasionOptions = computed(() => [
    { label: 'Any occasion', value: 'all' },
    ...occasionCollections().map((occasion) => ({ label: occasion.name, value: occasion.slug })),
]);
const categoryOptions = computed(() => [{ label: 'All categories', value: 'all' }, ...categories().map((category) => ({ label: category.name, value: category.slug }))]);
const quickFinder = reactive({ occasion: 'all', category: 'all', maxPrice: '' });
const journeySteps = [
    { title: 'Choose their gift', text: 'Browse thoughtful gifts and configure the options they will love.', icon: Gift },
    { title: 'Design the surprise', text: 'Choose a package, extras, artist, and a live-checked date.', icon: PackageOpen },
    { title: 'Pay & track securely', text: 'Check out with Chapa in ETB or USD and follow all seven stages.', icon: ShieldCheck },
    { title: 'Share the moment', text: 'We deliver with care, then share consented photo and video proof.', icon: Camera },
];

function findGift(): void {
    const params = new URLSearchParams();
    if (quickFinder.category !== 'all') params.set('category', quickFinder.category);
    if (quickFinder.maxPrice) params.set('max_price', quickFinder.maxPrice);
    const query = params.size ? `?${params.toString()}` : '';
    if (quickFinder.occasion !== 'all') {
        navigate(`/occasions/${encodeURIComponent(quickFinder.occasion)}${query}`);
        return;
    }
    navigate(`/gifts${query}`);
}

function rotateArtist(direction: number): void {
    if (!featuredArtists.value.length) return;
    activeArtist.value = (activeArtist.value + direction + featuredArtists.value.length) % featuredArtists.value.length;
}
</script>

<template><StoreLayout>
    <section class="relative overflow-hidden bg-ivory">
        <div class="pointer-events-none absolute -left-32 top-20 h-96 w-96 rounded-full bg-gold/10 blur-3xl" />
        <div class="site-container grid min-h-[650px] items-center gap-12 py-14 lg:grid-cols-[0.92fr_1.08fr] lg:py-16">
            <div class="relative z-10 max-w-xl">
                <p class="eyebrow" data-hero>{{ t("Thoughtful gifts. Unforgettable moments.") }}</p>
                <h1 class="mt-6 font-display text-[48px] font-medium leading-[1.06] tracking-[-0.035em] text-emerald-dark sm:text-6xl lg:text-[70px]" data-hero>{{ t("Send Love.") }}<br /><span class="italic text-gold-dark">{{ t("Create Memories.") }}</span></h1>
                <p class="mt-6 max-w-lg text-base leading-8 text-charcoal/65 sm:text-lg" data-hero>{{ t("From beautiful gifts to personal artist surprises, we help you make someone’s day — wherever you are in the world.") }}</p>
                <div class="mt-8 flex flex-col gap-3 sm:flex-row" data-hero><AppLink href="/gifts" class="btn-gold px-7">{{ t("Shop Thoughtful Gifts") }} <span aria-hidden="true"><IconLabel icon="arrow-right" /></span></AppLink><AppLink href="/surprise-packages" class="btn-outline px-7">{{ t("Plan a Surprise") }}</AppLink></div>
                <div class="mt-10 flex flex-wrap gap-x-7 gap-y-3 border-t border-charcoal/10 pt-6 text-xs font-medium text-charcoal/55" data-hero><span class="flex items-center gap-2"><span class="text-gold"><IconLabel icon="check" /></span> {{ t("Delivery across Ethiopia") }}</span><span class="flex items-center gap-2"><span class="text-gold"><IconLabel icon="check" /></span> {{ t("Secure Chapa payments") }}</span><span class="flex items-center gap-2"><span class="text-gold"><IconLabel icon="check" /></span> {{ t("Photo & video proof") }}</span></div>
            </div>
            <div class="relative mx-auto w-full max-w-[650px] lg:mx-0" data-hero>
                <div class="absolute -right-5 -top-5 h-28 w-28 rounded-full border border-gold/40 sm:-right-8 sm:top-0 sm:h-40 sm:w-40" />
                <div class="relative ml-auto aspect-[5/5.4] w-[92%] overflow-hidden rounded-t-[180px] rounded-b-2xl shadow-luxury sm:rounded-t-[240px]"><img :src="heroProduct?.image || '/images/hero-surprise.jpg'" :alt="heroProduct?.name || t('A carefully prepared Kima gift surprise')" class="h-full w-full object-cover" /><div class="absolute inset-0 bg-gradient-to-t from-emerald-deep/35 via-transparent to-transparent" /></div>
                <div v-if="heroProduct" class="absolute -left-1 bottom-10 max-w-[250px] rounded-2xl border border-white/70 bg-ivory/95 p-4 shadow-luxury backdrop-blur sm:-left-6 sm:bottom-16 sm:p-5" data-hero><div class="flex items-center gap-3"><img :src="heroProduct.image" alt="" class="h-14 w-14 rounded-xl object-cover" /><div><p class="text-[10px] font-bold uppercase tracking-widest text-gold-dark">{{ t("Made to be remembered") }}</p><p class="mt-1 font-display text-lg leading-tight text-emerald-dark">{{ heroProduct.name }}</p></div></div><AppLink :href="`/gifts/${heroProduct.slug}`" class="mt-3 inline-flex text-xs font-bold text-emerald-dark underline decoration-gold underline-offset-4"><IconLabel :text='t("Configure this gift →")' icon="arrow-right" /></AppLink></div>
                <div class="absolute right-0 top-10 rounded-full border border-gold/30 bg-emerald-dark px-4 py-2 text-[10px] font-bold uppercase tracking-[0.18em] text-gold shadow-lg sm:right-2">{{ t("With love, always") }}</div>
            </div>
        </div>
    </section>

    <section class="border-y border-charcoal/10 bg-white"><div class="site-container py-7"><form class="grid gap-4 rounded-2xl bg-cream/70 p-4 md:grid-cols-[1fr_1fr_1fr_auto] md:items-end" data-reveal @submit.prevent="findGift"><FormField label="1. Occasion" for="quick-occasion"><AppSelect id="quick-occasion" v-model="quickFinder.occasion" :options="occasionOptions" :searchable="false" /></FormField><FormField label="2. Gift category" for="quick-category"><AppSelect id="quick-category" v-model="quickFinder.category" :options="categoryOptions" /></FormField><FormField :label="t('3. Maximum budget ({currency})', { currency: state.currency })" for="quick-budget"><input id="quick-budget" v-model="quickFinder.maxPrice" type="number" min="0" step="1" class="field bg-white" :placeholder="t('Any budget')" /></FormField><button class="btn-forest min-h-12" type="submit"><IconLabel :text='t("Find their gift →")' icon="arrow-right" /></button></form></div></section>

    <section id="occasions" class="section-space border-b border-charcoal/10 bg-cream/50"><div class="site-container"><SectionHeader eyebrow="Shop by occasion" title="One collection for the moment" description="Start with gifts, packages, add-ons, and artists curated for the occasion—then keep everything together in one bag." /><div v-if="occasionCollections().length" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4"><AppLink v-for="occasion in occasionCollections().slice(0, 4)" :key="occasion.id" :href="`/occasions/${occasion.slug}`" class="group overflow-hidden rounded-2xl border border-charcoal/10 bg-white shadow-sm transition duration-300 hover:-translate-y-1 hover:border-gold/50 hover:shadow-luxury" data-reveal><div class="relative aspect-[4/3] overflow-hidden bg-sand"><img :src="occasion.image || '/images/hero-surprise.jpg'" :alt="t('{occasion} gifts and surprises', { occasion: occasion.name })" class="h-full w-full object-cover transition duration-700 group-hover:scale-105" loading="lazy" /><span class="absolute right-3 top-3 rounded-full bg-emerald-deep/90 px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-gold">{{ t('{count} curated packages', { count: occasion.packageCount }) }}</span></div><div class="p-5"><h3 class="font-display text-2xl text-emerald-dark">{{ occasion.name }}</h3><p class="mt-2 line-clamp-2 min-h-10 text-xs leading-5 text-charcoal/55">{{ occasion.description }}</p><p v-if="occasion.packageCount" class="mt-4 text-xs font-bold text-gold-dark">{{ t('Packages from {price}', { price: formatMoney(state.currency === 'USD' ? occasion.startingPriceUsd ?? 0 : occasion.startingPriceEtb ?? 0, state.currency) }) }}</p><span class="mt-4 inline-block text-xs font-bold text-emerald-dark underline decoration-gold underline-offset-4"><IconLabel :text='t("Explore gifts &amp; surprises →")' icon="arrow-right" /></span></div></AppLink></div><p v-else class="rounded-xl border border-dashed border-charcoal/20 bg-white p-8 text-center text-sm text-charcoal/55">{{ t("Curated occasion collections will appear here once published.") }}</p></div></section>

    <section class="section-space bg-ivory"><div class="site-container"><SectionHeader eyebrow="Find their perfect gift" title="A little something for every story" description="Thoughtfully selected gifts for life’s biggest moments and smallest reasons to smile." /><div class="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-6"><AppLink v-for="category in categories()" :key="category.id" :href="`/gifts?category=${category.slug}`" class="group text-center" data-reveal><div class="relative mx-auto aspect-square overflow-hidden rounded-full border-4 border-white shadow-md transition duration-500 group-hover:-translate-y-2 group-hover:border-gold/40 group-hover:shadow-luxury"><img :src="category.image" :alt="category.name" class="h-full w-full object-cover transition duration-700 group-hover:scale-110" loading="lazy" /></div><h3 class="mt-4 text-xs font-bold leading-snug text-emerald-dark sm:text-sm">{{ category.name }}</h3><span class="mt-2 inline-block text-[10px] font-semibold uppercase tracking-wider text-gold-dark opacity-0 transition group-hover:opacity-100"><IconLabel :text='t("Explore →")' icon="arrow-right" /></span></AppLink></div></div></section>

    <section class="section-space bg-white"><div class="site-container"><SectionHeader eyebrow="Standard · VIP · VVIP" title="Choose how big the moment feels" description="Compare coordination, presentation, and artist-assisted experiences. Every tier uses current database pricing in ETB and USD." /><div class="grid gap-6 lg:grid-cols-3"><article v-for="item in packages()" :key="item.id" class="relative flex flex-col rounded-2xl border-2 bg-ivory p-7" :class="item.popular ? 'border-gold shadow-gold' : 'border-charcoal/10'" data-reveal><span v-if="item.popular" class="absolute -top-3 left-1/2 -translate-x-1/2 rounded-full bg-gold px-4 py-1 text-[10px] font-bold uppercase tracking-widest text-emerald-dark">{{ t("Most loved") }}</span><p class="text-[11px] font-bold uppercase tracking-[0.2em] text-gold-dark">{{ t(item.tier) }}</p><h3 class="mt-4 font-display text-3xl text-emerald-dark">{{ item.name }}</h3><p class="mt-2 min-h-12 text-sm italic leading-6 text-charcoal/55">{{ item.tagline }}</p><p class="mt-5 font-display text-3xl font-semibold text-emerald-dark">{{ formatMoney(state.currency === 'USD' ? item.priceUsd : item.priceEtb, state.currency) }}</p><p class="mt-1 text-xs text-charcoal/40">{{ t('{currency} {price} also available', { currency: state.currency === 'USD' ? 'ETB' : 'USD', price: (state.currency === 'USD' ? item.priceEtb : item.priceUsd).toLocaleString() }) }}</p><ul class="mb-7 mt-6 flex-1 space-y-3 border-t border-charcoal/10 pt-6"><li v-for="service in item.includedServices" :key="service" class="flex gap-3 text-sm leading-6 text-charcoal/65"><span class="text-gold-dark"><IconLabel icon="check" /></span>{{ packageServiceLabel(item, service) }}</li></ul><AppLink :href="`/surprise-packages?tier=${item.tier}`" class="btn-forest w-full"><IconLabel :text="t('Configure {tier} →', { tier: t(item.tier) })" icon="arrow-right" /></AppLink></article></div><p v-if="!packages().length" class="rounded-xl border border-dashed border-charcoal/20 p-8 text-center text-sm text-charcoal/55">{{ t("Surprise packages will appear here once they are published.") }}</p></div></section>

    <section class="section-space bg-ivory"><div class="site-container"><div class="mb-10 flex flex-col justify-between gap-5 sm:flex-row sm:items-end" data-reveal><div><p class="eyebrow">{{ t("Loved by our customers") }}</p><h2 class="mt-4 font-display text-4xl text-emerald-dark md:text-5xl">{{ t("Gifts that say it all") }}</h2></div><AppLink href="/gifts" class="btn-outline self-start sm:self-auto">{{ t("View all gifts") }} <span><IconLabel icon="arrow-right" /></span></AppLink></div><div class="grid grid-cols-2 gap-x-4 gap-y-10 sm:gap-6 lg:grid-cols-4"><ProductCard v-for="product in featured" :key="product.id" :product="product" /></div></div></section>

    <section class="section-space border-y border-charcoal/10 bg-[#f5f1e8]">
        <div class="site-container">
            <div class="mb-10 grid gap-5 lg:grid-cols-[1fr_auto] lg:items-end" data-reveal>
                <div class="max-w-2xl">
                    <p class="eyebrow">{{ t("Simple from near or far") }}</p>
                    <h2 class="mt-4 font-display text-4xl leading-tight text-emerald-dark md:text-5xl">{{ t("From your heart to their doorstep") }}</h2>
                    <p class="mt-4 text-base leading-7 text-charcoal/65">{{ t("Four careful steps, with updates at every stage.") }}</p>
                </div>
                <div class="hidden h-px w-40 bg-gradient-to-r from-gold/60 to-transparent lg:block" aria-hidden="true" />
            </div>
            <ol class="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                <li v-for="(step, index) in journeySteps" :key="step.title" class="group relative overflow-hidden rounded-2xl border border-charcoal/10 bg-white p-6 shadow-[0_8px_30px_rgba(32,42,36,0.05)] transition duration-300 hover:-translate-y-1 hover:border-gold/45 hover:shadow-luxury" data-reveal>
                    <div class="flex items-center justify-between">
                        <span class="flex h-12 w-12 items-center justify-center rounded-xl bg-emerald-dark text-gold transition duration-300 group-hover:bg-gold group-hover:text-emerald-dark"><component :is="step.icon" class="h-5 w-5" :stroke-width="1.7" aria-hidden="true" /></span>
                        <span class="font-display text-sm font-semibold tracking-widest text-charcoal/25">0{{ index + 1 }}</span>
                    </div>
                    <h3 class="mt-6 font-display text-xl leading-snug text-emerald-dark">{{ t(step.title) }}</h3>
                    <p class="mt-3 text-sm leading-6 text-charcoal/65">{{ t(step.text) }}</p>
                    <span class="mt-5 block h-0.5 w-8 rounded-full bg-gold/70 transition-all duration-300 group-hover:w-14" aria-hidden="true" />
                </li>
            </ol>
        </div>
    </section>

    <section class="section-space overflow-hidden bg-cream/60"><div class="site-container"><SectionHeader eyebrow="Kima artist surprises" title="A personal touch only they can give" description="Meet our featured artists, explore their services, and check live date availability." /><div v-if="currentArtist" class="grid items-center gap-10 lg:grid-cols-2" data-reveal><div class="relative"><div class="aspect-[4/4.3] overflow-hidden rounded-2xl shadow-luxury"><img :src="currentArtist.avatar" :alt="currentArtist.name" class="h-full w-full object-cover object-top" loading="lazy" /></div><div class="absolute -bottom-6 -right-2 rounded-2xl bg-emerald-dark p-5 text-ivory shadow-xl sm:-right-6"><p class="text-[10px] font-bold uppercase tracking-widest text-gold">{{ t("Verified Kima artist") }}</p><p class="mt-1 font-display text-2xl">{{ t(currentArtist.role) }}</p></div></div><div class="lg:pl-8"><p class="eyebrow">{{ t('Featured artist · {current} / {total}', { current: activeArtist + 1, total: featuredArtists.length }) }}</p><h3 class="mt-4 font-display text-4xl text-emerald-dark">{{ currentArtist.name }}</h3><p class="mt-5 line-clamp-4 text-base leading-8 text-charcoal/65">{{ currentArtist.bio }}</p><div class="mt-5 flex flex-wrap gap-2"><span v-for="service in currentArtist.services.slice(0, 3)" :key="service" class="rounded-full bg-white px-3 py-1 text-xs text-charcoal/60">{{ artistServiceLabel(currentArtist, service) }}</span></div><div class="mt-8 flex flex-wrap items-center gap-3"><AppLink :href="`/artists/${currentArtist.slug}`" class="btn-forest">{{ t("View profile & availability") }}</AppLink><button class="icon-btn border border-charcoal/15 bg-white" :aria-label="t('Previous featured artist')" @click="rotateArtist(-1)"><IconLabel icon="arrow-left" /></button><button class="icon-btn border border-charcoal/15 bg-white" :aria-label="t('Next featured artist')" @click="rotateArtist(1)"><IconLabel icon="arrow-right" /></button></div></div></div><p v-else class="rounded-xl border border-dashed border-charcoal/20 bg-white p-8 text-center text-sm text-charcoal/55">{{ t("Featured artists will appear here once published.") }}</p></div></section>

    <section class="section-space bg-ivory"><div class="site-container"><SectionHeader eyebrow="Captured moments" title="Real people. Real smiles." description="Consented delivery photos, celebration videos, and diaspora/local customer reviews." /><div class="grid gap-6 md:grid-cols-3"><AppLink v-for="moment in gallery" :key="moment.id" :href="`/captured-moments?moment=${moment.id}`" class="group relative aspect-[4/4.6] overflow-hidden rounded-2xl" data-reveal><video v-if="moment.mediaType === 'video'" :src="moment.videoUrl || moment.media" :poster="moment.videoUrl ? moment.media : undefined" muted preload="metadata" class="h-full w-full object-cover transition duration-700 group-hover:scale-105" /><img v-else :src="moment.media" :alt="moment.title" class="h-full w-full object-cover transition duration-700 group-hover:scale-105" loading="lazy" /><div class="absolute inset-0 bg-gradient-to-t from-emerald-deep/90 via-emerald-deep/10 to-transparent" /><span v-if="moment.mediaType === 'video'" class="absolute right-4 top-4 rounded-full bg-gold px-3 py-1 text-xs font-bold text-emerald-dark"><IconLabel :text='t("▶ Video")' icon="play" /></span><div class="absolute bottom-0 p-6 text-ivory"><div class="mb-3 text-sm tracking-[0.2em] text-gold"><RatingStars :rating="moment.rating" star-class="h-3.5 w-3.5" /></div><p class="font-display text-xl italic leading-relaxed">“{{ moment.quote }}”</p><p class="mt-4 text-xs font-bold uppercase tracking-wider">{{ moment.customerName }} <span class="font-normal text-ivory/60">· {{ moment.customerLocation }}</span></p></div></AppLink></div><p v-if="!gallery.length" class="rounded-xl border border-dashed border-charcoal/20 bg-white p-8 text-center text-sm text-charcoal/55">{{ t("Approved captured moments will appear here.") }}</p></div></section>

    <section v-if="currentTestimonial" class="bg-white py-16"><div class="site-container max-w-4xl text-center" data-reveal><StarRating :rating="currentTestimonial.rating" class="justify-center" /><blockquote class="mt-6 font-display text-2xl italic leading-relaxed text-emerald-dark sm:text-3xl">“{{ currentTestimonial.quote }}”</blockquote><p class="mt-5 text-sm font-bold text-charcoal">{{ currentTestimonial.customerName }} <span class="font-normal text-charcoal/45">— {{ currentTestimonial.customerLocation }}</span></p><div class="mt-6 flex justify-center gap-2"><button v-for="(_,index) in gallery" :key="index" class="h-2 rounded-full transition-all" :class="activeTestimonial === index ? 'w-8 bg-gold' : 'w-2 bg-charcoal/20'" :aria-label="t('Show testimonial {index}', { index: index + 1 })" @click="activeTestimonial = index" /></div></div></section>

    <section class="bg-gold"><div class="site-container flex flex-col items-center justify-between gap-6 py-10 text-center md:flex-row md:text-left"><div><h2 class="font-display text-3xl text-emerald-deep">{{ t("Someone special comes to mind?") }}</h2><p class="mt-2 text-sm text-emerald-deep/70">{{ t("Let’s make their day. We’ll handle the details.") }}</p></div><AppLink href="/gifts" class="btn-forest shrink-0">{{ t("Find their gift") }} <span><IconLabel icon="arrow-right" /></span></AppLink></div></section>
</StoreLayout></template>
