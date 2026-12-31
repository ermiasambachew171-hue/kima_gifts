// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, nextTick, type App as VueApp } from 'vue';
import { router } from '@inertiajs/vue3';

vi.mock('@/Lib/environment', () => ({
    previewMode: false,
    navigate: vi.fn(),
    currentPath: () => window.location.pathname,
    queryParams: () => new URLSearchParams(window.location.search),
}));
vi.mock('gsap', () => ({ default: { registerPlugin: vi.fn(), context: (callback: () => void) => { callback(); return { revert: vi.fn() }; }, utils: { toArray: () => [] }, from: vi.fn() } }));
vi.mock('gsap/ScrollTrigger', () => ({ ScrollTrigger: {} }));

import Checkout from '../../resources/js/Pages/Checkout.vue';
import { demoArtists, demoProducts } from '../../resources/js/Data/demo';
import { allPackages, artistServiceSelection } from '../../resources/js/Lib/data';
import { formatMoney } from '../../resources/js/Lib/pricing';
import { setPageProps } from '../../resources/js/Lib/page';
import { CHECKOUT_DRAFT_KEY, CHECKOUT_STEP_KEY, useShop } from '../../resources/js/Stores/useShop';
import { catalogPackages, catalogProducts, completeConfig, installCatalog, requiredOptions } from './helpers';

interface DeferredQuote {
    body: Record<string, unknown>;
    resolve: (response: Response) => void;
}

const fetchMock = vi.fn();
const postMock = vi.fn();
const deferredQuotes: DeferredQuote[] = [];
let app: VueApp | undefined;
let host: HTMLDivElement;

function jsonResponse(body: unknown, ok = true): Response {
    return { ok, json: async () => body } as Response;
}

async function flush(): Promise<void> {
    await Promise.resolve();
    await Promise.resolve();
    await Promise.resolve();
    await nextTick();
}

function futureDate(days = 20): string {
    return new Date(Date.now() + days * 86400000).toISOString().slice(0, 10);
}

function validDraft(deliveryDate = futureDate()) {
    return {
        buyerName: 'Valid Buyer', buyerEmail: 'valid@example.com', buyerPhone: '+251911000000',
        buyerCountry: 'Ethiopia', buyerCity: 'Addis Ababa',
        recipientName: 'Valid Recipient', recipientPhone: '+251922000000',
        recipientEmail: 'recipient@example.com', alternatePhone: '+251933000000',
        deliveryCity: 'Addis Ababa', subCity: 'Bole', address: '24 Valid Avenue', landmark: 'Valid Landmark',
        deliveryDate, deliveryTimeWindow: '10:00 - 12:00',
        giftMessage: 'A complete gift message.', deliveryInstructions: 'Call on arrival.', isAnonymous: true,
        agree: true,
    };
}

function selectStandard(withExtra = false) {
    const shop = useShop();
    const deliveryDate = futureDate();
    shop.state.config = completeConfig({ deliveryDate });
    const bundle = catalogPackages.find((item) => item.slug === 'gena-gold-bundle')!;
    expect(shop.syncPackageItems(bundle, catalogProducts)).toBe(true);
    if (withExtra) shop.addItem(catalogProducts.find((item) => item.id === 106)!, 2, {}, { openCart: false });
    shop.state.cartOpen = false;
    return { shop, deliveryDate, bundle };
}

function quoteResponse(currency: 'ETB' | 'USD' = 'ETB', overrides: Record<string, unknown> = {}): Response {
    const shop = useShop();
    const items = shop.state.items.map((item) => ({
        product_id: item.product.id,
        quantity: item.quantity,
        selected_options: item.selectedOptions,
        total: shop.unitPrice(item) * item.quantity,
        locked: !!item.locked,
        package_item_id: item.packageItemId ?? null,
    }));
    const subtotal = items.reduce((sum, item) => sum + Number(item.total), 0);
    const bundle = allPackages().find((item) => item.slug === shop.state.config.packageSlug)!;
    const tier = allPackages().find((item) => item.slug === shop.state.config.servicePackageSlug)!;
    const selectedArtist = demoArtists.find((item) => item.id === shop.state.config.artistId);
    const offer = selectedArtist ? artistServiceSelection(
        selectedArtist, shop.state.config.artistServiceId, shop.state.config.artistService,
    ) : undefined;
    const money = (record: typeof bundle, kind: 'price' | 'delivery') => currency === 'ETB'
        ? kind === 'price' ? record.priceEtb : record.deliveryFeeEtb
        : kind === 'price' ? record.priceUsd : record.deliveryFeeUsd;
    const packageFee = money(bundle, 'price');
    const serviceFee = money(tier, 'price');
    const artistFee = offer ? currency === 'ETB' ? offer.priceEtb : offer.priceUsd : 0;
    const bundleDeliveryFee = money(bundle, 'delivery');
    const serviceDeliveryFee = money(tier, 'delivery');
    const deliveryFee = bundleDeliveryFee + serviceDeliveryFee;
    const artist = selectedArtist && offer ? {
        id: selectedArtist.id, name: selectedArtist.name, unit_price: artistFee,
        service_id: offer.serviceId, service_name: offer.name, service_reference: offer.reference ?? null,
    } : null;
    return jsonResponse({
        currency,
        occasion: { id: 101, slug: 'gena', name: 'Gena / Christmas' },
        package: { id: bundle.id, name: bundle.name, unit_price: packageFee },
        service_package: { id: tier.id, name: tier.name, unit_price: serviceFee },
        artist,
        subtotal, package_fee: packageFee, service_fee: serviceFee, artist_fee: artistFee,
        delivery_fee: deliveryFee, bundle_delivery_fee: bundleDeliveryFee, service_delivery_fee: serviceDeliveryFee,
        total: subtotal + packageFee + serviceFee + artistFee + deliveryFee,
        items,
        ...overrides,
    });
}

beforeEach(() => {
    vi.useFakeTimers();
    localStorage.clear();
    sessionStorage.clear();
    document.body.innerHTML = '';
    host = document.createElement('div');
    document.body.appendChild(host);
    Object.defineProperty(window, 'matchMedia', { configurable: true, value: vi.fn(() => ({ matches: true, addEventListener: vi.fn(), removeEventListener: vi.fn() })) });
    Object.defineProperty(window, 'scrollTo', { configurable: true, value: vi.fn() });
    installCatalog({}, {
        auth: {
            user: {
                id: 42, name: 'Valid Buyer', email: 'valid@example.com',
                phone: '+251911000000', country: 'Ethiopia',
            },
        },
    });
    const shop = useShop();
    shop.clearCart();
    shop.state.currency = 'ETB';
    deferredQuotes.length = 0;
    fetchMock.mockReset();
    fetchMock.mockImplementation((input: RequestInfo | URL, init?: RequestInit) => {
        const url = String(input);
        if (url === '/api/v1/currency') return Promise.resolve(jsonResponse({ currency: JSON.parse(String(init?.body)).currency }));
        if (url.includes('/availability/configuration')) {
            return Promise.resolve(jsonResponse({ artist_available: true, unavailable_dates: [] }));
        }
        if (url === '/api/v1/cart/calculate') {
            return new Promise<Response>((resolve) => {
                deferredQuotes.push({ body: JSON.parse(String(init?.body)) as Record<string, unknown>, resolve });
            });
        }
        return Promise.reject(new Error(`Unexpected request: ${url}`));
    });
    vi.stubGlobal('fetch', fetchMock);
    postMock.mockReset();
    vi.spyOn(router, 'post').mockImplementation(postMock);
});

afterEach(() => {
    app?.unmount();
    app = undefined;
    host.remove();
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
    vi.useRealTimers();
    setPageProps({});
});

async function mountCheckout(): Promise<void> {
    window.history.pushState({}, '', '/checkout');
    app = createApp(Checkout);
    app.mount(host);
    await vi.advanceTimersByTimeAsync(250);
    await flush();
}

async function resolveQuote(response = quoteResponse()): Promise<void> {
    expect(deferredQuotes.length).toBeGreaterThan(0);
    deferredQuotes.at(-1)!.resolve(response);
    await flush();
}

async function reviewValidOrder(): Promise<void> {
    const continueButton = [...host.querySelectorAll('button')].find((button) => button.textContent?.includes('Continue to Recipient'))!;
    continueButton.click();
    await nextTick();
    const reviewButton = [...host.querySelectorAll('button')].find((button) => button.textContent?.includes('Review Your Order'))!;
    reviewButton.click();
    await nextTick();
    expect(host.textContent).toContain('One last look');
}

describe('production occasion checkout server quotes', () => {
    it('sends only customer extras while the server owns the occasion, bundle, tier, and presets', async () => {
        selectStandard(true);
        await mountCheckout();

        expect(deferredQuotes).toHaveLength(1);
        const body = deferredQuotes[0]!.body;
        expect(body).toMatchObject({
            currency: 'ETB', checkout_mode: 'occasion_bundle',
            occasion_slug: 'gena', package_slug: 'gena-gold-bundle', service_package_slug: 'standard-surprise',
            items: [{ product_id: 106, quantity: 2, options: {} }],
        });
        expect(body.items).toHaveLength(1);
        expect(body).not.toHaveProperty('addon_ids');
        expect(body).not.toHaveProperty('addons');
        expect(body).not.toHaveProperty('included_items');
        await resolveQuote();
        expect(host.textContent).toContain('Server-verified total');
        expect(host.textContent).toContain('Gena / Christmas Gold Bundle');
        expect(host.textContent).toContain('Standard Surprise');
        expect(host.textContent).toContain('Locked bundle gift');
    });

    it('keeps authoritative totals distinct for two configurations of one product', async () => {
        const { shop } = selectStandard();
        const cake = demoProducts.find((item) => item.id === 3)!;
        const [flavor, size] = cake.attributes;
        shop.addItem(cake, 2, { [flavor!.id]: flavor!.options[0]!.id, [size!.id]: size!.options[0]!.id }, { openCart: false });
        shop.addItem(cake, 3, { [flavor!.id]: flavor!.options[1]!.id, [size!.id]: size!.options[1]!.id }, { openCart: false });
        await mountCheckout();

        const response = quoteResponse('ETB', {
            subtotal: 5700, package_fee: 1000, service_fee: 500, delivery_fee: 100, total: 7300,
            items: [
                ...quoteResponseItemsPrefix(),
                { product_id: 3, quantity: 2, selected_options: shop.state.items.at(-2)!.selectedOptions, total: 2400, locked: false, package_item_id: null },
                { product_id: 3, quantity: 3, selected_options: shop.state.items.at(-1)!.selectedOptions, total: 3300, locked: false, package_item_id: null },
            ],
        });
        await resolveQuote(response);
        const aside = host.querySelector('aside')!.textContent!;
        expect(aside).toContain('ETB 2,400');
        expect(aside).toContain('ETB 3,300');
        expect(aside).toContain('ETB 7,300');
    });

    it('re-quotes and submits an extra edited after checkout mounted', async () => {
        const { shop, deliveryDate } = selectStandard();
        const cake = demoProducts.find((item) => item.id === 3)!;
        shop.addItem(cake, 2, { 201: 2011, 202: 2021 }, { openCart: false });
        sessionStorage.setItem(CHECKOUT_DRAFT_KEY, JSON.stringify(validDraft(deliveryDate)));
        await mountCheckout();
        const originalKey = shop.state.items.find((item) => !item.packageSlug)!.key;
        await resolveQuote();
        expect(host.textContent).toContain('Server-verified total');

        expect(shop.updateItemOptions(originalKey, { 201: 2012, 202: 2022 })).toBe(true);
        await vi.advanceTimersByTimeAsync(250);
        await flush();
        expect(deferredQuotes).toHaveLength(2);
        expect(deferredQuotes[1]!.body).toMatchObject({
            items: [{ product_id: 3, quantity: 2, options: { 201: 2012, 202: 2022 } }],
        });
        expect(host.textContent).not.toContain('Server-verified total');
        const editedQuoteTotal = quoteResponse();
        await resolveQuote(editedQuoteTotal);
        expect(host.textContent).toContain('Server-verified total');
        expect(host.querySelector('aside')?.textContent).toContain('ETB 5,900');
        expect(host.querySelector('aside')?.textContent).toContain('Red Velvet');
        expect(host.querySelector('aside')?.textContent).toContain('2 KG');

        await reviewValidOrder();
        const consent = host.querySelector<HTMLInputElement>('input[type="checkbox"]')!;
        consent.checked = true;
        consent.dispatchEvent(new Event('change'));
        await nextTick();
        const payment = [...host.querySelectorAll<HTMLButtonElement>('button')].find((button) => button.textContent?.includes('Continue to Payment'))!;
        expect(payment.disabled).toBe(false);
        payment.click();
        await flush();
        expect(postMock).toHaveBeenCalledOnce();
        expect(postMock.mock.calls[0]![1]).toMatchObject({
            items: [{ product_id: 3, quantity: 2, options: { 201: 2012, 202: 2022 } }],
        });
    });

    it('refreshes stale display data from the canonical server catalog', async () => {
        const { shop } = selectStandard(true);
        const extra = shop.state.items.find((item) => !item.packageSlug)!;
        extra.product = { ...extra.product, name: 'Stale Local Name', image: '/images/stale.png' };
        await mountCheckout();
        expect(extra.product.name).toBe('Assorted Holiday Sweets');
        expect(host.textContent).toContain('Assorted Holiday Sweets');
        expect(host.textContent).not.toContain('Stale Local Name');
    });

    it('restores complete delivery drafts without restoring consent or legacy fields', async () => {
        const { deliveryDate } = selectStandard(true);
        sessionStorage.setItem(CHECKOUT_DRAFT_KEY, JSON.stringify(validDraft(deliveryDate)));
        await mountCheckout();

        expect(JSON.parse(sessionStorage.getItem(CHECKOUT_DRAFT_KEY)!)).not.toHaveProperty('agree');
        const summary = host.querySelector('aside')!.textContent!;
        for (const text of ['Valid Recipient', '24 Valid Avenue, Bole, Addis Ababa', 'Near Valid Landmark', 'Call on arrival.', 'A complete gift message.', 'Send anonymously']) {
            expect(summary).toContain(text);
        }
        expect(deferredQuotes[0]!.body).not.toHaveProperty('addon_ids');
        await reviewValidOrder();
        expect(host.querySelector<HTMLInputElement>('input[type="checkbox"]')!.checked).toBe(false);
    });

    it('submits the complete occasion payload only after the current server quote and explicit consent', async () => {
        const { deliveryDate } = selectStandard(true);
        sessionStorage.setItem(CHECKOUT_DRAFT_KEY, JSON.stringify(validDraft(deliveryDate)));
        await mountCheckout();
        await resolveQuote();
        await reviewValidOrder();
        const consent = host.querySelector<HTMLInputElement>('input[type="checkbox"]')!;
        consent.checked = true;
        consent.dispatchEvent(new Event('change'));
        await nextTick();
        const payment = [...host.querySelectorAll<HTMLButtonElement>('button')].find((button) => button.textContent?.includes('Continue to Payment'))!;
        expect(payment.disabled).toBe(false);
        payment.click();
        await flush();

        expect(postMock).toHaveBeenCalledOnce();
        const [url, payload] = postMock.mock.calls[0]!;
        expect(url).toBe('/checkout');
        expect(payload).toMatchObject({
            buyer_mode: 'local', currency: 'ETB', checkout_mode: 'occasion_bundle',
            occasion_slug: 'gena', package_slug: 'gena-gold-bundle', service_package_slug: 'standard-surprise',
            buyer: { name: 'Valid Buyer', email: 'valid@example.com', phone: '+251 91 100 0000' },
            recipient: { name: 'Valid Recipient', phone: '+251 92 200 0000', alternate_phone: '+251 93 300 0000' },
            delivery: { address: '24 Valid Avenue', sub_city: 'Bole', landmark: 'Valid Landmark', date: deliveryDate, time_window: '10:00 - 12:00', instructions: 'Call on arrival.' },
            gift_message: 'A complete gift message.', is_anonymous: true,
            items: [{ product_id: 106, quantity: 2, options: {} }],
            artist_id: null, artist_service_id: null, artist_service: null,
        });
        expect(payload).not.toHaveProperty('addon_ids');
        expect(payload).not.toHaveProperty('addons_fee');
    });

    it('re-quotes an individual artist service and submits the same stable selection', async () => {
        const { shop, deliveryDate } = selectStandard(true);
        shop.state.config = completeConfig({
            servicePackageSlug: 'vip-surprise', artistId: 1, artistServiceId: 1,
            artistService: 'Live Song Performance', deliveryDate,
        });
        sessionStorage.setItem(CHECKOUT_DRAFT_KEY, JSON.stringify(validDraft(deliveryDate)));
        await mountCheckout();

        expect(deferredQuotes[0]!.body).toMatchObject({
            artist_id: 1, artist_service_id: 1, artist_service: 'Live Song Performance',
        });
        const liveSongTotal = shop.total.value;
        await resolveQuote();
        expect(host.querySelector('aside')!.textContent).toContain(formatMoney(liveSongTotal, 'ETB'));
        expect(host.querySelector('aside')!.textContent).toContain(formatMoney(3500, 'ETB'));

        shop.state.config.artistServiceId = 2;
        shop.state.config.artistService = 'Personal Greeting & Gift Handover';
        await vi.advanceTimersByTimeAsync(250);
        await flush();
        expect(deferredQuotes).toHaveLength(2);
        expect(deferredQuotes[1]!.body).toMatchObject({
            artist_id: 1, artist_service_id: 2, artist_service: 'Personal Greeting & Gift Handover',
        });
        const greetingTotal = shop.total.value;
        expect(greetingTotal).toBe(liveSongTotal - 2000);
        await resolveQuote();
        expect(host.querySelector('aside')!.textContent).toContain(formatMoney(greetingTotal, 'ETB'));
        expect(host.querySelector('aside')!.textContent).toContain(formatMoney(1500, 'ETB'));

        await reviewValidOrder();
        const consent = host.querySelector<HTMLInputElement>('input[type="checkbox"]')!;
        consent.checked = true;
        consent.dispatchEvent(new Event('change'));
        await nextTick();
        const payment = [...host.querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.includes('Continue to Payment'))!;
        expect(payment.disabled).toBe(false);
        payment.click();
        await flush();
        expect(postMock).toHaveBeenCalledOnce();
        expect(postMock.mock.calls[0]![1]).toMatchObject({
            artist_id: 1, artist_service_id: 2, artist_service: 'Personal Greeting & Gift Handover',
        });
    });

    it('keeps authoritative date and configuration errors inline and in the final review summary', async () => {
        const { shop, deliveryDate } = selectStandard();
        shop.state.config = completeConfig({
            servicePackageSlug: 'vip-surprise', artistId: 1, artistServiceId: 1,
            artistService: 'Live Song Performance', deliveryDate,
        });
        sessionStorage.setItem(CHECKOUT_DRAFT_KEY, JSON.stringify(validDraft(deliveryDate)));
        const dateMessage = 'This exact configuration is unavailable on the selected date.';
        const serviceMessage = 'Choose another active artist service.';
        await mountCheckout();
        await resolveQuote(jsonResponse({
            message: 'The selection has errors.',
            errors: { 'delivery.date': [dateMessage], artist_service: [serviceMessage] },
        }, false));

        const recipientButton = [...host.querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.includes('Continue to Recipient'))!;
        recipientButton.click();
        await nextTick();
        const dateInput = host.querySelector<HTMLInputElement>('#delivery-date')!;
        expect(dateInput.closest('.app-date-field')?.parentElement?.textContent).toContain(dateMessage);

        const reviewButton = [...host.querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.includes('Review Your Order'))!;
        reviewButton.click();
        await nextTick();
        expect(host.textContent).toContain('One last look');
        const summary = host.querySelector<HTMLElement>('[data-testid="checkout-review-errors"]')!;
        expect(summary.textContent).toContain(dateMessage);
        expect(summary.textContent).toContain(serviceMessage);
        expect(summary.textContent?.split(dateMessage)).toHaveLength(2);
        const payment = [...host.querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.includes('Continue to Payment'))!;
        expect(payment.disabled).toBe(true);
        expect(postMock).not.toHaveBeenCalled();
        expect(shop.state.config.artistId).toBe(1);
    });

    it('rechecks the calendar at submission and stops if a new exact block appears after quoting', async () => {
        const { shop, deliveryDate } = selectStandard();
        shop.state.config = completeConfig({
            servicePackageSlug: 'vip-surprise', artistId: 1, artistServiceId: 1,
            artistService: 'Live Song Performance', deliveryDate,
        });
        sessionStorage.setItem(CHECKOUT_DRAFT_KEY, JSON.stringify(validDraft(deliveryDate)));
        let blockSelectedDate = false;
        const implementation = fetchMock.getMockImplementation()!;
        fetchMock.mockImplementation((input: RequestInfo | URL, init?: RequestInit) => {
            if (blockSelectedDate && String(input).includes('/availability/configuration')) {
                return Promise.resolve(jsonResponse({ artist_available: true, unavailable_dates: [deliveryDate] }));
            }
            return implementation(input, init);
        });
        await mountCheckout();
        await resolveQuote();
        await reviewValidOrder();
        const consent = host.querySelector<HTMLInputElement>('input[type="checkbox"]')!;
        consent.checked = true;
        consent.dispatchEvent(new Event('change'));
        await nextTick();
        const payment = [...host.querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.includes('Continue to Payment'))!;
        expect(payment.disabled).toBe(false);

        blockSelectedDate = true;
        payment.click();
        await flush();

        expect(postMock).not.toHaveBeenCalled();
        expect(host.querySelector('[data-testid="checkout-review-errors"]')?.textContent)
            .toContain('The selected artist is unavailable on this date.');
        expect(payment.disabled).toBe(true);
        expect(shop.state.items.length).toBeGreaterThan(0);
    });

    it('blocks submission when a required VIP artist is removed', async () => {
        const { shop, deliveryDate } = selectStandard(true);
        shop.state.config = completeConfig({
            servicePackageSlug: 'vip-surprise', artistId: 1, artistServiceId: 1,
            artistService: 'Live Song Performance', deliveryDate,
        });
        sessionStorage.setItem(CHECKOUT_DRAFT_KEY, JSON.stringify(validDraft(deliveryDate)));
        await mountCheckout();
        const remove = [...host.querySelectorAll('aside button')].find((button) => button.textContent?.trim() === 'Remove artist')!;
        remove.click();
        await nextStepAfterRemoval();
        expect(shop.state.config.artistId).toBeNull();
        expect(host.textContent).toContain('VIP and VVIP require an artist');
        await reviewValidOrder();
        const payment = [...host.querySelectorAll<HTMLButtonElement>('button')].find((button) => button.textContent?.includes('Continue to Payment'))!;
        expect(payment.disabled).toBe(true);
        expect(postMock).not.toHaveBeenCalled();
    });

    it('discards a late older-currency quote after the buyer mode changes', async () => {
        selectStandard(true);
        await mountCheckout();
        const abroad = [...host.querySelectorAll('button')].find((button) => button.textContent?.includes('Buying from abroad'))!;
        abroad.click();
        await nextTick();
        await vi.advanceTimersByTimeAsync(250);
        await flush();
        expect(deferredQuotes).toHaveLength(2);
        expect(deferredQuotes[0]!.body.currency).toBe('ETB');
        expect(deferredQuotes[1]!.body.currency).toBe('USD');

        deferredQuotes[1]!.resolve(quoteResponse('USD'));
        await flush();
        expect(host.textContent).toContain('Server-verified total');
        const currentSummary = host.querySelector('aside')!.textContent;
        expect(currentSummary).toContain('USD');
        deferredQuotes[0]!.resolve(quoteResponse('ETB'));
        await flush();
        expect(host.querySelector('aside')!.textContent).toBe(currentSummary);
    });

    it('rejects a server response that normalized a different selection', async () => {
        selectStandard(true);
        await mountCheckout();
        await resolveQuote(quoteResponse('ETB', { package: { id: 999, name: 'Wrong bundle', unit_price: 1 } }));
        expect(host.textContent).toContain('The server returned a different occasion selection');
        expect(host.textContent).not.toContain('Server-verified total');
    });

    it('keeps guests in checkout and signs them in through the embedded account step', async () => {
        const { deliveryDate } = selectStandard(true);
        installCatalog({}, { auth: { user: null } });
        sessionStorage.setItem(CHECKOUT_DRAFT_KEY, JSON.stringify(validDraft(deliveryDate)));
        await mountCheckout();
        await resolveQuote();
        await reviewValidOrder();

        expect(host.textContent).toContain('Sign in or create an account');
        expect(host.textContent).toContain('Your bag and delivery details will stay here');
        expect([...host.querySelectorAll('button')].some((button) => button.textContent?.includes('Continue to Payment'))).toBe(false);
        const password = host.querySelector<HTMLInputElement>('#checkout-login-password')!;
        password.value = 'thoughtful-pass';
        password.dispatchEvent(new Event('input'));
        host.querySelector<HTMLFormElement>('form[data-checkout-login]')!.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
        await nextTick();

        expect(postMock).toHaveBeenCalledOnce();
        expect(postMock.mock.calls[0]![0]).toBe('/login');
        expect(postMock.mock.calls[0]![1]).toMatchObject({
            email: 'valid@example.com', password: 'thoughtful-pass', redirect_to: '/checkout',
        });
        expect(postMock.mock.calls[0]![2]).toMatchObject({ preserveState: true, preserveScroll: true });
        expect(JSON.parse(sessionStorage.getItem(CHECKOUT_DRAFT_KEY)!)).toMatchObject({
            recipientName: 'Valid Recipient', address: '24 Valid Avenue',
        });
    });

    it('offers immediate registration without a verification barrier in the same checkout', async () => {
        const { deliveryDate } = selectStandard(true);
        installCatalog({}, { auth: { user: null } });
        sessionStorage.setItem(CHECKOUT_DRAFT_KEY, JSON.stringify(validDraft(deliveryDate)));
        await mountCheckout();
        await resolveQuote();
        await reviewValidOrder();

        const registerTab = [...host.querySelectorAll('button')].find((button) => button.textContent?.trim() === 'Create account')!;
        registerTab.click();
        await nextTick();
        expect(host.textContent).toContain('No email verification is required');
        expect(host.querySelector<HTMLInputElement>('#checkout-register-name')!.value).toBe('Valid Buyer');
        expect(host.querySelector<HTMLInputElement>('#checkout-register-email')!.value).toBe('valid@example.com');
        for (const [selector, value] of [['#checkout-register-password', 'thoughtful-pass'], ['#checkout-register-confirm', 'thoughtful-pass']] as const) {
            const input = host.querySelector<HTMLInputElement>(selector)!;
            input.value = value;
            input.dispatchEvent(new Event('input'));
        }
        host.querySelector<HTMLFormElement>('form[data-checkout-register]')!.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
        await nextTick();

        expect(postMock).toHaveBeenCalledOnce();
        expect(postMock.mock.calls[0]![0]).toBe('/register');
        expect(postMock.mock.calls[0]![1]).toMatchObject({
            name: 'Valid Buyer', email: 'valid@example.com',
            password: 'thoughtful-pass', password_confirmation: 'thoughtful-pass', redirect_to: '/checkout',
        });
    });

    it('prefills and locks buyer identity from the authenticated account', async () => {
        const { deliveryDate } = selectStandard(true);
        installCatalog({}, {
            auth: {
                user: {
                    id: 77, name: 'Account Owner', email: 'owner@example.com',
                    phone: '+251911000000', country: 'Ethiopia',
                },
            },
        });
        sessionStorage.setItem(CHECKOUT_DRAFT_KEY, JSON.stringify(validDraft(deliveryDate)));
        await mountCheckout();

        expect(host.querySelector<HTMLInputElement>('#buyer-name')!.value).toBe('Account Owner');
        expect(host.querySelector<HTMLInputElement>('#buyer-name')!.readOnly).toBe(true);
        expect(host.querySelector<HTMLInputElement>('#buyer-email')!.value).toBe('owner@example.com');
        expect(host.querySelector<HTMLInputElement>('#buyer-email')!.readOnly).toBe(true);
        expect(host.textContent).toContain('Ordering as owner@example.com');
    });

    it('adopts a different authenticated identity without resetting the preserved review', async () => {
        const { deliveryDate } = selectStandard(true);
        installCatalog({}, { auth: { user: null } });
        sessionStorage.setItem(CHECKOUT_DRAFT_KEY, JSON.stringify(validDraft(deliveryDate)));
        await mountCheckout();
        await resolveQuote();
        await reviewValidOrder();
        expect(host.textContent).toContain('valid@example.com');

        installCatalog({}, {
            auth: {
                user: {
                    id: 99, name: 'New Account Name', email: 'new-account@example.com',
                    phone: '+251911000000', country: 'Ethiopia',
                },
            },
            flash: { success: 'Welcome to Kima Gifts. Your account is ready and you can order now.' },
        });
        await flush();

        expect(host.textContent).toContain('One last look');
        expect(host.textContent).toContain('New Account Name');
        expect(host.textContent).toContain('new-account@example.com');
        expect(host.textContent).toContain('Valid Recipient');
        expect(host.textContent).toContain('24 Valid Avenue');
        expect(host.textContent).not.toContain('Sign in or create an account');
        expect(host.textContent).toContain('Welcome to Kima Gifts. Your account is ready and you can order now.');

        // Simulate a full page remount after the authentication redirect. The
        // draft and review step must survive even without Inertia preserveState.
        app?.unmount();
        host.innerHTML = '';
        await mountCheckout();
        await resolveQuote();
        expect(host.textContent).toContain('One last look');
        expect(host.textContent).toContain('New Account Name');
        expect(host.textContent).toContain('new-account@example.com');
        expect(host.textContent).toContain('Valid Recipient');

        expect(JSON.parse(sessionStorage.getItem(CHECKOUT_DRAFT_KEY)!)).toMatchObject({
            buyerName: 'New Account Name', buyerEmail: 'new-account@example.com',
            recipientName: 'Valid Recipient', address: '24 Valid Avenue',
        });

        const editBuyer = [...host.querySelectorAll('button')].find((button) => button.textContent?.trim() === 'Edit')!;
        editBuyer.click();
        await nextTick();
        expect(host.querySelector<HTMLInputElement>('#buyer-name')!.value).toBe('New Account Name');
        expect(host.querySelector<HTMLInputElement>('#buyer-name')!.readOnly).toBe(true);
        expect(host.querySelector<HTMLInputElement>('#buyer-email')!.value).toBe('new-account@example.com');
        expect(host.querySelector<HTMLInputElement>('#buyer-email')!.readOnly).toBe(true);
    });
    it('validates the sender phone when Continue is clicked and focuses the invalid field', async () => {
        const { deliveryDate } = selectStandard(true);
        sessionStorage.setItem(CHECKOUT_DRAFT_KEY, JSON.stringify(validDraft(deliveryDate)));
        await mountCheckout();
        const phone = host.querySelector<HTMLInputElement>('#buyer-phone')!;
        phone.value = '+251123';
        phone.dispatchEvent(new Event('input', { bubbles: true }));
        await nextTick();

        const continueButton = [...host.querySelectorAll('button')].find((button) => button.textContent?.includes('Continue to Recipient'))!;
        continueButton.click();
        await flush();

        expect(host.textContent).toContain('Who is sending this love?');
        expect(host.textContent).not.toContain('Where should the magic happen?');
        expect(host.textContent).toContain('Enter a valid phone number.');
        expect(document.activeElement?.id).toBe('buyer-phone');
        expect(postMock).not.toHaveBeenCalled();
    });

    it('validates recipient phone and email when Review Your Order is clicked', async () => {
        const { deliveryDate } = selectStandard(true);
        sessionStorage.setItem(CHECKOUT_DRAFT_KEY, JSON.stringify(validDraft(deliveryDate)));
        await mountCheckout();
        const continueButton = [...host.querySelectorAll('button')].find((button) => button.textContent?.includes('Continue to Recipient'))!;
        continueButton.click();
        await nextTick();
        for (const [selector, value] of [['#recipient-phone', '+251123'], ['#recipient-email', 'not-an-email']] as const) {
            const input = host.querySelector<HTMLInputElement>(selector)!;
            input.value = value;
            input.dispatchEvent(new Event('input', { bubbles: true }));
        }
        await nextTick();

        const reviewButton = [...host.querySelectorAll('button')].find((button) => button.textContent?.includes('Review Your Order'))!;
        reviewButton.click();
        await flush();

        expect(host.textContent).toContain('Where should the magic happen?');
        expect(host.textContent).not.toContain('One last look');
        expect(host.textContent).toContain('Enter a valid recipient phone number.');
        expect(host.textContent).toContain('Enter a valid recipient email address.');
        expect(postMock).not.toHaveBeenCalled();
    });

    it('shows a hidden sender error above totals on the final page with an edit action', async () => {
        const { deliveryDate } = selectStandard(true);
        installCatalog({}, {
            auth: {
                user: {
                    id: 42, name: 'Valid Buyer', email: 'valid@example.com',
                    phone: '+251123', country: 'Ethiopia',
                },
            },
        });
        sessionStorage.setItem(CHECKOUT_DRAFT_KEY, JSON.stringify(validDraft(deliveryDate)));
        sessionStorage.setItem(CHECKOUT_STEP_KEY, '3');
        await mountCheckout();
        await resolveQuote();
        const consent = host.querySelector<HTMLInputElement>('#checkout-agree')!;
        consent.checked = true;
        consent.dispatchEvent(new Event('change'));
        await nextTick();
        const payment = [...host.querySelectorAll<HTMLButtonElement>('button')].find((button) => button.textContent?.includes('Continue to Payment'))!;
        expect(payment.disabled).toBe(false);

        payment.click();
        await flush();

        const summary = host.querySelector<HTMLElement>('[data-testid="checkout-review-errors"]')!;
        const totals = host.querySelector<HTMLElement>('[data-testid="checkout-totals"]')!;
        expect(summary.textContent).toContain('Sender phone');
        expect(summary.textContent).toContain('Enter a valid phone number.');
        expect(summary.nextElementSibling).toBe(totals);
        expect(postMock).not.toHaveBeenCalled();

        summary.querySelector<HTMLButtonElement>('button')!.click();
        await flush();
        expect(host.textContent).toContain('Who is sending this love?');
        expect(host.textContent).toContain('Enter a valid phone number.');
        expect(document.activeElement?.id).toBe('buyer-phone');
    });

    it('maps every nested server validation error to its exact review summary label and field', async () => {
        const { deliveryDate } = selectStandard(true);
        sessionStorage.setItem(CHECKOUT_DRAFT_KEY, JSON.stringify(validDraft(deliveryDate)));
        await mountCheckout();
        await resolveQuote();
        await reviewValidOrder();
        const consent = host.querySelector<HTMLInputElement>('#checkout-agree')!;
        consent.checked = true;
        consent.dispatchEvent(new Event('change'));
        await nextTick();
        const payment = [...host.querySelectorAll<HTMLButtonElement>('button')].find((button) => button.textContent?.includes('Continue to Payment'))!;
        payment.click();
        await flush();
        expect(postMock).toHaveBeenCalledOnce();

        const options = postMock.mock.calls[0]![2]!;
        options.onError?.({
            'buyer.phone': 'Enter a valid international phone number with 9 to 15 digits.',
            'recipient.email': 'The recipient email field must be a valid email address.',
            'delivery.address': 'The delivery address field is required.',
        });
        await flush();

        const summary = host.querySelector<HTMLElement>('[data-testid="checkout-review-errors"]')!;
        expect(summary.querySelectorAll('li')).toHaveLength(3);
        expect(summary.textContent).toContain('Sender phone');
        expect(summary.textContent).toContain('Enter a valid international phone number with 9 to 15 digits.');
        expect(summary.textContent).toContain('Recipient email');
        expect(summary.textContent).toContain('The recipient email field must be a valid email address.');
        expect(summary.textContent).toContain('Delivery address');
        expect(summary.textContent).toContain('The delivery address field is required.');

        const senderError = [...summary.querySelectorAll('li')].find((item) => item.textContent?.includes('Sender phone'))!;
        senderError.querySelector<HTMLButtonElement>('button')!.click();
        await flush();
        expect(host.textContent).toContain('Who is sending this love?');
        expect(host.textContent).toContain('Enter a valid international phone number with 9 to 15 digits.');
    });
});

async function nextStepAfterRemoval(): Promise<void> {
    await nextTick();
    await flush();
}

function quoteResponseItemsPrefix() {
    return useShop().state.items.filter((item) => item.packageSlug).map((item) => ({
        product_id: item.product.id,
        quantity: item.quantity,
        selected_options: item.selectedOptions,
        total: useShop().unitPrice(item) * item.quantity,
        locked: true,
        package_item_id: item.packageItemId ?? null,
    }));
}
