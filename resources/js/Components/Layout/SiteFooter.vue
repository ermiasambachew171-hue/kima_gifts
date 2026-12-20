<script setup lang="ts">
import IconLabel from '@/Components/UI/IconLabel.vue';
import { t } from '@/Lib/i18n';
import { ref } from 'vue';
import { PhFacebookLogo, PhInstagramLogo, PhTiktokLogo } from '@phosphor-icons/vue';
import AppLink from '@/Components/UI/AppLink.vue';
import LegalLink from '@/Components/UI/LegalLink.vue';
import GoldenAmbiance from '@/Components/UI/GoldenAmbiance.vue';
const email = ref('');
const subscribed = ref(false);
function subscribe() { if (email.value.includes('@')) subscribed.value = true; }
</script>

<template>
    <footer class="golden-section relative overflow-hidden bg-forest-deep text-ivory">
        <GoldenAmbiance variant="footer" :count="7" />
        <div class="site-container border-b border-white/10 py-12 md:py-16">
            <div class="flex flex-col items-start justify-between gap-8 md:flex-row md:items-center">
                <div><p class="eyebrow text-gold">{{ t("A little love in your inbox") }}</p><h2 class="mt-3 font-display text-3xl md:text-4xl">{{ t("Occasions worth celebrating.") }}</h2><p class="mt-2 text-sm text-ivory/60">{{ t("Gift ideas, artist stories, and thoughtful surprises.") }}</p></div>
                <form v-if="!subscribed" class="flex w-full max-w-md gap-2" @submit.prevent="subscribe"><label for="newsletter" class="sr-only">{{ t("Email address") }}</label><input id="newsletter" v-model="email" type="email" required :placeholder="t('Your email address')" class="min-w-0 flex-1 rounded-full border border-white/20 bg-white/5 px-5 py-3 text-sm text-white outline-none placeholder:text-ivory/40 focus:border-gold" /><button class="btn-gold shrink-0" type="submit">{{ t("Subscribe") }}</button></form>
                <p v-else class="rounded-full border border-gold/40 bg-gold/10 px-6 py-3 text-sm text-gold-light">{{ t("Thank you — you’re on the list.") }}</p>
            </div>
        </div>
        <div class="site-container grid gap-10 py-12 sm:grid-cols-2 lg:grid-cols-4 lg:py-16">
            <div><AppLink href="/" class="font-display text-3xl tracking-widest text-gold">KIMA</AppLink><p class="mt-4 max-w-xs text-sm leading-7 text-ivory/60">{{ t("Send love. Create memories. Thoughtful gifts and personal surprises that bring you closer, wherever you are.") }}</p><div class="mt-5 flex gap-3"><a href="https://instagram.com" target="_blank" rel="noopener noreferrer" class="footer-social" aria-label="Instagram"><PhInstagramLogo :size="18" weight="fill" aria-hidden="true" /></a><a href="https://facebook.com" target="_blank" rel="noopener noreferrer" class="footer-social" aria-label="Facebook"><PhFacebookLogo :size="18" weight="fill" aria-hidden="true" /></a><a href="https://tiktok.com" target="_blank" rel="noopener noreferrer" class="footer-social" aria-label="TikTok"><PhTiktokLogo :size="18" weight="fill" aria-hidden="true" /></a></div></div>
            <div><h3 class="footer-title">{{ t("Shop") }}</h3><AppLink href="/products" class="footer-link">{{ t("All Gifts") }}</AppLink><AppLink href="/#occasions" class="footer-link">{{ t("Occasion Collections") }}</AppLink><AppLink href="/products?category=flowers-bouquets" class="footer-link">{{ t("Flowers & Bouquets") }}</AppLink><AppLink href="/products?category=cakes-bakery" class="footer-link">{{ t("Cakes & Bakery") }}</AppLink><AppLink href="/surprise-packages" class="footer-link">{{ t("Surprise Packages") }}</AppLink></div>
            <div><h3 class="footer-title">Kima</h3><AppLink href="/artists" class="footer-link">{{ t("Our Artists") }}</AppLink><AppLink href="/moments" class="footer-link">{{ t("Captured Moments") }}</AppLink><AppLink href="/about" class="footer-link">{{ t("Our Story") }}</AppLink><AppLink href="/contact" class="footer-link">{{ t("Contact Us") }}</AppLink></div>
            <div><h3 class="footer-title">{{ t("We’re here to help") }}</h3><a href="tel:+251911234567" class="footer-link">+251 911 234 567</a><a href="mailto:hello@kimagifts.com" class="footer-link">hello@kimagifts.com</a><p class="mt-3 text-sm leading-6 text-ivory/60">{{ t("Bole, Addis Ababa") }}<br />{{ t("Mon–Sat, 8:00–18:00 EAT") }}</p><AppLink href="/track-order" class="mt-4 inline-flex text-sm font-semibold text-gold underline underline-offset-4"><IconLabel :text='t("Track an order →")' icon="arrow-right" /></AppLink></div>
        </div>
        <div class="border-t border-white/10"><div class="site-container flex flex-col gap-3 py-6 text-xs text-ivory/45 sm:flex-row sm:items-center sm:justify-between"><p>© {{ new Date().getFullYear() }} Kima Gifts. {{ t('Made with love in Addis Ababa.') }}</p><div class="flex gap-5"><LegalLink document="privacy" class="transition hover:text-gold">{{ t("Privacy") }}</LegalLink><LegalLink document="terms" class="transition hover:text-gold">{{ t("Terms") }}</LegalLink><AppLink href="/admin" class="transition hover:text-gold">{{ t("Admin") }}</AppLink></div></div></div>
    </footer>
</template>
