<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import SiteHeader from '@/Components/Layout/SiteHeader.vue';
import SiteFooter from '@/Components/Layout/SiteFooter.vue';
import MobileBottomNav from '@/Components/Layout/MobileBottomNav.vue';
import CartDrawer from '@/Components/CartDrawer.vue';
import SearchModal from '@/Components/SearchModal.vue';
import LegalModal from '@/Components/UI/LegalModal.vue';
import { useGsapAnimations } from '@/Composables/useGsapAnimations';
import type { LegalDocumentKey } from '@/Data/legal';
import { t } from '@/Lib/i18n';

const scope = ref<HTMLElement | null>(null);
const legalDocument = ref<LegalDocumentKey | null>(null);
useGsapAnimations(scope);

function openLegal(event: Event): void {
    legalDocument.value = (event as CustomEvent<LegalDocumentKey>).detail;
}

onMounted(() => window.addEventListener('kima:open-legal', openLegal));
onBeforeUnmount(() => window.removeEventListener('kima:open-legal', openLegal));
</script>

<template>
    <div ref="scope" class="store-shell min-h-screen">
        <a href="#main-content" class="fixed left-4 top-3 z-[120] -translate-y-20 rounded bg-gold px-4 py-2 font-bold text-emerald-dark focus:translate-y-0">{{ t('Skip to content') }}</a>
        <SiteHeader />
        <main id="main-content"><slot /></main>
        <SiteFooter />
        <MobileBottomNav />
        <CartDrawer />
        <SearchModal />
        <LegalModal :document="legalDocument" @close="legalDocument = null" />
    </div>
</template>
