<script setup lang="ts">
import etFlag from 'flag-icons/flags/4x3/et.svg';
import gbFlag from 'flag-icons/flags/4x3/gb.svg';
import usFlag from 'flag-icons/flags/4x3/us.svg';

export type FlagCountry = 'et' | 'gb' | 'us';

defineProps<{ country: FlagCountry }>();

const flags: Record<FlagCountry, string> = { et: etFlag, gb: gbFlag, us: usFlag };
</script>

<template>
    <img :src="flags[country]" alt="" aria-hidden="true" draggable="false" class="h-3.5 w-5 shrink-0 rounded-[2px] object-cover shadow-sm" />
</template>
