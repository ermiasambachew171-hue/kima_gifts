<script setup lang="ts">
import { formatDisplayDate, t } from '@/Lib/i18n';
import { computed } from 'vue';
import AppModal from '@/Components/UI/AppModal.vue';
import AppLink from '@/Components/UI/AppLink.vue';
import { legalDocuments, type LegalDocumentKey } from '@/Data/legal';

const props = defineProps<{ document: LegalDocumentKey | null }>();
const emit = defineEmits<{ close: [] }>();
const legal = computed(() => props.document ? legalDocuments[props.document] : null);
</script>

<template>
    <AppModal :open="!!legal" :title="legal?.title ?? 'Kima legal information'" wide @close="emit('close')">
        <article v-if="legal" class="mx-auto max-w-3xl">
            <p class="text-xs font-semibold uppercase tracking-wider text-charcoal/40">{{ t('Last updated') }} {{ formatDisplayDate(legal.updated) }}</p>
            <p class="mt-4 rounded-xl border border-gold/25 bg-gold/5 px-4 py-3 text-xs leading-6 text-charcoal/60">{{ t("You can read this without leaving your form. Your entered details will stay right where you left them.") }}</p>
            <section v-for="section in legal.sections" :key="section.title" class="mt-7">
                <h3 class="legal-title mt-0">{{ t(section.title) }}</h3>
                <p class="legal-copy">{{ t(section.body) }}</p>
            </section>
            <section class="mt-7 border-t border-charcoal/10 pt-6">
                <h3 class="legal-title mt-0">{{ t("Questions") }}</h3>
                <p class="legal-copy">{{ t("Contact") }} <a href="mailto:hello@kimagifts.com" class="text-gold-dark underline">hello@kimagifts.com</a> {{ t("or visit our") }} <AppLink href="/contact" class="text-gold-dark underline" @click="emit('close')">{{ t("contact page") }}</AppLink>.</p>
            </section>
            <button type="button" class="btn-forest mt-8 w-full sm:w-auto" @click="emit('close')">{{ t("Done — return to my form") }}</button>
        </article>
    </AppModal>
</template>
