<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useShop } from '@/Stores/useShop';
import AppLink from '@/Components/UI/AppLink.vue';

const { state, itemCount, toggleCurrency } = useShop();
const scrolled = ref(false);
watch(() => state.menuOpen, (open) => document.body.classList.toggle('overflow-hidden', open));
const onScroll = () => { scrolled.value = window.scrollY > 20; };
onMounted(() => window.addEventListener('scroll', onScroll, { passive: true }));
onBeforeUnmount(() => {
    window.removeEventListener('scroll', onScroll);
    document.body.classList.remove('overflow-hidden');
});

const links = [
    { label: 'Shop Gifts', href: '/products' },
    { label: 'Surprise Packages', href: '/surprise-packages' },
    { label: 'Our Artists', href: '/artists' },
    { label: 'Captured Moments', href: '/moments' },
];
</script>

<template>
    <div class="bg-emerald-dark px-4 py-2 text-center text-[11px] font-medium tracking-wide text-ivory/90 sm:text-xs">
        Thoughtful gifts & unforgettable surprises, delivered across Ethiopia <span class="mx-2 text-gold">•</span> <AppLink href="/track-order" class="text-gold underline underline-offset-4">Track your order</AppLink>
    </div>
    <header :class="['sticky top-0 z-50 border-b transition-all duration-300', scrolled ? 'border-charcoal/10 bg-ivory/95 shadow-sm backdrop-blur-lg' : 'border-transparent bg-ivory']">
        <div class="site-container flex h-[76px] items-center justify-between gap-5">
            <AppLink href="/" class="group flex shrink-0 items-center gap-3" aria-label="Kima Gifts home">
                <span class="flex h-10 w-10 items-center justify-center rounded-full border border-gold/60 font-display text-2xl italic text-gold-dark transition group-hover:bg-gold group-hover:text-emerald-dark">K</span>
                <span><span class="block font-display text-[25px] font-semibold leading-none tracking-wide text-emerald-dark">KIMA</span><span class="mt-1 block text-[8px] font-bold uppercase tracking-[0.32em] text-gold-dark">Gifts & Surprises</span></span>
            </AppLink>
            <nav class="hidden items-center gap-7 lg:flex" aria-label="Main navigation">
                <AppLink v-for="link in links" :key="link.href" :href="link.href" class="nav-link">{{ link.label }}</AppLink>
            </nav>
            <div class="flex items-center gap-0.5 sm:gap-1">
                <button class="icon-btn hidden sm:inline-flex" aria-label="Search gifts" @click="state.searchOpen = true"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="m20 20-4-4"/></svg></button>
                <button class="icon-btn px-2 text-[11px] font-bold" :aria-label="`Switch currency, currently ${state.currency}`" @click="toggleCurrency">{{ state.currency }}</button>
                <AppLink href="/dashboard" class="icon-btn hidden md:inline-flex" aria-label="My account"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7"><circle cx="12" cy="8" r="4"/><path stroke-linecap="round" d="M4 21c.7-5 3.4-7 8-7s7.3 2 8 7"/></svg></AppLink>
                <button class="icon-btn" aria-label="Open shopping bag" @click="state.cartOpen = true"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7"><path d="M5 8h14l-1 13H6L5 8Z"/><path d="M9 9V6a3 3 0 0 1 6 0v3"/></svg><span v-if="itemCount" class="absolute right-0 top-0 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-gold px-1 text-[10px] font-bold text-emerald-dark">{{ itemCount }}</span></button>
                <button class="icon-btn lg:hidden" :aria-label="state.menuOpen ? 'Close menu' : 'Open menu'" :aria-expanded="state.menuOpen" @click="state.menuOpen = !state.menuOpen"><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7"><path v-if="!state.menuOpen" stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16"/><path v-else stroke-linecap="round" d="m6 6 12 12M18 6 6 18"/></svg></button>
            </div>
        </div>
        <Transition name="slide-down">
            <nav v-if="state.menuOpen" class="absolute left-0 right-0 top-full border-t border-charcoal/10 bg-ivory px-6 py-6 shadow-xl lg:hidden" aria-label="Mobile navigation">
                <AppLink v-for="link in links" :key="link.href" :href="link.href" class="block border-b border-charcoal/10 py-4 font-display text-xl text-emerald-dark" @click="state.menuOpen = false">{{ link.label }}</AppLink>
                <div class="mt-5 grid grid-cols-2 gap-3"><button class="btn-outline" @click="state.searchOpen = true; state.menuOpen = false">Search</button><AppLink href="/dashboard" class="btn-forest" @click="state.menuOpen = false">My Account</AppLink></div>
            </nav>
        </Transition>
    </header>
</template>
