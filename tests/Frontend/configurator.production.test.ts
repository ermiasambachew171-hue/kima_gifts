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
import { useShop } from '../../resources/js/Stores/useShop';
import { catalogPackages, installCatalog } from './helpers';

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
        artist_fee: 0, delivery_fee: 100, total: 15150,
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
    fetchMock.mockResolvedValue(quoteResponse());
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
            items: [], artist_id: null, artist_service: null,
        });
        expect(host.textContent).toContain('Server-confirmed price');
        const continueButton = [...host.querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.includes('Continue to delivery & checkout'))!;
        expect(continueButton.disabled).toBe(false);
        continueButton.click();
        await nextTick();
        expect(checkout).toHaveBeenCalledOnce();
    });
});
