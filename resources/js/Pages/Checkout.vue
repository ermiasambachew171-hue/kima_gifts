<script setup lang="ts">
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import StoreLayout from '@/Components/Layout/StoreLayout.vue';
import AppLink from '@/Components/UI/AppLink.vue';
import { usePageTitle } from '@/Composables/usePageTitle';
import { useShop } from '@/Stores/useShop';
import { formatMoney } from '@/Lib/pricing';
import { addons, artists, packages, products } from '@/Lib/data';
import { navigate, previewMode } from '@/Lib/environment';
import type { CartTotals, Currency } from '@/Types';

usePageTitle('Secure Checkout');
const { state, itemCount, subtotal: estimatedSubtotal, packageFee: estimatedPackageFee, artistFee: estimatedArtistFee, addonsFee: estimatedAddonsFee, deliveryFee: estimatedDeliveryFee, total: estimatedTotal, unitPrice, clearCart, setCurrency } = useShop();
// Refresh persisted display data and estimates from the current server catalog.
// Unknown/unpublished products are left for the server quote to reject.
state.items.forEach((item) => {
    const current = products().find((product) => product.id === item.product.id);
    if (current) item.product = current;
});
const serverQuote = ref<CartTotals | null>(null);
const serverItemTotals = ref<number[]>([]);
const quotedKey = ref('');
const quoting = ref(false);
const quoteError = ref('');
let quoteTimer: number | undefined;
let quoteVersion = 0;
const checkoutKey = ref(window.crypto.randomUUID());
const step = ref(1);
const errors = ref<Record<string, string>>({});
const submitting = ref(false);
const initialBuyerMode: 'local' | 'diaspora' = state.currency === 'USD' ? 'diaspora' : 'local';
const buyerMode = ref<'local' | 'diaspora'>(initialBuyerMode);
const saveRecipient = ref(true);
const form = reactive({
    buyerName: '', buyerEmail: '', buyerPhone: '', buyerCountry: initialBuyerMode === 'local' ? 'Ethiopia' : '', buyerCity: 'Addis Ababa',
    recipientName: '', recipientPhone: '', recipientEmail: '', alternatePhone: '',
    deliveryCity: 'Addis Ababa', subCity: 'Bole', address: '', landmark: '', deliveryDate: state.config.deliveryDate ?? '', deliveryTimeWindow: '10:00 - 12:00',
    giftMessage: '', deliveryInstructions: '', occasion: 'Birthday', isAnonymous: false, agree: false,
});
watch(() => [form, buyerMode.value, state.currency, state.items, state.config], () => { checkoutKey.value = window.crypto.randomUUID(); }, { deep: true });
const selectedPackage = computed(() => packages().find((item) => item.slug === state.config.packageSlug));
const selectedArtist = computed(() => artists().find((item) => item.id === state.config.artistId));
const selectedAddons = computed(() => addons().filter((item) => state.config.addonIds.includes(item.id)));
const minDate = new Date(Date.now() + 86400000).toISOString().slice(0, 10);
const hasShippableItems = computed(() => state.items.length > 0 || !!selectedPackage.value);
const quoteKey = computed(() => JSON.stringify({
    currency: state.currency,
    items: state.items.map((item) => ({ product_id: item.product.id, quantity: item.quantity, options: item.selectedOptions })),
    package_slug: state.config.packageSlug,
    addon_ids: state.config.addonIds,
    artist_id: state.config.artistId,
    artist_service: state.config.artistService,
    delivery: { date: state.config.deliveryDate },
}));
const quoteCurrent = computed(() => !!serverQuote.value && quotedKey.value === quoteKey.value && serverQuote.value.currency === state.currency);
const subtotal = computed(() => quoteCurrent.value ? serverQuote.value!.subtotal : estimatedSubtotal.value);
const packageFee = computed(() => quoteCurrent.value ? serverQuote.value!.packageFee : estimatedPackageFee.value);
const artistFee = computed(() => quoteCurrent.value ? serverQuote.value!.artistFee : estimatedArtistFee.value);
const addonsFee = computed(() => quoteCurrent.value ? serverQuote.value!.addonsFee : estimatedAddonsFee.value);
const deliveryFee = computed(() => quoteCurrent.value ? serverQuote.value!.deliveryFee : estimatedDeliveryFee.value);
const total = computed(() => quoteCurrent.value ? serverQuote.value!.total : estimatedTotal.value);

function xsrfToken(): string {
    const cookie = document.cookie.split('; ').find((entry) => entry.startsWith('XSRF-TOKEN='));
    return cookie ? decodeURIComponent(cookie.slice(cookie.indexOf('=') + 1)) : '';
}

async function refreshQuote(): Promise<boolean> {
    const version = ++quoteVersion;
    const key = quoteKey.value;
    serverQuote.value = null;
    serverItemTotals.value = [];
    quotedKey.value = '';
    quoteError.value = '';
    if (!hasShippableItems.value || previewMode) {
        quoting.value = false;
        return previewMode && hasShippableItems.value;
    }
    quoting.value = true;
    try {
        const response = await fetch('/api/v1/cart/calculate', {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
            body: key,
        });
        const result = await response.json() as {
            currency: Currency; subtotal: number; package_fee: number; artist_fee: number;
            addons_fee: number; delivery_fee: number; total: number;
            items?: Array<{ product_id: number; total: number }>;
            message?: string; errors?: Record<string, string[]>;
        };
        if (version !== quoteVersion) return false;
        if (!response.ok) throw new Error(result.message ?? Object.values(result.errors ?? {})[0]?.[0] ?? 'The exact total could not be calculated.');
        serverQuote.value = {
            currency: result.currency, subtotal: Number(result.subtotal), packageFee: Number(result.package_fee),
            artistFee: Number(result.artist_fee), addonsFee: Number(result.addons_fee),
            deliveryFee: Number(result.delivery_fee), total: Number(result.total),
        };
        // OrderPricing preserves the submitted line order, including multiple
        // configurations of one product. Product ID alone is not a line key.
        serverItemTotals.value = (result.items ?? []).map((item) => Number(item.total));
        quotedKey.value = key;
        return true;
    } catch (exception) {
        if (version === quoteVersion) quoteError.value = exception instanceof Error ? exception.message : 'The exact total could not be calculated.';
        return false;
    } finally {
        if (version === quoteVersion) quoting.value = false;
    }
}

function scheduleQuote(): void {
    quoteVersion++;
    serverQuote.value = null;
    quotedKey.value = '';
    if (quoteTimer) window.clearTimeout(quoteTimer);
    quoteTimer = window.setTimeout(() => void refreshQuote(), 250);
}

watch(quoteKey, scheduleQuote, { immediate: true });
watch(() => form.deliveryDate, (date) => { state.config.deliveryDate = date || null; });
onBeforeUnmount(() => {
    quoteVersion++;
    if (quoteTimer) window.clearTimeout(quoteTimer);
});

function itemTotal(index: number, fallback: number): number {
    return quoteCurrent.value ? serverItemTotals.value[index] ?? fallback : fallback;
}

function setBuyerMode(mode: 'local' | 'diaspora'): void {
    buyerMode.value = mode;
    form.buyerCountry = mode === 'local' ? 'Ethiopia' : '';
    setCurrency(mode === 'local' ? 'ETB' : 'USD');
}

function toggleCheckoutCurrency(): void {
    setBuyerMode(state.currency === 'ETB' ? 'diaspora' : 'local');
}

watch(() => state.currency, (currency) => {
    const mode = currency === 'ETB' ? 'local' : 'diaspora';
    if (buyerMode.value !== mode) {
        buyerMode.value = mode;
        form.buyerCountry = mode === 'local' ? 'Ethiopia' : '';
    }
});

function validateStep(current: number): boolean {
    const next: Record<string, string> = {};
    if (current === 1) {
        if (!form.buyerName.trim()) next.buyerName = 'Enter the buyer’s full name.';
        if (!/^\S+@\S+\.\S+$/.test(form.buyerEmail)) next.buyerEmail = 'Enter a valid email address.';
        if (form.buyerPhone.replace(/\D/g, '').length < 9) next.buyerPhone = 'Enter a valid phone number.';
        if (buyerMode.value === 'diaspora' && !form.buyerCountry) next.buyerCountry = 'Select your country.';
    }
    if (current === 2) {
        if (!form.recipientName.trim()) next.recipientName = 'Enter the recipient’s full name.';
        if (form.recipientPhone.replace(/\D/g, '').length < 9) next.recipientPhone = 'Enter a valid recipient phone number.';
        if (!form.deliveryCity) next.deliveryCity = 'Choose a delivery city.';
        if (!form.address.trim()) next.address = 'Enter a delivery address or helpful location.';
        if (!form.deliveryDate) next.deliveryDate = 'Choose a delivery date.';
        else if (form.deliveryDate < minDate) next.deliveryDate = 'Choose a future delivery date.';
        if (selectedArtist.value?.unavailableDates?.includes(form.deliveryDate)) next.deliveryDate = 'The selected artist is unavailable on this date.';
        state.config.deliveryDate = form.deliveryDate;
    }
    if (current === 3 && !form.agree) next.agree = 'Please accept the terms to continue.';
    errors.value = next;
    return Object.keys(next).length === 0;
}
function nextStep() { if (validateStep(step.value)) { step.value = Math.min(3, step.value + 1); window.scrollTo({ top: 0, behavior: 'smooth' }); } }
function payload() {
    return {
        checkout_key: checkoutKey.value,
        buyer_mode: buyerMode.value, currency: state.currency,
        buyer: { name: form.buyerName, email: form.buyerEmail, phone: form.buyerPhone, country: form.buyerCountry, city: form.buyerCity },
        recipient: { name: form.recipientName, phone: form.recipientPhone, email: form.recipientEmail, alternate_phone: form.alternatePhone, save: saveRecipient.value },
        delivery: { city: form.deliveryCity, sub_city: form.subCity, address: form.address, landmark: form.landmark, date: form.deliveryDate, time_window: form.deliveryTimeWindow, instructions: form.deliveryInstructions },
        gift_message: form.giftMessage, occasion: form.occasion, is_anonymous: form.isAnonymous,
        items: state.items.map((item) => ({ product_id: item.product.id, quantity: item.quantity, options: item.selectedOptions })),
        package_slug: state.config.packageSlug, addon_ids: state.config.addonIds, artist_id: state.config.artistId, artist_service: state.config.artistService,
    };
}
async function submitOrder(): Promise<void> {
    if (!validateStep(3) || !hasShippableItems.value) return;
    if (previewMode) {
        sessionStorage.setItem('kima-last-order', JSON.stringify({ ...payload(), order_number: 'KG-DEMO-1001', total: total.value }));
        clearCart();
        navigate('/track-order?order=KG-DEMO-1001&demo=1');
        return;
    }
    submitting.value = true;
    const quoteAccepted = quoteCurrent.value || await refreshQuote();
    if (!quoteAccepted || !quoteCurrent.value) {
        errors.value.checkout = quoteError.value || 'The order changed while its total was being calculated. Please review the updated total and try again.';
        submitting.value = false;
        return;
    }
    const data = payload();
    router.post('/checkout', data, {
        onError: (serverErrors) => {
            errors.value = Object.fromEntries(Object.entries(serverErrors).map(([key, value]) => [key, String(value)]));
            errors.value.checkout = String(Object.values(serverErrors)[0] ?? 'Please review your order details.');
            submitting.value = false;
        },
        onFinish: () => { submitting.value = false; },
    });
}
</script>

<template><StoreLayout>
    <section class="border-b border-charcoal/10 bg-white"><div class="site-container py-8"><div class="flex flex-col justify-between gap-5 sm:flex-row sm:items-center"><div><p class="eyebrow">Almost there</p><h1 class="mt-2 font-display text-4xl text-emerald-dark">Secure Checkout</h1></div><div class="flex items-center gap-2 text-xs font-semibold"><template v-for="(label,index) in ['Buyer','Recipient','Review']" :key="label"><span class="flex items-center gap-2" :class="step >= index + 1 ? 'text-emerald-dark' : 'text-charcoal/35'"><span class="flex h-7 w-7 items-center justify-center rounded-full" :class="step >= index + 1 ? 'bg-emerald text-ivory' : 'bg-charcoal/10'">{{ step > index + 1 ? '✓' : index + 1 }}</span>{{ label }}</span><span v-if="index < 2" class="h-px w-6 bg-charcoal/15 sm:w-10" /></template></div></div></div></section>
    <section class="bg-ivory py-10 lg:py-14"><div class="site-container grid items-start gap-8 lg:grid-cols-[1fr_390px]"><div>
        <p v-if="errors.checkout" class="mb-5 rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm leading-6 text-red-700" role="alert">{{ errors.checkout }}</p>
        <div v-if="step === 1" class="form-section" data-hero><div class="mb-7"><h2 class="font-display text-3xl text-emerald-dark">Who is sending this love?</h2><p class="mt-2 text-sm text-charcoal/50">We’ll send order updates and the receipt to these details.</p></div><div class="mb-7 grid grid-cols-2 rounded-xl bg-cream p-1"><button class="rounded-lg px-4 py-3 text-sm font-bold transition" :class="buyerMode === 'local' ? 'bg-white text-emerald-dark shadow-sm' : 'text-charcoal/50'" @click="setBuyerMode('local')">🇪🇹 Buying in Ethiopia</button><button class="rounded-lg px-4 py-3 text-sm font-bold transition" :class="buyerMode === 'diaspora' ? 'bg-white text-emerald-dark shadow-sm' : 'text-charcoal/50'" @click="setBuyerMode('diaspora')">🌍 Buying from abroad</button></div><div class="grid gap-5 sm:grid-cols-2"><div class="sm:col-span-2"><label class="field-label" for="buyer-name">Full name *</label><input id="buyer-name" v-model="form.buyerName" class="field" autocomplete="name" placeholder="Your full name" /><p v-if="errors.buyerName" class="field-error">{{ errors.buyerName }}</p></div><div><label class="field-label" for="buyer-email">Email address *</label><input id="buyer-email" v-model="form.buyerEmail" type="email" class="field" autocomplete="email" placeholder="you@example.com" /><p v-if="errors.buyerEmail" class="field-error">{{ errors.buyerEmail }}</p></div><div><label class="field-label" for="buyer-phone">Phone / WhatsApp *</label><input id="buyer-phone" v-model="form.buyerPhone" type="tel" class="field" autocomplete="tel" :placeholder="buyerMode === 'local' ? '+251 9…' : '+1 …'" /><p v-if="errors.buyerPhone" class="field-error">{{ errors.buyerPhone }}</p></div><div><label class="field-label" for="buyer-country">Country *</label><select id="buyer-country" v-model="form.buyerCountry" class="field" :disabled="buyerMode === 'local'"><option>Ethiopia</option><option>United States</option><option>Canada</option><option>United Kingdom</option><option>Germany</option><option>United Arab Emirates</option><option>Australia</option><option>Other</option></select></div><div><label class="field-label" for="buyer-city">City</label><input id="buyer-city" v-model="form.buyerCity" class="field" autocomplete="address-level2" /></div></div><div v-if="buyerMode === 'diaspora'" class="mt-6 rounded-xl border border-gold/30 bg-gold/10 p-4 text-xs leading-6 text-charcoal/65"><strong class="text-emerald-dark">Paying from abroad?</strong> Your order is switched to USD automatically. Chapa will securely process your international card payment; your recipient still receives everything in Ethiopia.</div><button class="btn-forest mt-8 w-full sm:w-auto" @click="nextStep">Continue to Recipient →</button></div>
        <div v-else-if="step === 2" class="form-section" data-hero><div class="mb-7"><h2 class="font-display text-3xl text-emerald-dark">Where should the magic happen?</h2><p class="mt-2 text-sm text-charcoal/50">Recipient and delivery details for this surprise.</p></div><div class="grid gap-5 sm:grid-cols-2"><div><label class="field-label" for="recipient-name">Recipient’s full name *</label><input id="recipient-name" v-model="form.recipientName" class="field" placeholder="Their full name" /><p v-if="errors.recipientName" class="field-error">{{ errors.recipientName }}</p></div><div><label class="field-label" for="recipient-phone">Recipient’s phone *</label><input id="recipient-phone" v-model="form.recipientPhone" type="tel" class="field" placeholder="+251 9…" /><p v-if="errors.recipientPhone" class="field-error">{{ errors.recipientPhone }}</p></div><div><label class="field-label" for="recipient-email">Recipient’s email <span class="font-normal text-charcoal/40">(optional)</span></label><input id="recipient-email" v-model="form.recipientEmail" type="email" class="field" /></div><div><label class="field-label" for="alternate-phone">Alternate phone <span class="font-normal text-charcoal/40">(optional)</span></label><input id="alternate-phone" v-model="form.alternatePhone" type="tel" class="field" /></div></div><label class="mt-4 flex items-center gap-3 text-xs text-charcoal/55"><input v-model="saveRecipient" type="checkbox" class="h-4 w-4 accent-[#0d3b2e]" /> Save recipient for my next order</label><div class="my-7 h-px bg-charcoal/10" /><div class="grid gap-5 sm:grid-cols-2"><div><label class="field-label" for="delivery-city">Delivery city *</label><select id="delivery-city" v-model="form.deliveryCity" class="field"><option>Addis Ababa</option><option>Adama</option><option>Hawassa</option><option>Bahir Dar</option><option>Dire Dawa</option><option>Mekelle</option><option>Jimma</option><option>Gondar</option></select></div><div><label class="field-label" for="sub-city">Sub-city / area</label><input id="sub-city" v-model="form.subCity" class="field" placeholder="e.g. Bole" /></div><div class="sm:col-span-2"><label class="field-label" for="address">Delivery address *</label><input id="address" v-model="form.address" class="field" placeholder="Street, building, house number…" /><p v-if="errors.address" class="field-error">{{ errors.address }}</p></div><div class="sm:col-span-2"><label class="field-label" for="landmark">Nearby landmark</label><input id="landmark" v-model="form.landmark" class="field" placeholder="A nearby place that helps our driver find them" /></div><div><label class="field-label" for="delivery-date">Delivery date *</label><input id="delivery-date" v-model="form.deliveryDate" type="date" :min="minDate" class="field" /><p v-if="errors.deliveryDate" class="field-error">{{ errors.deliveryDate }}</p></div><div><label class="field-label" for="time-window">Preferred time window</label><select id="time-window" v-model="form.deliveryTimeWindow" class="field"><option>08:00 - 10:00</option><option>10:00 - 12:00</option><option>12:00 - 14:00</option><option>14:00 - 16:00</option><option>16:00 - 18:00</option></select></div><div><label class="field-label" for="occasion">Occasion</label><select id="occasion" v-model="form.occasion" class="field"><option>Birthday</option><option>Anniversary</option><option>Wedding</option><option>Graduation</option><option>New Baby</option><option>Holiday</option><option>Just Because</option><option>Get Well Soon</option></select></div><div><label class="field-label" for="anonymous">Sender preference</label><select id="anonymous" v-model="form.isAnonymous" class="field"><option :value="false">Include my name</option><option :value="true">Send anonymously</option></select></div><div class="sm:col-span-2"><label class="field-label" for="gift-message">Personal gift message</label><textarea id="gift-message" v-model="form.giftMessage" class="field min-h-28" maxlength="500" placeholder="Write the words they’ll keep forever…" /><p class="mt-1 text-right text-[10px] text-charcoal/35">{{ form.giftMessage.length }}/500</p></div><div class="sm:col-span-2"><label class="field-label" for="instructions">Delivery instructions <span class="font-normal text-charcoal/40">(optional)</span></label><textarea id="instructions" v-model="form.deliveryInstructions" class="field min-h-20" placeholder="Call on arrival, surprise them at work, coordinate with family…" /></div></div><div class="mt-8 flex flex-col-reverse gap-3 sm:flex-row sm:justify-between"><button class="btn-outline" @click="step = 1">← Back</button><button class="btn-forest" @click="nextStep">Review Your Order →</button></div></div>
        <div v-else class="form-section" data-hero><div class="mb-7"><h2 class="font-display text-3xl text-emerald-dark">One last look</h2><p class="mt-2 text-sm text-charcoal/50">Review the details before continuing to secure payment.</p></div><div class="grid gap-5 sm:grid-cols-2"><div class="rounded-xl bg-cream/60 p-5"><div class="mb-3 flex justify-between"><h3 class="font-bold text-emerald-dark">Buyer</h3><button class="text-xs text-gold-dark underline" @click="step = 1">Edit</button></div><p class="text-sm">{{ form.buyerName }}</p><p class="mt-1 text-xs leading-5 text-charcoal/50">{{ form.buyerEmail }}<br />{{ form.buyerPhone }}<br />{{ form.buyerCity }}, {{ form.buyerCountry }}</p></div><div class="rounded-xl bg-cream/60 p-5"><div class="mb-3 flex justify-between"><h3 class="font-bold text-emerald-dark">Recipient</h3><button class="text-xs text-gold-dark underline" @click="step = 2">Edit</button></div><p class="text-sm">{{ form.recipientName }}</p><p class="mt-1 text-xs leading-5 text-charcoal/50">{{ form.recipientPhone }}<br />{{ form.address }}, {{ form.subCity }}<br />{{ form.deliveryCity }}</p></div></div><div class="mt-5 rounded-xl border border-charcoal/10 p-5"><div class="flex justify-between"><h3 class="font-bold text-emerald-dark">Delivery & message</h3><button class="text-xs text-gold-dark underline" @click="step = 2">Edit</button></div><p class="mt-3 text-sm">{{ form.deliveryDate }} · {{ form.deliveryTimeWindow }}</p><p v-if="form.giftMessage" class="mt-3 border-l-2 border-gold pl-4 font-display text-lg italic text-charcoal/65">“{{ form.giftMessage }}”</p></div><div class="mt-6 rounded-xl border border-gold/30 bg-gold/5 p-5"><div class="flex items-center gap-4"><span class="flex h-12 w-12 items-center justify-center rounded-full bg-emerald text-xl text-gold">C</span><div><h3 class="font-bold text-emerald-dark">Pay securely with Chapa</h3><p class="mt-1 text-xs leading-5 text-charcoal/50">Card, mobile money, or bank transfer. Payment is processed on Chapa’s secure checkout.</p></div></div><div class="mt-4 flex items-center gap-2 text-xs font-semibold text-charcoal/55"><span class="text-emerald">✓</span> ETB & USD supported <span class="mx-2">·</span><span class="text-emerald">✓</span> Encrypted payment</div></div><label class="mt-6 flex items-start gap-3 text-xs leading-5 text-charcoal/60"><input v-model="form.agree" type="checkbox" class="mt-1 h-4 w-4 shrink-0 accent-[#0d3b2e]" /><span>I confirm the recipient and delivery details are correct, and I agree to Kima’s <AppLink href="/terms" class="text-gold-dark underline">terms</AppLink> and <AppLink href="/privacy" class="text-gold-dark underline">privacy policy</AppLink>.</span></label><p v-if="errors.agree" class="field-error">{{ errors.agree }}</p><p v-if="!hasShippableItems" class="field-error mt-4">Your bag is empty. Add a gift or choose a surprise package first.</p><div class="mt-7 flex flex-col-reverse gap-3 sm:flex-row sm:justify-between"><button class="btn-outline" @click="step = 2">← Back</button><button class="btn-gold" :disabled="submitting || quoting || !hasShippableItems || (!previewMode && !quoteCurrent)" @click="submitOrder">{{ submitting ? 'Preparing secure checkout…' : `Continue to Payment · ${formatMoney(total, state.currency)}` }} →</button></div></div>
    </div><aside class="rounded-2xl border border-charcoal/10 bg-white p-6 shadow-sm lg:sticky lg:top-28"><div class="flex items-center justify-between"><h2 class="font-display text-2xl text-emerald-dark">Order Summary</h2><button class="text-xs font-bold text-gold-dark" @click="toggleCheckoutCurrency">Pay in {{ state.currency === 'ETB' ? 'USD' : 'ETB' }}</button></div><div class="mt-5 max-h-72 space-y-4 overflow-y-auto"><div v-for="(item, index) in state.items" :key="item.key" class="flex gap-3"><div class="relative shrink-0"><img :src="item.product.image" :alt="item.product.name" class="h-16 w-16 rounded-lg object-cover" /><span class="absolute -right-2 -top-2 flex h-5 w-5 items-center justify-center rounded-full bg-emerald text-[10px] text-white">{{ item.quantity }}</span></div><div class="min-w-0 flex-1"><p class="text-sm font-bold leading-tight text-emerald-dark">{{ item.product.name }}</p><p class="mt-1 text-[10px] text-charcoal/40">{{ item.product.category }}</p></div><span class="text-xs font-semibold">{{ formatMoney(itemTotal(index, unitPrice(item) * item.quantity), state.currency) }}</span></div><div v-if="!state.items.length" class="rounded-lg bg-cream/60 p-4 text-center text-xs text-charcoal/50">Your surprise experience is summarized below.</div></div><div class="mt-4 flex items-center justify-between gap-3 rounded-lg px-3 py-2 text-[11px]" :class="quoteCurrent || previewMode ? 'bg-emerald/10 text-emerald' : 'bg-gold/10 text-gold-dark'" role="status"><span>{{ quoting ? 'Updating exact server total…' : quoteCurrent ? '✓ Server-verified total' : previewMode ? 'Preview estimate' : 'Estimated until server quote arrives' }}</span><span>{{ state.currency }}</span></div><p v-if="quoteError" class="field-error mt-3" role="alert">{{ quoteError }}</p><div class="mt-5 space-y-3 border-t border-charcoal/10 pt-5 text-xs"><div class="flex justify-between text-charcoal/55"><span>Gifts subtotal ({{ itemCount }})</span><span>{{ formatMoney(subtotal, state.currency) }}</span></div><div v-if="selectedPackage" class="flex justify-between gap-3 text-charcoal/55"><span>{{ selectedPackage.name }}</span><span>{{ formatMoney(packageFee, state.currency) }}</span></div><div v-if="selectedArtist" class="flex justify-between gap-3 text-charcoal/55"><span>{{ selectedArtist.name }} fee</span><span>{{ formatMoney(artistFee, state.currency) }}</span></div><div v-if="selectedAddons.length" class="flex justify-between gap-3 text-charcoal/55"><span>Add-ons ({{ selectedAddons.length }})</span><span>{{ formatMoney(addonsFee, state.currency) }}</span></div><div class="flex justify-between text-charcoal/55"><span>Delivery</span><span>{{ formatMoney(deliveryFee, state.currency) }}</span></div></div><div class="mt-5 flex items-end justify-between border-t border-charcoal/10 pt-5"><div><span class="font-bold text-emerald-dark">Total</span><p class="mt-1 text-[10px] text-charcoal/40">Including all selected services</p></div><span class="font-display text-2xl font-bold text-emerald-dark">{{ formatMoney(total, state.currency) }}</span></div><div class="mt-5 flex items-center justify-center gap-2 rounded-lg bg-cream/60 py-3 text-[10px] font-semibold text-charcoal/50"><span class="text-emerald">◇</span> SSL secured · Chapa encrypted checkout</div></aside></div></section>
</StoreLayout></template>
