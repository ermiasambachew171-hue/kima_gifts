<script setup lang="ts">
import IconLabel from '@/Components/UI/IconLabel.vue';
import { t } from '@/Lib/i18n';
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { FlaskConical, ShieldAlert } from 'lucide-vue-next';
import StoreLayout from '@/Components/Layout/StoreLayout.vue';
import AppLink from '@/Components/UI/AppLink.vue';
import { usePageTitle } from '@/Composables/usePageTitle';
import { pageProps } from '@/Lib/data';
import { formatMoney } from '@/Lib/pricing';
import { locale } from '@/Stores/useLocale';

usePageTitle('Local Demo Payment');
const props = pageProps();
const order = computed(() => props.demoOrder);
type DemoOrder = NonNullable<ReturnType<typeof pageProps>['demoOrder']>;
type DemoItem = DemoOrder['items'][number];
function itemName(item: DemoItem): string {
    return locale.value === 'am' ? item.translations?.am?.name || t(item.name) : item.name;
}
function itemOption(item: DemoItem, option: string): string {
    return locale.value === 'am' ? item.translations?.am?.options?.[option] || t(option) : option;
}
function recordName(record: { name: string; translations?: { am?: { name?: string } } } | null | undefined): string {
    if (!record) return '';
    return locale.value === 'am' ? record.translations?.am?.name || t(record.name) : record.name;
}
function artistName(order: DemoOrder | undefined): string {
    if (!order?.artist) return '';
    return locale.value === 'am' ? order.artist.translations?.am?.name || t(order.artist.name) : order.artist.name;
}
function artistService(order: DemoOrder | undefined): string {
    if (!order?.artist?.service) return '';
    return locale.value === 'am' ? order.artist.translations?.am?.service || t(order.artist.service) : order.artist.service;
}

const submitting = ref<'success' | 'failed' | null>(null);
const error = ref('');

function simulate(outcome: 'success' | 'failed'): void {
    if (!order.value || submitting.value) return;
    submitting.value = outcome;
    error.value = '';
    router.post(`/checkout/demo/${order.value.id}/simulate`, { outcome }, {
        onError: (errors) => { error.value = Object.values(errors)[0] ?? 'The demo outcome could not be recorded.'; },
        onFinish: () => { submitting.value = null; },
    });
}
</script>

<template>
    <StoreLayout>
        <section class="bg-emerald-deep py-10 text-ivory">
            <div class="site-container max-w-4xl" data-hero>
                <div class="flex items-center gap-3 text-gold"><FlaskConical class="h-7 w-7" /><p class="text-xs font-bold uppercase tracking-[.2em]">{{ t("Local demo simulator · no real payment") }}</p></div>
                <h1 class="mt-4 font-display text-4xl sm:text-5xl">{{ t("Explore checkout safely.") }}</h1>
                <p class="mt-4 max-w-2xl text-sm leading-7 text-ivory/65">{{ t("This page is available only when explicitly enabled on a local Laravel environment with no Chapa keys. It never contacts Chapa, never moves money, and is unavailable in production.") }}</p>
            </div>
        </section>
        <section class="section-space bg-ivory">
            <div v-if="order" class="site-container grid max-w-5xl items-start gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
                <div class="rounded-2xl border border-gold/35 bg-white p-6 shadow-sm sm:p-8">
                    <div class="flex items-start gap-4 rounded-xl border border-gold/30 bg-gold/10 p-4"><ShieldAlert class="mt-0.5 h-6 w-6 shrink-0 text-gold-dark" /><div><h2 class="font-display text-xl text-emerald-dark">{{ t("Simulation, not payment verification") }}</h2><p class="mt-2 text-xs leading-6 text-charcoal/60">{{ t("Choosing an outcome only changes this local demo record. It is not evidence of a real transaction. Real Chapa checkout always requires independent server-side verification.") }}</p></div></div>
                    <p v-if="props.flash?.error || error" class="field-error mt-5" role="alert">{{ t(error || props.flash?.error || '') }}</p>
                    <div v-if="order.paymentStatus === 'paid'" class="mt-6 rounded-xl bg-emerald/10 p-5 text-center"><p class="font-display text-2xl text-emerald-dark">{{ t("Demo success recorded") }}</p><p class="mt-2 text-sm leading-6 text-charcoal/55">{{ t("No charge occurred. You can explore the clearly marked demo tracking journey.") }}</p><AppLink :href="`/track-order?order=${order.orderNumber}`" class="btn-forest mt-5"><IconLabel :text='t("Open demo tracking →")' icon="arrow-right" /></AppLink></div>
                    <div v-else class="mt-7"><h2 class="font-display text-2xl text-emerald-dark">{{ t("Choose a test outcome") }}</h2><p class="mt-2 text-sm leading-6 text-charcoal/55">{{ t("The order is currently") }} <strong>{{ t(order.paymentStatus) }}</strong>{{ t(". Try a decline first, then a successful simulation, to explore both paths.") }}</p><div class="mt-5 grid gap-3 sm:grid-cols-2"><button type="button" class="btn-outline" :disabled="!!submitting" @click="simulate('failed')">{{ submitting === 'failed' ? t('Recording…') : t('Simulate declined payment') }}</button><button type="button" class="btn-gold" :disabled="!!submitting" @click="simulate('success')">{{ submitting === 'success' ? t('Recording…') : t('Simulate successful demo payment') }}</button></div><p class="mt-4 text-center text-[11px] leading-5 text-charcoal/45">{{ t("No card details are requested or stored. No external payment request is made.") }}</p></div>
                </div>
                <aside class="rounded-2xl border border-charcoal/10 bg-white p-5 lg:sticky lg:top-28"><p class="eyebrow">{{ t("Demo order") }}</p><h2 class="mt-2 font-display text-2xl text-emerald-dark">{{ order.orderNumber }}</h2><div class="mt-5 space-y-3 border-b border-charcoal/10 pb-5 text-xs"><div v-for="item in order.items" :key="`${item.name}-${item.quantity}`" class="flex justify-between gap-3"><div><p class="font-bold text-emerald-dark">{{ item.quantity }} × {{ itemName(item) }}</p><p v-for="option in item.options" :key="option" class="mt-1 text-[10px] text-gold-dark">{{ itemOption(item, option) }}</p></div><span>{{ formatMoney(item.total, order.currency) }}</span></div><div class="flex justify-between gap-3 font-semibold text-emerald-dark"><span>{{ t('Occasion') }}</span><span>{{ recordName(order.occasion) }}</span></div><div v-if="order.giftBundle" class="flex justify-between gap-3"><span>{{ recordName(order.giftBundle) }}</span><span>{{ formatMoney(order.giftBundle.total, order.currency) }}</span></div><div v-if="order.serviceTier" class="flex justify-between gap-3"><span>{{ recordName(order.serviceTier) }}</span><span>{{ formatMoney(order.serviceTier.total, order.currency) }}</span></div><div v-if="order.artist" class="flex justify-between gap-3"><span>{{ artistName(order) }}<br /><small>{{ artistService(order) }}</small></span><span>{{ formatMoney(order.artist.total, order.currency) }}</span></div></div><dl class="mt-4 space-y-2 text-xs text-charcoal/55"><div class="flex justify-between"><dt>{{ t("Bundle delivery") }}</dt><dd>{{ formatMoney(order.bundleDeliveryFee, order.currency) }}</dd></div><div class="flex justify-between"><dt>{{ t("Tier delivery / equipment") }}</dt><dd>{{ formatMoney(order.serviceDeliveryFee, order.currency) }}</dd></div><div class="flex justify-between border-t border-charcoal/10 pt-3 text-base font-bold text-emerald-dark"><dt>{{ t("Demo total") }}</dt><dd>{{ formatMoney(order.total, order.currency) }}</dd></div></dl><AppLink href="/track-order" class="mt-5 block text-center text-xs font-semibold text-gold-dark underline">{{ t("Back to order tracking") }}</AppLink></aside>
            </div>
        </section>
    </StoreLayout>
</template>
