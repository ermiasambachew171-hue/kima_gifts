<script setup lang="ts">
import { computed } from 'vue';
import { useShop } from '@/Stores/useShop';
import { formatMoney } from '@/Lib/pricing';
import AppLink from '@/Components/UI/AppLink.vue';
import type { CartItem } from '@/Types';

const { state, itemCount, subtotal, updateQuantity, removeItem, unitPrice } = useShop();
const hasItems = computed(() => state.items.length > 0);
function maximumQuantity(item: CartItem): number {
    const otherConfigurations = state.items
        .filter((entry) => entry.product.id === item.product.id && entry.key !== item.key)
        .reduce((total, entry) => total + entry.quantity, 0);
    return Math.max(0, Math.floor(item.product.stock) - otherConfigurations);
}
</script>

<template>
    <Teleport to="body"><Transition name="fade"><div v-if="state.cartOpen" class="fixed inset-0 z-[90]">
        <button class="absolute inset-0 bg-charcoal/60 backdrop-blur-sm" aria-label="Close shopping bag" @click="state.cartOpen = false" />
        <Transition name="slide-left" appear><aside class="absolute bottom-0 right-0 top-0 flex w-full max-w-md flex-col bg-ivory shadow-2xl" aria-label="Shopping bag">
            <div class="flex items-center justify-between border-b border-charcoal/10 px-6 py-5"><div><h2 class="font-display text-2xl text-emerald-dark">Your Gift Bag</h2><p class="mt-1 text-xs text-charcoal/50">{{ itemCount }} {{ itemCount === 1 ? 'item' : 'items' }}</p></div><button class="icon-btn" aria-label="Close" @click="state.cartOpen = false"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path d="m6 6 12 12M18 6 6 18"/></svg></button></div>
            <div v-if="!hasItems" class="flex flex-1 flex-col items-center justify-center px-8 text-center"><span class="mb-5 flex h-20 w-20 items-center justify-center rounded-full bg-cream text-gold-dark"><svg class="h-9 w-9" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.4"><path d="M5 8h14l-1 13H6L5 8Z"/><path d="M9 9V6a3 3 0 0 1 6 0v3"/></svg></span><h3 class="font-display text-2xl text-emerald-dark">Your bag is waiting</h3><p class="mt-3 text-sm leading-6 text-charcoal/55">Find something thoughtful for someone special.</p><AppLink href="/products" class="btn-forest mt-6" @click="state.cartOpen = false">Explore gifts</AppLink></div>
            <div v-else class="flex-1 space-y-5 overflow-y-auto px-6 py-6"><div v-for="item in state.items" :key="item.key" class="flex gap-4 border-b border-charcoal/10 pb-5"><img :src="item.product.image" :alt="item.product.name" class="h-24 w-20 rounded-lg object-cover" /><div class="min-w-0 flex-1"><div class="flex justify-between gap-2"><h3 class="font-display text-lg leading-tight text-emerald-dark">{{ item.product.name }}</h3><button class="text-charcoal/35 hover:text-red-600" :aria-label="`Remove ${item.product.name}`" @click="removeItem(item.key)">×</button></div><p class="mt-1 text-xs text-charcoal/50">{{ item.product.category }}</p><div class="mt-3 flex items-center justify-between"><div class="flex items-center rounded-full border border-charcoal/15"><button class="px-3 py-1" aria-label="Decrease quantity" @click="updateQuantity(item.key, item.quantity - 1)">−</button><span class="w-6 text-center text-xs font-bold">{{ item.quantity }}</span><button class="px-3 py-1 disabled:cursor-not-allowed disabled:opacity-40" :disabled="item.quantity >= maximumQuantity(item)" :aria-label="item.quantity >= maximumQuantity(item) ? `${item.product.name} maximum stock reached` : `Increase ${item.product.name} quantity`" @click="updateQuantity(item.key, item.quantity + 1)">+</button></div><span class="text-sm font-bold text-emerald-dark">{{ formatMoney(unitPrice(item) * item.quantity, state.currency) }}</span></div></div></div></div>
            <div v-if="hasItems" class="border-t border-charcoal/10 bg-white p-6"><div class="mb-2 flex justify-between text-sm text-charcoal/60"><span>Gift subtotal</span><span>{{ formatMoney(subtotal, state.currency) }}</span></div><p class="mb-5 text-xs text-charcoal/45">Packages, artist fees, and delivery are selected at checkout.</p><AppLink href="/checkout" class="btn-gold w-full" @click="state.cartOpen = false">Continue to Checkout <span>→</span></AppLink><button class="mt-4 w-full text-center text-xs font-semibold text-charcoal/50 underline underline-offset-4" @click="state.cartOpen = false">Keep shopping</button></div>
        </aside></Transition>
    </div></Transition></Teleport>
</template>
