<script setup lang="ts">
import IconLabel from '@/Components/UI/IconLabel.vue';
import { t } from '@/Lib/i18n';
import { computed, reactive, ref } from 'vue';
import { postProtected } from '@/Lib/recaptcha';
import StoreLayout from '@/Components/Layout/StoreLayout.vue';
import FormField from '@/Components/UI/FormField.vue';
import AppSelect from '@/Components/UI/AppSelect.vue';
import PhoneField from '@/Components/UI/PhoneField.vue';
import { usePageTitle } from '@/Composables/usePageTitle';
import { previewMode } from '@/Lib/environment';
import { phoneHref, siteConfiguration } from '@/Lib/siteConfiguration';

usePageTitle('Contact Kima Care');
const configuration = computed(() => siteConfiguration());
const contact = computed(() => configuration.value.contact);
const contactPhoneLink = computed(() => phoneHref(contact.value.phone));
const contactEmailLink = computed(() => contact.value.email ? `mailto:${contact.value.email}` : null);
const sent = ref(false);
const processing = ref(false);
const phoneValid = ref(true);
const error = ref('');
const subjectOptions = [
    { label: 'An existing order', value: 'order' },
    { label: 'Choosing a gift', value: 'gift' },
    { label: 'Artist booking / joining as an artist', value: 'artist' },
    { label: 'Privacy request', value: 'privacy' },
    { label: 'Something else', value: 'other' },
];
const requestedSubject = new URLSearchParams(window.location.search).get('subject') ?? 'order';
const initialForm = () => ({ name: '', email: '', phone: '', subject: subjectOptions.some((option) => option.value === requestedSubject) ? requestedSubject : 'order', order: '', message: '', website: '' });
const form = reactive(initialForm());
function submit(): void {
    error.value = '';
    if (previewMode) { error.value = 'Static preview only: contact delivery is unavailable. Run the Laravel app to send this message.'; return; }
    if (form.phone && !phoneValid.value) { error.value = 'Enter a valid phone number or leave it blank.'; return; }
    if (!form.name.trim() || !form.email.includes('@') || form.message.trim().length < 10) {
        error.value = 'Complete your name, email, and a message of at least 10 characters.';
        return;
    }

    processing.value = true;
    postProtected('contact', '/contact', { ...form }, {
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => { sent.value = true; },
        onError: (errors) => { error.value = String(Object.values(errors)[0] ?? 'We could not send your message. Please try again.'); },
        onFinish: () => { processing.value = false; },
    });
}
function sendAnother(): void {
    Object.assign(form, initialForm());
    sent.value = false;
    error.value = '';
    phoneValid.value = true;
}
</script>

<template><StoreLayout><section class="page-hero"><div class="site-container relative" data-hero><p class="eyebrow justify-center text-gold">{{ t("Kima care") }}</p><h1 class="mt-5 font-display text-5xl md:text-6xl">{{ t("We’re here for you.") }}</h1><p class="mx-auto mt-5 max-w-xl text-base leading-8 text-ivory/65">{{ t("A question, a special request, or a little guidance? Talk to a real person who cares.") }}</p></div></section><section class="section-space bg-ivory"><div class="site-container grid gap-10 lg:grid-cols-[340px_1fr]"><div class="space-y-5"><div class="rounded-2xl bg-emerald-dark p-6 text-ivory"><h2 class="font-display text-2xl">{{ t("Talk to us") }}</h2><div class="mt-5 space-y-4 text-sm"><a v-if="contactPhoneLink" :href="contactPhoneLink" class="block"><span class="text-xs text-gold">{{ t("PHONE / WHATSAPP") }}</span><p class="mt-1">{{ contact.phone }}</p></a><p v-else-if="contact.phone" class="block"><span class="text-xs text-gold">{{ t("PHONE / WHATSAPP") }}</span><span class="mt-1 block">{{ contact.phone }}</span></p><a v-if="contactEmailLink" :href="contactEmailLink" class="block"><span class="text-xs text-gold">{{ t("EMAIL") }}</span><p class="mt-1">{{ contact.email }}</p></a><div v-if="contact.address || contact.workingHours"><span class="text-xs text-gold">{{ t("VISIT / CALL") }}</span><p v-if="contact.address" class="mt-1 whitespace-pre-line leading-6 text-ivory/65">{{ contact.address }}</p><p v-if="contact.workingHours" class="mt-1 leading-6 text-ivory/65">{{ contact.workingHours }}</p></div></div></div><div class="rounded-2xl border border-charcoal/10 bg-white p-6"><h3 class="font-display text-xl text-emerald-dark">{{ t("Already placed an order?") }}</h3><p class="mt-2 text-xs leading-6 text-charcoal/50">{{ t("Include your order number so we can help you faster.") }}</p><a href="/track-order" class="mt-4 inline-block text-xs font-bold text-gold-dark underline"><IconLabel :text='t("Track your order →")' icon="arrow-right" /></a></div></div><div class="form-section"><div v-if="!sent"><h2 class="font-display text-3xl text-emerald-dark">{{ t("Send us a message") }}</h2><p class="mt-2 text-sm text-charcoal/50">{{ t("We usually reply within one business day.") }}</p><p v-if="previewMode" class="mt-5 rounded-lg bg-gold/10 p-3 text-xs leading-5 text-gold-dark">{{ t("Static preview only: this form does not send messages here. Run the Laravel app with mail configured to contact Kima Care.") }}</p><form class="mt-7 grid gap-5 sm:grid-cols-2" @submit.prevent="submit"><div class="absolute -left-[10000px] top-auto h-px w-px overflow-hidden" aria-hidden="true"><label for="contact-website">{{ t("Website") }}</label><input id="contact-website" v-model="form.website" type="text" tabindex="-1" autocomplete="off" /></div><FormField label="Your name" for="contact-name" required><input id="contact-name" v-model="form.name" required class="field" autocomplete="name" /></FormField><FormField label="Email" for="contact-email" required><input id="contact-email" v-model="form.email" required type="email" class="field" autocomplete="email" /></FormField><FormField label="Phone / WhatsApp" for="contact-phone" optional><PhoneField id="contact-phone" v-model="form.phone" autocomplete="tel" @validity="phoneValid = $event" /></FormField><FormField label="What can we help with?" for="contact-subject"><AppSelect id="contact-subject" v-model="form.subject" :options="subjectOptions" :searchable="false" /></FormField><FormField label="Order number" for="contact-order" optional class="sm:col-span-2"><input id="contact-order" v-model="form.order" class="field" placeholder="KG-2026-0000" /></FormField><FormField label="Your message" for="contact-message" required class="sm:col-span-2"><textarea id="contact-message" v-model="form.message" required class="field min-h-36" :placeholder="t('Tell us how we can help…')" /></FormField><p v-if="error" class="field-error sm:col-span-2" role="alert">{{ t(error) }}</p><button class="btn-gold sm:col-span-2 sm:justify-self-start" type="submit" :disabled="processing"><IconLabel :text="processing ? t('Sending…') : t('Send Message →')" /></button></form></div><div v-else class="py-16 text-center"><span class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-emerald/10 text-3xl text-emerald"><IconLabel icon="check" /></span><h2 class="mt-5 font-display text-3xl text-emerald-dark">{{ t("Message received.") }}</h2><p class="mx-auto mt-3 max-w-md text-sm leading-7 text-charcoal/55">{{ t('Thank you, {name}. A member of Kima Care will reply to {email} within one business day.', { name: form.name, email: form.email }) }}</p><button class="btn-outline mt-6" type="button" @click="sendAnother">{{ t("Send another message") }}</button></div></div></div></section></StoreLayout></template>
