<script setup lang="ts">
import IconLabel from '@/Components/UI/IconLabel.vue';
import { computed, nextTick, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { parsePhoneNumberFromString, type CountryCode } from 'libphonenumber-js';
import { postProtected } from '@/Lib/recaptcha';
import StoreLayout from '@/Components/Layout/StoreLayout.vue';
import AppLink from '@/Components/UI/AppLink.vue';
import LegalLink from '@/Components/UI/LegalLink.vue';
import ClearBagButton from '@/Components/UI/ClearBagButton.vue';
import CheckoutAccount from '@/Components/Checkout/CheckoutAccount.vue';
import FormField from '@/Components/UI/FormField.vue';
import AppSelect, { type SelectOption } from '@/Components/UI/AppSelect.vue';
import AppDatePicker from '@/Components/UI/AppDatePicker.vue';
import PhoneField from '@/Components/UI/PhoneField.vue';
import { usePageTitle } from '@/Composables/usePageTitle';
import { useArtistAvailability } from '@/Composables/useArtistAvailability';
import { CHECKOUT_DRAFT_KEY, CHECKOUT_STEP_KEY, useShop } from '@/Stores/useShop';
import { formatMoney } from '@/Lib/pricing';
import { tomorrowStoreDateInput } from '@/Lib/dateLocale';
import { occasionExtrasError, selectionConfigurationError, tierRequiresArtist } from '@/Lib/selection';
import {
    allOccasionCollections, allPackages, artists, artistServiceLabel, artistServiceSelection, canonicalProduct,
    localizedProduct, occasionPackageServiceLabel, pageProps,
} from '@/Lib/data';
import { navigate, previewMode } from '@/Lib/environment';
import { formatDisplayDate, t } from '@/Lib/i18n';
import { serverMessage } from '@/Lib/serverMessages';
import type { CartItem, CartTotals, Currency } from '@/Types';

interface CheckoutForm {
    buyerName: string;
    buyerEmail: string;
    buyerPhone: string;
    buyerCountry: string;
    buyerCity: string;
    recipientName: string;
    recipientPhone: string;
    recipientEmail: string;
    alternatePhone: string;
    deliveryCity: string;
    subCity: string;
    address: string;
    landmark: string;
    deliveryDate: string;
    deliveryTimeWindow: string;
    giftMessage: string;
    deliveryInstructions: string;
    isAnonymous: boolean;
    agree: boolean;
}

interface CheckoutErrorMeta {
    label: string;
    step: 1 | 2 | 3 | null;
    fieldId?: string;
}

const checkoutErrorMeta: Record<string, CheckoutErrorMeta> = {
    buyerName: { label: 'Sender name', step: 1, fieldId: 'buyer-name' },
    buyerEmail: { label: 'Sender email', step: 1, fieldId: 'buyer-email' },
    buyerPhone: { label: 'Sender phone', step: 1, fieldId: 'buyer-phone' },
    buyerCountry: { label: 'Sender country', step: 1, fieldId: 'buyer-country' },
    buyerCity: { label: 'Sender city', step: 1, fieldId: 'buyer-city' },
    recipientName: { label: 'Recipient name', step: 2, fieldId: 'recipient-name' },
    recipientPhone: { label: 'Recipient phone', step: 2, fieldId: 'recipient-phone' },
    recipientEmail: { label: 'Recipient email', step: 2, fieldId: 'recipient-email' },
    alternatePhone: { label: 'Alternate phone', step: 2, fieldId: 'alternate-phone' },
    deliveryCity: { label: 'Delivery city', step: 2, fieldId: 'delivery-city' },
    subCity: { label: 'Sub-city / area', step: 2, fieldId: 'sub-city' },
    address: { label: 'Delivery address', step: 2, fieldId: 'address' },
    landmark: { label: 'Nearby landmark', step: 2, fieldId: 'landmark' },
    deliveryDate: { label: 'Delivery date', step: 2, fieldId: 'delivery-date' },
    deliveryTimeWindow: { label: 'Delivery time window', step: 2, fieldId: 'time-window' },
    giftMessage: { label: 'Gift message', step: 2, fieldId: 'gift-message' },
    deliveryInstructions: { label: 'Delivery instructions', step: 2, fieldId: 'instructions' },
    isAnonymous: { label: 'Sender preference', step: 2, fieldId: 'anonymous' },
    agree: { label: 'Terms and privacy policy', step: 3, fieldId: 'checkout-agree' },
    checkout: { label: 'Checkout', step: null },
    recaptcha_token: { label: 'Secure verification', step: null },
};

const serverCheckoutFieldMap: Record<string, string> = {
    'buyer.name': 'buyerName',
    'buyer.email': 'buyerEmail',
    'buyer.phone': 'buyerPhone',
    'buyer.country': 'buyerCountry',
    'buyer.city': 'buyerCity',
    'recipient.name': 'recipientName',
    'recipient.email': 'recipientEmail',
    'recipient.phone': 'recipientPhone',
    'recipient.alternate_phone': 'alternatePhone',
    'delivery.city': 'deliveryCity',
    'delivery.sub_city': 'subCity',
    'delivery.address': 'address',
    'delivery.landmark': 'landmark',
    'delivery.date': 'deliveryDate',
    'delivery.time_window': 'deliveryTimeWindow',
    'delivery.instructions': 'deliveryInstructions',
    gift_message: 'giftMessage',
    is_anonymous: 'isAnonymous',
};

type CheckoutDraft = Partial<Omit<CheckoutForm, 'agree'>>;
const draftStringFields = [
    'buyerName', 'buyerEmail', 'buyerPhone', 'buyerCountry', 'buyerCity',
    'recipientName', 'recipientPhone', 'recipientEmail', 'alternatePhone',
    'deliveryCity', 'subCity', 'address', 'landmark', 'deliveryDate',
    'deliveryTimeWindow', 'giftMessage', 'deliveryInstructions',
] as const;

function readCheckoutDraft(): CheckoutDraft {
    try {
        const value = JSON.parse(sessionStorage.getItem(CHECKOUT_DRAFT_KEY) || 'null') as unknown;
        if (!value || typeof value !== 'object' || Array.isArray(value)) return {};
        const record = value as Record<string, unknown>;
        const draft: CheckoutDraft = {};
        for (const key of draftStringFields) {
            if (typeof record[key] === 'string') Object.assign(draft, { [key]: record[key] });
        }
        if (typeof record.isAnonymous === 'boolean') draft.isAnonymous = record.isAnonymous;
        return draft;
    } catch {
        return {};
    }
}

function readCheckoutStep(hasItems: boolean): number {
    try {
        const stored = Number(sessionStorage.getItem(CHECKOUT_STEP_KEY));
        return hasItems && Number.isInteger(stored) && stored >= 1 && stored <= 3 ? stored : 1;
    } catch {
        return 1;
    }
}

function emptyCheckoutForm(buyerMode: 'local' | 'diaspora', deliveryDate: string | null): CheckoutForm {
    return {
        buyerName: '', buyerEmail: '', buyerPhone: '', buyerCountry: buyerMode === 'local' ? 'Ethiopia' : '', buyerCity: 'Addis Ababa',
        recipientName: '', recipientPhone: '', recipientEmail: '', alternatePhone: '',
        deliveryCity: 'Addis Ababa', subCity: 'Bole', address: '', landmark: '', deliveryDate: deliveryDate ?? '', deliveryTimeWindow: '10:00 - 12:00',
        giftMessage: '', deliveryInstructions: '', isAnonymous: false, agree: false,
    };
}

interface QuoteResponse {
    currency: Currency;
    occasion: { id: number; slug: string; name: string };
    package: { id: number; name: string; unit_price: number };
    service_package: { id: number; name: string; unit_price: number };
    artist: { id: number; name: string; service_id: number; service_name: string; service_reference?: string; unit_price: number } | null;
    subtotal: number;
    package_fee: number;
    service_fee: number;
    artist_fee: number;
    delivery_fee: number;
    bundle_delivery_fee: number;
    service_delivery_fee: number;
    total: number;
    items: Array<{
        product_id: number;
        quantity: number;
        selected_options: Record<string, number>;
        total: number;
        locked: boolean;
        package_item_id: number | null;
    }>;
    message?: string;
    errors?: Record<string, string[]>;
}

usePageTitle('Secure Checkout');
const page = pageProps();
const authenticatedUser = computed(() => page.auth?.user ?? null);
const isAuthenticated = computed(() => !!authenticatedUser.value);
const accountRequired = computed(() => !previewMode && !isAuthenticated.value);
const demoPayment = computed(() => previewMode || page.paymentMode === 'demo');
const paymentNoticeTitle = computed(() => previewMode ? t('Static preview simulation · no real payment') : t('Local demo checkout · no real payment'));
const paymentNoticeBody = computed(() => previewMode
    ? t('Continue to a clearly marked demo tracking page. No order is sent to Laravel, no Chapa request is made, and no money moves.')
    : t('You’ll review a clearly marked simulator. It never contacts Chapa or moves money, and it cannot run in production.'));
const paymentButtonLabel = computed(() => previewMode ? t('Explore Demo Tracking') : demoPayment.value ? t('Continue to Demo Payment') : t('Continue to Payment'));
const {
    state, itemCount, selectionCount,
    subtotal: estimatedSubtotal, packageFee: estimatedPackageFee, serviceFee: estimatedServiceFee,
    artistFee: estimatedArtistFee, bundleDeliveryFee: estimatedBundleDeliveryFee,
    serviceDeliveryFee: estimatedServiceDeliveryFee, total: estimatedTotal,
    unitPrice, removeItem, removePackage, removeArtist, clearCart, setCurrency,
} = useShop();

for (const item of state.items) item.product = canonicalProduct(item.product);

const selectedOccasion = computed(() => allOccasionCollections().find((occasion) => occasion.slug === state.config.occasionSlug));
const selectedPackage = computed(() => allPackages().find((item) => item.slug === state.config.packageSlug && item.type === 'gift_bundle'));
const selectedServicePackage = computed(() => allPackages().find((item) => item.slug === state.config.servicePackageSlug && item.type === 'service_tier'));
const selectedArtist = computed(() => artists().find((item) => item.id === state.config.artistId));
const selectedServiceOffer = computed(() => selectedArtist.value
    ? artistServiceSelection(selectedArtist.value, state.config.artistServiceId, state.config.artistService)
    : undefined);
const artistRequired = computed(() => tierRequiresArtist(selectedServicePackage.value));
const reviewHref = computed(() => selectedOccasion.value ? `/occasions/${selectedOccasion.value.slug}` : '/#occasions');

// OrderPricing returns administrator-preset lines first, followed by submitted
// extras in their original order. Keep the display in precisely that order.
const displayItems = computed(() => {
    const items = state.items.map((item) => ({ ...item, product: localizedProduct(item.product) }));
    const presetOrder = new Map((selectedPackage.value?.includedItems ?? []).map((entry, index) => [entry.id, index]));
    return [
        ...items.filter((item) => item.packageSlug === state.config.packageSlug).sort((a, b) => (
            (presetOrder.get(a.packageItemId ?? 0) ?? 9999) - (presetOrder.get(b.packageItemId ?? 0) ?? 9999)
        )),
        ...items.filter((item) => !item.packageSlug),
    ];
});
const staleLockedLines = computed(() => state.items.some((item) => item.packageSlug && item.packageSlug !== state.config.packageSlug));
const configurationError = computed(() => selectionConfigurationError(
    state.config, selectedPackage.value, selectedArtist.value, t, selectedServicePackage.value, selectedOccasion.value,
) ?? occasionExtrasError(state.items, selectedPackage.value, selectedOccasion.value, t)
 ?? (staleLockedLines.value ? t('The bag contains gifts from another bundle. Return to the occasion and review the selection.') : null));

const serverQuote = ref<CartTotals | null>(null);
const serverItemTotals = ref<number[]>([]);
const quotedKey = ref('');
const quoting = ref(false);
const quoteError = ref('');
const quoteErrors = ref<Record<string, string[]>>({});
let quoteTimer: number | undefined;
let quoteVersion = 0;
const checkoutKey = ref(window.crypto.randomUUID());
const step = ref(readCheckoutStep(state.items.length > 0));
watch(step, (current) => {
    try {
        sessionStorage.setItem(CHECKOUT_STEP_KEY, String(current));
    } catch {
        // Authentication still preserves the form when storage is unavailable.
    }
}, { immediate: true });
const errors = ref<Record<string, string>>({});
const submitting = ref(false);
const initialBuyerMode: 'local' | 'diaspora' = state.currency === 'USD' ? 'diaspora' : 'local';
const buyerMode = ref<'local' | 'diaspora'>(initialBuyerMode);
const saveRecipient = ref(true);
const draft = readCheckoutDraft();
const account = authenticatedUser.value;
const accountDefaults = account ? {
    buyerName: account.name,
    buyerEmail: account.email,
    ...(account.phone ? { buyerPhone: account.phone } : {}),
    ...(account.country ? { buyerCountry: account.country } : {}),
} : {};
const form = reactive<CheckoutForm>({ ...emptyCheckoutForm(initialBuyerMode, state.config.deliveryDate), ...draft, ...accountDefaults, agree: false });

watch(authenticatedUser, (user) => {
    if (!user) return;
    // A preserved guest draft may have used a different email from the account
    // chosen on the embedded login/register form. Adopt the canonical identity
    // as soon as Inertia shares the authenticated user, without resetting step,
    // recipient, delivery, bag, or review state.
    form.buyerName = user.name;
    form.buyerEmail = user.email;
    if (user.phone) form.buyerPhone = user.phone;
    if (user.country) form.buyerCountry = user.country;
    errors.value = {};
});

watch(() => form, (current) => {
    const value: Record<string, unknown> = { ...current };
    delete value.agree;
    try {
        sessionStorage.setItem(CHECKOUT_DRAFT_KEY, JSON.stringify(value));
    } catch {
        // Checkout remains usable when browser storage is blocked.
    }
}, { deep: true, immediate: true });
watch(() => [form, buyerMode.value, state.currency, state.items, state.config], () => {
    checkoutKey.value = window.crypto.randomUUID();
}, { deep: true });
watch(() => form.deliveryDate, (date) => {
    state.config.deliveryDate = date || null;
    delete errors.value.deliveryDate;
}, { immediate: true });

const minDate = tomorrowStoreDateInput();
const hasShippableItems = computed(() => !!selectedPackage.value && !!selectedServicePackage.value && displayItems.value.length > 0);
const quoteItems = computed(() => state.items.filter((item) => !item.packageSlug).map((item) => ({
    product_id: item.product.id, quantity: item.quantity, options: item.selectedOptions,
})));
const quoteBody = computed(() => ({
    currency: state.currency,
    items: quoteItems.value,
    checkout_mode: 'occasion_bundle',
    package_slug: state.config.packageSlug,
    service_package_slug: state.config.servicePackageSlug,
    occasion_slug: state.config.occasionSlug,
    artist_id: artistRequired.value ? state.config.artistId : null,
    artist_service_id: artistRequired.value ? state.config.artistServiceId ?? selectedServiceOffer.value?.serviceId ?? null : null,
    artist_service: artistRequired.value ? selectedServiceOffer.value?.name ?? state.config.artistService : null,
    delivery: { date: state.config.deliveryDate },
}));
const availabilityEnabled = computed(() => !previewMode && artistRequired.value
    && !!selectedArtist.value && !!selectedServiceOffer.value && !!selectedPackage.value
    && !!selectedServicePackage.value && !!selectedOccasion.value);
const {
    unavailableDates: disabledArtistDates, errors: availabilityErrors,
    error: availabilityError, loading: availabilityLoading, refresh: refreshAvailability,
} = useArtistAvailability(
    quoteBody,
    availabilityEnabled,
    computed(() => selectedArtist.value?.unavailableDates),
);
const reviewErrorValues = computed(() => {
    const combined = { ...errors.value };
    for (const source of [availabilityErrors.value, quoteErrors.value]) {
        for (const [serverKey, messages] of Object.entries(source)) {
            const key = ['delivery.date', 'availability'].includes(serverKey)
                ? 'deliveryDate'
                : serverCheckoutFieldMap[serverKey] ?? 'checkout';
            const message = messages.join(' ');
            combined[key] = [combined[key], message].filter(Boolean).join(' ');
        }
    }
    const fieldMessages = [...Object.values(availabilityErrors.value), ...Object.values(quoteErrors.value)].flat();
    if (quoteError.value && !fieldMessages.includes(quoteError.value) && !combined.checkout?.includes(quoteError.value)) {
        combined.checkout = [combined.checkout, quoteError.value].filter(Boolean).join(' ');
    }
    return combined;
});
const reviewErrors = computed(() => Object.entries(reviewErrorValues.value)
    .filter(([, message]) => !!message)
    .map(([key, message]) => ({
        key,
        message,
        label: checkoutErrorMeta[key]?.label ?? key.replace(/[._-]+/g, ' ').replace(/^./, (letter) => letter.toUpperCase()),
        step: checkoutErrorMeta[key]?.step ?? null,
    })));
const quoteKey = computed(() => JSON.stringify(quoteBody.value));
const quoteCurrent = computed(() => !!serverQuote.value && quotedKey.value === quoteKey.value
    && serverQuote.value.currency === state.currency && !configurationError.value);
const canSubmit = computed(() => hasShippableItems.value && !configurationError.value
    && !availabilityError.value && !availabilityLoading.value && !submitting.value && !quoting.value
    && (previewMode || (isAuthenticated.value && quoteCurrent.value)));
const subtotal = computed(() => quoteCurrent.value ? serverQuote.value!.subtotal : estimatedSubtotal.value);
const packageFee = computed(() => quoteCurrent.value ? serverQuote.value!.packageFee : estimatedPackageFee.value);
const serviceFee = computed(() => quoteCurrent.value ? serverQuote.value!.serviceFee : estimatedServiceFee.value);
const artistFee = computed(() => quoteCurrent.value ? serverQuote.value!.artistFee : estimatedArtistFee.value);
const bundleDeliveryFee = computed(() => quoteCurrent.value ? serverQuote.value!.bundleDeliveryFee : estimatedBundleDeliveryFee.value);
const serviceDeliveryFee = computed(() => quoteCurrent.value ? serverQuote.value!.serviceDeliveryFee : estimatedServiceDeliveryFee.value);
const total = computed(() => quoteCurrent.value ? serverQuote.value!.total : estimatedTotal.value);

const countryOptions: SelectOption[] = ['Ethiopia', 'United States', 'Canada', 'United Kingdom', 'Germany', 'United Arab Emirates', 'Australia', 'Other'].map((value) => ({ label: value, value }));
const cityOptions: SelectOption[] = ['Addis Ababa', 'Adama', 'Hawassa', 'Bahir Dar', 'Dire Dawa', 'Mekelle', 'Jimma', 'Gondar'].map((value) => ({ label: value, value }));
const timeOptions: SelectOption[] = ['08:00 - 10:00', '10:00 - 12:00', '12:00 - 14:00', '14:00 - 16:00', '16:00 - 18:00'].map((value) => ({ label: value, value }));
const senderOptions: SelectOption[] = [{ label: 'Include my name', value: false }, { label: 'Send anonymously', value: true }];
const buyerPhoneCountry = computed(() => ({
    Ethiopia: 'ET', 'United States': 'US', Canada: 'CA', 'United Kingdom': 'GB', Germany: 'DE', 'United Arab Emirates': 'AE', Australia: 'AU',
}[form.buyerCountry] ?? (buyerMode.value === 'local' ? 'ET' : 'US')));
const hasDeliveryDetails = computed(() => Boolean(form.recipientName || form.recipientPhone || form.address || form.landmark || form.deliveryDate || form.giftMessage || form.deliveryInstructions || form.alternatePhone || form.recipientEmail || form.isAnonymous));

function xsrfToken(): string {
    const cookie = document.cookie.split('; ').find((entry) => entry.startsWith('XSRF-TOKEN='));
    return cookie ? decodeURIComponent(cookie.slice(cookie.indexOf('=') + 1)) : '';
}
function optionKey(options: Record<string, number>): string {
    return JSON.stringify(Object.entries(options)
        .map(([key, value]): [number, number] => [Number(key), Number(value)])
        .sort((a, b) => a[0] - b[0]));
}
function validateQuoteLines(result: QuoteResponse): number[] {
    const lines = displayItems.value;
    if (result.occasion.slug !== state.config.occasionSlug
        || String(result.package.id) !== String(selectedPackage.value?.id)
        || String(result.service_package.id) !== String(selectedServicePackage.value?.id)
        || (result.artist?.id ?? null) !== (artistRequired.value ? state.config.artistId : null)
        || (result.artist?.service_id ?? null) !== (artistRequired.value ? selectedServiceOffer.value?.serviceId ?? state.config.artistServiceId : null)
        || (result.artist?.service_name ?? null) !== (artistRequired.value ? selectedServiceOffer.value?.name ?? state.config.artistService : null)
        || result.items.length !== lines.length) {
        throw new Error(t('The server returned a different occasion selection. Review your bundle and try again.'));
    }
    return result.items.map((line, index) => {
        const local = lines[index]!;
        if (line.product_id !== local.product.id || line.quantity !== local.quantity
            || line.locked !== !!local.locked || (line.package_item_id ?? null) !== (local.packageItemId ?? null)
            || optionKey(line.selected_options ?? {}) !== optionKey(local.selectedOptions)) {
            throw new Error(t('The server normalized a gift differently. Review the updated bundle before continuing.'));
        }
        return Number(line.total);
    });
}

async function refreshQuote(): Promise<boolean> {
    const version = ++quoteVersion;
    const key = quoteKey.value;
    serverQuote.value = null;
    serverItemTotals.value = [];
    quotedKey.value = '';
    quoteError.value = '';
    quoteErrors.value = {};
    if (configurationError.value) {
        quoteError.value = configurationError.value;
        quoting.value = false;
        return false;
    }
    if (!hasShippableItems.value || previewMode) {
        quoting.value = false;
        return previewMode && hasShippableItems.value;
    }
    quoting.value = true;
    try {
        const response = await fetch('/api/v1/cart/calculate', {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
            body: key,
        });
        const result = await response.json() as QuoteResponse;
        if (version !== quoteVersion) return false;
        if (!response.ok) {
            quoteErrors.value = result.errors ?? {};
            quoteError.value = Object.values(result.errors ?? {}).flat()[0]
                ?? result.message ?? t('The exact total could not be calculated.');
            return false;
        }
        const itemTotals = validateQuoteLines(result);
        serverQuote.value = {
            currency: result.currency,
            subtotal: Number(result.subtotal),
            packageFee: Number(result.package_fee),
            serviceFee: Number(result.service_fee),
            artistFee: Number(result.artist_fee),
            deliveryFee: Number(result.delivery_fee),
            bundleDeliveryFee: Number(result.bundle_delivery_fee),
            serviceDeliveryFee: Number(result.service_delivery_fee),
            total: Number(result.total),
        };
        serverItemTotals.value = itemTotals;
        quotedKey.value = key;
        return true;
    } catch (exception) {
        if (version === quoteVersion) quoteError.value = exception instanceof Error ? exception.message : t('The exact total could not be calculated.');
        return false;
    } finally {
        if (version === quoteVersion) quoting.value = false;
    }
}
function scheduleQuote(): void {
    quoteVersion++;
    serverQuote.value = null;
    serverItemTotals.value = [];
    quotedKey.value = '';
    quoting.value = false;
    quoteError.value = '';
    quoteErrors.value = {};
    if (quoteTimer) window.clearTimeout(quoteTimer);
    quoteTimer = window.setTimeout(() => void refreshQuote(), 250);
}
watch(quoteKey, () => {
    delete errors.value.checkout;
    scheduleQuote();
}, { immediate: true });
onBeforeUnmount(() => {
    quoteVersion++;
    if (quoteTimer) window.clearTimeout(quoteTimer);
});

function itemTotal(index: number, fallback: number): number {
    return quoteCurrent.value ? serverItemTotals.value[index] ?? fallback : fallback;
}
function itemOptions(item: CartItem): string[] {
    return localizedProduct(item.product).attributes.flatMap((attribute) => {
        const option = attribute.options.find((candidate) => candidate.id === Number(item.selectedOptions[attribute.id]));
        return option ? [`${attribute.name}: ${option.label}`] : [];
    });
}
function setBuyerMode(mode: 'local' | 'diaspora'): void {
    buyerMode.value = mode;
    form.buyerCountry = mode === 'local' ? 'Ethiopia' : '';
    setCurrency(mode === 'local' ? 'ETB' : 'USD');
}
function toggleCheckoutCurrency(): void {
    setBuyerMode(state.currency === 'ETB' ? 'diaspora' : 'local');
}
watch(() => state.currency, (currency) => {
    const mode = currency === 'ETB' ? 'local' : 'diaspora';
    if (buyerMode.value !== mode) {
        buyerMode.value = mode;
        form.buyerCountry = mode === 'local' ? 'Ethiopia' : '';
    }
});

function validPhone(value: string, country: CountryCode, required = true): boolean {
    const phone = value.trim();
    if (!phone) return !required;
    try {
        return parsePhoneNumberFromString(phone, country)?.isValid() ?? false;
    } catch {
        return false;
    }
}

function focusCheckoutField(key: string): void {
    const meta = checkoutErrorMeta[key];
    if (!meta) return;
    if (meta.step) step.value = meta.step;
    void nextTick(() => {
        const field = meta.fieldId ? document.getElementById(meta.fieldId) as HTMLElement | null : null;
        field?.focus();
        field?.scrollIntoView?.({ behavior: 'smooth', block: 'center' });
    });
}

async function revealReviewErrors(): Promise<void> {
    await nextTick();
    if (step.value !== 3 || !reviewErrors.value.length) return;
    const summary = document.getElementById('checkout-review-errors');
    summary?.scrollIntoView?.({ behavior: 'smooth', block: 'center' });
}

function validationText(value: unknown): string {
    if (Array.isArray(value)) return value.map(validationText).filter(Boolean).join(' ');
    return typeof value === 'string' ? value : String(value ?? '');
}

function applyServerErrors(serverErrors: Record<string, unknown>): void {
    const next: Record<string, string> = {};
    const general: string[] = [];
    for (const [serverKey, value] of Object.entries(serverErrors)) {
        const message = validationText(value);
        if (!message) continue;
        const key = serverCheckoutFieldMap[serverKey]
            ?? (checkoutErrorMeta[serverKey] ? serverKey : null);
        if (key) {
            next[key] = [next[key], message].filter(Boolean).join(' ');
        } else {
            general.push(message);
        }
    }
    if (general.length) next.checkout = [...(next.checkout ? [next.checkout] : []), ...general].join(' ');
    errors.value = next;
    void revealReviewErrors();
}

function validateStep(current: number): Record<string, string> {
    const next: Record<string, string> = {};
    if (current === 1) {
        if (!form.buyerName.trim()) next.buyerName = 'Enter the buyer’s full name.';
        if (!/^\S+@\S+\.\S+$/.test(form.buyerEmail)) next.buyerEmail = 'Enter a valid email address.';
        if (!validPhone(form.buyerPhone, buyerPhoneCountry.value as CountryCode)) next.buyerPhone = 'Enter a valid phone number.';
        if (!form.buyerCountry) next.buyerCountry = 'Select your country.';
    }
    if (current === 2) {
        if (!form.recipientName.trim()) next.recipientName = 'Enter the recipient’s full name.';
        if (!validPhone(form.recipientPhone, 'ET')) next.recipientPhone = 'Enter a valid recipient phone number.';
        if (form.recipientEmail && !/^\S+@\S+\.\S+$/.test(form.recipientEmail)) next.recipientEmail = 'Enter a valid recipient email address.';
        if (!validPhone(form.alternatePhone, 'ET', false)) next.alternatePhone = 'Enter a valid alternate phone number.';
        if (!form.deliveryCity) next.deliveryCity = 'Choose a delivery city.';
        if (!form.address.trim()) next.address = 'Enter a delivery address or helpful location.';
        if (!form.deliveryDate) next.deliveryDate = 'Choose a delivery date.';
        else if (form.deliveryDate < minDate) next.deliveryDate = 'Choose a future delivery date.';
        if (artistRequired.value && disabledArtistDates.value.includes(form.deliveryDate)) next.deliveryDate = 'The selected artist is unavailable for this exact configuration on this date.';
        if (!form.deliveryTimeWindow) next.deliveryTimeWindow = 'Choose a delivery time window.';
        state.config.deliveryDate = form.deliveryDate;
    }
    if (current === 3 && !form.agree) next.agree = 'Please accept the terms to continue.';
    return next;
}
function nextStep(): void {
    errors.value = validateStep(step.value);
    const firstError = Object.keys(errors.value)[0];
    if (!firstError) {
        step.value = Math.min(3, step.value + 1);
        window.scrollTo({ top: 0, behavior: 'smooth' });
    } else {
        focusCheckoutField(firstError);
    }
}
function payload() {
    return {
        checkout_key: checkoutKey.value,
        buyer_mode: buyerMode.value, currency: state.currency,
        buyer: { name: form.buyerName, email: form.buyerEmail, phone: form.buyerPhone, country: form.buyerCountry, city: form.buyerCity },
        recipient: { name: form.recipientName, phone: form.recipientPhone, email: form.recipientEmail, alternate_phone: form.alternatePhone, save: saveRecipient.value },
        delivery: { city: form.deliveryCity, sub_city: form.subCity, address: form.address, landmark: form.landmark, date: form.deliveryDate, time_window: form.deliveryTimeWindow, instructions: form.deliveryInstructions },
        gift_message: form.giftMessage, is_anonymous: form.isAnonymous,
        items: quoteItems.value,
        checkout_mode: 'occasion_bundle',
        package_slug: state.config.packageSlug,
        service_package_slug: state.config.servicePackageSlug,
        occasion_slug: state.config.occasionSlug,
        artist_id: artistRequired.value ? state.config.artistId : null,
        artist_service_id: artistRequired.value ? state.config.artistServiceId ?? selectedServiceOffer.value?.serviceId ?? null : null,
        artist_service: artistRequired.value ? selectedServiceOffer.value?.name ?? state.config.artistService : null,
    };
}
function handleBagCleared(): void {
    step.value = 1;
    errors.value = {};
    submitting.value = false;
}
function removeServiceTier(): void {
    state.config.servicePackageSlug = null;
    state.config.artistId = null;
    state.config.artistServiceId = null;
    state.config.artistService = null;
}

async function submitOrder(): Promise<void> {
    errors.value = { ...validateStep(1), ...validateStep(2), ...validateStep(3) };
    if (configurationError.value) errors.value.checkout = configurationError.value;
    if (Object.keys(reviewErrorValues.value).length) {
        void revealReviewErrors();
        return;
    }
    if (!canSubmit.value) {
        void revealReviewErrors();
        return;
    }
    if (previewMode) {
        sessionStorage.setItem('kima-last-order', JSON.stringify({ ...payload(), order_number: 'KG-DEMO-1001', total: total.value }));
        clearCart();
        navigate('/track-order?order=KG-DEMO-1001&demo=1');
        return;
    }
    if (!previewMode && !isAuthenticated.value) {
        step.value = 3;
        errors.value.checkout = t('Sign in or create an account before continuing to payment. Your checkout details are saved.');
        window.scrollTo({ top: 0, behavior: 'smooth' });
        return;
    }
    submitting.value = true;
    const quoteAccepted = quoteCurrent.value || await refreshQuote();
    if (!quoteAccepted || !quoteCurrent.value) {
        errors.value.checkout = quoteError.value || t('The order changed while its total was being calculated. Please review the updated total and try again.');
        submitting.value = false;
        void revealReviewErrors();
        return;
    }
    if (availabilityEnabled.value && !await refreshAvailability()) {
        submitting.value = false;
        void revealReviewErrors();
        return;
    }
    if (availabilityError.value || availabilityLoading.value || quoting.value
        || configurationError.value || !quoteCurrent.value) {
        submitting.value = false;
        void revealReviewErrors();
        return;
    }
    postProtected('checkout', '/checkout', payload(), {
        onError: (serverErrors) => {
            applyServerErrors(serverErrors);
            submitting.value = false;
        },
        onFinish: () => { submitting.value = false; },
    });
}
</script>

<template>
    <StoreLayout>
        <section class="border-b border-charcoal/10 bg-white"><div class="site-container flex flex-col justify-between gap-5 py-6 sm:flex-row sm:items-center"><div><p class="eyebrow">{{ t('Almost there') }}</p><h1 class="mt-2 font-display text-4xl text-emerald-dark">{{ t('Secure Checkout') }}</h1></div><div class="flex items-center gap-2 text-[11px] font-semibold"><template v-for="(label, index) in ['Buyer', 'Recipient', 'Review']" :key="label"><span class="flex items-center gap-2" :class="step >= index + 1 ? 'text-emerald-dark' : 'text-charcoal/35'"><span class="flex h-7 w-7 items-center justify-center rounded-full" :class="step >= index + 1 ? 'bg-emerald text-ivory' : 'bg-charcoal/10'"><IconLabel v-if="step > index + 1" icon="check" /><template v-else>{{ index + 1 }}</template></span>{{ t(label) }}</span><span v-if="index < 2" class="h-px w-5 bg-charcoal/15 sm:w-8" /></template></div></div></section>

        <section class="bg-ivory py-7 lg:py-10"><div class="site-container grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_400px]">
            <div class="checkout-form min-w-0">
                <p v-if="errors.checkout" class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm leading-6 text-red-700" role="alert">{{ serverMessage(errors.checkout) }}</p>
                <p v-if="page.flash?.success" class="mb-5 rounded-xl border border-emerald/20 bg-emerald/5 px-4 py-3 text-sm leading-6 text-emerald-dark" role="status">{{ t(page.flash.success) }}</p>
                <p v-if="page.flash?.warning" class="mb-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm leading-6 text-amber-800" role="alert">{{ t(page.flash.warning) }}</p>
                <p v-if="previewMode" class="mb-5 rounded-xl border border-gold/35 bg-gold/10 px-4 py-3 text-xs leading-6 text-charcoal/65"><strong class="text-emerald-dark">{{ t('Static preview only:') }}</strong> {{ t('checkout and tracking use simulated browser data. Nothing is sent to Laravel or Chapa, and no real charge or purchase occurs.') }}</p>

                <div v-if="step === 1" class="form-section p-5 sm:p-6" data-hero>
                    <div class="mb-5"><h2 class="font-display text-2xl text-emerald-dark">{{ t('Who is sending this love?') }}</h2><p class="mt-1 text-xs leading-5 text-charcoal/50">{{ t('We’ll send order updates and the receipt to these details.') }}</p></div>
                    <div class="mb-5 grid grid-cols-2 rounded-xl bg-cream p-1"><button type="button" class="rounded-lg px-3 py-2.5 text-xs font-bold transition" :class="buyerMode === 'local' ? 'bg-white text-emerald-dark shadow-sm' : 'text-charcoal/50'" @click="setBuyerMode('local')"><IconLabel :text="t('🇪🇹 Buying in Ethiopia')" icon="flag-et" /></button><button type="button" class="rounded-lg px-3 py-2.5 text-xs font-bold transition" :class="buyerMode === 'diaspora' ? 'bg-white text-emerald-dark shadow-sm' : 'text-charcoal/50'" @click="setBuyerMode('diaspora')"><IconLabel :text="t('🌍 Buying from abroad')" icon="globe" /></button></div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField label="Full name" for="buyer-name" required :error="serverMessage(errors.buyerName)" class="sm:col-span-2"><input id="buyer-name" v-model="form.buyerName" class="field" autocomplete="name" :placeholder="t('Your full name')" :readonly="isAuthenticated" /></FormField>
                        <FormField label="Email address" for="buyer-email" required :error="serverMessage(errors.buyerEmail)"><input id="buyer-email" v-model="form.buyerEmail" type="email" class="field" autocomplete="email" placeholder="you@example.com" :readonly="isAuthenticated" /></FormField>
                        <FormField label="Phone / WhatsApp" for="buyer-phone" required :error="serverMessage(errors.buyerPhone)"><PhoneField id="buyer-phone" v-model="form.buyerPhone" :default-country="buyerPhoneCountry" :required="true" autocomplete="tel" :aria-label="t('Buyer phone or WhatsApp')" /></FormField>
                        <FormField label="Country" for="buyer-country" required :error="serverMessage(errors.buyerCountry)"><AppSelect id="buyer-country" v-model="form.buyerCountry" :options="countryOptions" :disabled="buyerMode === 'local'" placeholder="Select country" /></FormField>
                        <FormField label="City" for="buyer-city" optional><input id="buyer-city" v-model="form.buyerCity" class="field" autocomplete="address-level2" /></FormField>
                    </div>
                    <p v-if="isAuthenticated" class="mt-3 text-xs leading-5 text-emerald-dark">{{ t('Ordering as {email}. Your account name and email are used for this order.', { email: authenticatedUser?.email ?? '' }) }}</p>
                    <div v-if="buyerMode === 'diaspora'" class="mt-5 rounded-xl border border-gold/30 bg-gold/10 p-3 text-[11px] leading-5 text-charcoal/65"><strong class="text-emerald-dark">{{ t('Paying from abroad?') }}</strong> {{ t('Your order switches to USD automatically. Your recipient still receives everything in Ethiopia.') }}</div>
                    <button type="button" class="btn-forest mt-6 w-full sm:w-auto" @click="nextStep"><IconLabel :text="t('Continue to Recipient →')" icon="arrow-right" /></button>
                </div>

                <div v-else-if="step === 2" class="form-section p-5 sm:p-6" data-hero>
                    <div class="mb-5"><h2 class="font-display text-2xl text-emerald-dark">{{ t('Where should the magic happen?') }}</h2><p class="mt-1 text-xs leading-5 text-charcoal/50">{{ t('Recipient and delivery details for this occasion surprise.') }}</p></div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField label="Recipient’s full name" for="recipient-name" required :error="serverMessage(errors.recipientName)"><input id="recipient-name" v-model="form.recipientName" class="field" autocomplete="off" :placeholder="t('Their full name')" /></FormField>
                        <FormField label="Recipient’s phone" for="recipient-phone" required :error="serverMessage(errors.recipientPhone)"><PhoneField id="recipient-phone" v-model="form.recipientPhone" default-country="ET" :required="true" :aria-label="t('Recipient phone')" /></FormField>
                        <FormField label="Recipient’s email" for="recipient-email" optional :error="serverMessage(errors.recipientEmail)"><input id="recipient-email" v-model="form.recipientEmail" type="email" class="field" autocomplete="off" /></FormField>
                        <FormField label="Alternate phone" for="alternate-phone" optional :error="serverMessage(errors.alternatePhone)"><PhoneField id="alternate-phone" v-model="form.alternatePhone" default-country="ET" :aria-label="t('Alternate recipient phone')" /></FormField>
                    </div>
                    <label class="mt-3 flex items-center gap-2 text-[11px] text-charcoal/55"><input v-model="saveRecipient" type="checkbox" class="h-4 w-4 accent-[#0d3b2e]" /> {{ t('Save recipient for my next order') }}</label>
                    <div class="my-5 h-px bg-charcoal/10" /><h3 class="mb-4 text-xs font-bold uppercase tracking-[.16em] text-gold-dark">{{ t('Delivery & personal touch') }}</h3>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField label="Delivery city" for="delivery-city" required :error="serverMessage(errors.deliveryCity)"><AppSelect id="delivery-city" v-model="form.deliveryCity" :options="cityOptions" /></FormField>
                        <FormField label="Sub-city / area" for="sub-city" optional><input id="sub-city" v-model="form.subCity" class="field" :placeholder="t('e.g. Bole')" /></FormField>
                        <FormField label="Delivery address" for="address" required :error="serverMessage(errors.address)" class="sm:col-span-2"><input id="address" v-model="form.address" class="field" autocomplete="street-address" :placeholder="t('Street, building, house number…')" /></FormField>
                        <FormField label="Nearby landmark" for="landmark" optional class="sm:col-span-2"><input id="landmark" v-model="form.landmark" class="field" :placeholder="t('A nearby place that helps our driver find them')" /></FormField>
                        <FormField label="Delivery date" for="delivery-date" required :error="serverMessage(reviewErrorValues.deliveryDate)"><AppDatePicker id="delivery-date" v-model="form.deliveryDate" :min-date="minDate" :disabled-dates="artistRequired ? disabledArtistDates : []" /></FormField>
                        <FormField label="Preferred time window" for="time-window" required :error="serverMessage(errors.deliveryTimeWindow)"><AppSelect id="time-window" v-model="form.deliveryTimeWindow" :options="timeOptions" :searchable="false" /></FormField>
                        <FormField label="Sender preference" for="anonymous"><AppSelect id="anonymous" v-model="form.isAnonymous" :options="senderOptions" :searchable="false" /></FormField>
                        <FormField label="Personal gift message" for="gift-message" optional :hint="t('{count}/500 characters', { count: form.giftMessage.length })" class="sm:col-span-2"><textarea id="gift-message" v-model="form.giftMessage" class="field min-h-20" maxlength="500" :placeholder="t('Write the words they’ll keep forever…')" /></FormField>
                        <FormField label="Delivery instructions" for="instructions" optional class="sm:col-span-2"><textarea id="instructions" v-model="form.deliveryInstructions" class="field min-h-16" :placeholder="t('Call on arrival, surprise them at work, coordinate with family…')" /></FormField>
                    </div>
                    <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-between"><button type="button" class="btn-outline" @click="step = 1"><IconLabel :text="t('← Back')" icon="arrow-left" /></button><button type="button" class="btn-forest" @click="nextStep"><IconLabel :text="t('Review Your Order →')" icon="arrow-right" /></button></div>
                </div>

                <div v-else class="form-section p-5 sm:p-6" data-hero>
                    <div class="mb-5"><h2 class="font-display text-2xl text-emerald-dark">{{ t('One last look') }}</h2><p class="mt-1 text-xs leading-5 text-charcoal/50">{{ t('Review the occasion, recipient, and delivery details before continuing to payment.') }}</p></div>
                    <div class="grid gap-4 sm:grid-cols-2"><div class="rounded-xl bg-cream/60 p-4"><div class="mb-2 flex justify-between"><h3 class="text-sm font-bold text-emerald-dark">{{ t('Buyer') }}</h3><button type="button" class="text-xs text-gold-dark underline" @click="step = 1">{{ t('Edit') }}</button></div><p class="text-sm">{{ form.buyerName }}</p><p class="mt-1 text-xs leading-5 text-charcoal/50">{{ form.buyerEmail }}<br />{{ form.buyerPhone }}<br />{{ form.buyerCity }}, {{ t(form.buyerCountry) }}</p></div><div class="rounded-xl bg-cream/60 p-4"><div class="mb-2 flex justify-between"><h3 class="text-sm font-bold text-emerald-dark">{{ t('Recipient') }}</h3><button type="button" class="text-xs text-gold-dark underline" @click="step = 2">{{ t('Edit') }}</button></div><p class="text-sm">{{ form.recipientName }}</p><p class="mt-1 text-xs leading-5 text-charcoal/50">{{ form.recipientPhone }}<br />{{ form.address }}, {{ form.subCity }}<br />{{ t(form.deliveryCity) }}</p></div></div>
                    <div class="mt-4 rounded-xl border border-charcoal/10 p-4"><div class="flex justify-between"><h3 class="text-sm font-bold text-emerald-dark">{{ t('Occasion & delivery') }}</h3><button type="button" class="text-xs text-gold-dark underline" @click="step = 2">{{ t('Edit delivery') }}</button></div><p class="mt-2 text-sm font-semibold text-emerald-dark">{{ selectedOccasion?.name }} · {{ selectedPackage?.name }} · {{ selectedServicePackage?.name }}</p><p class="mt-2 text-sm">{{ formatDisplayDate(form.deliveryDate) }} · {{ form.deliveryTimeWindow }}</p><p v-if="form.giftMessage" class="mt-3 border-l-2 border-gold pl-4 font-display text-lg italic text-charcoal/65">“{{ form.giftMessage }}”</p></div>
                    <CheckoutAccount v-if="accountRequired" class="mt-5" :initial-name="form.buyerName" :initial-email="form.buyerEmail" :initial-phone="form.buyerPhone" :initial-country="form.buyerCountry" />
                    <p v-else-if="isAuthenticated" class="mt-5 rounded-xl bg-emerald/5 px-4 py-3 text-xs leading-5 text-emerald-dark">{{ t('Your order will be attached to {email} and appear in your account history.', { email: authenticatedUser?.email ?? '' }) }}</p>
                    <div v-if="!accountRequired && demoPayment" class="mt-5 rounded-xl border border-gold/40 bg-gold/10 p-4"><h3 class="text-sm font-bold text-emerald-dark">{{ paymentNoticeTitle }}</h3><p class="mt-1 text-xs leading-5 text-charcoal/60">{{ paymentNoticeBody }}</p></div>
                    <div v-else-if="!accountRequired" class="mt-5 rounded-xl border border-gold/30 bg-gold/5 p-4"><div class="flex items-center gap-3"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-emerald text-lg text-gold"><IconLabel icon="diamond" /></span><div><h3 class="text-sm font-bold text-emerald-dark">{{ t('Pay securely with Chapa') }}</h3><p class="mt-1 text-[11px] leading-5 text-charcoal/50">{{ t('Card, mobile money, or bank transfer on Chapa’s secure checkout.') }}</p></div></div><div class="mt-3 flex items-center gap-2 text-[11px] font-semibold text-charcoal/55"><span class="text-emerald"><IconLabel icon="check" /></span> {{ t('ETB & USD supported') }} <span class="mx-1">·</span><span class="text-emerald"><IconLabel icon="check" /></span> {{ t('Server-verified payment') }}</div></div>
                    <label v-if="!accountRequired" class="mt-5 flex items-start gap-3 text-xs leading-5 text-charcoal/60"><input id="checkout-agree" v-model="form.agree" type="checkbox" class="mt-1 h-4 w-4 shrink-0 accent-[#0d3b2e]" /><span>{{ t('I confirm the recipient and delivery details are correct, and I agree to Kima’s') }} <LegalLink document="terms" class="font-semibold text-gold-dark underline">{{ t('terms') }}</LegalLink> {{ t('and') }} <LegalLink document="privacy" class="font-semibold text-gold-dark underline">{{ t('privacy policy') }}</LegalLink>{{ t('. They open here without clearing this form.') }}</span></label>
                    <p v-if="errors.agree" class="field-error">{{ serverMessage(errors.agree) }}</p><p v-if="configurationError" class="field-error mt-4" role="alert">{{ t(configurationError) }} <AppLink :href="reviewHref" class="font-bold underline">{{ t('Review selection') }}</AppLink></p>
                    <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-between"><button type="button" class="btn-outline" @click="step = 2"><IconLabel :text="t('← Back')" icon="arrow-left" /></button><button v-if="!accountRequired" type="button" class="btn-gold" :disabled="!canSubmit" @click="submitOrder">{{ submitting ? t('Preparing checkout…') : `${paymentButtonLabel} · ${formatMoney(total, state.currency)}` }}<IconLabel icon="arrow-right" /></button></div>
                </div>
            </div>

            <aside class="rounded-2xl border border-charcoal/10 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between gap-3"><h2 class="font-display text-2xl text-emerald-dark">{{ t('Your Selection') }}</h2><button type="button" class="text-[11px] font-bold text-gold-dark" @click="toggleCheckoutCurrency">{{ t('Pay in {currency}', { currency: state.currency === 'ETB' ? 'USD' : 'ETB' }) }}</button></div>
                <div class="checkout-summary mt-4 space-y-4">
                    <section v-if="selectedOccasion" class="rounded-xl bg-emerald-dark p-4 text-ivory"><p class="text-[10px] font-bold uppercase tracking-widest text-gold">{{ t('Occasion') }}</p><h3 class="mt-1 font-display text-xl">{{ selectedOccasion.name }}</h3><AppLink :href="reviewHref" class="mt-2 inline-flex items-center gap-1 text-[10px] font-bold text-gold underline underline-offset-4"><IconLabel :text="t('Review occasion bundle →')" /></AppLink></section>
                    <section v-if="displayItems.length" aria-labelledby="checkout-gifts-heading"><h3 id="checkout-gifts-heading" class="mb-2 text-[10px] font-bold uppercase tracking-[.16em] text-charcoal/40">{{ t('Gifts & options') }}</h3><div class="space-y-3"><div v-for="(item, index) in displayItems" :key="item.key" class="flex gap-3 rounded-xl bg-cream/45 p-3"><div class="relative shrink-0"><img :src="item.product.image" :alt="item.product.name" class="h-16 w-16 rounded-lg object-cover" /><span class="absolute -right-2 -top-2 flex h-5 w-5 items-center justify-center rounded-full bg-emerald text-[10px] text-white">{{ item.quantity }}</span></div><div class="min-w-0 flex-1"><p class="text-xs font-bold leading-tight text-emerald-dark">{{ item.product.name }}</p><p class="mt-1 text-[10px] text-charcoal/40">{{ item.product.category }}</p><p v-if="item.locked" class="mt-1 text-[10px] font-bold text-gold-dark">{{ t('Locked bundle gift · read-only') }}</p><p v-else class="mt-1 text-[10px] font-bold text-charcoal/45">{{ t('Optional occasion extra') }}</p><ul v-if="itemOptions(item).length" class="mt-1.5 space-y-0.5 text-[10px] leading-4 text-gold-dark"><li v-for="option in itemOptions(item)" :key="option"><IconLabel icon="check" /> {{ option }}</li></ul></div><div class="flex shrink-0 flex-col items-end justify-between gap-2"><span class="text-[11px] font-semibold">{{ formatMoney(itemTotal(index, unitPrice(item) * item.quantity), state.currency) }}</span><button v-if="!item.packageSlug" type="button" class="text-[10px] font-bold text-red-700 underline underline-offset-4" :aria-label="t('Remove {name}', { name: item.product.name })" @click="removeItem(item.key)">{{ t('Remove') }}</button><span v-else class="text-[9px] font-bold text-charcoal/40">{{ t('Locked · Qty {count}', { count: item.quantity }) }}</span></div></div></div></section>

                    <section v-if="selectedPackage" class="rounded-xl border border-gold/25 bg-gold/5 p-3" aria-labelledby="checkout-package-heading"><div class="flex items-start justify-between gap-3"><div class="min-w-0 flex-1"><p id="checkout-package-heading" class="text-[10px] font-bold uppercase tracking-[.16em] text-gold-dark">{{ t('Gift bundle') }}</p><h3 class="mt-1 text-sm font-bold text-emerald-dark">{{ selectedPackage.name }}</h3></div><div class="flex shrink-0 flex-col items-end gap-2"><span class="text-[11px] font-bold text-emerald-dark">{{ formatMoney(packageFee, state.currency) }}</span><button type="button" class="text-[10px] font-bold text-red-700 underline underline-offset-4" @click="removePackage">{{ t('Remove bundle') }}</button></div></div><p class="mt-1 text-[10px] leading-4 text-charcoal/50">{{ selectedPackage.tagline }}</p><p class="mt-1 text-[10px] leading-4 text-charcoal/45">{{ t('Removing the bundle also removes its dependent tier and artist.') }}</p></section>

                    <section v-if="selectedServicePackage" class="rounded-xl border border-gold/25 bg-gold/5 p-3" aria-labelledby="checkout-service-heading"><div class="flex items-start justify-between gap-3"><div><p id="checkout-service-heading" class="text-[10px] font-bold uppercase tracking-[.16em] text-gold-dark">{{ t('Surprise service tier') }}</p><h3 class="mt-1 text-sm font-bold text-emerald-dark">{{ selectedServicePackage.name }}</h3></div><div class="flex shrink-0 flex-col items-end gap-2"><span class="text-[11px] font-bold text-emerald-dark">{{ formatMoney(serviceFee, state.currency) }}</span><button type="button" class="text-[10px] font-bold text-red-700 underline underline-offset-4" @click="removeServiceTier">{{ t('Remove tier') }}</button></div></div><p class="mt-1 text-[10px] leading-4 text-charcoal/45">{{ artistRequired ? t('Listed services are included. The required artist participation fee is separate.') : t('Standard is delivery-person-only. No artist is selected or charged.') }}</p><ul class="mt-2 grid gap-1 text-[10px] leading-4 text-charcoal/55"><li v-for="service in selectedServicePackage.occasionServices" :key="service"><IconLabel icon="check" /> {{ occasionPackageServiceLabel(selectedServicePackage, service) }}</li></ul></section>

                    <section v-if="selectedArtist && artistRequired" class="rounded-xl border border-charcoal/10 bg-cream/55 p-3" aria-labelledby="checkout-artist-heading"><div class="flex items-center gap-3"><img :src="selectedArtist.avatar" :alt="selectedArtist.name" class="h-12 w-12 shrink-0 rounded-lg object-cover" /><div class="min-w-0 flex-1"><p id="checkout-artist-heading" class="text-[10px] font-bold uppercase tracking-wider text-gold-dark">{{ t('Assigned occasion artist') }}</p><p class="mt-0.5 text-xs font-bold text-emerald-dark">{{ selectedArtist.name }}</p></div><div class="flex shrink-0 flex-col items-end gap-2"><span class="text-[11px] font-semibold text-emerald-dark">{{ formatMoney(artistFee, state.currency) }}</span><button type="button" class="text-[10px] font-bold text-red-700 underline underline-offset-4" @click="removeArtist">{{ t('Remove artist') }}</button></div></div><dl class="mt-3 space-y-1.5 border-t border-charcoal/10 pt-2 text-[11px] leading-4"><div class="grid grid-cols-[80px_minmax(0,1fr)] gap-2"><dt class="text-charcoal/45">{{ t('Service') }}</dt><dd class="min-w-0 break-words font-semibold text-charcoal/70">{{ selectedServiceOffer ? artistServiceLabel(selectedArtist, selectedServiceOffer.name) : t('Service required') }}</dd></div><div v-if="form.deliveryDate" class="grid grid-cols-[80px_minmax(0,1fr)] gap-2"><dt class="text-charcoal/45">{{ t('Date') }}</dt><dd class="text-charcoal/70">{{ formatDisplayDate(form.deliveryDate) }}<span v-if="form.deliveryTimeWindow"> · {{ form.deliveryTimeWindow }}</span></dd></div></dl><AppLink :href="reviewHref" class="mt-3 inline-block text-[10px] font-bold text-gold-dark underline underline-offset-4"><IconLabel :text="t('Change artist, service, or bundle →')" icon="arrow-right" /></AppLink></section>

                    <section v-if="hasDeliveryDetails" class="rounded-xl border border-charcoal/10 p-3" aria-labelledby="checkout-delivery-heading"><h3 id="checkout-delivery-heading" class="text-[10px] font-bold uppercase tracking-[.16em] text-charcoal/40">{{ t('Delivery & other information') }}</h3><dl class="mt-2 space-y-2 text-[11px] leading-[1.45]"><div v-if="form.recipientName || form.recipientPhone" class="summary-detail"><dt>{{ t('Recipient') }}</dt><dd>{{ form.recipientName }}<span v-if="form.recipientPhone">{{ form.recipientName ? ' · ' : '' }}{{ form.recipientPhone }}</span></dd></div><div v-if="form.address || form.landmark" class="summary-detail"><dt>{{ t('Address') }}</dt><dd>{{ [form.address, form.subCity, t(form.deliveryCity)].filter(Boolean).join(', ') }}<span v-if="form.landmark" class="mt-0.5 block text-charcoal/45">{{ t('Near {landmark}', { landmark: form.landmark }) }}</span></dd></div><div v-if="form.deliveryDate || form.deliveryTimeWindow" class="summary-detail"><dt>{{ t('When') }}</dt><dd>{{ form.deliveryDate ? formatDisplayDate(form.deliveryDate) : t('Date not chosen') }}<span v-if="form.deliveryTimeWindow"> · {{ form.deliveryTimeWindow }}</span></dd></div><div v-if="form.isAnonymous" class="summary-detail"><dt>{{ t('Sender') }}</dt><dd>{{ t('Send anonymously') }}</dd></div><div v-if="form.alternatePhone" class="summary-detail"><dt>{{ t('Alternate') }}</dt><dd>{{ form.alternatePhone }}</dd></div><div v-if="form.recipientEmail" class="summary-detail"><dt>{{ t('Email') }}</dt><dd class="break-all">{{ form.recipientEmail }}</dd></div><div v-if="form.deliveryInstructions" class="summary-detail"><dt>{{ t('Instructions') }}</dt><dd class="whitespace-pre-wrap">{{ form.deliveryInstructions }}</dd></div></dl><blockquote v-if="form.giftMessage" class="mt-3 rounded-lg bg-gold/5 p-3 text-[11px] leading-5 text-charcoal/65"><span class="mb-1 block text-[9px] font-bold uppercase tracking-wider text-gold-dark">{{ t('Gift message') }}</span><p class="whitespace-pre-wrap break-words font-display text-base italic">“{{ form.giftMessage }}”</p></blockquote></section>
                    <div v-if="!selectionCount" class="rounded-lg bg-cream/60 p-4 text-center text-xs leading-5 text-charcoal/50"><p>{{ t('Choose an occasion, preconfigured gift bundle, and service tier before checkout.') }}</p><div class="mt-3 flex flex-wrap justify-center gap-3"><AppLink href="/products" class="font-bold text-gold-dark underline underline-offset-4">{{ t('Explore gifts') }}</AppLink><AppLink href="/#occasions" class="font-bold text-gold-dark underline underline-offset-4">{{ t('Choose an occasion') }}</AppLink></div></div>
                </div>

                <ClearBagButton v-if="selectionCount" class="mt-4 flex justify-end" @cleared="handleBagCleared" />
                <div class="mt-4 flex items-center justify-between gap-3 rounded-lg px-3 py-2 text-[10px]" :class="configurationError ? 'bg-red-50 text-red-700' : quoteCurrent || previewMode ? 'bg-emerald/10 text-emerald' : 'bg-gold/10 text-gold-dark'" role="status"><span><IconLabel :text="configurationError ? t('Selection needs attention') : quoting ? t('Updating exact server total…') : quoteCurrent ? t('✓ Server-verified total') : previewMode ? t('Preview estimate') : t('Estimated until server quote arrives')" /></span><span>{{ state.currency }}</span></div>
                <p v-if="configurationError" class="field-error mt-3" role="alert">{{ t(configurationError) }} <AppLink :href="reviewHref" class="font-bold underline">{{ t('Review selection') }}</AppLink></p><p v-else-if="quoteError" class="field-error mt-3" role="alert">{{ serverMessage(quoteError) }}</p>
                <section v-if="step === 3 && reviewErrors.length" id="checkout-review-errors" data-testid="checkout-review-errors" class="mt-4 rounded-xl border border-red-200 bg-red-50 p-4" role="alert" aria-labelledby="checkout-review-errors-title">
                    <h3 id="checkout-review-errors-title" class="text-sm font-bold text-red-800">{{ t('Please correct the following') }}</h3>
                    <ul class="mt-3 space-y-3">
                        <li v-for="error in reviewErrors" :key="error.key" class="flex items-start justify-between gap-3 border-t border-red-100 pt-3 first:border-t-0 first:pt-0">
                            <div class="min-w-0 text-xs leading-5 text-red-700"><p class="font-bold">{{ t(error.label) }}</p><p class="mt-0.5 break-words">{{ serverMessage(error.message) }}</p></div>
                            <button v-if="error.step !== null" type="button" class="shrink-0 text-xs font-bold text-red-800 underline" @click="focusCheckoutField(error.key)">{{ t('Edit') }}</button>
                        </li>
                    </ul>
                </section>
                <div data-testid="checkout-totals" class="mt-4 space-y-2 border-t border-charcoal/10 pt-4 text-[11px]"><div class="flex justify-between text-charcoal/55"><span>{{ t('Gifts subtotal ({count})', { count: itemCount }) }}</span><span>{{ formatMoney(subtotal, state.currency) }}</span></div><div v-if="selectedPackage" class="flex justify-between gap-3 text-charcoal/55"><span>{{ t('Gift bundle total') }}</span><span>{{ formatMoney(packageFee, state.currency) }}</span></div><div v-if="selectedServicePackage" class="flex justify-between gap-3 text-charcoal/55"><span>{{ t('Surprise tier total') }}</span><span>{{ formatMoney(serviceFee, state.currency) }}</span></div><div v-if="selectedArtist && artistRequired" class="flex justify-between gap-3 text-charcoal/55"><span>{{ t('Artist service total') }}</span><span>{{ formatMoney(artistFee, state.currency) }}</span></div><div class="flex justify-between gap-3 text-charcoal/55"><span>{{ t('Bundle delivery') }}</span><span>{{ formatMoney(bundleDeliveryFee, state.currency) }}</span></div><div class="flex justify-between gap-3 text-charcoal/55"><span>{{ t('Tier delivery / equipment') }}</span><span>{{ formatMoney(serviceDeliveryFee, state.currency) }}</span></div></div>
                <div class="mt-4 flex items-end justify-between border-t border-charcoal/10 pt-4"><div><span class="text-sm font-bold text-emerald-dark">{{ t('Selection total') }}</span><p class="mt-1 text-[10px] text-charcoal/40">{{ t('Gifts, bundle, tier, required artist, and delivery') }}</p></div><span class="font-display text-2xl font-bold text-emerald-dark">{{ formatMoney(total, state.currency) }}</span></div>
                <div class="mt-4 flex items-center justify-center gap-2 rounded-lg bg-cream/60 py-2.5 text-[10px] font-semibold text-charcoal/50"><span class="text-emerald"><IconLabel icon="diamond" /></span>{{ demoPayment ? t('Local simulator · never a real charge') : t('SSL secured · Chapa encrypted checkout') }}</div>
            </aside>
        </div></section>
    </StoreLayout>
</template>
