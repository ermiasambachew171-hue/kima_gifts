<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { postProtected } from '@/Lib/recaptcha';
import IconLabel from '@/Components/UI/IconLabel.vue';
import StoreLayout from '@/Components/Layout/StoreLayout.vue';
import AppLink from '@/Components/UI/AppLink.vue';
import { usePageTitle } from '@/Composables/usePageTitle';
import { pageProps } from '@/Lib/data';
import { navigate, previewMode } from '@/Lib/environment';
import { t } from '@/Lib/i18n';

const props = defineProps<{ redirectTo?: string | null }>();
const page = pageProps();
const status = computed(() => page.flash?.status ?? '');
const warning = computed(() => page.flash?.warning ?? '');
const registerHref = computed(() => props.redirectTo ? `/register?redirect_to=${encodeURIComponent(props.redirectTo)}` : '/register');
const form = reactive({ email: '', password: '', remember: false });
const errors = ref<Record<string, string>>({});
const processing = ref(false);
usePageTitle('Sign In');

function submit(): void {
    errors.value = {};
    if (!form.email.includes('@') || !form.password) {
        errors.value = { email: 'Enter your email and password.' };
        return;
    }
    if (previewMode) {
        navigate(props.redirectTo || '/dashboard');
        return;
    }
    processing.value = true;
    postProtected('login', '/login', { ...form, redirect_to: props.redirectTo ?? '' }, {
        onError: (value) => {
            errors.value = Object.fromEntries(Object.entries(value).map(([key, message]) => [key, String(message)]));
        },
        onFinish: () => { processing.value = false; },
    });
}
</script>

<template>
    <StoreLayout>
        <section class="grid min-h-[720px] bg-ivory lg:grid-cols-2">
            <div class="relative hidden overflow-hidden lg:block">
                <img src="/images/hero-surprise.jpg" :alt="t('A thoughtful Kima surprise')" class="h-full w-full object-cover" />
                <div class="absolute inset-0 bg-gradient-to-t from-emerald-deep/95 via-emerald-deep/30 to-transparent" />
                <div class="absolute bottom-0 p-12 text-ivory"><p class="eyebrow text-gold">{{ t('Welcome back') }}</p><h2 class="mt-4 max-w-md font-display text-5xl leading-tight">{{ t('Every meaningful moment, kept close.') }}</h2><p class="mt-5 max-w-md text-sm leading-7 text-ivory/60">{{ t('Sign in to track surprises, revisit orders, and send love a little faster.') }}</p></div>
            </div>
            <div class="flex items-center justify-center px-5 py-16 sm:px-10"><div class="w-full max-w-md" data-hero>
                <p class="eyebrow">{{ t('My Kima account') }}</p>
                <h1 class="mt-4 font-display text-5xl text-emerald-dark">{{ t('Good to see you.') }}</h1>
                <p class="mt-3 text-sm text-charcoal/50">{{ t('Sign in to continue your Kima journey.') }}</p>
                <p v-if="status" class="mt-5 rounded-xl bg-emerald/10 px-4 py-3 text-sm text-emerald-dark" role="status">{{ t(status) }}</p>
                <p v-if="warning" class="mt-5 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800" role="alert">{{ t(warning) }}</p>
                <p v-if="errors.recaptcha_token" class="mt-5 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ t(errors.recaptcha_token) }}</p>
                <form class="mt-8 space-y-5" @submit.prevent="submit">
                    <div><label class="field-label" for="login-email">{{ t('Email address') }}</label><input id="login-email" v-model="form.email" type="email" required class="field" autocomplete="email" placeholder="you@example.com" /><p v-if="errors.email" class="field-error">{{ t(errors.email) }}</p></div>
                    <div><div class="flex justify-between"><label class="field-label" for="login-password">{{ t('Password') }}</label><AppLink href="/forgot-password" class="text-xs text-gold-dark underline">{{ t('Forgot password?') }}</AppLink></div><input id="login-password" v-model="form.password" type="password" required class="field" autocomplete="current-password" :placeholder="t('Your password')" /><p v-if="errors.password" class="field-error">{{ t(errors.password) }}</p></div>
                    <label class="flex items-center gap-3 text-xs text-charcoal/55"><input v-model="form.remember" type="checkbox" class="h-4 w-4 accent-[#0d3b2e]" />{{ t('Keep me signed in on this device') }}</label>
                    <button class="btn-gold w-full" :disabled="processing"><IconLabel :text="processing ? t('Signing in…') : t('Sign In →')" /></button>
                </form>
                <div class="my-7 flex items-center gap-4"><span class="h-px flex-1 bg-charcoal/10" /><span class="text-xs text-charcoal/35">{{ t('New to Kima?') }}</span><span class="h-px flex-1 bg-charcoal/10" /></div>
                <AppLink :href="registerHref" class="btn-outline w-full">{{ t('Create an Account') }}</AppLink>
                <p class="mt-6 text-center text-[11px] leading-5 text-charcoal/40">{{ t('By continuing, you agree to our') }} <AppLink href="/terms" class="underline">{{ t('Terms') }}</AppLink> {{ t('and') }} <AppLink href="/privacy" class="underline">{{ t('Privacy Policy') }}</AppLink>.</p>
            </div></div>
        </section>
    </StoreLayout>
</template>
