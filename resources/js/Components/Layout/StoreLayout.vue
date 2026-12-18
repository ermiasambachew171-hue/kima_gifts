<script setup lang="ts">
import { ref } from 'vue';
import SiteHeader from '@/Components/Layout/SiteHeader.vue';
import SiteFooter from '@/Components/Layout/SiteFooter.vue';
import CartDrawer from '@/Components/CartDrawer.vue';
import SearchModal from '@/Components/SearchModal.vue';
import { useGsapAnimations } from '@/Composables/useGsapAnimations';

const scope = ref<HTMLElement | null>(null);
useGsapAnimations(scope);
</script>

<template><div ref="scope" class="min-h-screen"><a href="#main-content" class="fixed left-4 top-3 z-[120] -translate-y-20 rounded bg-gold px-4 py-2 font-bold text-emerald-dark focus:translate-y-0">Skip to content</a><SiteHeader /><main id="main-content"><slot /></main><SiteFooter /><CartDrawer /><SearchModal /></div></template>
