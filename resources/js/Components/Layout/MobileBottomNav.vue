<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { Gift, LogIn, MapPinned, PackageOpen, UserRound } from 'lucide-vue-next';
import AppLink from '@/Components/UI/AppLink.vue';
import { pageProps } from '@/Lib/data';
import { previewMode } from '@/Lib/environment';
import { t } from '@/Lib/i18n';

const path = ref(window.location.pathname);
const authenticated = computed(() => previewMode || !!pageProps().auth?.user);
const accountHref = computed(() => authenticated.value ? '/dashboard' : '/login');
function updatePath(): void { path.value = window.location.pathname; }
let removeNavigateListener: (() => void) | undefined;
onMounted(() => {
    removeNavigateListener = router.on('navigate', updatePath);
    window.addEventListener('popstate', updatePath);
});
onBeforeUnmount(() => {
    removeNavigateListener?.();
    window.removeEventListener('popstate', updatePath);
});
const links = computed(() => [
    { label: t('Gifts'), href: '/gifts', icon: Gift, active: path.value.startsWith('/gifts') || path.value.startsWith('/products') },
    { label: t('Packages'), href: '/surprise-packages', icon: PackageOpen, active: path.value.startsWith('/surprise-packages') },
    { label: t('Track order'), href: '/track-order', icon: MapPinned, active: path.value.startsWith('/track') },
    { label: authenticated.value ? t('My account') : t('Login'), href: accountHref.value, icon: authenticated.value ? UserRound : LogIn, active: path.value.startsWith('/dashboard') || path.value.startsWith('/login') || path.value.startsWith('/register') },
]);
</script>

<template>
    <nav class="mobile-liquid-nav md:hidden" :aria-label="t('Mobile quick navigation')">
        <div class="mobile-liquid-nav__shine" />
        <AppLink
            v-for="link in links"
            :key="link.label"
            :href="link.href"
            class="mobile-liquid-nav__link"
            :class="{ 'mobile-liquid-nav__link--active': link.active }"
            :aria-current="link.active ? 'page' : undefined"
        >
            <span class="mobile-liquid-nav__icon-wrap">
                <component :is="link.icon" class="mobile-liquid-nav__icon" :stroke-width="link.active ? 2.2 : 1.7" aria-hidden="true" />
                <span class="mobile-liquid-nav__active-dot" />
            </span>
            <span class="mobile-liquid-nav__label">{{ link.label }}</span>
        </AppLink>
    </nav>
</template>
