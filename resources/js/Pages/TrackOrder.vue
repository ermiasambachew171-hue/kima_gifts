<script setup lang="ts">
import IconLabel from '@/Components/UI/IconLabel.vue';
import { formatDisplayDate, t } from '@/Lib/i18n';
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { Camera, Check, ClipboardList, CreditCard, Music2, PackageOpen, ShieldCheck, Star, Truck } from 'lucide-vue-next';
import { router } from '@inertiajs/vue3';
import StoreLayout from '@/Components/Layout/StoreLayout.vue';
import AppLink from '@/Components/UI/AppLink.vue';
import AppModal from '@/Components/UI/AppModal.vue';
import { usePageTitle } from '@/Composables/usePageTitle';
import { formatMoney } from '@/Lib/pricing';
import { previewMode } from '@/Lib/environment';
import { postProtected } from '@/Lib/recaptcha';
import { pageProps } from '@/Lib/data';
import { demoArtistTranslations, demoOccasionTranslations, demoPackageTranslations } from '@/Data/demoTranslations';
import { useShop } from '@/Stores/useShop';
import { locale } from '@/Stores/useLocale';

type PageData = ReturnType<typeof pageProps>;
type TrackingOrder = NonNullable<PageData['trackingOrder']>;

usePageTitle('Track Your Order');
const props = pageProps();
const { clearCart } = useShop();
if (!previewMode && props.flash?.clear_cart
    && (!props.flash.clear_cart_order || props.flash.clear_cart_order === props.trackingOrder?.orderNumber)) clearCart();
const params = new URLSearchParams(window.location.search);
const orderNumber = ref(params.get('order_number') ?? params.get('order') ?? props.trackingOrder?.orderNumber ?? '');
const contact = ref(params.get('email') ?? params.get('phone') ?? '');
const demoSearched = ref(previewMode && (params.has('demo') || params.has('order')));
const loading = ref(false);
const retrying = ref(false);
const checkingPayment = ref(false);
const paymentMessage = ref('');
const error = ref(props.errors?.order_number?.[0] ?? props.errors?.email?.[0] ?? props.errors?.phone?.[0] ?? '');
const feedbackOpen = ref(false);
const feedbackRatings = reactive({
    product_quality_rating: 5,
    gift_presentation_rating: 5,
    delivery_service_rating: 5,
    surprise_experience_rating: 5,
    artist_participation_rating: 5,
    overall_rating: 5,
});
const feedbackText = ref('');
const feedbackSent = ref(false);
const demoStage = ref(4);
const stages = [
    { title: 'Order Received', short: 'Received', description: 'We’ve received your order and sent a confirmation.', time: 'Dec 16, 9:42 AM', icon: ClipboardList },
    { title: 'Payment Confirmed', short: 'Paid', description: 'Your secure Chapa payment has been confirmed.', time: 'Dec 16, 9:44 AM', icon: CreditCard },
    { title: 'Order Accepted', short: 'Accepted', description: 'Our team has accepted and scheduled your surprise.', time: 'Dec 16, 10:15 AM', icon: ShieldCheck },
    { title: 'Gift Preparation', short: 'Preparing', description: 'Your gift is being quality checked and beautifully wrapped.', time: 'Dec 17, 11:30 AM', icon: PackageOpen },
    { title: 'Surprise Arrangement', short: 'Arranging', description: 'Our coordinator is arranging your occasion surprise.', time: 'Today, 8:20 AM', icon: Music2 },
    { title: 'Out for Delivery / Event Live', short: 'On the way', description: 'Your surprise is on its way. We’ll notify you when it arrives.', time: 'Expected today, 2:00 PM', icon: Truck },
    { title: 'Completed', short: 'Delivered', description: 'Delivered with love. Photo and video proof will appear here.', time: 'Pending', icon: Camera },
];
const statusKeys = ['order_received', 'payment_confirmed', 'order_accepted', 'gift_preparation', 'surprise_arrangement', 'out_for_delivery', 'completed'];
const liveOrder = ref<Partial<TrackingOrder> | null>(null);
const serverOrder = computed<TrackingOrder | null>(() => {
    const initial = props.trackingOrder;
    if (!initial) return null;
    return liveOrder.value ? { ...initial, ...liveOrder.value } : initial;
});
watch(() => props.trackingOrder, () => { liveOrder.value = null; });
watch(
    () => [serverOrder.value?.orderNumber, serverOrder.value?.paymentStatus] as const,
    ([currentOrder, current], [previousOrder, previous]) => {
        if (!previewMode && currentOrder === previousOrder && current === 'paid' && previous && previous !== 'paid') clearCart();
    },
);
let pollTimer: number | undefined;
let paymentTimer: number | undefined;
let paymentAttempts = 0;
let polling = false;
async function pollTracking() {
    const order = serverOrder.value;
    if (!order || polling || document.visibilityState !== 'visible') return;
    polling = true;
    try {
        const response = await fetch(`/api/v1/orders/track?order_number=${encodeURIComponent(order.orderNumber)}`, {
            credentials: 'same-origin', headers: { 'Accept': 'application/json' },
        });
        if (response.ok) {
            const result = await response.json() as { order?: Partial<TrackingOrder> };
            if (result.order
                && (result.order.orderNumber ?? order.orderNumber) === order.orderNumber
                && serverOrder.value?.orderNumber === order.orderNumber) liveOrder.value = result.order;
        }
    } catch {
        // Keep the last verified page state during a transient network failure.
    } finally {
        polling = false;
    }
}
function xsrfToken(): string {
    const cookie = document.cookie.split('; ').find((entry) => entry.startsWith('XSRF-TOKEN='));
    return cookie ? decodeURIComponent(cookie.slice(cookie.indexOf('=') + 1)) : '';
}
async function checkPayment(): Promise<void> {
    const order = serverOrder.value;
    if (previewMode || !order || isCancelled.value || order.paymentMode === 'demo' || order.paymentMode === 'manual' || checkingPayment.value) return;
    const restartingScheduledCheck = !!paymentTimer;
    if (paymentTimer) window.clearTimeout(paymentTimer);
    paymentTimer = undefined;
    if (restartingScheduledCheck) paymentAttempts = 0;
    checkingPayment.value = true;
    paymentMessage.value = '';
    try {
        const response = await fetch('/payment/chapa/verify', {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
            body: JSON.stringify({ order_number: order.orderNumber, ...accessFields() }),
        });
        const result = await response.json() as { paid?: boolean; message?: string; errors?: Record<string, string[]> };
        if (response.ok && result.paid) {
            if (serverOrder.value?.orderNumber !== order.orderNumber) return;
            if (paymentTimer) window.clearTimeout(paymentTimer);
            clearCart();
            router.visit(`/track-order?order=${encodeURIComponent(order.orderNumber)}`);
            return;
        }
        paymentMessage.value = result.message ?? Object.values(result.errors ?? {})[0]?.[0] ?? 'Payment is still pending. No order has been marked as paid.';
        if (response.status === 202 && paymentAttempts < 4 && document.visibilityState === 'visible') {
            paymentAttempts++;
            paymentTimer = window.setTimeout(() => {
                paymentTimer = undefined;
                void checkPayment();
            }, 2500);
        }
    } catch {
        paymentMessage.value = 'The payment check could not reach the server. Your order is still saved; please try again.';
    } finally {
        checkingPayment.value = false;
    }
}
onMounted(() => {
    if (!previewMode) {
        pollTimer = window.setInterval(pollTracking, 15000);
        if (params.has('payment_check')) void checkPayment();
    }
});
onUnmounted(() => {
    if (pollTimer) window.clearInterval(pollTimer);
    if (paymentTimer) window.clearTimeout(paymentTimer);
});
const searched = computed(() => previewMode ? demoSearched.value : !!serverOrder.value);
const isCancelled = computed(() => !previewMode && serverOrder.value?.status === 'cancelled');
const currentStage = computed(() => {
    if (previewMode) return demoStage.value;
    if (isCancelled.value) {
        // Cancellation is terminal and does not erase the audited journey that
        // led to it. Show the last reached stage instead of resetting to zero.
        const lastReached = (serverOrder.value?.history ?? []).reduce((last, item) => {
            const index = statusKeys.indexOf(item.status);
            return index > last ? index : last;
        }, -1);
        return lastReached >= 0 ? lastReached : 0;
    }
    const index = statusKeys.indexOf(serverOrder.value?.status ?? '');
    return index < 0 ? 0 : index;
});
const demoOrder: TrackingOrder = {
    orderNumber: 'KG-DEMO-1001', status: 'surprise_arrangement', statusLabel: 'Surprise Arrangement', paymentStatus: 'paid', paymentMode: 'demo', currency: 'ETB',
    subtotal: 500, packageFee: 1000, serviceFee: 2500, artistFee: 3500, deliveryFee: 450, bundleDeliveryFee: 100, serviceDeliveryFee: 350, total: 7950,
    recipientName: 'Sara Bekele', deliveryCity: 'Addis Ababa', subCity: 'Bole', address: 'Near Friendship Center', landmark: 'Friendship Center', deliveryDate: '2026-12-18', deliveryTimeWindow: '14:00 - 16:00', giftMessage: 'Happy birthday, my love. So proud of you.', occasion: 'Gena / Christmas', giftBundle: 'Gena / Christmas Family Bundle', serviceTier: 'VIP Surprise', artistName: 'Teddy Afa', artistService: 'Live Song Performance', artistServiceReference: 'live-song-performance', artistAvatar: '/images/ethiopian-artist.jpg', proofMedia: [],
    history: stages.map((stage, index) => ({ status: statusKeys[index]!, label: stage.title, note: stage.description, createdAt: index <= 4 ? stage.time : null })),
    translations: { am: {
        occasion: demoTranslation(demoOccasionTranslations[101], 'name'),
        giftBundle: demoTranslation(demoPackageTranslations[101], 'name'),
        serviceTier: demoTranslation(demoPackageTranslations[2], 'name'),
        artistName: demoTranslation(demoArtistTranslations[1], 'name'),
        artistService: demoServiceTranslation('Live Song Performance'),
    } },
};

function demoTranslation(record: Record<string, unknown> | undefined, key: string): string | undefined {
    const value = record?.[key];
    return typeof value === 'string' ? value : undefined;
}
function demoServiceTranslation(service: string): string | undefined {
    const services = demoArtistTranslations[1]?.services;
    return services && typeof services === 'object' && !Array.isArray(services)
        ? demoTranslation(services as Record<string, unknown>, service)
        : undefined;
}

function orderText(field: 'occasion' | 'giftBundle' | 'serviceTier' | 'artistName' | 'artistService', value: string | null | undefined): string {
    if (!value) return '';
    if (locale.value === 'en') return value;
    return displayOrder.value.translations?.am?.[field] || t(value);
}
const displayOrder = computed<TrackingOrder>(() => serverOrder.value && !previewMode ? serverOrder.value : {
    ...demoOrder,
    orderNumber: orderNumber.value || demoOrder.orderNumber,
    status: statusKeys[currentStage.value]!,
    statusLabel: stages[currentStage.value]!.title,
});
type FeedbackRatingKey = keyof typeof feedbackRatings;
const feedbackFields = computed<Array<{ key: FeedbackRatingKey; label: string }>>(() => [
    { key: 'product_quality_rating', label: 'Product quality' },
    { key: 'gift_presentation_rating', label: 'Gift presentation' },
    { key: 'delivery_service_rating', label: 'Delivery service' },
    { key: 'surprise_experience_rating', label: 'Surprise experience' },
    ...(displayOrder.value.artistName ? [{ key: 'artist_participation_rating' as const, label: 'Artist participation' }] : []),
    { key: 'overall_rating', label: 'Overall experience' },
]);
const progress = computed(() => currentStage.value / (stages.length - 1) * 100);

function stageTitle(index: number): string {
    if (index === 4 && !displayOrder.value.artistName) return 'Surprise Arrangement';
    return stages[index]!.title;
}
function stageShort(index: number): string {
    if (index === 4 && !displayOrder.value.artistName) return 'Arranging';
    return stages[index]!.short;
}
function stageTime(index: number): string {
    if (previewMode) return index <= demoStage.value ? stages[index]!.time : 'Pending';
    if (isCancelled.value && index > currentStage.value) return 'Not reached';
    const history = serverOrder.value?.history.find((item) => item.status === statusKeys[index]);
    return history?.createdAt ? formatDisplayDate(history.createdAt, true) : 'Pending';
}
function stageDescription(index: number): string {
    if (index === 4 && !displayOrder.value.artistName) return previewMode ? 'Our coordinator is preparing the Standard delivery and surprise.' : 'Our team is coordinating the selected service tier and delivery. No artist is assigned to a Standard order.';
    if (index === 1 && displayOrder.value.paymentMode === 'demo') return 'Local demo only: a simulated outcome was recorded. No Chapa request or real charge occurred.';
    if (index === 1 && displayOrder.value.paymentMode === 'manual') return 'Payment was confirmed manually by an authorized team member with an audit reference.';
    if (isCancelled.value && index > currentStage.value) return 'Not reached because this order was cancelled.';
    if (previewMode) return index <= demoStage.value ? stages[index]!.description : 'Waiting for the previous step.';
    const history = serverOrder.value?.history.find((item) => item.status === statusKeys[index]);
    return history?.note || (index <= currentStage.value ? stages[index]!.description : 'Waiting for the previous step.');
}
function accessFields() {
    const value = contact.value.trim();
    if (!value) return {};
    return value.includes('@') ? { email: value } : { phone: value };
}
function track() {
    error.value = '';
    if (!orderNumber.value.trim()) { error.value = 'Enter your Kima order number.'; return; }
    if (!previewMode && !contact.value.trim() && !serverOrder.value) { error.value = 'Enter the checkout email or phone number.'; return; }
    loading.value = true;
    if (previewMode) {
        window.setTimeout(() => { loading.value = false; demoSearched.value = true; demoStage.value = orderNumber.value.toUpperCase().includes('COMPLETE') ? 6 : 4; }, 350);
        return;
    }
    router.get('/track-order', { order_number: orderNumber.value, ...accessFields() }, { preserveState: true, preserveScroll: true, onError: (errors) => { error.value = Object.values(errors)[0] ?? 'Unable to find this order.'; }, onFinish: () => loading.value = false });
}
function retryPayment() {
    if (previewMode || isCancelled.value || displayOrder.value.paymentMode === 'manual') return;
    retrying.value = true;
    error.value = '';
    const payload = { order_number: displayOrder.value.orderNumber, ...accessFields() };
    const options = {
        onError: (errors: Record<string, string>) => { error.value = Object.values(errors)[0] ?? 'Unable to initialize payment.'; },
        onFinish: () => { retrying.value = false; },
    };
    if (displayOrder.value.paymentMode === 'demo') router.post('/payment/demo/retry', payload, options);
    else postProtected('payment_retry', '/payment/chapa/retry', payload, options);
}
function sendFeedback() {
    if (previewMode) { feedbackSent.value = true; return; }
    const ratings = Object.fromEntries(feedbackFields.value.map((field) => [field.key, feedbackRatings[field.key]]));
    router.post('/feedback', { order_number: displayOrder.value.orderNumber, ...accessFields(), ...ratings, comment: feedbackText.value }, { onSuccess: () => feedbackSent.value = true, onError: (errors) => { error.value = Object.values(errors)[0] ?? 'Unable to send feedback.'; } });
}
</script>

<template><StoreLayout>
    <section class="forest-gradient py-14 text-ivory"><div class="site-container text-center" data-hero><p class="eyebrow justify-center text-gold">{{ t("Every step, shared with you") }}</p><h1 class="mt-4 font-display text-5xl">{{ t("Track Your Surprise") }}</h1><p class="mx-auto mt-4 max-w-xl text-sm leading-7 text-ivory/60">{{ t("From our door to their smile, follow your Kima order in real time.") }}</p><form class="mx-auto mt-8 flex max-w-2xl flex-col gap-3 rounded-2xl bg-white p-3 text-left sm:flex-row" @submit.prevent="track"><div class="flex-1"><label for="tracking-number" class="sr-only">{{ t("Order number") }}</label><input id="tracking-number" v-model="orderNumber" class="field border-0" :placeholder="t('Order number (e.g. KG-2026-0001)')" /></div><div v-if="!previewMode" class="flex-1"><label for="tracking-contact" class="sr-only">{{ t("Checkout email or phone") }}</label><input id="tracking-contact" v-model="contact" type="text" class="field border-0" :placeholder="t('Checkout email or phone')" /></div><button class="btn-gold shrink-0" :disabled="loading"><IconLabel :text="loading ? t('Finding…') : t('Track Order →')" /></button></form><p v-if="error" class="mt-3 text-xs text-red-200">{{ t(error) }}</p><p class="mt-4 text-[11px] text-ivory/40">{{ t("Your order number is in your confirmation email.") }} <button v-if="previewMode" class="text-gold underline" @click="orderNumber = 'KG-DEMO-1001'; track()">{{ t("Try a demo tracking number") }}</button></p></div></section>
    <section v-if="props.flash?.success" class="border-b border-gold/20 bg-gold/10"><div class="site-container py-4 text-center text-sm font-semibold text-emerald-dark">{{ t(props.flash.success) }}</div></section>
    <section v-if="props.flash?.error" class="border-b border-red-200 bg-red-50"><div class="site-container py-4 text-center text-sm font-semibold text-red-700">{{ t(props.flash.error) }}</div></section>
    <section v-if="searched" class="section-space bg-ivory"><div class="site-container max-w-5xl"><div v-if="displayOrder.paymentMode === 'demo'" class="mb-6 rounded-xl border border-gold/35 bg-gold/10 px-5 py-4 text-sm leading-6 text-charcoal/65"><strong class="text-emerald-dark">{{ t("Local demo order — no real payment occurred.") }}</strong> {{ t("This tracking journey contains simulated data only and is not a real purchase.") }}</div>
        <div v-if="!isCancelled && ['pending', 'failed'].includes(displayOrder.paymentStatus)" class="mb-6 rounded-xl border border-gold/30 bg-gold/10 px-5 py-4 text-sm leading-6 text-charcoal/65"><div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"><p><strong class="text-emerald-dark">{{ displayOrder.paymentStatus === 'failed' ? t('Payment was not completed.') : t('Payment pending.') }}</strong> {{ displayOrder.paymentMode === 'demo' ? t('This local simulation has not recorded a successful outcome.') : t('Your order is saved and will not move into preparation until payment is verified.') }}</p><div class="flex shrink-0 flex-col gap-2 sm:flex-row"><button v-if="!previewMode && displayOrder.paymentMode === 'chapa'" class="btn-outline shrink-0 text-xs" :disabled="checkingPayment || retrying" @click="checkPayment">{{ checkingPayment ? t('Checking with Chapa…') : t('Check payment status') }}</button><button v-if="!previewMode && displayOrder.paymentMode !== 'manual'" class="btn-forest shrink-0 text-xs" :disabled="retrying || checkingPayment" @click="retryPayment"><IconLabel :text="retrying ? (displayOrder.paymentMode === 'demo' ? t('Opening demo checkout…') : t('Opening secure checkout…')) : displayOrder.paymentMode === 'demo' ? t('Open Demo Checkout →') : t('Retry Secure Payment →')" /></button></div></div><div v-if="!previewMode && displayOrder.paymentMode === 'chapa'" class="mt-4 border-t border-gold/20 pt-3 text-xs leading-5 text-charcoal/65"><p><strong class="text-emerald-dark">{{ t('Payment purpose:') }}</strong> {{ formatMoney(displayOrder.total, displayOrder.currency) }} · {{ displayOrder.occasion || t('Occasion gift order') }}<template v-if="displayOrder.giftBundle"> · {{ displayOrder.giftBundle }}</template><template v-if="displayOrder.serviceTier"> · {{ displayOrder.serviceTier }}</template></p><p class="mt-2">{{ t('Card: check the card number, expiry, CVV, and your bank’s authentication prompt. Mobile money: confirm the wallet number and available balance, then approve the prompt. USSD: complete the session on your phone before it expires.') }}</p><p class="mt-2">{{ t('If a PIN is rejected or funds are insufficient, try another funded method or contact your provider. Kima Gifts cannot see or reset your PIN. If checkout times out, use Check payment status first; Retry verifies the existing attempt before opening another.') }}</p></div><p v-if="paymentMessage" class="mt-3 text-xs font-semibold text-gold-dark" role="status">{{ t(paymentMessage) }}</p></div><div class="mb-8 flex flex-col justify-between gap-5 rounded-2xl border border-charcoal/10 bg-white p-6 sm:flex-row sm:items-center" data-reveal><div><div class="flex flex-wrap items-center gap-3"><h2 class="font-display text-3xl text-emerald-dark">{{ displayOrder.orderNumber.toUpperCase() }}</h2><span v-if="displayOrder.occasion" class="rounded-full bg-emerald/10 px-3 py-1 text-[10px] font-bold uppercase tracking-widest text-emerald-dark">{{ orderText('occasion', displayOrder.occasion) }}</span><span class="rounded-full bg-gold/15 px-3 py-1 text-[10px] font-bold uppercase tracking-widest text-gold-dark">{{ displayOrder.giftBundle ? orderText('giftBundle', displayOrder.giftBundle) : t('Occasion Gift Order') }}</span><span v-if="displayOrder.serviceTier" class="rounded-full bg-emerald/10 px-3 py-1 text-[10px] font-bold uppercase tracking-widest text-emerald-dark">{{ orderText('serviceTier', displayOrder.serviceTier) }}</span></div><p class="mt-2 text-sm text-charcoal/50">{{ t("For") }} <strong class="text-charcoal/70">{{ displayOrder.recipientName }}</strong> · {{ t(displayOrder.deliveryCity) }} · {{ formatDisplayDate(displayOrder.deliveryDate) }}, {{ displayOrder.deliveryTimeWindow }}</p></div><div class="sm:text-right"><p class="text-[10px] font-bold uppercase tracking-widest text-charcoal/40">{{ t("Order total") }}</p><p class="mt-1 font-display text-2xl font-semibold text-emerald-dark">{{ formatMoney(displayOrder.total, displayOrder.currency) }}</p></div></div>
        <dl class="mb-6 grid gap-3 rounded-2xl border border-charcoal/10 bg-white p-6 text-xs text-charcoal/60 sm:grid-cols-2" aria-label="Saved order price breakdown" data-order-price-breakdown>
            <div class="flex justify-between gap-4"><dt>{{ t('Gifts and extras') }}</dt><dd>{{ formatMoney(displayOrder.subtotal, displayOrder.currency) }}</dd></div>
            <div class="flex justify-between gap-4"><dt>{{ t('Gift bundle fee') }}</dt><dd>{{ formatMoney(displayOrder.packageFee, displayOrder.currency) }}</dd></div>
            <div class="flex justify-between gap-4"><dt>{{ t('Surprise tier fee') }}</dt><dd>{{ formatMoney(displayOrder.serviceFee, displayOrder.currency) }}</dd></div>
            <div v-if="displayOrder.artistName" class="flex justify-between gap-4"><dt>{{ t('Artist service') }}<span v-if="displayOrder.artistService"> · {{ orderText('artistService', displayOrder.artistService) }}</span><small v-if="displayOrder.artistServiceReference" class="block text-[10px] text-charcoal/40">{{ displayOrder.artistServiceReference }}</small></dt><dd>{{ formatMoney(displayOrder.artistFee, displayOrder.currency) }}</dd></div>
            <div class="flex justify-between gap-4"><dt>{{ t('Bundle delivery') }}</dt><dd>{{ formatMoney(displayOrder.bundleDeliveryFee, displayOrder.currency) }}</dd></div>
            <div class="flex justify-between gap-4"><dt>{{ t('Tier delivery / equipment') }}</dt><dd>{{ formatMoney(displayOrder.serviceDeliveryFee, displayOrder.currency) }}</dd></div>
            <div class="flex justify-between gap-4 border-t border-charcoal/10 pt-3 text-sm font-bold text-emerald-dark sm:col-span-2"><dt>{{ t('Saved order total') }}</dt><dd>{{ formatMoney(displayOrder.total, displayOrder.currency) }}</dd></div>
        </dl>
        <div class="rounded-2xl border border-charcoal/10 bg-white p-6 shadow-sm sm:p-8" data-reveal><div class="mb-8 flex items-center justify-between"><div><p class="eyebrow">{{ t(isCancelled ? 'Order journey' : 'Live order journey') }}</p><h2 class="mt-2 font-display text-2xl text-emerald-dark">{{ t(displayOrder.status === 'surprise_arrangement' && !displayOrder.artistName ? 'Surprise Arrangement' : displayOrder.statusLabel) }}</h2></div><span v-if="isCancelled" class="rounded-full bg-red-50 px-3 py-1 text-xs font-bold text-red-700">{{ t('Cancelled') }}</span><span v-else class="relative flex h-3 w-3"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-gold opacity-75" /><span class="relative inline-flex h-3 w-3 rounded-full bg-gold" /></span></div>
            <div v-if="isCancelled" class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm leading-6 text-red-700" role="status"><strong>{{ t('This order was cancelled.') }}</strong> {{ t('Its tracking sequence is closed. The stages below preserve the last audited progress; later stages were not reached.') }}</div>
            <div class="relative mb-10 hidden md:block"><div class="absolute left-[7%] right-[7%] top-6 h-1 rounded bg-charcoal/10" /><div class="absolute left-[7%] top-6 h-1 rounded bg-gold transition-all duration-700" :style="{ width: `${progress * 0.86}%` }" /><div class="relative grid grid-cols-7"><div v-for="(stage,index) in stages" :key="stage.title" class="flex flex-col items-center text-center"><span class="relative z-10 flex h-12 w-12 items-center justify-center rounded-full border-4 border-white transition" :class="index <= currentStage ? 'bg-emerald text-gold shadow-md' : 'bg-charcoal/10 text-charcoal/35'"><component :is="index < currentStage ? Check : stage.icon" class="h-5 w-5" :stroke-width="1.6" aria-hidden="true" /></span><p class="mt-3 text-[11px] font-bold leading-tight" :class="index <= currentStage ? 'text-emerald-dark' : 'text-charcoal/35'">{{ t(stageShort(index)) }}</p></div></div></div>
            <div class="space-y-0"><div v-for="(stage,index) in stages" :key="stage.title" class="relative flex gap-5 pb-7 last:pb-0"><div v-if="index < stages.length - 1" class="absolute bottom-0 left-[19px] top-10 w-px" :class="index < currentStage ? 'bg-gold' : 'bg-charcoal/10'" /><span class="relative z-10 flex h-10 w-10 shrink-0 items-center justify-center rounded-full" :class="index < currentStage ? 'bg-emerald text-gold' : index === currentStage ? 'bg-gold text-emerald-dark ring-4 ring-gold/15' : 'bg-charcoal/5 text-charcoal/30'"><Check v-if="index < currentStage" class="h-4 w-4" :stroke-width="1.7" aria-hidden="true" /><component :is="stage.icon" v-else class="h-4 w-4" :stroke-width="1.7" aria-hidden="true" /></span><div class="flex-1 pt-1"><div class="flex flex-col justify-between gap-1 sm:flex-row"><h3 class="text-sm font-bold" :class="index <= currentStage ? 'text-emerald-dark' : 'text-charcoal/35'">{{ t(stageTitle(index)) }}</h3><span class="text-[11px]" :class="index <= currentStage ? 'text-charcoal/45' : 'text-charcoal/25'">{{ t(stageTime(index)) }}</span></div><p class="mt-1.5 text-xs leading-5" :class="index <= currentStage ? 'text-charcoal/55' : 'text-charcoal/30'">{{ t(stageDescription(index)) }}</p><div v-if="index === 4 && currentStage >= 4 && displayOrder.artistName" class="mt-3 flex items-center gap-3 rounded-xl bg-cream/70 p-3"><img :src="displayOrder.artistAvatar || '/images/ethiopian-artist.jpg'" :alt="orderText('artistName', displayOrder.artistName)" class="h-10 w-10 rounded-full object-cover" /><div><p class="text-xs font-bold text-emerald-dark">{{ orderText('artistName', displayOrder.artistName) }} · {{ t('Artist assigned') }}</p><p class="text-[10px] text-charcoal/45">{{ displayOrder.artistService ? orderText('artistService', displayOrder.artistService) : orderText('serviceTier', displayOrder.serviceTier) }}</p></div><span class="ml-auto text-lg text-emerald"><IconLabel icon="check" /></span></div></div></div></div>
        </div>
        <div class="mt-6 grid gap-6 md:grid-cols-2"><div class="rounded-2xl border border-charcoal/10 bg-white p-6"><h3 class="font-display text-xl text-emerald-dark">{{ t("Delivery details") }}</h3><div class="mt-4 space-y-3 text-xs leading-5 text-charcoal/55"><p><strong class="text-charcoal/75">{{ t("Recipient:") }}</strong> {{ displayOrder.recipientName }}</p><p><strong class="text-charcoal/75">{{ t("Address:") }}</strong> {{ displayOrder.address }}, {{ displayOrder.subCity }}<br />{{ t(displayOrder.deliveryCity) }}<span v-if="displayOrder.landmark"><br />{{ t('Near {landmark}', { landmark: displayOrder.landmark }) }}</span></p><p v-if="displayOrder.giftMessage"><strong class="text-charcoal/75">{{ t("Gift message:") }}</strong> <span class="font-display text-base italic">“{{ displayOrder.giftMessage }}”</span></p></div></div><div class="rounded-2xl border border-charcoal/10 bg-white p-6"><h3 class="font-display text-xl text-emerald-dark">{{ t("Need a hand?") }}</h3><p class="mt-3 text-xs leading-6 text-charcoal/55">{{ t("Our care team can help with delivery coordination or answer questions about your surprise.") }}</p><a href="https://wa.me/251911234567" target="_blank" rel="noopener" class="btn-forest mt-5 w-full text-xs">{{ t("Chat on WhatsApp") }}</a><AppLink href="/contact" class="mt-3 block text-center text-xs font-semibold text-gold-dark underline underline-offset-4">{{ t("Contact customer care") }}</AppLink></div></div>
        <div v-if="displayOrder.proofMedia.length" class="mt-6 rounded-2xl border border-charcoal/10 bg-white p-6"><h3 class="font-display text-2xl text-emerald-dark">{{ t("Proof of their smile") }}</h3><div class="mt-4 grid gap-4 sm:grid-cols-2"><template v-for="media in displayOrder.proofMedia" :key="media.url"><video v-if="media.type === 'video'" :src="media.url" controls preload="metadata" class="aspect-video w-full rounded-xl bg-emerald-deep object-contain">{{ t("Your browser does not support delivery proof video.") }}</video><img v-else :src="media.url" :alt="t('Delivery proof for this Kima order')" class="aspect-video w-full rounded-xl object-cover" /></template></div></div>
        <div v-if="currentStage === 6" class="mt-6 rounded-2xl bg-emerald-dark p-7 text-center text-ivory"><h3 class="font-display text-3xl">{{ t("How did we do?") }}</h3><p class="mt-2 text-sm text-ivory/60">{{ t("Your feedback helps us make every moment better.") }}</p><button class="btn-gold mt-5" @click="feedbackOpen = true; feedbackSent = false">{{ t("Share Your Experience") }}</button></div>
    </div></section>
    <section v-else class="section-space bg-ivory"><div class="site-container grid max-w-4xl gap-6 md:grid-cols-3"><div v-for="item in [{title:'Private & secure',text:'Verify with your order number and checkout email or phone.'},{title:'Real-time updates',text:'Follow preparation, artist coordination, and delivery.'},{title:'Proof of the moment',text:'Photos and videos appear after your surprise is complete.'}]" :key="item.title" class="rounded-2xl border border-charcoal/10 bg-white p-6 text-center"><span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-gold/15 text-xl text-gold-dark"><IconLabel icon="check" /></span><h2 class="mt-4 font-display text-xl text-emerald-dark">{{ t(item.title) }}</h2><p class="mt-2 text-xs leading-6 text-charcoal/50">{{ t(item.text) }}</p></div></div></section>
    <AppModal :open="feedbackOpen" title="Share your Kima experience" @close="feedbackOpen = false"><div v-if="!feedbackSent"><p class="text-sm leading-6 text-charcoal/55">{{ t("Rate each part of the experience. Your feedback is attached only to this verified, completed order.") }}</p><div class="mt-6 space-y-4"><div v-for="field in feedbackFields" :key="field.key" class="flex items-center justify-between gap-4 rounded-xl bg-cream/60 px-4 py-3"><span :id="`rating-label-${field.key}`" class="text-sm font-semibold text-emerald-dark">{{ t(field.label) }}</span><div class="flex gap-1" role="group" :aria-labelledby="`rating-label-${field.key}`"><button v-for="star in 5" :key="star" type="button" class="text-2xl transition hover:scale-110" :class="star <= feedbackRatings[field.key] ? 'text-gold' : 'text-charcoal/15'" :aria-label="t('{field}: {count} stars', { field: t(field.label), count: star })" :aria-pressed="star === feedbackRatings[field.key]" @click="feedbackRatings[field.key] = star"><Star class="h-6 w-6" :fill="star <= feedbackRatings[field.key] ? 'currentColor' : 'none'" :stroke-width="1.5" aria-hidden="true" /></button></div></div></div><label for="feedback" class="field-label mt-6">{{ t("Tell us about the moment") }} <span class="font-normal text-charcoal/40">{{ t("(optional)") }}</span></label><textarea id="feedback" v-model="feedbackText" class="field min-h-28" :placeholder="t('The best part was…')" /><button class="btn-gold mt-5 w-full" @click="sendFeedback">{{ t("Send Detailed Feedback") }}</button></div><div v-else class="py-8 text-center"><span class="text-5xl text-emerald"><IconLabel icon="check" /></span><h3 class="mt-4 font-display text-3xl text-emerald-dark">{{ t("Thank you for sharing.") }}</h3><p class="mt-3 text-sm text-charcoal/55">{{ t("Your words mean the world to our team.") }}</p><button class="btn-outline mt-6" @click="feedbackOpen = false">{{ t("Close") }}</button></div></AppModal>
</StoreLayout></template>
