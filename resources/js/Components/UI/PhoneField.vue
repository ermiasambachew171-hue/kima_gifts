<script setup lang="ts">
import { computed, watch } from 'vue';
import { VueTelInput } from 'vue-tel-input';
import { parsePhoneNumberFromString, type CountryCode } from 'libphonenumber-js';
import { t } from '@/Lib/i18n';

const props = withDefaults(defineProps<{
    modelValue: string;
    id: string;
    defaultCountry?: string;
    placeholder?: string;
    required?: boolean;
    disabled?: boolean;
    autocomplete?: string;
    ariaLabel?: string;
}>(), {
    defaultCountry: 'ET',
    placeholder: 'Enter phone number',
    required: false,
    disabled: false,
    autocomplete: 'tel',
    ariaLabel: 'Phone number',
});

const emit = defineEmits<{
    'update:modelValue': [value: string];
    validity: [valid: boolean];
}>();

// vue-tel-input 9.9 emits `valid`, not the legacy `isValid` field described
// by its PhoneObject type. Validate our actual model with the same phone
// metadata directly so typing, pasting, and programmatic fills agree.
const valid = computed(() => {
    const phone = props.modelValue.trim();
    if (!phone) return !props.required;
    try {
        return parsePhoneNumberFromString(phone, props.defaultCountry.toUpperCase() as CountryCode)?.isValid() ?? false;
    } catch {
        return false;
    }
});
watch(valid, (value) => emit('validity', value), { immediate: true });

function normalize(): void {
    const phone = props.modelValue.trim();
    if (!phone) return;
    try {
        const parsed = parsePhoneNumberFromString(phone, props.defaultCountry.toUpperCase() as CountryCode);
        if (parsed?.isValid()) emit('update:modelValue', parsed.number);
    } catch {
        // Keep the entered value visible; the validity message explains the error.
    }
}

const proxy = computed({
    get: () => props.modelValue,
    set: (value: string) => emit('update:modelValue', value),
});

defineExpose({ valid });
</script>

<template>
    <VueTelInput
        v-model="proxy"
        mode="international"
        :default-country="defaultCountry"
        :auto-default-country="false"
        :auto-format="true"
        :valid-characters-only="true"
        :disabled="disabled"
        :preferred-countries="['ET', 'US', 'GB', 'CA', 'DE', 'AE', 'AU']"
        :dropdown-options="{ showSearchBox: true, showDialCodeInSelection: true, showFlags: true, searchBoxPlaceholder: t('Search country') }"
        :input-options="{
            id,
            placeholder: t(placeholder),
            required,
            autocomplete,
            maxlength: 32,
            showDialCode: false,
            'aria-label': t(ariaLabel),
            styleClasses: 'app-phone-input',
        }"
        :class="['app-phone-field', { 'app-phone-field--invalid': modelValue && !valid }]"
        @blur="normalize"
    />
</template>
