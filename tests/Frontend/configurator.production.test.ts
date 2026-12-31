// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, nextTick, type App as VueApp } from 'vue';

vi.mock('@/Lib/environment', () => ({
    previewMode: false,
    navigate: vi.fn(),
    currentPath: () => window.location.pathname,
    queryParams: () => new URLSearchParams(window.location.search),
}));

import OccasionBundleConfigurator from '../../resources/js/Components/OccasionBundleConfigurator.vue';
import { demoArtists, demoHolidayOccasions, demoHolidayPackages } from '../../resources/js/Data/demo';
import { setPageProps } from '../../resources/js/Lib/page';
import { formatMoney } from '../../resources/js/Lib/pricing';
import { useShop } from '../../resources/js/Stores/useShop';
import { catalogPackages, completeConfig, installCatalog } from './helpers';

const genaGold = demoHolidayPackages.find((item) => item.slug === 'gena-gold-bundle')!;
const fetchMock = vi.fn();
let app: VueApp | undefined;
let host: HTMLDivElement;

function jsonResponse(body: unknown, ok = true): Response {
    return { ok, json: async () => body } as Response;
}

function quoteResponse(): Response {
    return jsonResponse({
        currency: 'ETB', subtotal: 13550, package_fee: 1000, service_fee: 500,
        artist_fee: 0, delivery_fee: 100, bundle_delivery_fee: 100, service_delivery_fee: 0, total: 15150,
    });
}

beforeEach(() => {
    vi.useFakeTimers();
    localStorage.clear();
    sessionStorage.clear();
    document.body.innerHTML = '';
    host = document.createElement('div');
    document.body.appendChild(host);
    installCatalog();
    const shop = useShop();
    shop.clearCart();
    shop.state.currency = 'ETB';
    shop.state.cartOpen = false;
    fetchMock.mockReset();
    fetchMock.mockImplementation((input: RequestInfo | URL) => Promise.resolve(
        String(input).includes('/availability/configuration')
            ? jsonResponse({ artist_available: true, unavailable_dates: [] })
            : quoteResponse(),
    ));
    vi.stubGlobal('fetch', fetchMock);
});

afterEach(() => {
    app?.unmount();
    app = undefined;
    host.remove();
    vi.unstubAllGlobals();
    vi.useRealTimers();
    setPageProps({});
});

async function mount(bundle = genaGold): Promise<void> {
    const occasion = demoHolidayOccasions[0]!;
    app = createApp(OccasionBundleConfigurator, {
        occasion,
        catalogPackages: [bundle],
        catalogArtists: demoArtists,
    });
    app.mount(host);
    await vi.advanceTimersByTimeAsync(300);
    await nextTick();
}

async function click(text: string): Promise<void> {
    const button = [...host.querySelectorAll<HTMLButtonElement>('button')]
        .find((candidate) => candidate.textContent?.includes(text));
    expect(button, `Button containing ${text}`).toBeDefined();
    button!.click();
    await nextTick();
    await vi.advanceTimersByTimeAsync(300);
    await nextTick();
}

describe('production occasion bundle configurator', () => {
    it('requires customers to choose every required extra option explicitly', async () => {
        const shop = useShop();
        await mount();
        await click('Gena / Christmas Gold Bundle');
        const card = host.querySelector<HTMLElement>('[data-extra-gift][data-product-id="3"]')!;
        expect(card).not.toBeNull();
        const add = [...card.querySelectorAll<HTMLButtonElement>('button')].find((button) => button.textContent?.includes('Add extra'))!;
        const initialSelects = card.querySelectorAll<HTMLSelectElement>('select');
        expect([...initialSelects].map((select) => select.value)).toEqual(['0', '0']);
        const controls = card.querySelector<HTMLElement>('[data-extra-controls]')!;
        const quantity = card.querySelector<HTMLInputElement>('input[type="number"]')!;
        expect(controls.className).toContain('flex-nowrap');
        expect([...initialSelects].every((select) => select.parentElement?.parentElement === controls && select.classList.contains('extra-compact-control'))).toBe(true);
        expect(quantity.parentElement?.parentElement).toBe(controls);
        expect(add.parentElement).toBe(controls);
        add.click();
        await nextTick();
        expect(host.textContent).toContain('Choose Cake Flavor for Celebration Birthday Cake.');
        expect(shop.state.items.some((item) => !item.packageSlug && item.product.id === 3)).toBe(false);

        const selects = card.querySelectorAll<HTMLSelectElement>('select');
        expect(selects).toHaveLength(2);
        expect(selects[0]!.value).toBe('0');
        expect(selects[1]!.value).toBe('0');
        selects[0]!.value = '2012';
        selects[0]!.dispatchEvent(new Event('change', { bubbles: true }));
        selects[1]!.value = '2022';
        selects[1]!.dispatchEvent(new Event('change', { bubbles: true }));
        await nextTick();
        add.click();
        await nextTick();

        const extra = shop.state.items.find((item) => !item.packageSlug && item.product.id === 3);
        expect(extra?.selectedOptions).toEqual({ 201: 2012, 202: 2022 });
        expect(shop.state.items.filter((item) => item.packageSlug)).toHaveLength(5);
    });

    it('recalculates and deletes an added configuration while preserving locked presets and quote payloads', async () => {
        const shop = useShop();
        await mount();
        await click('Gena / Christmas Gold Bundle');
        const card = host.querySelector<HTMLElement>('[data-extra-gift][data-product-id="3"]')!;
        const selects = card.querySelectorAll<HTMLSelectElement>('select');
        selects[0]!.value = '2011';
        selects[0]!.dispatchEvent(new Event('change', { bubbles: true }));
        selects[1]!.value = '2021';
        selects[1]!.dispatchEvent(new Event('change', { bubbles: true }));
        await nextTick();
        const quantity = card.querySelector<HTMLInputElement>('input[type="number"]')!;
        quantity.value = '2';
        quantity.dispatchEvent(new Event('input', { bubbles: true }));
        await nextTick();
        [...card.querySelectorAll<HTMLButtonElement>('button')].find((button) => button.textContent?.includes('Add extra'))!.click();
        await nextTick();
        await vi.advanceTimersByTimeAsync(300);
        await nextTick();

        let row = host.querySelector<HTMLElement>('[data-added-extra][data-product-id="3"]')!;
        expect(row).not.toBeNull();
        expect(row.querySelector('[data-delete-extra]')).not.toBeNull();
        expect(row.querySelector('[data-extra-unit-price]')?.textContent).toBe(formatMoney(1950, 'ETB'));
        expect(row.querySelector('[data-extra-line-total]')?.textContent).toBe(formatMoney(3900, 'ETB'));
        const initialSubtotal = shop.subtotal.value;
        const initialTotal = shop.total.value;
        const initialQuoteCount = fetchMock.mock.calls.length;

        const flavor = row.querySelector<HTMLSelectElement>('[data-added-attribute-id="201"]')!;
        flavor.value = '2012';
        flavor.dispatchEvent(new Event('change', { bubbles: true }));
        await nextTick();
        row = host.querySelector<HTMLElement>('[data-added-extra][data-product-id="3"]')!;
        const size = row.querySelector<HTMLSelectElement>('[data-added-attribute-id="202"]')!;
        size.value = '2022';
        size.dispatchEvent(new Event('change', { bubbles: true }));
        await nextTick();

        const extra = shop.state.items.find((item) => !item.packageSlug && item.product.id === 3)!;
        expect(extra.selectedOptions).toEqual({ 201: 2012, 202: 2022 });
        expect(shop.subtotal.value).toBe(initialSubtotal + 2000);
        expect(shop.total.value).toBe(initialTotal + 2000);
        row = host.querySelector<HTMLElement>('[data-added-extra][data-product-id="3"]')!;
        expect(row.querySelector('[data-extra-unit-price]')?.textContent).toBe(formatMoney(2950, 'ETB'));
        expect(row.querySelector('[data-extra-line-total]')?.textContent).toBe(formatMoney(5900, 'ETB'));
        expect(row.textContent).toContain('Cake Flavor: Red Velvet');
        expect(row.textContent).toContain('Size: 2 KG');
        expect(host.querySelector('section[aria-labelledby="occasion-summary-title"]')?.textContent).toContain(formatMoney(shop.total.value, 'ETB'));

        await vi.advanceTimersByTimeAsync(300);
        await nextTick();
        expect(fetchMock.mock.calls.length).toBeGreaterThan(initialQuoteCount);
        const quoteCall = fetchMock.mock.calls.at(-1)!;
        const quoteBody = JSON.parse(String(quoteCall[1]?.body));
        expect(quoteBody.items).toEqual([{ product_id: 3, quantity: 2, options: { 201: 2012, 202: 2022 } }]);

        const lockedBefore = shop.state.items.filter((item) => item.locked).map((item) => item.key);
        row.querySelector<HTMLButtonElement>('[data-delete-extra]')!.click();
        await nextTick();
        await vi.advanceTimersByTimeAsync(300);
        await nextTick();
        expect(shop.state.items.some((item) => !item.packageSlug && item.product.id === 3)).toBe(false);
        expect(shop.state.items.filter((item) => item.locked).map((item) => item.key)).toEqual(lockedBefore);
        expect(shop.subtotal.value).toBe(initialSubtotal - 3900);
        expect(host.querySelector('[data-added-extra][data-product-id="3"]')).toBeNull();
        const deleteQuote = JSON.parse(String(fetchMock.mock.calls.at(-1)![1]?.body));
        expect(deleteQuote.items).toEqual([]);
    });

    it('restores the previous required option and leaves the quote untouched after an invalid edit', async () => {
        const shop = useShop();
        await mount();
        await click('Gena / Christmas Gold Bundle');
        const card = host.querySelector<HTMLElement>('[data-extra-gift][data-product-id="3"]')!;
        const selects = card.querySelectorAll<HTMLSelectElement>('select');
        selects[0]!.value = '2011';
        selects[0]!.dispatchEvent(new Event('change', { bubbles: true }));
        selects[1]!.value = '2021';
        selects[1]!.dispatchEvent(new Event('change', { bubbles: true }));
        await nextTick();
        [...card.querySelectorAll<HTMLButtonElement>('button')].find((button) => button.textContent?.includes('Add extra'))!.click();
        await nextTick();
        await vi.advanceTimersByTimeAsync(300);
        await nextTick();
        const before = JSON.parse(JSON.stringify(shop.state.items));
        const quoteCount = fetchMock.mock.calls.length;
        const row = host.querySelector<HTMLElement>('[data-added-extra][data-product-id="3"]')!;
        const flavor = row.querySelector<HTMLSelectElement>('[data-added-attribute-id="201"]')!;
        flavor.value = '0';
        flavor.dispatchEvent(new Event('change', { bubbles: true }));
        await nextTick();
        expect(flavor.value).toBe('2011');
        expect(shop.state.items).toEqual(before);
        expect(fetchMock.mock.calls.length).toBe(quoteCount);
        expect(host.textContent).toContain('Choose valid options for Celebration Birthday Cake.');
    });

    it('fails closed for an invalid administrator preset instead of creating a partial bundle', async () => {
        const invalid = {
            ...genaGold,
            includedItems: genaGold.includedItems!.map((item, index) => index === 4
                ? { ...item, options: { 901: 999999 } }
                : item),
        };
        installCatalog({ packages: catalogPackages.map((item) => item.id === invalid.id ? invalid : item) });
        await mount(invalid);
        await click('Gena / Christmas Gold Bundle');
        await click('Standard Surprise');

        const shop = useShop();
        expect(shop.state.items.filter((item) => item.packageSlug)).toHaveLength(0);
        expect(host.textContent).toContain('The locked bundle gifts are incomplete or unavailable');
        const continueButton = [...host.querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.includes('Continue to delivery & checkout'))!;
        expect(continueButton.disabled).toBe(true);
        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('keeps checkout disabled and does not emit when the authoritative quote fails', async () => {
        fetchMock.mockResolvedValue(jsonResponse({ message: 'Stock changed. Review the bundle.' }, false));
        const checkout = vi.fn();
        const occasion = demoHolidayOccasions[0]!;
        app = createApp(OccasionBundleConfigurator, {
            occasion,
            catalogPackages: [genaGold],
            catalogArtists: demoArtists,
            onCheckout: checkout,
        });
        app.mount(host);
        await click('Gena / Christmas Gold Bundle');
        await click('Standard Surprise');

        expect(host.textContent).toContain('Stock changed. Review the bundle.');
        const continueButton = [...host.querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.includes('Continue to delivery & checkout'))!;
        expect(continueButton.disabled).toBe(true);
        continueButton.click();
        await nextTick();
        expect(checkout).not.toHaveBeenCalled();
    });

    it('emits checkout only after a current successful server quote', async () => {
        const checkout = vi.fn();
        const occasion = demoHolidayOccasions[0]!;
        app = createApp(OccasionBundleConfigurator, {
            occasion,
            catalogPackages: [genaGold],
            catalogArtists: demoArtists,
            onCheckout: checkout,
        });
        app.mount(host);
        await click('Gena / Christmas Gold Bundle');
        await click('Standard Surprise');

        expect(fetchMock).toHaveBeenCalledOnce();
        const request = fetchMock.mock.calls[0]![1] as RequestInit;
        expect(JSON.parse(String(request.body))).toMatchObject({
            checkout_mode: 'occasion_bundle', occasion_slug: 'gena',
            package_slug: 'gena-gold-bundle', service_package_slug: 'standard-surprise',
            items: [], artist_id: null, artist_service_id: null, artist_service: null,
        });
        expect(host.textContent).toContain('Server-confirmed price');
        const continueButton = [...host.querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.includes('Continue to delivery & checkout'))!;
        expect(continueButton.disabled).toBe(false);
        continueButton.click();
        await nextTick();
        expect(checkout).toHaveBeenCalledOnce();
    });

    it('disables exact-configuration dates and shows every authoritative error at the picker and in the summary', async () => {
        const shop = useShop();
        const blockedDate = new Date(Date.now() + 20 * 86400000).toISOString().slice(0, 10);
        const dateMessage = 'This exact bundle, tier, and service is unavailable on the selected date.';
        const serviceMessage = 'Choose another active artist service.';
        fetchMock.mockImplementation((input: RequestInfo | URL, init?: RequestInit) => {
            const url = String(input);
            if (url.includes('/availability/configuration')) {
                return Promise.resolve(jsonResponse({ artist_available: true, unavailable_dates: [blockedDate] }));
            }
            const body = JSON.parse(String(init?.body)) as { delivery?: { date?: string } };
            if (url === '/api/v1/cart/calculate' && body.delivery?.date === blockedDate) {
                return Promise.resolve(jsonResponse({
                    message: 'The selection has errors.',
                    errors: { 'delivery.date': [dateMessage], artist_service: [serviceMessage] },
                }, false));
            }
            return Promise.resolve(quoteResponse());
        });
        vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });

        await mount();
        await click('Gena / Christmas Gold Bundle');
        await click('VIP Surprise');
        await click('Teddy Afa');
        shop.state.config.deliveryDate = blockedDate;
        await nextTick();
        await vi.advanceTimersByTimeAsync(600);
        await nextTick();
        await Promise.resolve();
        await nextTick();

        const availabilityCall = fetchMock.mock.calls.filter(([input]) => String(input).includes('/availability/configuration')).at(-1)!;
        const availabilityBody = JSON.parse(String(availabilityCall[1]?.body)) as Record<string, unknown>;
        expect(availabilityBody).toMatchObject({
            checkout_mode: 'occasion_bundle', occasion_slug: 'gena',
            package_slug: 'gena-gold-bundle', service_package_slug: 'vip-surprise',
            artist_id: shop.state.config.artistId,
            artist_service_id: shop.state.config.artistServiceId,
            artist_service: shop.state.config.artistService,
            delivery: { date: blockedDate },
        });
        expect(availabilityBody.from).toEqual(expect.stringMatching(/^\d{4}-\d{2}-\d{2}$/));

        const input = host.querySelector<HTMLInputElement>('#delivery-date')!;
        const inlineField = input.closest('.app-date-field')?.parentElement?.textContent ?? '';
        expect(inlineField).toContain(dateMessage);
        const summary = host.querySelector<HTMLElement>('[data-testid="occasion-configuration-errors"]')!;
        expect(summary.textContent).toContain(dateMessage);
        expect(summary.textContent).toContain(serviceMessage);
        const continueButton = [...host.querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.includes('Continue to delivery & checkout'))!;
        expect(continueButton.disabled).toBe(true);

        input.click();
        await nextTick();
        await vi.advanceTimersByTimeAsync(50);
        await nextTick();
        const disabledDays = [...document.querySelectorAll<HTMLElement>('.dp--cell-disabled')]
            .map((cell) => cell.textContent?.trim());
        expect(disabledDays).toContain(String(Number(blockedDate.slice(-2))));
    });

    it('fails closed when the server reports that the selected artist is unavailable', async () => {
        const checkout = vi.fn();
        const shop = useShop();
        fetchMock.mockImplementation((input: RequestInfo | URL) => Promise.resolve(
            String(input).includes('/availability/configuration')
                ? jsonResponse({ artist_available: false, unavailable_dates: [] })
                : quoteResponse(),
        ));
        app = createApp(OccasionBundleConfigurator, {
            occasion: demoHolidayOccasions[0]!,
            catalogPackages: [genaGold],
            catalogArtists: demoArtists,
            onCheckout: checkout,
        });
        app.mount(host);
        await click('Gena / Christmas Gold Bundle');
        await click('VIP Surprise');
        await click('Teddy Afa');
        shop.state.config.deliveryDate = new Date(Date.now() + 20 * 86400000).toISOString().slice(0, 10);
        await nextTick();
        await vi.advanceTimersByTimeAsync(600);
        await nextTick();
        await Promise.resolve();
        await nextTick();

        expect(host.querySelector('[data-testid="occasion-configuration-errors"]')?.textContent)
            .toContain('This artist is not currently available.');
        const continueButton = [...host.querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.includes('Continue to delivery & checkout'))!;
        expect(continueButton.disabled).toBe(true);
        continueButton.click();
        await nextTick();
        expect(checkout).not.toHaveBeenCalled();
    });

    it('does not silently replace a mismatched saved service during mounting', async () => {
        const shop = useShop();
        shop.state.config = completeConfig({
            servicePackageSlug: 'vip-surprise', artistId: 1,
            artistServiceId: 1, artistService: 'Personal Greeting & Gift Handover',
            deliveryDate: new Date(Date.now() + 10 * 86400000).toISOString().slice(0, 10),
        });
        await mount();

        expect(shop.state.config.artistServiceId).toBe(1);
        expect(shop.state.config.artistService).toBe('Personal Greeting & Gift Handover');
        expect(host.textContent).toContain('Choose a service offered by Teddy Afa');
        expect(host.textContent).toContain('Service required');
        expect(fetchMock).not.toHaveBeenCalled();
        const continueButton = [...host.querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.includes('Continue to delivery & checkout'))!;
        expect(continueButton.disabled).toBe(true);

        host.querySelector<HTMLInputElement>('[data-artist-service="Personal Greeting & Gift Handover"]')!.click();
        await nextTick();
        await vi.advanceTimersByTimeAsync(300);
        await nextTick();
        expect(shop.state.config.artistServiceId).toBe(2);
        expect(shop.state.config.artistService).toBe('Personal Greeting & Gift Handover');
        expect(shop.artistFee.value).toBe(1500);
        const request = fetchMock.mock.calls.at(-1)![1] as RequestInit;
        expect(JSON.parse(String(request.body))).toMatchObject({
            artist_id: 1, artist_service_id: 2, artist_service: 'Personal Greeting & Gift Handover',
        });
    });
});
