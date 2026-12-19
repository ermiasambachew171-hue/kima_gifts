<script setup lang="ts">
import { VueDatePicker } from '@vuepic/vue-datepicker';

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

function update(value: unknown): void {
    emit('update:modelValue', typeof value === 'string' ? value : '');
}
</script>

<template>
    <VueDatePicker
        :model-value="modelValue || null"
        model-type="yyyy-MM-dd"
        :formats="{ input: 'MMM dd, yyyy' }"
        :min-date="minDate"
        :max-date="maxDate"
        :disabled-dates="disabledDates"
        :placeholder="placeholder"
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
