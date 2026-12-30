<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { postProtected } from '@/Lib/recaptcha';
import StoreLayout from '@/Components/Layout/StoreLayout.vue';
import AppLink from '@/Components/UI/AppLink.vue';
import IconLabel from '@/Components/UI/IconLabel.vue';
import { usePageTitle } from '@/Composables/usePageTitle';
import { pageProps } from '@/Lib/data';
import { t } from '@/Lib/i18n';

const props = defineProps<{ token: string; email?: string }>();
const page = pageProps();
const serverError = computed(() => page.flash?.error ?? '');
const form = reactive({
    token: props.token,
    email: props.email ?? '',
    password: '',
    password_confirmation: '',
});
const errors = ref<Record<string, string>>({});
const processing = ref(false);
usePageTitle('Choose a New Password');

function submit(): void {
    errors.value = {};
    if (!form.email.includes('@') || form.password.length < 8) {
        errors.value = { password: 'Enter your email and a password of at least 8 characters.' };
        return;
    }
    if (form.password !== form.password_confirmation) {
        errors.value = { password_confirmation: 'Passwords do not match.' };
        return;
    }
    processing.value = true;
    postProtected('password_reset', '/reset-password', { ...form }, {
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
            <h1 class="mt-3 font-display text-4xl text-emerald-dark">{{ t('Choose a new password') }}</h1>
            <p class="mt-3 text-sm leading-6 text-charcoal/55">{{ t('Use at least 8 characters. After resetting, sign in with your new password to return to your orders.') }}</p>
            <p v-if="serverError" class="mt-5 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ t(serverError) }}</p>
            <p v-if="errors.recaptcha_token" class="mt-5 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ t(errors.recaptcha_token) }}</p>
            <form class="mt-7 space-y-5" @submit.prevent="submit">
                <input v-model="form.token" type="hidden" />
                <div><label class="field-label" for="reset-email">{{ t('Email address') }}</label><input id="reset-email" v-model="form.email" type="email" required class="field" autocomplete="email" /><p v-if="errors.email" class="field-error">{{ t(errors.email) }}</p></div>
                <div><label class="field-label" for="reset-password">{{ t('New password') }}</label><input id="reset-password" v-model="form.password" type="password" required minlength="8" class="field" autocomplete="new-password" /><p v-if="errors.password" class="field-error">{{ t(errors.password) }}</p></div>
                <div><label class="field-label" for="reset-confirm">{{ t('Confirm new password') }}</label><input id="reset-confirm" v-model="form.password_confirmation" type="password" required minlength="8" class="field" autocomplete="new-password" /><p v-if="errors.password_confirmation" class="field-error">{{ t(errors.password_confirmation) }}</p></div>
                <button class="btn-gold w-full" :disabled="processing"><IconLabel :text="processing ? t('Resetting password…') : t('Reset password & return to sign in →')" /></button>
            </form>
            <p class="mt-6 text-center text-sm text-charcoal/55"><AppLink href="/forgot-password" class="font-bold text-gold-dark underline">{{ t('Request a new reset link') }}</AppLink></p>
        </div></section>
    </StoreLayout>
</template>
