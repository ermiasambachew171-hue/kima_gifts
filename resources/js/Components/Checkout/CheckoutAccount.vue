<script setup lang="ts">
import { reactive, ref } from 'vue';
import { postProtected } from '@/Lib/recaptcha';
import AppLink from '@/Components/UI/AppLink.vue';
import IconLabel from '@/Components/UI/IconLabel.vue';
import { t } from '@/Lib/i18n';

const props = withDefaults(defineProps<{
    initialName?: string;
    initialEmail?: string;
    initialPhone?: string;
    initialCountry?: string;
}>(), {
    initialName: '', initialEmail: '', initialPhone: '', initialCountry: 'Ethiopia',
});

const mode = ref<'login' | 'register'>('login');
const processing = ref(false);
const errors = ref<Record<string, string>>({});
const login = reactive({ email: props.initialEmail, password: '', remember: false });
const register = reactive({
    name: props.initialName,
    email: props.initialEmail,
    phone: props.initialPhone,
    country: props.initialCountry,
    password: '',
    password_confirmation: '',
});

function switchMode(next: 'login' | 'register'): void {
    mode.value = next;
    errors.value = {};
}

function submit(): void {
    errors.value = {};
    if (mode.value === 'login') {
        if (!login.email.includes('@') || !login.password) {
            errors.value = { email: t('Enter your email and password.') };
            return;
        }
    } else {
        if (!register.name.trim() || !register.email.includes('@') || register.password.length < 8) {
            errors.value = { password: t('Complete your details and use a password of at least 8 characters.') };
            return;
        }
        if (register.password !== register.password_confirmation) {
            errors.value = { password_confirmation: t('Passwords do not match.') };
            return;
        }
    }

    processing.value = true;
    const payload = mode.value === 'login'
        ? { ...login, redirect_to: '/checkout' }
        : { ...register, redirect_to: '/checkout' };
    postProtected(mode.value, mode.value === 'login' ? '/login' : '/register', payload, {
        preserveState: true,
        preserveScroll: true,
        onError: (serverErrors) => {
            errors.value = Object.fromEntries(Object.entries(serverErrors).map(([key, message]) => [key, String(message)]));
        },
        onFinish: () => { processing.value = false; },
    });
}
</script>

<template>
    <section class="rounded-2xl border border-gold/30 bg-white p-5 sm:p-6" aria-labelledby="checkout-account-heading" data-checkout-account>
        <p class="eyebrow">{{ t('Account required') }}</p>
        <h2 id="checkout-account-heading" class="mt-2 font-display text-3xl text-emerald-dark">{{ t('Sign in or create an account') }}</h2>
        <p class="mt-2 text-sm leading-6 text-charcoal/55">{{ t('Your bag and delivery details will stay here. Account access lets us attach this order to your history and send reliable tracking updates.') }}</p>

        <div class="mt-5 grid grid-cols-2 rounded-xl bg-cream/70 p-1" role="tablist" :aria-label="t('Checkout account options')">
            <button type="button" role="tab" :aria-selected="mode === 'login'" class="rounded-lg px-3 py-2 text-xs font-bold" :class="mode === 'login' ? 'bg-white text-emerald-dark shadow-sm' : 'text-charcoal/50'" @click="switchMode('login')">{{ t('Sign in') }}</button>
            <button type="button" role="tab" :aria-selected="mode === 'register'" class="rounded-lg px-3 py-2 text-xs font-bold" :class="mode === 'register' ? 'bg-white text-emerald-dark shadow-sm' : 'text-charcoal/50'" @click="switchMode('register')">{{ t('Create account') }}</button>
        </div>

        <p v-if="errors.recaptcha_token" class="mt-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ t(errors.recaptcha_token) }}</p>
        <form v-if="mode === 'login'" class="mt-5 space-y-4" data-checkout-login @submit.prevent="submit">
            <div><label class="field-label" for="checkout-login-email">{{ t('Email address') }}</label><input id="checkout-login-email" v-model="login.email" type="email" required class="field" autocomplete="email" /><p v-if="errors.email" class="field-error">{{ t(errors.email) }}</p></div>
            <div><div class="flex items-center justify-between gap-3"><label class="field-label" for="checkout-login-password">{{ t('Password') }}</label><AppLink href="/forgot-password" class="text-xs font-semibold text-gold-dark underline">{{ t('Forgot password?') }}</AppLink></div><input id="checkout-login-password" v-model="login.password" type="password" required class="field" autocomplete="current-password" /><p v-if="errors.password" class="field-error">{{ t(errors.password) }}</p></div>
            <label class="flex items-center gap-3 text-xs text-charcoal/55"><input v-model="login.remember" type="checkbox" class="h-4 w-4 accent-[#0d3b2e]" />{{ t('Keep me signed in on this device') }}</label>
            <button class="btn-gold w-full" :disabled="processing"><IconLabel :text="processing ? t('Signing in…') : t('Sign in & return to checkout →')" /></button>
        </form>

        <form v-else class="mt-5 grid gap-4 sm:grid-cols-2" data-checkout-register @submit.prevent="submit">
            <div class="sm:col-span-2"><label class="field-label" for="checkout-register-name">{{ t('Full name') }}</label><input id="checkout-register-name" v-model="register.name" required class="field" autocomplete="name" /><p v-if="errors.name" class="field-error">{{ t(errors.name) }}</p></div>
            <div class="sm:col-span-2"><label class="field-label" for="checkout-register-email">{{ t('Email address') }}</label><input id="checkout-register-email" v-model="register.email" type="email" required class="field" autocomplete="email" /><p v-if="errors.email" class="field-error">{{ t(errors.email) }}</p></div>
            <div><label class="field-label" for="checkout-register-phone">{{ t('Phone / WhatsApp') }}</label><input id="checkout-register-phone" v-model="register.phone" type="tel" class="field" autocomplete="tel" /><p v-if="errors.phone" class="field-error">{{ t(errors.phone) }}</p></div>
            <div><label class="field-label" for="checkout-register-country">{{ t('Country') }}</label><input id="checkout-register-country" v-model="register.country" class="field" autocomplete="country-name" /><p v-if="errors.country" class="field-error">{{ t(errors.country) }}</p></div>
            <div><label class="field-label" for="checkout-register-password">{{ t('Password') }}</label><input id="checkout-register-password" v-model="register.password" type="password" required minlength="8" class="field" autocomplete="new-password" /><p v-if="errors.password" class="field-error">{{ t(errors.password) }}</p></div>
            <div><label class="field-label" for="checkout-register-confirm">{{ t('Confirm password') }}</label><input id="checkout-register-confirm" v-model="register.password_confirmation" type="password" required minlength="8" class="field" autocomplete="new-password" /><p v-if="errors.password_confirmation" class="field-error">{{ t(errors.password_confirmation) }}</p></div>
            <p class="rounded-xl bg-emerald/5 px-4 py-3 text-xs leading-5 text-emerald-dark sm:col-span-2">{{ t('No email verification is required. We will send a welcome email, and you can order immediately after registration.') }}</p>
            <button class="btn-gold w-full sm:col-span-2" :disabled="processing"><IconLabel :text="processing ? t('Creating your account…') : t('Create account & return to checkout →')" /></button>
        </form>
    </section>
</template>
