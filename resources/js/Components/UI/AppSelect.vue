<script setup lang="ts">
import { computed } from 'vue';
import Multiselect from '@vueform/multiselect';
import { t } from '@/Lib/i18n';

export interface SelectOption {
    label: string;
    value: string | number | boolean;
    disabled?: boolean;
}

const props = withDefaults(defineProps<{
    modelValue: any;
    options: Array<SelectOption | string | number>;
    id?: string;
    placeholder?: string;
    disabled?: boolean;
    required?: boolean;
    searchable?: boolean;
    clearable?: boolean;
    ariaLabel?: string;
}>(), {
    id: undefined,
    placeholder: 'Choose an option',
    disabled: false,
    required: false,
    searchable: true,
    clearable: false,
    ariaLabel: undefined,
});

const emit = defineEmits<{ 'update:modelValue': [value: any] }>();
const normalizedOptions = computed<SelectOption[]>(() => props.options.map((option) => {
    const normalized = typeof option === 'object' ? option : { label: String(option), value: option };
    // Translate only the visible label. Values remain canonical IDs, slugs,
    // tiers, and service keys for filtering, validation, and checkout payloads.
    return { ...normalized, label: t(normalized.label) };
}));
</script>

<template>
    <Multiselect
        :model-value="modelValue"
        :options="normalizedOptions"
        :value-prop="'value'"
        :label="'label'"
        :track-by="'value'"
        :mode="'single'"
        :searchable="searchable"
        :disabled="disabled"
        :required="required"
        :placeholder="t(placeholder)"
        :can-clear="clearable"
        :can-deselect="false"
        :close-on-select="true"
        :append-to-body="true"
        :caret="true"
        :id="id"
        :attrs="ariaLabel ? { 'aria-label': t(ariaLabel) } : {}"
        class="app-select"
        @update:model-value="emit('update:modelValue', $event)"
    />
</template>
