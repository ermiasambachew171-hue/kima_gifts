<script setup lang="ts">
import { reactive, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import StoreLayout from '@/Components/Layout/StoreLayout.vue';
import AppLink from '@/Components/UI/AppLink.vue';
import { usePageTitle } from '@/Composables/usePageTitle';
import { navigate, previewMode } from '@/Lib/environment';
usePageTitle('Sign In');
const form = reactive({ email: '', password: '', remember: false });
const errors = ref<Record<string, string>>({});
const processing = ref(false);
function submit() {
    errors.value = {};
    if (!form.email.includes('@') || !form.password) { errors.value = { email: 'Enter your email and password.' }; return; }
    if (previewMode) { navigate('/dashboard'); return; }
    processing.value = true;
    router.post('/login', { ...form }, { onError: (value) => { errors.value = Object.fromEntries(Object.entries(value).map(([key, message]) => [key, String(message)])); }, onFinish: () => processing.value = false });
}
</script>
<template><StoreLayout><section class="grid min-h-[720px] bg-ivory lg:grid-cols-2"><div class="relative hidden overflow-hidden lg:block"><img src="/images/hero-surprise.jpg" alt="A thoughtful Kima surprise" class="h-full w-full object-cover" /><div class="absolute inset-0 bg-gradient-to-t from-emerald-deep/95 via-emerald-deep/30 to-transparent" /><div class="absolute bottom-0 p-12 text-ivory"><p class="eyebrow text-gold">Welcome back</p><h2 class="mt-4 max-w-md font-display text-5xl leading-tight">Every meaningful moment, kept close.</h2><p class="mt-5 max-w-md text-sm leading-7 text-ivory/60">Sign in to track surprises, revisit orders, and send love a little faster.</p></div></div><div class="flex items-center justify-center px-5 py-16 sm:px-10"><div class="w-full max-w-md" data-hero><p class="eyebrow">My Kima account</p><h1 class="mt-4 font-display text-5xl text-emerald-dark">Good to see you.</h1><p class="mt-3 text-sm text-charcoal/50">Sign in to continue your Kima journey.</p><form class="mt-8 space-y-5" @submit.prevent="submit"><div><label class="field-label" for="login-email">Email address</label><input id="login-email" v-model="form.email" type="email" required class="field" autocomplete="email" placeholder="you@example.com" /><p v-if="errors.email" class="field-error">{{ errors.email }}</p></div><div><div class="flex justify-between"><label class="field-label" for="login-password">Password</label><AppLink href="/contact?subject=password" class="text-xs text-gold-dark underline">Forgot password?</AppLink></div><input id="login-password" v-model="form.password" type="password" required class="field" autocomplete="current-password" placeholder="Your password" /><p v-if="errors.password" class="field-error">{{ errors.password }}</p></div><label class="flex items-center gap-3 text-xs text-charcoal/55"><input v-model="form.remember" type="checkbox" class="h-4 w-4 accent-[#0d3b2e]" /> Keep me signed in on this device</label><button class="btn-gold w-full" :disabled="processing">{{ processing ? 'Signing in…' : 'Sign In →' }}</button></form><div class="my-7 flex items-center gap-4"><span class="h-px flex-1 bg-charcoal/10" /><span class="text-xs text-charcoal/35">New to Kima?</span><span class="h-px flex-1 bg-charcoal/10" /></div><AppLink href="/register" class="btn-outline w-full">Create an Account</AppLink><p class="mt-6 text-center text-[11px] leading-5 text-charcoal/40">By continuing, you agree to our <AppLink href="/terms" class="underline">Terms</AppLink> and <AppLink href="/privacy" class="underline">Privacy Policy</AppLink>.</p></div></div></section></StoreLayout></template>
