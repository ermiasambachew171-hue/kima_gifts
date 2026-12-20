<script setup lang="ts">
import { VueDatePicker } from '@vuepic/vue-datepicker';
import { computed } from 'vue';
import { t } from '@/Lib/i18n';
import { amharicDateLocale } from '@/Lib/dateLocale';
import { locale } from '@/Stores/useLocale';

withDefaults(defineProps<{
    modelValue: string | null;
    id?: string;
    minDate?: string | Date;
    maxDate?: string | Date;
    disabledDates?: string[] | Date[] | ((date: Date) => boolean);
    placeholder?: string;
    disabled?: boolean;
    required?: boolean;
    clearable?: boolean;
}>(), {
    id: undefined,
    minDate: undefined,
    maxDate: undefined,
    disabledDates: undefined,
    placeholder: 'Choose a date',
    disabled: false,
    required: false,
    clearable: true,
});

const emit = defineEmits<{ 'update:modelValue': [value: string] }>();
const dateLocale = computed(() => locale.value === 'am' ? amharicDateLocale : undefined);
// String formats are intentional: vue-datepicker v14 ignores model-type when
// formats.input is a function, which would emit display text instead of ISO.
const formats = computed(() => ({
    month: locale.value === 'am' ? 'MMMM' : 'MMM',
    weekDay: locale.value === 'am' ? 'EEE' : 'EEEEEE',
    input: locale.value === 'am' ? 'd MMMM፣ yyyy' : 'MMM dd, yyyy',
}));

function update(value: unknown): void {
    emit('update:modelValue', typeof value === 'string' ? value : '');
}
</script>

<template>
    <VueDatePicker
        :key="locale"
        :model-value="modelValue || null"
        model-type="yyyy-MM-dd"
        :locale="dateLocale"
        :formats="formats"
        :min-date="minDate"
        :max-date="maxDate"
        :disabled-dates="disabledDates"
        :placeholder="t(placeholder)"
        :disabled="disabled"
        :auto-apply="true"
        :config="{ closeOnAutoApply: true }"
        :time-picker="false"
        :teleport="true"
        :text-input="{ format: 'yyyy-MM-dd', maskFormat: 'YYYY-MM-DD', applyOnBlur: true }"
        :input-attrs="{ id, required, autocomplete: 'off', clearable }"
        class="app-date-field"
        @update:model-value="update"
    />
</template>
