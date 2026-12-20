<script setup lang="ts">
import { computed, type Component } from 'vue';
import { ArrowLeft, ArrowRight, ArrowUpRight, Check, Diamond, Globe2, Heart, Minus, Play, Plus } from 'lucide-vue-next';
import CountryFlag from '@/Components/UI/CountryFlag.vue';

const props = withDefaults(defineProps<{
    text?: string;
    icon?: 'check' | 'heart' | 'diamond' | 'arrow-right' | 'arrow-left' | 'arrow-up-right' | 'globe' | 'play' | 'minus' | 'plus' | 'flag-et';
}>(), { text: '' });

const icons: Record<NonNullable<typeof props.icon>, Component> = {
    check: Check,
    heart: Heart,
    diamond: Diamond,
    'arrow-right': ArrowRight,
    'arrow-left': ArrowLeft,
    'arrow-up-right': ArrowUpRight,
    globe: Globe2,
    play: Play,
    minus: Minus,
    plus: Plus,
    'flag-et': CountryFlag,
};
const leadingIcons: Record<string, NonNullable<typeof props.icon>> = { '✓': 'check', '♥': 'heart', '♡': 'heart', '◇': 'diamond', '🌍': 'globe', '▶': 'play', '−': 'minus', '+': 'plus', '🇪🇹': 'flag-et', '→': 'arrow-right', '←': 'arrow-left', '↗': 'arrow-up-right' };
const trailingIcons: Record<string, NonNullable<typeof props.icon>> = { '→': 'arrow-right', '←': 'arrow-left', '↗': 'arrow-up-right' };
const leadingSymbol = computed(() => Object.keys(leadingIcons).find((symbol) => props.text.trimStart().startsWith(symbol)));
const trailingSymbol = computed(() => Object.keys(trailingIcons).find((symbol) => props.text.trimEnd().endsWith(symbol)));
const iconName = computed(() => props.icon ?? (leadingSymbol.value ? leadingIcons[leadingSymbol.value] : trailingSymbol.value ? trailingIcons[trailingSymbol.value] : undefined));
const icon = computed(() => iconName.value ? icons[iconName.value] : undefined);
const label = computed(() => {
    let value = props.text;
    if (leadingSymbol.value) value = value.trimStart().slice(leadingSymbol.value.length).trimStart();
    if (trailingSymbol.value) {
        const trimmed = value.trimEnd();
        value = trimmed.slice(0, -trailingSymbol.value.length).trimEnd();
    }
    return value.trim();
});
const iconFirst = computed(() => !!leadingSymbol.value || ['check', 'heart', 'diamond', 'globe', 'flag-et'].includes(iconName.value ?? ''));
</script>

<template>
    <span class="inline-flex items-center gap-[0.4em]">
        <CountryFlag v-if="iconName === 'flag-et' && iconFirst" country="et" />
        <component :is="icon" v-else-if="icon && iconFirst" class="h-[1em] w-[1em] shrink-0" :class="['heart', 'play'].includes(iconName ?? '') ? 'fill-current' : ''" :stroke-width="1.8" aria-hidden="true" />
        <span v-if="label">{{ label }}</span>
        <component :is="icon" v-if="icon && !iconFirst" class="h-[1em] w-[1em] shrink-0" :stroke-width="1.8" aria-hidden="true" />
    </span>
</template>
