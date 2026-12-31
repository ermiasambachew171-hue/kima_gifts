<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Coins, Languages, Menu, Search, ShoppingBag, UserRound, X } from 'lucide-vue-next';
import { useShop } from '@/Stores/useShop';
import AppLink from '@/Components/UI/AppLink.vue';
import CountryFlag, { type FlagCountry } from '@/Components/UI/CountryFlag.vue';
import GoldenAmbiance from '@/Components/UI/GoldenAmbiance.vue';
import { pageProps } from '@/Lib/data';
import { previewMode } from '@/Lib/environment';
import { t } from '@/Lib/i18n';
import { useLocale } from '@/Stores/useLocale';
import { siteConfiguration } from '@/Lib/siteConfiguration';

const { state, selectionCount, toggleCurrency } = useShop();
const { locale, toggleLocale } = useLocale();
const scrolled = ref(false);
const authenticated = computed(() => previewMode || !!pageProps().auth?.user);
const accountHref = computed(() => authenticated.value ? '/dashboard' : '/login');
const currencyFlag = computed<FlagCountry>(() => state.currency === 'ETB' ? 'et' : 'us');
const localeFlag = computed<FlagCountry>(() => locale.value === 'en' ? 'gb' : 'et');
const configuration = computed(() => siteConfiguration());
const brandTitle = computed(() => configuration.value.appTitle);
const brandSubtitle = computed(() => configuration.value.appSubtitle);
const brandIcon = computed(() => configuration.value.appIcon);
const brandInitial = computed(() => brandTitle.value.trim().charAt(0).toUpperCase() || 'K');
const brandHrefLabel = computed(() => `${brandTitle.value} — ${t('Home')}`);
watch(() => state.menuOpen, (open) => document.body.classList.toggle('overflow-hidden', open));
const onScroll = () => { scrolled.value = window.scrollY > 20; };
onMounted(() => { window.addEventListener('scroll', onScroll, { passive: true }); onScroll(); });
onBeforeUnmount(() => {
    window.removeEventListener('scroll', onScroll);
    document.body.classList.remove('overflow-hidden');
});

const links = computed(() => [
    { label: t('Shop Gifts'), href: '/products' },
    { label: t('Occasion Bundles'), href: '/#occasions' },
    { label: t('Our Artists'), href: '/artists' },
    { label: t('Captured Moments'), href: '/moments' },
]);
const languageAction = computed(() => locale.value === 'en' ? t('Switch to Amharic') : t('Switch to English'));
const currencyAction = computed(() => t('Switch currency, currently {currency}', { currency: state.currency }));
function switchLanguage(): void {
    // Keep navigation and all in-progress commerce state intact.
    toggleLocale();
}
</script>

<template>
    <div class="golden-section relative overflow-hidden bg-forest-deep px-4 py-2 text-center text-[11px] font-medium tracking-wide text-ivory/90 sm:text-xs">
        <GoldenAmbiance variant="header" :count="4" />
        <div class="relative z-10">{{ configuration.appSlogan }} <span class="mx-2 text-gold">•</span> <AppLink href="/track-order" class="text-gold underline underline-offset-4">{{ t('Track your order') }}</AppLink></div>
    </div>
    <header :class="['golden-section sticky top-0 z-50 border-b transition-all duration-300', scrolled ? 'border-gold/20 bg-forest-deep/95 shadow-lg backdrop-blur-xl' : 'border-gold/10 bg-forest']">
        <GoldenAmbiance variant="header" :count="7" />
        <div class="site-container relative z-10 flex h-[76px] items-center justify-between gap-2 max-sm:px-4 sm:gap-3 xl:gap-5">
            <AppLink href="/" class="group flex min-w-0 shrink items-center gap-2 sm:gap-3" :aria-label="brandHrefLabel">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-full border border-gold/70 bg-gold/5 font-display text-2xl italic text-gold shadow-[inset_0_1px_8px_rgba(255,240,176,.18)] transition group-hover:bg-gold group-hover:text-emerald-dark">
                    <img v-if="brandIcon" :src="brandIcon" alt="" aria-hidden="true" class="h-full w-full object-cover" />
                    <span v-else>{{ brandInitial }}</span>
                </span>
                <span class="min-w-0 max-[379px]:hidden"><span class="block max-w-40 truncate font-display text-[25px] font-semibold uppercase leading-none tracking-wide text-ivory">{{ brandTitle }}</span><span class="mt-1 hidden max-w-40 truncate text-[8px] font-bold uppercase tracking-[0.32em] text-gold-light sm:block">{{ brandSubtitle }}</span></span>
            </AppLink>
            <nav class="hidden items-center gap-4 lg:flex xl:gap-7" :aria-label="t('Main navigation')">
                <AppLink v-for="link in links" :key="link.href" :href="link.href" class="nav-link header-nav-link">{{ link.label }}</AppLink>
            </nav>
            <div class="flex shrink-0 items-center gap-0.5 sm:gap-1">
                <button class="icon-btn header-icon hidden sm:inline-flex" :aria-label="t('Search gifts')" @click="state.searchOpen = true"><Search class="h-5 w-5" :stroke-width="1.7" /></button>
                <div class="flex items-center rounded-full border border-gold/25 bg-white/5 p-0.5" role="group" :aria-label="t('Currency and language')">
                    <button class="header-icon flex h-8 items-center gap-1 rounded-full px-1.5 transition hover:bg-white/10 sm:gap-1.5 sm:px-2" :aria-label="currencyAction" :title="currencyAction" data-currency-switch @click="toggleCurrency"><Coins class="hidden h-3.5 w-3.5 sm:block" :stroke-width="1.8" aria-hidden="true" /><CountryFlag :country="currencyFlag" /><span class="text-[10px] font-bold sm:text-[11px]">{{ state.currency }}</span></button>
                    <span class="h-4 w-px bg-gold/25" aria-hidden="true" />
                    <button class="header-icon flex h-8 items-center gap-1 rounded-full px-1.5 transition hover:bg-white/10 sm:gap-1.5 sm:px-2" :aria-label="languageAction" :title="languageAction" data-locale-switch @click="switchLanguage"><Languages class="hidden h-3.5 w-3.5 sm:block" :stroke-width="1.8" aria-hidden="true" /><CountryFlag :country="localeFlag" /><span class="text-[10px] font-bold sm:text-[11px]">{{ locale === 'en' ? 'EN' : 'አማ' }}</span></button>
                </div>
                <AppLink :href="accountHref" class="icon-btn header-icon hidden md:inline-flex" :aria-label="authenticated ? t('My account') : t('Login')"><UserRound class="h-5 w-5" :stroke-width="1.7" /></AppLink>
                <button class="icon-btn header-icon" :aria-label="t('Open shopping bag')" @click="state.cartOpen = true"><ShoppingBag class="h-5 w-5" :stroke-width="1.7" /><span v-if="selectionCount" class="absolute right-0 top-0 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-gold px-1 text-[10px] font-bold text-emerald-dark">{{ selectionCount }}</span></button>
                <button class="icon-btn header-icon lg:hidden" :aria-label="state.menuOpen ? t('Close menu') : t('Open menu')" :aria-expanded="state.menuOpen" @click="state.menuOpen = !state.menuOpen"><X v-if="state.menuOpen" class="h-6 w-6" :stroke-width="1.7" /><Menu v-else class="h-6 w-6" :stroke-width="1.7" /></button>
            </div>
        </div>
        <Transition name="slide-down">
            <nav v-if="state.menuOpen" class="absolute left-0 right-0 top-full z-20 border-t border-charcoal/10 bg-ivory px-6 py-6 shadow-xl lg:hidden" :aria-label="t('Mobile navigation')">
                <AppLink v-for="link in links" :key="link.href" :href="link.href" class="block border-b border-charcoal/10 py-4 font-display text-xl text-emerald-dark" @click="state.menuOpen = false">{{ link.label }}</AppLink>
                <div class="mt-5 grid grid-cols-2 gap-3">
                    <button class="btn-outline" @click="state.searchOpen = true; state.menuOpen = false"><Search class="h-4 w-4" />{{ t('Search') }}</button>
                    <AppLink :href="accountHref" class="btn-forest" @click="state.menuOpen = false"><UserRound class="h-4 w-4" />{{ authenticated ? t('My Account') : t('Login') }}</AppLink>
                    <div class="col-span-2 grid grid-cols-2 gap-3 rounded-xl bg-cream/70 p-2">
                        <button class="btn-outline bg-white" :aria-label="currencyAction" data-currency-switch-mobile @click="toggleCurrency"><Coins class="h-4 w-4" aria-hidden="true" /><CountryFlag :country="currencyFlag" />{{ state.currency }}</button>
                        <button class="btn-outline bg-white" :aria-label="languageAction" data-locale-switch-mobile @click="switchLanguage"><Languages class="h-4 w-4" aria-hidden="true" /><CountryFlag :country="localeFlag" />{{ locale === 'en' ? 'English' : 'አማርኛ' }}</button>
                    </div>
                </div>
            </nav>
        </Transition>
    </header>
</template>
