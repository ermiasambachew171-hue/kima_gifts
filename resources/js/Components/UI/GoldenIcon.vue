<script setup lang="ts">
import { computed, useId } from 'vue';

export type GoldenIconName = 'crown' | 'star' | 'flower' | 'wine' | 'ring' | 'butterfly' | 'gift';
const props = defineProps<{ name: GoldenIconName }>();
const uid = useId().replace(/:/g, '');
const gold = computed(() => `gold-${uid}`);
const shine = computed(() => `shine-${uid}`);
const shadow = computed(() => `shadow-${uid}`);
const ringGold = computed(() => `ring-gold-${uid}`);
</script>

<template>
    <svg class="golden-icon" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
        <defs>
            <linearGradient :id="gold" x1="9" y1="7" x2="55" y2="59" gradientUnits="userSpaceOnUse">
                <stop stop-color="#FFF8C9" />
                <stop offset=".2" stop-color="#F5D76E" />
                <stop offset=".48" stop-color="#D5A937" />
                <stop offset=".76" stop-color="#8A5718" />
                <stop offset="1" stop-color="#E8C75D" />
            </linearGradient>
            <linearGradient :id="ringGold" x1="14" y1="14" x2="50" y2="54" gradientUnits="userSpaceOnUse">
                <stop stop-color="#FFF3B0" />
                <stop offset=".28" stop-color="#C98B2E" />
                <stop offset=".55" stop-color="#FFF0A6" />
                <stop offset=".8" stop-color="#8A5718" />
                <stop offset="1" stop-color="#E8C75D" />
            </linearGradient>
            <radialGradient :id="shine" cx="0" cy="0" r="1" gradientTransform="translate(22 17) rotate(52) scale(43)">
                <stop stop-color="#FFFCDF" stop-opacity=".95" />
                <stop offset=".38" stop-color="#F7DC78" stop-opacity=".35" />
                <stop offset="1" stop-color="#7B4712" stop-opacity=".12" />
            </radialGradient>
            <filter :id="shadow" x="-60%" y="-60%" width="220%" height="240%" color-interpolation-filters="sRGB">
                <feDropShadow dx="0" dy="5" stdDeviation="3.2" flood-color="#000A06" flood-opacity=".65" />
                <feDropShadow dx="-1.5" dy="-1.5" stdDeviation="1.2" flood-color="#FFF2B0" flood-opacity=".5" />
            </filter>
        </defs>
        <ellipse cx="33" cy="55" rx="19" ry="4" fill="#000A06" opacity=".28" />
        <g :filter="`url(#${shadow})`" stroke-linecap="round" stroke-linejoin="round">
            <template v-if="name === 'crown'">
                <path d="M10 22 22 32 32 13 42 32 54 22 49 47H15L10 22Z" :fill="`url(#${gold})`" stroke="#F9E49A" stroke-width="1.2" />
                <path d="M15 47h34l-2 7H17l-2-7Z" :fill="`url(#${shine})`" stroke="#D8AE45" />
                <path d="m13 24 8 7M32 16v14M51 24l-8 7" stroke="#FFF7C7" stroke-opacity=".72" stroke-width="2" />
                <circle cx="10" cy="20" r="3" :fill="`url(#${shine})`" /><circle cx="32" cy="11" r="3" :fill="`url(#${shine})`" /><circle cx="54" cy="20" r="3" :fill="`url(#${shine})`" />
                <circle cx="32" cy="39" r="4" fill="#FFF1A6" stroke="#9A6420" /><path d="M19 50h26" stroke="#FFF3B0" stroke-opacity=".65" stroke-width="2" />
            </template>
            <template v-else-if="name === 'star'">
                <path d="m32 7 7.2 15.2 16.8 2.3-12.2 11.8 3 16.7L32 45.4 17.2 53l3-16.7L8 24.5l16.8-2.3L32 7Z" :fill="`url(#${gold})`" stroke="#FFEAA0" stroke-width="1.2" />
                <path d="m32 12 5.8 13.1 7.2 4.2-11.4 4.1L32 43l-4.8-11.2-10.5-3.4 8.2-4.6L32 12Z" :fill="`url(#${shine})`" />
                <path d="m32 12-1 25M15 26l13 5 15-6" stroke="#FFF9D7" stroke-opacity=".55" stroke-width="1.5" />
            </template>
            <template v-else-if="name === 'flower'">
                <g :fill="`url(#${gold})`" stroke="#F6D87C" stroke-width="1">
                    <ellipse cx="32" cy="17" rx="8" ry="13" /><ellipse cx="32" cy="17" rx="8" ry="13" transform="rotate(60 32 32)" /><ellipse cx="32" cy="17" rx="8" ry="13" transform="rotate(120 32 32)" /><ellipse cx="32" cy="17" rx="8" ry="13" transform="rotate(180 32 32)" /><ellipse cx="32" cy="17" rx="8" ry="13" transform="rotate(240 32 32)" /><ellipse cx="32" cy="17" rx="8" ry="13" transform="rotate(300 32 32)" />
                </g>
                <circle cx="32" cy="32" r="10" :fill="`url(#${shine})`" stroke="#A66E1D" stroke-width="1.5" /><circle cx="29" cy="29" r="3" fill="#FFF8C9" opacity=".8" />
                <path d="M32 43v12m0-7c-6-5-11-3-12-1 3 5 7 6 12 4m0-4c6-5 11-3 12-1-3 5-7 6-12 4" stroke="#D8B34C" stroke-width="2" />
            </template>
            <template v-else-if="name === 'wine'">
                <path d="M17 8h30l-3 19c-1.5 9-7 13-12 13s-10.5-4-12-13L17 8Z" :fill="`url(#${gold})`" stroke="#FFE8A0" stroke-width="1.3" />
                <path d="M20 23h24c-1 8-5 12-12 12s-11-4-12-12Z" fill="#9B5B20" opacity=".72" /><path d="M20 23c7 3 17-3 24 0" stroke="#FFF0B0" stroke-width="1.5" />
                <path d="M32 40v13M23 55h18" :stroke="`url(#${gold})`" stroke-width="4" /><path d="M23 8c1 12 2 19 7 24" stroke="#FFFBDD" stroke-opacity=".72" stroke-width="2.4" />
                <ellipse cx="32" cy="56" rx="12" ry="2.5" :fill="`url(#${shine})`" />
            </template>
            <template v-else-if="name === 'ring'">
                <circle cx="32" cy="37" r="17" :stroke="`url(#${ringGold})`" stroke-width="6" /><circle cx="32" cy="37" r="17" stroke="#FFF0A6" stroke-opacity=".45" stroke-width="1.4" />
                <path d="m22 19 5-9h10l5 9-10 9-10-9Z" :fill="`url(#${gold})`" stroke="#FFF0A6" stroke-width="1.2" /><path d="m22 19 10 3 10-3M27 10l5 12 5-12M32 28V10" stroke="#FFF7CB" stroke-opacity=".65" />
                <path d="M20 42c2 7 7 10 12 11" stroke="#FFF7C7" stroke-opacity=".65" stroke-width="2" />
            </template>
            <template v-else-if="name === 'butterfly'">
                <path d="M29 31C20 12 7 8 8 22c0 8 7 13 14 14-10 2-13 11-7 15 6 4 12-3 16-12" :fill="`url(#${gold})`" stroke="#F9DF88" stroke-width="1.2" />
                <path d="M35 31C44 12 57 8 56 22c0 8-7 13-14 14 10 2 13 11 7 15-6 4-12-3-16-12" :fill="`url(#${gold})`" stroke="#F9DF88" stroke-width="1.2" />
                <path d="M32 25c-4 0-5 5-4 12l2 12h4l2-12c1-7 0-12-4-12Z" :fill="`url(#${shine})`" stroke="#B47B24" />
                <path d="M30 26c-4-7-7-7-9-7m13 7c4-7 7-7 9-7M14 20l14 13M50 20 36 33M15 45l14-8m20 8L35 37" stroke="#FFF4B8" stroke-opacity=".58" stroke-width="1.4" />
                <circle cx="19" cy="20" r="3" fill="#FFF7C7" opacity=".55" /><circle cx="45" cy="20" r="3" fill="#FFF7C7" opacity=".55" />
            </template>
            <template v-else>
                <path d="M10 25h44v29H10V25Z" :fill="`url(#${gold})`" stroke="#FFE8A0" stroke-width="1.2" /><path d="M7 17h50v12H7V17Z" :fill="`url(#${shine})`" stroke="#E9C65D" stroke-width="1.2" />
                <path d="M27 17h10v37H27V17Z" fill="#F7DC7B" stroke="#A96F1D" stroke-width="1" /><path d="M32 17C20 17 15 12 18 8c4-5 11 1 14 9Zm0 0c12 0 17-5 14-9-4-5-11 1-14 9Z" :fill="`url(#${gold})`" stroke="#FFE8A0" stroke-width="1.2" />
                <path d="M14 32v17M7 21h50" stroke="#FFF7C7" stroke-opacity=".55" stroke-width="2" /><path d="m10 54 44-29" stroke="#FFF7C7" stroke-opacity=".18" stroke-width="3" />
            </template>
        </g>
    </svg>
</template>
