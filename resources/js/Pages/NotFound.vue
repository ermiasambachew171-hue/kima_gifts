<script setup lang="ts">
import { t } from '@/Lib/i18n';
import StoreLayout from '@/Components/Layout/StoreLayout.vue';
import AppLink from '@/Components/UI/AppLink.vue';
import { usePageTitle } from '@/Composables/usePageTitle';
usePageTitle('Page Not Found');
</script>
<template><StoreLayout><section class="forest-gradient flex min-h-[65vh] items-center py-20 text-center text-ivory"><div class="site-container" data-hero><p class="font-display text-8xl text-gold/30">404</p><p class="eyebrow mt-4 justify-center text-gold">{{ t("This moment seems to have moved") }}</p><h1 class="mt-5 font-display text-5xl">{{ t("We can’t find that page.") }}</h1><p class="mx-auto mt-4 max-w-md text-sm leading-7 text-ivory/55">{{ t("Let’s get you back to something thoughtful.") }}</p><div class="mt-7 flex flex-col justify-center gap-3 sm:flex-row"><AppLink href="/" class="btn-gold">{{ t("Back to Home") }}</AppLink><AppLink href="/products" class="btn-light-outline">{{ t("Explore Gifts") }}</AppLink></div></div></section></StoreLayout></template>
