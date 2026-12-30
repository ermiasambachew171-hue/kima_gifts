<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { postProtected } from '@/Lib/recaptcha';
import IconLabel from '@/Components/UI/IconLabel.vue';
import StoreLayout from '@/Components/Layout/StoreLayout.vue';
import AppLink from '@/Components/UI/AppLink.vue';
import FormField from '@/Components/UI/FormField.vue';
import AppSelect from '@/Components/UI/AppSelect.vue';
import PhoneField from '@/Components/UI/PhoneField.vue';
import LegalLink from '@/Components/UI/LegalLink.vue';
import { usePageTitle } from '@/Composables/usePageTitle';
import { countryOptions, defaultPhoneCountry } from '@/Data/formOptions';
import { pageProps } from '@/Lib/data';
import { navigate, previewMode } from '@/Lib/environment';
import { t } from '@/Lib/i18n';

const props = defineProps<{ redirectTo?: string | null }>();
const page = pageProps();
const warning = computed(() => page.flash?.warning ?? '');
const loginHref = computed(() => props.redirectTo ? `/login?redirect_to=${encodeURIComponent(props.redirectTo)}` : '/login');
const form = reactive({ name: '', email: '', phone: '', country: 'Ethiopia', password: '', password_confirmation: '' });
const errors = ref<Record<string, string>>({});
const processing = ref(false);
const phoneValid = ref(true);
const phoneCountry = computed(() => defaultPhoneCountry(form.country));
usePageTitle('Create an Account');

function submit(): void {
    errors.value = {};
    if (!form.name || !form.email.includes('@') || form.password.length < 8) {
        errors.value = { password: 'Complete your details and use a password of at least 8 characters.' };
        return;
    }
    if (form.phone && !phoneValid.value) {
        errors.value = { phone: 'Enter a valid phone number or leave it blank.' };
        return;
    }
    if (form.password !== form.password_confirmation) {
        errors.value = { password_confirmation: 'Passwords do not match.' };
        return;
    }
    if (previewMode) {
        navigate(props.redirectTo || '/dashboard');
        return;
    }
    processing.value = true;
    postProtected('register', '/register', { ...form, redirect_to: props.redirectTo ?? '' }, {
        onError: (value) => {
            errors.value = Object.fromEntries(Object.entries(value).map(([key, message]) => [key, String(message)]));
        },
        onFinish: () => { processing.value = false; },
    });
}
</script>

<template>
    <StoreLayout>
        <section class="bg-ivory py-14"><div class="site-container grid items-center gap-12 lg:grid-cols-[0.85fr_1.15fr]">
            <div data-hero><p class="eyebrow">{{ t('Join Kima') }}</p><h1 class="mt-5 font-display text-5xl leading-tight text-emerald-dark sm:text-6xl">{{ t('More love.') }}<br /><span class="italic text-gold-dark">{{ t('Less distance.') }}</span></h1><p class="mt-6 max-w-md text-base leading-8 text-charcoal/60">{{ t('Create an account to save recipients, follow every surprise, and make your next gesture effortless.') }}</p><div class="mt-8 space-y-4"><p v-for="item in ['Track every order in real time','Save the people you celebrate','Keep gift messages and order details together']" :key="item" class="flex items-center gap-3 text-sm text-charcoal/65"><span class="flex h-7 w-7 items-center justify-center rounded-full bg-gold/15 text-gold-dark"><IconLabel icon="check" /></span>{{ t(item) }}</p></div><img src="/images/red-rose-gift-box.jpg" :alt="t('Kima red rose gift')" class="mt-10 hidden aspect-[16/8] w-full max-w-md rounded-2xl object-cover shadow-luxury lg:block" /></div>
            <div class="form-section mx-auto w-full max-w-2xl" data-hero>
                <h2 class="font-display text-3xl text-emerald-dark">{{ t('Create your account') }}</h2>
                <p class="mt-2 text-sm text-charcoal/50">{{ t('Already have one?') }} <AppLink :href="loginHref" class="font-bold text-gold-dark underline">{{ t('Sign in') }}</AppLink></p>
                <p class="mt-4 rounded-xl bg-emerald/5 px-4 py-3 text-xs leading-5 text-emerald-dark">{{ t('No email verification is required. We will send a welcome email, and you can order immediately.') }}</p>
                <p v-if="warning" class="mt-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800" role="alert">{{ t(warning) }}</p>
                <p v-if="errors.recaptcha_token" class="mt-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ t(errors.recaptcha_token) }}</p>
                <form class="mt-7 grid gap-5 sm:grid-cols-2" @submit.prevent="submit">
                    <FormField label="Full name" for="register-name" required class="sm:col-span-2" :error="errors.name"><input id="register-name" v-model="form.name" required class="field" autocomplete="name" /></FormField>
                    <FormField label="Email address" for="register-email" required :error="errors.email"><input id="register-email" v-model="form.email" required type="email" class="field" autocomplete="email" /></FormField>
                    <FormField label="Phone / WhatsApp" for="register-phone" optional :error="errors.phone"><PhoneField id="register-phone" v-model="form.phone" :default-country="phoneCountry" autocomplete="tel" @validity="phoneValid = $event" /></FormField>
                    <FormField label="Country" for="register-country" class="sm:col-span-2" :error="errors.country"><AppSelect id="register-country" v-model="form.country" :options="countryOptions" /></FormField>
                    <FormField label="Password" for="register-password" required hint="At least 8 characters" :error="errors.password"><input id="register-password" v-model="form.password" required minlength="8" type="password" class="field" autocomplete="new-password" /></FormField>
                    <FormField label="Confirm password" for="register-confirm" required :error="errors.password_confirmation"><input id="register-confirm" v-model="form.password_confirmation" required type="password" class="field" autocomplete="new-password" /></FormField>
                    <button class="btn-gold sm:col-span-2" :disabled="processing"><IconLabel :text="processing ? t('Creating your account…') : t('Create My Account →')" /></button>
                </form>
                <p class="mt-5 text-center text-[11px] leading-5 text-charcoal/40">{{ t('By creating an account, you agree to Kima’s') }} <LegalLink document="terms" class="font-semibold text-gold-dark underline">{{ t('Terms') }}</LegalLink> {{ t('and') }} <LegalLink document="privacy" class="font-semibold text-gold-dark underline">{{ t('Privacy Policy') }}</LegalLink>{{ t('. They open without clearing this form.') }}</p>
            </div>
        </div></section>
    </StoreLayout>
</template>
