<script setup lang="ts">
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
            <label class="field-label mb-0 text-xs" :for="for">{{ label }} <span v-if="required" class="required">*</span></label>
            <span v-if="optional" class="text-[10px] font-normal text-charcoal/40">Optional</span>
        </div>
        <slot />
        <p v-if="error" class="field-error" role="alert">{{ error }}</p>
        <p v-else-if="hint" class="mt-1 text-[10px] leading-4 text-charcoal/40">{{ hint }}</p>
    </div>
</template>
