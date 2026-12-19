<script setup lang="ts">
import { computed } from 'vue';
import StoreLayout from '@/Components/Layout/StoreLayout.vue';
import AppLink from '@/Components/UI/AppLink.vue';
import { usePageTitle } from '@/Composables/usePageTitle';
import { legalDocuments } from '@/Data/legal';

const privacy = computed(() => window.location.pathname === '/privacy');
const document = computed(() => legalDocuments[privacy.value ? 'privacy' : 'terms']);
usePageTitle(computed(() => document.value.title));
</script>

<template>
    <StoreLayout>
        <section class="bg-emerald-dark py-14 text-ivory"><div class="site-container" data-hero><p class="eyebrow text-gold">The important details</p><h1 class="mt-4 font-display text-5xl">{{ document.title }}</h1><p class="mt-4 text-sm text-ivory/50">Last updated {{ document.updated }}</p></div></section>
        <section class="section-space bg-ivory"><article class="site-container max-w-3xl rounded-2xl border border-charcoal/10 bg-white p-7 sm:p-10"><section v-for="section in document.sections" :key="section.title"><h2 class="legal-title">{{ section.title }}</h2><p class="legal-copy">{{ section.body }}</p></section><h2 class="legal-title">Questions</h2><p class="legal-copy">Contact <a href="mailto:hello@kimagifts.com" class="text-gold-dark underline">hello@kimagifts.com</a> or visit our <AppLink href="/contact" class="text-gold-dark underline">contact page</AppLink>.</p></article></section>
    </StoreLayout>
</template>
