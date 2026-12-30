<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { postProtected } from '@/Lib/recaptcha';
import StoreLayout from '@/Components/Layout/StoreLayout.vue';
import AppLink from '@/Components/UI/AppLink.vue';
import IconLabel from '@/Components/UI/IconLabel.vue';
import { usePageTitle } from '@/Composables/usePageTitle';
import { pageProps } from '@/Lib/data';
import { t } from '@/Lib/i18n';

const page = pageProps();
const status = computed(() => page.flash?.status ?? '');
const serverError = computed(() => page.flash?.error ?? '');
const form = reactive({ email: '' });
const errors = ref<Record<string, string>>({});
const processing = ref(false);
usePageTitle('Forgot Password');

function submit(): void {
    errors.value = {};
    if (!form.email.includes('@')) {
        errors.value = { email: 'Enter a valid email address.' };
        return;
    }
    processing.value = true;
    postProtected('password_email', '/forgot-password', { ...form }, {
        preserveScroll: true,
        onError: (value) => {
            errors.value = Object.fromEntries(Object.entries(value).map(([key, message]) => [key, String(message)]));
        },
        onFinish: () => { processing.value = false; },
    });
}
</script>

<template>
    <StoreLayout>
        <section class="bg-ivory px-5 py-16 sm:py-24"><div class="form-section mx-auto max-w-lg p-6 sm:p-8">
            <p class="eyebrow">{{ t('Account recovery') }}</p>
            <h1 class="mt-3 font-display text-4xl text-emerald-dark">{{ t('Reset your password') }}</h1>
            <p class="mt-3 text-sm leading-6 text-charcoal/55">{{ t('Enter your Kima account email. If it matches an account, we will send a secure, expiring reset link.') }}</p>
            <p v-if="status" class="mt-5 rounded-xl bg-emerald/10 px-4 py-3 text-sm leading-6 text-emerald-dark" role="status">{{ t(status) }}</p>
            <p v-if="serverError" class="mt-5 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ t(serverError) }}</p>
            <p v-if="errors.recaptcha_token" class="mt-5 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ t(errors.recaptcha_token) }}</p>
            <form class="mt-7 space-y-5" @submit.prevent="submit">
                <div><label class="field-label" for="forgot-email">{{ t('Email address') }}</label><input id="forgot-email" v-model="form.email" type="email" required class="field" autocomplete="email" placeholder="you@example.com" /><p v-if="errors.email" class="field-error">{{ t(errors.email) }}</p></div>
                <button class="btn-gold w-full" :disabled="processing"><IconLabel :text="processing ? t('Requesting reset link…') : t('Email me a reset link →')" /></button>
            </form>
            <p class="mt-6 text-center text-sm text-charcoal/55">{{ t('Remembered your password?') }} <AppLink href="/login" class="font-bold text-gold-dark underline">{{ t('Return to sign in') }}</AppLink></p>
        </div></section>
    </StoreLayout>
</template>
