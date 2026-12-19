<script setup lang="ts">
import { computed, defineAsyncComponent } from 'vue';

const path = window.location.pathname.replace(/\/+$/, '') || '/';
const route = computed(() => {
    if (path === '/') return 'Home';
    if (path.startsWith('/products/') || path.startsWith('/gifts/')) return 'ProductDetail';
    if (path.startsWith('/occasions/')) return 'OccasionDetail';
    const routes: Record<string, string> = {
        '/products': 'Catalog', '/gifts': 'Catalog', '/surprise-packages': 'SurprisePackages', '/artists': 'Artists',
        '/moments': 'Moments', '/captured-moments': 'Moments', '/checkout': 'Checkout',
        '/track-order': 'TrackOrder', '/track': 'TrackOrder',
        '/dashboard': 'Dashboard', '/about': 'About', '/contact': 'Contact',
        '/login': 'Login', '/register': 'Register',
        '/privacy': 'Legal', '/terms': 'Legal',
    };
    if (path.startsWith('/artists/')) return 'ArtistDetail';
    return routes[path] ?? 'NotFound';
});
const page = computed(() => defineAsyncComponent(() => import(`./Pages/${route.value}.vue`)));
</script>

<template><component :is="page" :key="path" /></template>
