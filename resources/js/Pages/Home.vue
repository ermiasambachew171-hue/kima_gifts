<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import StoreLayout from '@/Components/Layout/StoreLayout.vue';
import AppLink from '@/Components/UI/AppLink.vue';
import IconLabel from '@/Components/UI/IconLabel.vue';
import RatingStars from '@/Components/UI/RatingStars.vue';
import { usePageTitle } from '@/Composables/usePageTitle';
import { allCategories, allOccasionCollections, moments } from '@/Lib/data';
import { t } from '@/Lib/i18n';
import { siteConfiguration } from '@/Lib/siteConfiguration';

usePageTitle('');
const configuration = computed(() => siteConfiguration());
const occasions = computed(() => [...allOccasionCollections()].sort((a, b) =>
    Number(b.featured) - Number(a.featured) || a.sortOrder - b.sortOrder || a.name.localeCompare(b.name)));
const heroOccasions = computed(() => {
    const featured = occasions.value.filter((occasion) => occasion.featured);
    return (featured.length ? featured : occasions.value).slice(0, 6);
});
const configuredHeroSlides = computed(() => configuration.value.heroSlides);
const hasConfiguredHero = computed(() => configuredHeroSlides.value.length > 0);
const activeHero = ref(0);
const activeConfiguredHero = computed(() => configuredHeroSlides.value[activeHero.value] ?? configuredHeroSlides.value[0] ?? null);
const heroOccasion = computed(() => heroOccasions.value[activeHero.value] ?? heroOccasions.value[0] ?? occasions.value[0] ?? null);
const heroVideo = computed(() => activeConfiguredHero.value ? null : heroOccasion.value?.video || '/media/kima-hero.mp4');
const heroPoster = computed(() => activeConfiguredHero.value?.image || heroOccasion.value?.image || '/images/hero-surprise.jpg');
const heroControlItems = computed(() => hasConfiguredHero.value
    ? configuredHeroSlides.value.map((slide, index) => ({ id: `slide-${index}`, label: slide.title }))
    : heroOccasions.value.map((occasion) => ({ id: occasion.id, label: occasion.name })));
const showPrimaryCta = computed(() => !activeConfiguredHero.value
    || !!(activeConfiguredHero.value.buttonText && activeConfiguredHero.value.buttonLink));
const showSecondaryCta = computed(() => !activeConfiguredHero.value
    || !!(activeConfiguredHero.value.secondaryButtonText && activeConfiguredHero.value.secondaryButtonLink));
const primaryCtaText = computed(() => activeConfiguredHero.value?.buttonText || t('Shop Thoughtful Gifts'));
const primaryCtaLink = computed(() => activeConfiguredHero.value?.buttonLink || '/gifts');
const secondaryCtaText = computed(() => activeConfiguredHero.value?.secondaryButtonText || t('Plan an Occasion Surprise'));
const secondaryCtaLink = computed(() => activeConfiguredHero.value?.secondaryButtonLink || '/#occasions');
const gallery = computed(() => moments().slice(0, 3));
const categoryList = computed(() => allCategories());

watch(() => [configuredHeroSlides.value.length, heroOccasions.value.length], () => {
    const count = hasConfiguredHero.value ? configuredHeroSlides.value.length : heroOccasions.value.length;
    if (activeHero.value >= count) activeHero.value = 0;
});
function selectHero(index: number): void {
    activeHero.value = index;
}
function stepHero(direction: number): void {
    const count = heroControlItems.value.length;
    if (count > 1) activeHero.value = (activeHero.value + direction + count) % count;
}
</script>

<template><StoreLayout>
    <section class="home-hero" :aria-label="`${configuration.appTitle} — ${t('Featured occasions')}`">
        <img :key="heroPoster" :src="heroPoster" alt="" class="home-hero__fallback" />
        <video
            v-if="heroVideo"
            :key="activeConfiguredHero?.title ?? heroOccasion?.id ?? 'kima-default'"
            class="home-hero__video"
            :src="heroVideo || undefined"
            :poster="heroPoster"
            autoplay
            muted
            loop
            playsinline
            preload="metadata"
            aria-hidden="true"
        />
        <div class="home-hero__shade" />
        <div class="site-container home-hero__content" :aria-live="hasConfiguredHero ? 'polite' : undefined">
            <div class="max-w-2xl">
                <p class="eyebrow text-gold" data-hero>{{ activeConfiguredHero ? configuration.appSlogan : t('Thoughtful gifts. Unforgettable moments.') }}</p>
                <h1 class="mt-3 font-display text-4xl leading-[1.08] tracking-[-0.03em] text-white sm:text-5xl lg:text-6xl" data-hero>
                    <template v-if="activeConfiguredHero">{{ activeConfiguredHero.title }}</template>
                    <template v-else>{{ t('Send Love.') }}<br /><span class="italic text-gold">{{ t('Create Memories.') }}</span></template>
                </h1>
                <p v-if="!activeConfiguredHero || activeConfiguredHero.description" class="mt-3 max-w-xl text-sm leading-6 text-ivory/75 sm:text-base" data-hero>{{ activeConfiguredHero ? activeConfiguredHero.description : t('Occasion gift bundles and personal surprises delivered across Ethiopia—with secure payment and photo or video proof.') }}</p>
                <div class="mt-5 flex flex-wrap gap-2" data-hero>
                    <AppLink v-if="showPrimaryCta" :href="primaryCtaLink" class="btn-gold min-h-10 px-5 py-2 text-xs">{{ primaryCtaText }} <IconLabel icon="arrow-right" /></AppLink>
                    <AppLink v-if="showSecondaryCta" :href="secondaryCtaLink" class="btn-light-outline min-h-10 px-5 py-2 text-xs">{{ secondaryCtaText }}</AppLink>
                </div>
                <div class="mt-4 flex flex-wrap gap-x-4 gap-y-1 text-[10px] font-semibold text-ivory/65">
                    <span class="inline-flex items-center gap-1"><IconLabel icon="check" />{{ t('Delivery across Ethiopia') }}</span><span class="inline-flex items-center gap-1"><IconLabel icon="check" />{{ t('Secure Chapa payments') }}</span><span class="inline-flex items-center gap-1"><IconLabel icon="check" />{{ t('Photo & video proof') }}</span>
                </div>
            </div>
            <div v-if="heroControlItems.length" class="home-hero__occasions" :aria-label="hasConfiguredHero ? t('Homepage slides') : t('Featured occasions')">
                <p>{{ hasConfiguredHero ? t('Homepage slides') : t('Featured right now') }}<span v-if="!hasConfiguredHero && heroOccasion"> · {{ heroOccasion.name }}</span></p>
                <div class="mt-2 flex flex-wrap items-center gap-1.5">
                    <button v-if="heroControlItems.length > 1" type="button" class="home-hero__slider-arrow" :aria-label="t('Previous slide')" @click="stepHero(-1)"><IconLabel icon="arrow-left" /></button>
                    <button v-for="(item, index) in heroControlItems" :key="item.id" type="button" class="home-hero__occasion-tab" :class="{ 'home-hero__occasion-tab--active': activeHero === index }" :aria-label="hasConfiguredHero ? t('Show slide {number}: {title}', { number: index + 1, title: item.label }) : item.label" :aria-pressed="activeHero === index" @click="selectHero(index)">{{ hasConfiguredHero ? index + 1 : item.label }}</button>
                    <button v-if="heroControlItems.length > 1" type="button" class="home-hero__slider-arrow" :aria-label="t('Next slide')" @click="stepHero(1)"><IconLabel icon="arrow-right" /></button>
                </div>
            </div>
        </div>
    </section>

    <section id="occasions" class="home-discovery">
        <div class="site-container py-5 sm:py-6">
            <div class="mb-3 flex items-end justify-between gap-3">
                <div><p class="eyebrow">{{ t('Start with the moment') }}</p><h2 class="mt-1 font-display text-2xl text-emerald-dark sm:text-3xl">{{ t('Occasions & categories') }}</h2></div>
                <AppLink href="/gifts" class="shrink-0 text-[11px] font-bold text-gold-dark underline underline-offset-4"><IconLabel :text="t('All gifts')" icon="arrow-right" /></AppLink>
            </div>

            <div v-if="occasions.length" class="home-occasion-grid">
                <article v-for="occasion in occasions" :key="occasion.id" class="home-occasion-card">
                    <AppLink :href="`/occasions/${occasion.slug}`" class="home-occasion-card__image-link">
                        <img :src="occasion.image || '/images/hero-surprise.jpg'" :alt="t('{occasion} gifts and surprises', { occasion: occasion.name })" class="home-occasion-card__image" loading="lazy" />
                        <span v-if="occasion.featured" class="home-occasion-card__badge">{{ t('Featured') }}</span>
                    </AppLink>
                    <div class="p-2.5">
                        <h3 class="truncate font-display text-lg text-emerald-dark"><AppLink :href="`/occasions/${occasion.slug}`">{{ occasion.name }}</AppLink></h3>
                        <p class="mt-1 line-clamp-2 min-h-8 text-[10px] leading-4 text-charcoal/55">{{ occasion.description }}</p>
                        <div class="mt-2 flex items-center justify-between gap-2 border-t border-charcoal/10 pt-2">
                            <AppLink :href="`/occasions/${occasion.slug}`" class="text-[10px] font-bold text-gold-dark underline underline-offset-4"><IconLabel :text="occasion.packageCount ? t('View gift bundles') : t('View occasion')" icon="arrow-right" /></AppLink>
                            <span class="text-[9px] text-charcoal/45">{{ occasion.packageCount ? t('{count} gift bundles', { count: occasion.packageCount }) : t('Bundles being curated') }}</span>
                        </div>
                    </div>
                </article>
            </div>
            <p v-else class="rounded-xl border border-dashed border-charcoal/20 bg-white p-5 text-center text-xs text-charcoal/55">{{ t('Curated occasion collections will appear here once published.') }}</p>

            <div class="mb-2 mt-5 flex items-center justify-between gap-3">
                <h2 class="font-display text-xl text-emerald-dark">{{ t('Shop by category') }}</h2><span class="text-[10px] text-charcoal/45">{{ categoryList.length }} {{ t('categories') }}</span>
            </div>
            <div class="home-category-grid">
                <AppLink v-for="category in categoryList" :key="category.id" :href="`/gifts?category=${category.slug}`" class="home-category-card">
                    <img :src="category.image" :alt="category.name" class="home-category-card__image" loading="lazy" />
                    <span>{{ category.name }}</span>
                </AppLink>
            </div>
        </div>
    </section>

    <section id="captured-moments" class="home-moments">
        <div class="site-container py-6 sm:py-8">
            <div class="mb-4 flex flex-col justify-between gap-2 sm:flex-row sm:items-end">
                <div><p class="eyebrow">{{ t('Captured moments') }}</p><h2 class="mt-1 font-display text-2xl text-emerald-dark sm:text-3xl">{{ t('Real people. Real smiles.') }}</h2><p class="mt-1 text-xs text-charcoal/55">{{ t('Consented delivery photos, celebration videos, and customer reviews.') }}</p></div>
                <AppLink href="/captured-moments" class="text-[11px] font-bold text-gold-dark underline underline-offset-4"><IconLabel :text="t('View all moments')" icon="arrow-right" /></AppLink>
            </div>
            <div v-if="gallery.length" class="grid gap-3 sm:grid-cols-3">
                <AppLink v-for="moment in gallery" :key="moment.id" :href="`/captured-moments?moment=${moment.id}`" class="group relative aspect-[4/3.4] overflow-hidden rounded-xl bg-emerald-deep">
                    <video v-if="moment.mediaType === 'video'" :src="moment.videoUrl || moment.media" :poster="moment.videoUrl ? moment.media : undefined" muted preload="metadata" class="h-full w-full object-cover transition duration-500 group-hover:scale-105" />
                    <img v-else :src="moment.media" :alt="moment.title" class="h-full w-full object-cover transition duration-500 group-hover:scale-105" loading="lazy" />
                    <div class="absolute inset-0 bg-gradient-to-t from-emerald-deep/95 via-emerald-deep/10 to-transparent" />
                    <div class="absolute bottom-0 p-4 text-ivory"><div class="mb-2 text-gold"><RatingStars :rating="moment.rating" star-class="h-3 w-3" /></div><p class="line-clamp-2 font-display text-base italic leading-5">“{{ moment.quote }}”</p><p class="mt-2 text-[10px] font-bold uppercase tracking-wider">{{ moment.customerName }} <span class="font-normal text-ivory/60">· {{ moment.customerLocation }}</span></p></div>
                </AppLink>
            </div>
            <p v-else class="rounded-xl border border-dashed border-charcoal/20 bg-white p-6 text-center text-xs text-charcoal/55">{{ t('Approved captured moments will appear here.') }}</p>
        </div>
    </section>
</StoreLayout></template>

<style scoped>
@reference "../../css/app.css";

.home-hero {
    @apply relative isolate min-h-[430px] overflow-hidden bg-emerald-deep sm:min-h-[480px];
}
.home-hero__fallback,
.home-hero__video,
.home-hero__shade {
    @apply absolute inset-0 h-full w-full;
}
.home-hero__fallback,
.home-hero__video {
    @apply object-cover object-center;
}
.home-hero__video {
    z-index: 1;
}
.home-hero__shade {
    z-index: 2;
    background: linear-gradient(90deg, rgba(5,30,24,.94) 0%, rgba(5,30,24,.72) 48%, rgba(5,30,24,.2) 100%), linear-gradient(0deg, rgba(5,30,24,.7), transparent 60%);
}
.home-hero__content {
    @apply relative z-10 flex min-h-[430px] flex-col justify-between gap-6 py-8 sm:min-h-[480px] sm:py-10;
}
.home-hero__occasions {
    @apply max-w-xl rounded-xl border border-white/15 bg-emerald-deep/45 p-3 backdrop-blur-md;
}
.home-hero__occasions > p {
    @apply text-[10px] font-bold uppercase tracking-widest text-gold;
}
.home-hero__occasion-tab {
    @apply rounded-full border border-white/20 px-3 py-1.5 text-[10px] font-bold text-ivory/70 transition hover:border-gold hover:text-gold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gold;
}
.home-hero__occasion-tab--active {
    @apply border-gold bg-gold text-emerald-deep hover:text-emerald-deep;
}
.home-hero__slider-arrow {
    @apply inline-flex h-7 w-7 items-center justify-center rounded-full border border-white/20 text-ivory/70 transition hover:border-gold hover:text-gold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gold;
}
.home-discovery {
    @apply border-b border-charcoal/10 bg-ivory;
}
.home-occasion-grid {
    @apply grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-4;
}
.home-occasion-card {
    @apply min-w-0 overflow-hidden rounded-xl border border-charcoal/10 bg-white shadow-[0_4px_16px_rgba(32,42,36,0.04)];
}
.home-occasion-card__image-link {
    @apply relative block aspect-[16/8] overflow-hidden bg-sand;
}
.home-occasion-card__image {
    @apply h-full w-full object-cover transition duration-500 hover:scale-105;
}
.home-occasion-card__badge {
    @apply absolute right-2 top-2 rounded-full bg-emerald-deep/85 px-2 py-1 text-[8px] font-bold uppercase tracking-wider text-gold;
}
.home-category-grid {
    @apply grid grid-cols-3 gap-2 sm:grid-cols-4 lg:grid-cols-6;
}
.home-category-card {
    @apply flex min-w-0 items-center gap-2 rounded-xl border border-charcoal/10 bg-white p-2 text-[10px] font-bold leading-4 text-emerald-dark transition hover:border-gold/60 hover:shadow-md sm:flex-col sm:p-2.5 sm:text-center sm:text-[11px];
}
.home-category-card__image {
    @apply h-10 w-10 shrink-0 rounded-lg object-cover sm:h-14 sm:w-14 sm:rounded-full;
}
.home-moments {
    @apply bg-cream/45;
}
@media (max-width: 640px) {
    .home-hero__shade {
        background: linear-gradient(0deg, rgba(5,30,24,.96) 0%, rgba(5,30,24,.62) 75%, rgba(5,30,24,.35) 100%);
    }
}
@media (prefers-reduced-motion: reduce) {
    .home-hero__video {
        display: none;
    }
    .home-occasion-card__image,
    .home-moments video,
    .home-moments img {
        transition: none;
    }
}
</style>
