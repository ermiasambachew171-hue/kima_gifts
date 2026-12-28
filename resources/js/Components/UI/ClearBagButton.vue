<script setup lang="ts">
import { t } from '@/Lib/i18n';
import { nextTick, ref } from 'vue';
import { useShop } from '@/Stores/useShop';

withDefaults(defineProps<{
    note?: string;
}>(), {
    note: 'Remove all gifts, the occasion bundle, service tier, and assigned artist? Entered contact and delivery details will be kept.',
});

const emit = defineEmits<{ cleared: [] }>();
const { clearSelection } = useShop();
const confirming = ref(false);
const trigger = ref<HTMLButtonElement | null>(null);
const cancelButton = ref<HTMLButtonElement | null>(null);

async function askForConfirmation(): Promise<void> {
    confirming.value = true;
    await nextTick();
    cancelButton.value?.focus();
}

async function cancel(): Promise<void> {
    confirming.value = false;
    await nextTick();
    trigger.value?.focus();
}

function clearBag(): void {
    clearSelection();
    confirming.value = false;
    emit('cleared');
}
</script>

<template>
    <div class="flex justify-end" aria-live="polite">
        <button v-if="!confirming" ref="trigger" type="button" class="text-xs font-bold text-red-700 underline decoration-red-300 underline-offset-4 hover:text-red-900" @click="askForConfirmation">{{ t("Clear bag") }}</button>
        <div v-else class="w-full rounded-xl border border-red-200 bg-red-50 p-3 text-left" role="group" :aria-label="t('Confirm clear bag')">
            <p class="text-xs leading-5 text-red-800">{{ t(note) }}</p>
            <div class="mt-3 flex flex-wrap gap-2">
                <button type="button" class="rounded-lg bg-red-700 px-3 py-2 text-xs font-bold text-white hover:bg-red-800" @click="clearBag">{{ t("Yes, clear bag") }}</button>
                <button ref="cancelButton" type="button" class="rounded-lg border border-red-200 bg-white px-3 py-2 text-xs font-bold text-red-800 hover:bg-red-100" @click="cancel">{{ t("Cancel") }}</button>
            </div>
        </div>
    </div>
</template>
