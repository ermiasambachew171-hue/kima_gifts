<script setup lang="ts">
import IconLabel from '@/Components/UI/IconLabel.vue';
import { formatDisplayDate, t } from '@/Lib/i18n';
import { computed, reactive, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import StoreLayout from '@/Components/Layout/StoreLayout.vue';
import AppLink from '@/Components/UI/AppLink.vue';
import AppModal from '@/Components/UI/AppModal.vue';
import AppSelect from '@/Components/UI/AppSelect.vue';
import PhoneField from '@/Components/UI/PhoneField.vue';
import { usePageTitle } from '@/Composables/usePageTitle';
import { formatMoney } from '@/Lib/pricing';
import { pageProps } from '@/Lib/data';
import { navigate, previewMode } from '@/Lib/environment';
import { cityOptions, countryOptions, defaultPhoneCountry } from '@/Data/formOptions';
import { locale } from '@/Stores/useLocale';

type PageData = ReturnType<typeof pageProps>;
type DashboardOrder = NonNullable<PageData['dashboardOrders']>[number];
type Recipient = NonNullable<PageData['recipients']>[number];

usePageTitle('My Kima Account');
const props = pageProps();
const tab = ref('overview');
const recipientOpen = ref(false);
const profileSaved = ref(false);
const recipientPhoneValid = ref(false);
const profilePhoneValid = ref(true);
const recipientError = ref('');
const profileError = ref('');
const passwordErrors = ref<Record<string, string>>({});
const passwordSaved = ref(false);
const passwordProcessing = ref(false);
const loggingOut = ref(false);
const passwordForm = reactive({ current_password: '', password: '', password_confirmation: '' });
const profilePhoneCountry = computed(() => defaultPhoneCountry(profile.country, 'US'));
const demoRecipients: Recipient[] = [{ id: 1, name: 'Sara Bekele', phone: '+251 911 234 567', city: 'Addis Ababa', relation: 'Sister' }, { id: 2, name: 'Dawit Alemu', phone: '+251 922 345 678', city: 'Hawassa', relation: 'Friend' }];
const recipients = reactive<Recipient[]>([...(props.recipients ?? (previewMode ? demoRecipients : []))]);
const newRecipient = reactive({ name: '', phone: '', city: 'Addis Ababa', relation: '' });
const profile = reactive({
    name: props.customer?.name ?? (previewMode ? 'Bethel Tesfaye' : ''),
    email: props.customer?.email ?? (previewMode ? 'bethel@example.com' : ''),
    phone: props.customer?.phone ?? (previewMode ? '+1 202 555 0147' : ''),
    country: props.customer?.country ?? (previewMode ? 'United States' : ''),
});
const profileInitials = computed(() => profile.name.split(/\s+/).filter(Boolean).map((part) => part[0]).join('').slice(0, 2).toUpperCase() || '—');
const demoOrders: DashboardOrder[] = [
    { number: 'KG-DEMO-1001', date: 'December 16, 2026', recipient: 'Sara Bekele', occasion: 'Gena / Christmas', giftBundle: 'Gena / Christmas Family Bundle', serviceTier: 'VIP Surprise', artistName: 'Teddy Afa', status: 'Surprise being arranged', stage: 4, total: 6450, currency: 'ETB', image: '/images/hero-surprise.jpg' },
    { number: 'KG-2026-0984', date: 'November 28, 2026', recipient: 'Dawit Alemu', occasion: 'Eid al-Fitr', giftBundle: 'Eid al-Fitr Family Bundle', serviceTier: 'Standard Surprise', artistName: null, status: 'Delivered', stage: 6, total: 2550, currency: 'ETB', image: '/images/red-rose-gift-box.jpg' },
    { number: 'KG-2026-0912', date: 'October 14, 2026', recipient: 'Liya Mekonnen', occasion: 'Eid al-Fitr', giftBundle: 'Eid al-Fitr Family Bundle', serviceTier: 'VVIP Surprise', artistName: 'Lily Mehret', status: 'Delivered', stage: 6, total: 12800, currency: 'ETB', image: '/images/birthday-cake.jpg' },
];
const orders = computed(() => props.dashboardOrders ?? (previewMode ? demoOrders : []));
const activeOrders = computed(() => orders.value.filter((order) => order.stage < 6));
function orderText(order: DashboardOrder, field: 'occasion' | 'giftBundle' | 'serviceTier' | 'artistName'): string {
    const value = order[field];
    if (!value) return '';
    return locale.value === 'am' ? order.translations?.am?.[field] || t(value) : value;
}
function orderLabel(order: DashboardOrder): string {
    return (['occasion', 'giftBundle', 'serviceTier', 'artistName'] as const)
        .map((field) => orderText(order, field)).filter(Boolean).join(' · ');
}
function statusLabel(order: DashboardOrder): string {
    return t(order.statusKey || order.status);
}
function relationLabel(relation: string | undefined): string {
    if (!relation) return t('Loved one');
    return previewMode ? t(relation) : relation;
}
watch(() => props.recipients, (value) => { if (value) recipients.splice(0, recipients.length, ...value); });
function resetRecipient() { Object.assign(newRecipient, { name: '', phone: '', city: 'Addis Ababa', relation: '' }); recipientPhoneValid.value = false; recipientError.value = ''; recipientOpen.value = false; }
function addRecipient() {
    recipientError.value = '';
    if (!newRecipient.name || !newRecipient.phone) { recipientError.value = 'Enter the recipient’s name and phone number.'; return; }
    if (!recipientPhoneValid.value) { recipientError.value = 'Enter a valid recipient phone number.'; return; }
    if (previewMode) { recipients.push({ id: Date.now(), ...newRecipient }); resetRecipient(); return; }
    router.post('/dashboard/recipients', { ...newRecipient }, { onSuccess: resetRecipient });
}
function saveProfile() {
    profileError.value = '';
    if (profile.phone && !profilePhoneValid.value) { profileError.value = 'Enter a valid phone number or leave it blank.'; return; }
    if (previewMode) { profileSaved.value = true; window.setTimeout(() => profileSaved.value = false, 2500); return; }
    router.put('/dashboard/profile', { ...profile }, { onSuccess: () => { profileSaved.value = true; window.setTimeout(() => profileSaved.value = false, 2500); } });
}
function savePassword(): void {
    passwordErrors.value = {};
    passwordSaved.value = false;
    if (!passwordForm.current_password) {
        passwordErrors.value = { current_password: 'Enter your current password.' };
        return;
    }
    if (passwordForm.password.length < 8) {
        passwordErrors.value = { password: 'Use at least 8 characters for the new password.' };
        return;
    }
    if (passwordForm.password === passwordForm.current_password) {
        passwordErrors.value = { password: 'Choose a different password.' };
        return;
    }
    if (passwordForm.password !== passwordForm.password_confirmation) {
        passwordErrors.value = { password_confirmation: 'Passwords do not match.' };
        return;
    }
    if (previewMode) {
        passwordErrors.value = { password: 'Static preview only; password changes are unavailable.' };
        return;
    }
    passwordProcessing.value = true;
    router.put('/dashboard/password', { ...passwordForm }, {
        onSuccess: () => {
            Object.assign(passwordForm, { current_password: '', password: '', password_confirmation: '' });
            passwordSaved.value = true;
        },
        onError: (value) => {
            passwordErrors.value = Object.fromEntries(Object.entries(value).map(([key, message]) => [key, String(message)]));
        },
        onFinish: () => { passwordProcessing.value = false; },
    });
}
function logout(): void {
    if (previewMode) { navigate('/'); return; }
    loggingOut.value = true;
    router.post('/logout', {}, { onFinish: () => { loggingOut.value = false; } });
}
</script>

<template><StoreLayout>
    <section class="forest-gradient py-12 text-ivory"><div class="site-container flex flex-col justify-between gap-6 sm:flex-row sm:items-center" data-hero><div class="flex items-center gap-5"><span class="flex h-16 w-16 items-center justify-center rounded-full border-2 border-gold bg-gold/10 font-display text-2xl text-gold">{{ profileInitials }}</span><div><p class="text-xs font-semibold uppercase tracking-widest text-gold">{{ t("My Kima account") }}</p><h1 class="mt-2 font-display text-4xl">{{ t('Welcome back, {name}.', { name: profile.name.split(' ')[0] ?? '' }) }}</h1><p class="mt-2 text-sm text-ivory/50">{{ t("Every gift, every moment, all in one place.") }}</p></div></div><div class="flex flex-col items-start gap-3 sm:items-end"><AppLink href="/products" class="btn-gold self-start sm:self-auto"><IconLabel :text='t("Send Another Gift →")' icon="arrow-right" /></AppLink><button id="logout-button" type="button" class="btn-outline self-start text-xs sm:self-auto" :disabled="loggingOut" @click="logout"><IconLabel :text="loggingOut ? t('Logging out…') : t('Log out')" /></button></div></div></section>
    <div class="border-b border-charcoal/10 bg-white"><nav class="site-container flex gap-7 overflow-x-auto no-scrollbar" :aria-label="t('Account sections')"><button v-for="item in [{id:'overview',label:'Overview'},{id:'orders',label:'My Orders'},{id:'recipients',label:'Saved Recipients'},{id:'profile',label:'Profile & Settings'}]" :key="item.id" class="shrink-0 border-b-2 px-1 py-5 text-xs font-bold transition" :class="tab === item.id ? 'border-gold text-emerald-dark' : 'border-transparent text-charcoal/45 hover:text-emerald-dark'" @click="tab = item.id">{{ t(item.label) }}</button></nav></div>
    <section class="min-h-[600px] bg-ivory py-10"><div class="site-container">
        <div v-if="tab === 'overview'"><div class="grid gap-5 sm:grid-cols-3"><div v-for="stat in [{label:'Total orders',value:orders.length,note:'Since joining Kima'},{label:'Active surprises',value:activeOrders.length,note:'Happening right now'},{label:'People celebrated',value:orders.length,note:'Moments created'}]" :key="stat.label" class="rounded-2xl border border-charcoal/10 bg-white p-6" data-reveal><p class="text-xs font-semibold uppercase tracking-wider text-charcoal/45">{{ t(stat.label) }}</p><p class="mt-3 font-display text-4xl text-emerald-dark">{{ stat.value }}</p><p class="mt-2 text-xs text-charcoal/40">{{ t(stat.note) }}</p></div></div><div class="mt-8 flex items-center justify-between"><div><p class="eyebrow">{{ t("Happening now") }}</p><h2 class="mt-2 font-display text-3xl text-emerald-dark">{{ t("Your active surprises") }}</h2></div><button class="text-xs font-bold text-gold-dark underline" @click="tab = 'orders'">{{ t("View all orders") }}</button></div><div v-if="activeOrders.length" class="mt-5 space-y-4"><article v-for="order in activeOrders" :key="order.number" class="grid gap-5 rounded-2xl border border-charcoal/10 bg-white p-5 sm:grid-cols-[130px_1fr_auto] sm:items-center" data-reveal><img :src="order.image" :alt="orderLabel(order)" class="h-32 w-full rounded-xl object-cover sm:h-28 sm:w-32" /><div><div class="flex flex-wrap items-center gap-2"><span class="text-[10px] font-bold uppercase tracking-widest text-gold-dark">{{ orderLabel(order) }}</span><span class="rounded-full bg-gold/15 px-2 py-1 text-[9px] font-bold text-gold-dark">{{ t("In progress") }}</span></div><h3 class="mt-2 font-display text-2xl text-emerald-dark">{{ t('A surprise for {name}', { name: order.recipient }) }}</h3><p class="mt-1 text-xs text-charcoal/45">{{ order.number }} · {{ formatDisplayDate(order.date) }}</p><div class="mt-4 h-1.5 max-w-md rounded-full bg-charcoal/10"><div class="h-full rounded-full bg-gold" :style="{width: `${order.stage / 6 * 100}%`}" /></div><p class="mt-2 text-xs font-semibold text-emerald">{{ statusLabel(order) }}</p></div><AppLink :href="`/track-order?order=${order.number}${previewMode ? '&demo=1' : ''}`" class="btn-outline self-center text-xs"><IconLabel :text='t("Track Live →")' icon="arrow-right" /></AppLink></article></div><div v-else class="mt-5 rounded-2xl bg-white p-10 text-center text-sm text-charcoal/50">{{ t("No active surprises. Ready to create another memory?") }}</div><div class="mt-10 grid gap-6 md:grid-cols-2"><div class="rounded-2xl bg-cream/70 p-6"><h3 class="font-display text-2xl text-emerald-dark">{{ t("Make someone’s day") }}</h3><p class="mt-2 text-sm leading-6 text-charcoal/55">{{ t("Your saved recipients make sending love even faster.") }}</p><button class="btn-forest mt-5 text-xs" @click="tab = 'recipients'"><IconLabel :text='t("Choose a recipient →")' icon="arrow-right" /></button></div><div class="rounded-2xl bg-emerald-dark p-6 text-ivory"><h3 class="font-display text-2xl">{{ t("Need help with an order?") }}</h3><p class="mt-2 text-sm leading-6 text-ivory/55">{{ t("Our care team is here for you.") }}</p><AppLink href="/contact" class="btn-gold mt-5 text-xs">{{ t("Contact Kima Care") }}</AppLink></div></div></div>
        <div v-else-if="tab === 'orders'"><div class="mb-7"><p class="eyebrow">{{ t("Your Kima journey") }}</p><h2 class="mt-2 font-display text-4xl text-emerald-dark">{{ t("My Orders") }}</h2></div><div class="space-y-5"><article v-for="order in orders" :key="order.number" class="grid gap-5 rounded-2xl border border-charcoal/10 bg-white p-5 sm:grid-cols-[120px_1fr_auto] sm:items-center" data-reveal><img :src="order.image" :alt="orderLabel(order)" class="h-32 w-full rounded-xl object-cover sm:h-24 sm:w-24" /><div><div class="flex flex-wrap items-center gap-3"><h3 class="font-display text-xl text-emerald-dark">{{ orderLabel(order) }}</h3><span class="rounded-full px-3 py-1 text-[9px] font-bold uppercase tracking-wider" :class="order.stage === 6 ? 'bg-emerald/10 text-emerald' : 'bg-gold/15 text-gold-dark'">{{ statusLabel(order) }}</span></div><p class="mt-2 text-xs text-charcoal/50">{{ t('For') }} {{ order.recipient }} · {{ formatDisplayDate(order.date) }}</p><p class="mt-1 text-[11px] text-charcoal/35">{{ order.number }}</p></div><div class="flex items-center justify-between gap-4 sm:flex-col sm:items-end"><span class="font-display text-xl font-semibold text-emerald-dark">{{ formatMoney(order.total, order.currency) }}</span><AppLink :href="`/track-order?order=${order.number}${previewMode ? '&demo=1' : ''}`" class="text-xs font-bold text-gold-dark underline underline-offset-4">{{ order.stage === 6 ? t('View details') : t('Track order') }}<IconLabel icon="arrow-right" /></AppLink></div></article></div></div>
        <div v-else-if="tab === 'recipients'"><div class="mb-7 flex flex-col justify-between gap-4 sm:flex-row sm:items-end"><div><p class="eyebrow">{{ t("The people who matter") }}</p><h2 class="mt-2 font-display text-4xl text-emerald-dark">{{ t("Saved Recipients") }}</h2><p class="mt-2 text-sm text-charcoal/50">{{ t("Their details, ready for your next thoughtful gesture.") }}</p></div><button class="btn-forest self-start text-xs sm:self-auto" @click="recipientOpen = true"><IconLabel :text='t("+ Add Recipient")' icon="plus" /></button></div><div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3"><article v-for="recipient in recipients" :key="recipient.id" class="rounded-2xl border border-charcoal/10 bg-white p-6" data-reveal><div class="flex items-center gap-4"><span class="flex h-12 w-12 items-center justify-center rounded-full bg-gold/15 font-display text-xl text-gold-dark">{{ recipient.name.split(' ').map(n => n[0]).join('').slice(0,2) }}</span><div><h3 class="font-display text-xl text-emerald-dark">{{ recipient.name }}</h3><p class="text-xs text-charcoal/40">{{ relationLabel(recipient.relation) }}</p></div></div><div class="mt-5 space-y-2 border-t border-charcoal/10 pt-4 text-xs text-charcoal/55"><p>{{ recipient.phone }}</p><p>{{ t(recipient.city) }}, {{ t('Ethiopia') }}</p></div><AppLink href="/products" class="btn-outline mt-5 w-full text-xs"><IconLabel :text='t("Send a Gift →")' icon="arrow-right" /></AppLink></article></div></div>
        <div v-else class="max-w-3xl"><div class="mb-7"><p class="eyebrow">{{ t("Your details") }}</p><h2 class="mt-2 font-display text-4xl text-emerald-dark">{{ t("Profile & Settings") }}</h2></div><form class="form-section" @submit.prevent="saveProfile"><div class="grid gap-5 sm:grid-cols-2"><div class="sm:col-span-2"><label class="field-label" for="profile-name">{{ t("Full name") }}</label><input id="profile-name" v-model="profile.name" class="field" /></div><div><label class="field-label" for="profile-email">{{ t("Email address") }}</label><input id="profile-email" v-model="profile.email" type="email" class="field" /></div><div><label class="field-label" for="profile-phone">{{ t("Phone / WhatsApp") }}</label><PhoneField id="profile-phone" v-model="profile.phone" :default-country="profilePhoneCountry" autocomplete="tel" @validity="profilePhoneValid = $event" /></div><div><label class="field-label" for="profile-country">{{ t("Country") }}</label><AppSelect id="profile-country" v-model="profile.country" :options="countryOptions" /></div></div><div class="mt-7 border-t border-charcoal/10 pt-6"><h3 class="font-bold text-emerald-dark">{{ t("Communication preferences") }}</h3><label class="mt-4 flex items-center gap-3 text-sm text-charcoal/60"><input type="checkbox" checked class="h-4 w-4 accent-[#0d3b2e]" /> {{ t("Email me order and delivery updates") }}</label><label class="mt-3 flex items-center gap-3 text-sm text-charcoal/60"><input type="checkbox" class="h-4 w-4 accent-[#0d3b2e]" /> {{ t("Send occasional gift ideas and Kima stories") }}</label></div><p v-if="profileError" class="field-error mt-4" role="alert">{{ t(profileError) }}</p><div class="mt-7 flex items-center gap-4"><button class="btn-forest" type="submit">{{ t("Save Changes") }}</button><span v-if="profileSaved" class="text-sm font-semibold text-emerald"><IconLabel :text='t("✓ Profile saved")' icon="check" /></span></div></form><form class="form-section mt-6" data-password-form @submit.prevent="savePassword"><div><p class="eyebrow">{{ t("Account security") }}</p><h3 class="mt-2 font-display text-2xl text-emerald-dark">{{ t("Change password") }}</h3><p class="mt-2 text-xs leading-5 text-charcoal/50">{{ t("Enter your current password and choose a new one. Other devices will be signed out.") }}</p></div><div class="mt-5 grid gap-5 sm:grid-cols-2"><div class="sm:col-span-2"><label class="field-label" for="current-password">{{ t("Current password") }}</label><input id="current-password" v-model="passwordForm.current_password" type="password" required class="field" autocomplete="current-password" /><p v-if="passwordErrors.current_password" class="field-error">{{ t(passwordErrors.current_password) }}</p></div><div><label class="field-label" for="new-password">{{ t("New password") }}</label><input id="new-password" v-model="passwordForm.password" type="password" required minlength="8" class="field" autocomplete="new-password" /><p v-if="passwordErrors.password" class="field-error">{{ t(passwordErrors.password) }}</p></div><div><label class="field-label" for="confirm-new-password">{{ t("Confirm new password") }}</label><input id="confirm-new-password" v-model="passwordForm.password_confirmation" type="password" required minlength="8" class="field" autocomplete="new-password" /><p v-if="passwordErrors.password_confirmation" class="field-error">{{ t(passwordErrors.password_confirmation) }}</p></div></div><p v-if="passwordSaved" class="mt-4 rounded-xl bg-emerald/10 px-4 py-3 text-sm text-emerald-dark" role="status">{{ t("Password updated. Other devices have been signed out.") }}</p><button class="btn-forest mt-6" type="submit" :disabled="passwordProcessing">{{ t(passwordProcessing ? 'Updating password…' : 'Update password') }}</button></form><div class="mt-6 flex flex-col justify-between gap-4 rounded-2xl border border-charcoal/10 bg-white p-6 sm:flex-row sm:items-center"><div><h3 class="font-bold text-emerald-dark">{{ t("Session") }}</h3><p id="profile-logout-description" class="mt-2 text-xs leading-5 text-charcoal/50">{{ t("Sign out of your Kima account on this device. You can sign back in at any time.") }}</p></div><button id="profile-logout-button" type="button" class="btn-outline shrink-0 text-xs text-red-700" :disabled="loggingOut" aria-describedby="profile-logout-description" @click="logout"><IconLabel :text="loggingOut ? t('Logging out…') : t('Log out of this device')" icon="arrow-right" /></button></div><div class="mt-6 rounded-2xl border border-red-100 bg-white p-6"><h3 class="font-bold text-red-700">{{ t("Account privacy") }}</h3><p class="mt-2 text-xs leading-5 text-charcoal/50">{{ t("Download your account data or request account deletion by contacting our privacy team.") }}</p><AppLink href="/contact?subject=privacy" class="mt-3 inline-block text-xs font-bold text-red-700 underline">{{ t("Contact privacy support") }}</AppLink></div></div>
    </div></section>
    <AppModal :open="recipientOpen" title="Add a saved recipient" @close="recipientOpen = false"><div class="grid gap-4 sm:grid-cols-2"><div class="sm:col-span-2"><label class="field-label" for="new-name">{{ t("Full name *") }}</label><input id="new-name" v-model="newRecipient.name" class="field" autocomplete="off" /></div><div><label class="field-label" for="new-phone">{{ t("Phone *") }}</label><PhoneField id="new-phone" v-model="newRecipient.phone" default-country="ET" :required="true" autocomplete="tel" @validity="recipientPhoneValid = $event" /></div><div><label class="field-label" for="new-relation">{{ t("Relationship") }}</label><input id="new-relation" v-model="newRecipient.relation" class="field" :placeholder="t('Sister, friend…')" /></div><div class="sm:col-span-2"><label class="field-label" for="new-city">{{ t("City") }}</label><AppSelect id="new-city" v-model="newRecipient.city" :options="cityOptions" /></div></div><p v-if="recipientError" class="field-error mt-4" role="alert">{{ t(recipientError) }}</p><button class="btn-gold mt-6 w-full" :disabled="!newRecipient.name || !newRecipient.phone || !recipientPhoneValid" @click="addRecipient">{{ t("Save Recipient") }}</button></AppModal>
</StoreLayout></template>
