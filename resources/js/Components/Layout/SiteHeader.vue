<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useShop } from '@/Stores/useShop';
import AppLink from '@/Components/UI/AppLink.vue';
import GoldenAmbiance from '@/Components/UI/GoldenAmbiance.vue';
import { pageProps } from '@/Lib/data';
import { previewMode } from '@/Lib/environment';
import { t } from '@/Lib/i18n';
import { useLocale } from '@/Stores/useLocale';

const { state, selectionCount, toggleCurrency } = useShop();
const { locale, toggleLocale } = useLocale();
const scrolled = ref(false);
const authenticated = computed(() => previewMode || !!pageProps().auth?.user);
const accountHref = computed(() => authenticated.value ? '/dashboard' : '/login');
watch(() => state.menuOpen, (open) => document.body.classList.toggle('overflow-hidden', open));
const onScroll = () => { scrolled.value = window.scrollY > 20; };
onMounted(() => { window.addEventListener('scroll', onScroll, { passive: true }); onScroll(); });
onBeforeUnmount(() => {
    window.removeEventListener('scroll', onScroll);
    document.body.classList.remove('overflow-hidden');
});

const links = computed(() => [
    { label: t('Shop Gifts'), href: '/products' },
    { label: t('Surprise Packages'), href: '/surprise-packages' },
    { label: t('Our Artists'), href: '/artists' },
    { label: t('Captured Moments'), href: '/moments' },
]);
const languageAction = computed(() => locale.value === 'en' ? t('Switch to Amharic') : t('Switch to English'));
function switchLanguage(): void {
    // Vue computeds and render-time helpers react to the locale directly.
    // Avoid a navigation so in-progress bag and checkout state stay intact.
    toggleLocale();
}
</script>

<template>
    <div class="golden-section relative overflow-hidden bg-forest-deep px-4 py-2 text-center text-[11px] font-medium tracking-wide text-ivory/90 sm:text-xs">
        <GoldenAmbiance variant="header" :count="4" />
        <div class="relative z-10">{{ t('Thoughtful gifts & unforgettable surprises, delivered across Ethiopia') }} <span class="mx-2 text-gold">•</span> <AppLink href="/track-order" class="text-gold underline underline-offset-4">{{ t('Track your order') }}</AppLink></div>
    </div>
    <header :class="['golden-section sticky top-0 z-50 border-b transition-all duration-300', scrolled ? 'border-gold/20 bg-forest-deep/95 shadow-lg backdrop-blur-xl' : 'border-gold/10 bg-forest']">
        <GoldenAmbiance variant="header" :count="7" />
        <div class="site-container relative z-10 flex h-[76px] items-center justify-between gap-2 max-sm:px-4 sm:gap-5">
            <AppLink href="/" class="group flex min-w-0 shrink items-center gap-2 sm:gap-3" :aria-label="t('Kima Gifts home')">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-gold/70 bg-gold/5 font-display text-2xl italic text-gold shadow-[inset_0_1px_8px_rgba(255,240,176,.18)] transition group-hover:bg-gold group-hover:text-emerald-dark">K</span>
                <span class="min-w-0"><span class="block truncate font-display text-[25px] font-semibold leading-none tracking-wide text-ivory">KIMA</span><span class="mt-1 hidden text-[8px] font-bold uppercase tracking-[0.32em] text-gold-light sm:block">{{ t('Gifts & Surprises') }}</span></span>
            </AppLink>
            <nav class="hidden items-center gap-7 lg:flex" :aria-label="t('Main navigation')">
                <AppLink v-for="link in links" :key="link.href" :href="link.href" class="nav-link header-nav-link">{{ link.label }}</AppLink>
            </nav>
            <div class="flex shrink-0 items-center gap-0.5 sm:gap-1">
                <button class="icon-btn header-icon hidden sm:inline-flex" :aria-label="t('Search gifts')" @click="state.searchOpen = true"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="m20 20-4-4"/></svg></button>
                <button class="icon-btn header-icon px-2 text-[11px] font-bold" :aria-label="t('Switch currency, currently {currency}', { currency: state.currency })" @click="toggleCurrency">{{ state.currency }}</button>
                <button class="icon-btn header-icon px-2 text-[11px] font-bold" :aria-label="languageAction" :title="languageAction" data-locale-switch @click="switchLanguage">{{ locale === 'en' ? 'አማ' : 'EN' }}</button>
                <AppLink :href="accountHref" class="icon-btn header-icon hidden md:inline-flex" :aria-label="authenticated ? t('My account') : t('Login')"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7"><circle cx="12" cy="8" r="4"/><path stroke-linecap="round" d="M4 21c.7-5 3.4-7 8-7s7.3 2 8 7"/></svg></AppLink>
                <button class="icon-btn header-icon" :aria-label="t('Open shopping bag')" @click="state.cartOpen = true"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7"><path d="M5 8h14l-1 13H6L5 8Z"/><path d="M9 9V6a3 3 0 0 1 6 0v3"/></svg><span v-if="selectionCount" class="absolute right-0 top-0 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-gold px-1 text-[10px] font-bold text-emerald-dark">{{ selectionCount }}</span></button>
                <button class="icon-btn header-icon lg:hidden" :aria-label="state.menuOpen ? t('Close menu') : t('Open menu')" :aria-expanded="state.menuOpen" @click="state.menuOpen = !state.menuOpen"><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7"><path v-if="!state.menuOpen" stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16"/><path v-else stroke-linecap="round" d="m6 6 12 12M18 6 6 18"/></svg></button>
            </div>
        </div>
        <Transition name="slide-down">
            <nav v-if="state.menuOpen" class="absolute left-0 right-0 top-full z-20 border-t border-charcoal/10 bg-ivory px-6 py-6 shadow-xl lg:hidden" :aria-label="t('Mobile navigation')">
                <AppLink v-for="link in links" :key="link.href" :href="link.href" class="block border-b border-charcoal/10 py-4 font-display text-xl text-emerald-dark" @click="state.menuOpen = false">{{ link.label }}</AppLink>
                <div class="mt-5 grid grid-cols-2 gap-3"><button class="btn-outline" @click="state.searchOpen = true; state.menuOpen = false">{{ t('Search') }}</button><AppLink :href="accountHref" class="btn-forest" @click="state.menuOpen = false">{{ authenticated ? t('My Account') : t('Login') }}</AppLink><button class="btn-outline col-span-2" :aria-label="languageAction" data-locale-switch-mobile @click="switchLanguage">{{ locale === 'en' ? 'አማርኛ' : 'English' }}</button></div>
            </nav>
        </Transition>
    </header>
</template>
