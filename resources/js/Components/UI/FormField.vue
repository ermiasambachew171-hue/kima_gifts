<script setup lang="ts">
import { t } from '@/Lib/i18n';

withDefaults(defineProps<{
    label: string;
    for?: string;
    required?: boolean;
    optional?: boolean;
    error?: string;
    hint?: string;
}>(), {
    for: undefined,
    required: false,
    optional: false,
    error: undefined,
    hint: undefined,
});
</script>

<template>
    <div class="min-w-0">
        <div class="mb-1.5 flex items-baseline justify-between gap-3">
            <label class="field-label mb-0 text-xs" :for="for">{{ t(label) }} <span v-if="required" class="required">*</span></label>
            <span v-if="optional" class="text-[10px] font-normal text-charcoal/40">{{ t('Optional') }}</span>
        </div>
        <slot />
        <p v-if="error" class="field-error" role="alert">{{ t(error) }}</p>
        <p v-else-if="hint" class="mt-1 text-[10px] leading-4 text-charcoal/40">{{ t(hint) }}</p>
    </div>
</template>
