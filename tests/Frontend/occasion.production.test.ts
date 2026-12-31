// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, nextTick, type App as VueApp } from 'vue';

vi.mock('@/Lib/environment', () => ({
    previewMode: false,
    navigate: vi.fn(),
    currentPath: () => window.location.pathname,
    queryParams: () => new URLSearchParams(window.location.search),
}));
vi.mock('gsap', () => ({ default: { registerPlugin: vi.fn(), context: (callback: () => void) => { callback(); return { revert: vi.fn() }; }, utils: { toArray: () => [] }, from: vi.fn() } }));
vi.mock('gsap/ScrollTrigger', () => ({ ScrollTrigger: {} }));

import OccasionDetail from '../../resources/js/Pages/OccasionDetail.vue';
import { demoArtists, demoHolidayOccasions, demoHolidayPackages, demoOccasions } from '../../resources/js/Data/demo';
import { allPackages, currentOccasion, occasionCollections } from '../../resources/js/Lib/data';
import { setPageProps } from '../../resources/js/Lib/page';
import { useShop } from '../../resources/js/Stores/useShop';
import { catalogOccasions, catalogPackages, catalogProducts, installCatalog } from './helpers';

const fetchMock = vi.fn();
let app: VueApp | undefined;
let host: HTMLDivElement;

function jsonResponse(body: unknown, ok = true): Response {
    return { ok, json: async () => body } as Response;
}

beforeEach(() => {
    vi.useFakeTimers();
    localStorage.clear();
    sessionStorage.clear();
    document.body.innerHTML = '';
    host = document.createElement('div');
    document.body.appendChild(host);
    Object.defineProperty(window, 'matchMedia', { configurable: true, value: vi.fn(() => ({ matches: true, addEventListener: vi.fn(), removeEventListener: vi.fn() })) });
    installCatalog();
    const shop = useShop();
    shop.clearCart();
    shop.state.currency = 'ETB';
    shop.state.cartOpen = false;
    fetchMock.mockReset();
    fetchMock.mockImplementation((_input: RequestInfo | URL, init?: RequestInit) => {
        if (String(_input).includes('/availability/configuration')) {
            return Promise.resolve(jsonResponse({ artist_available: true, unavailable_dates: [] }));
        }
        const body = JSON.parse(String(init?.body)) as {
            currency: 'ETB' | 'USD'; package_slug: string; service_package_slug: string;
            artist_id: number | null; artist_service_id: number | null; artist_service: string | null;
        };
        const shop = useShop();
        const bundle = allPackages().find((item) => item.slug === body.package_slug)!;
        const tier = allPackages().find((item) => item.slug === body.service_package_slug)!;
        const artist = demoArtists.find((item) => item.id === body.artist_id);
        const offer = artist?.serviceOffers.find((item) => item.serviceId === body.artist_service_id)
            ?? artist?.serviceOffers.find((item) => item.name === body.artist_service);
        const price = (record: typeof bundle, kind: 'price' | 'delivery') => body.currency === 'ETB'
            ? kind === 'price' ? record.priceEtb : record.deliveryFeeEtb
            : kind === 'price' ? record.priceUsd : record.deliveryFeeUsd;
        const packageFee = price(bundle, 'price');
        const serviceFee = price(tier, 'price');
        const artistFee = offer ? body.currency === 'ETB' ? offer.priceEtb : offer.priceUsd : 0;
        const bundleDeliveryFee = price(bundle, 'delivery');
        const serviceDeliveryFee = price(tier, 'delivery');
        const deliveryFee = bundleDeliveryFee + serviceDeliveryFee;
        const subtotal = shop.subtotal.value;
        return Promise.resolve(jsonResponse({
            currency: body.currency, subtotal, package_fee: packageFee, service_fee: serviceFee,
            artist: artist ? {
                id: artist.id, name: artist.name, unit_price: artistFee,
                service_id: offer?.serviceId ?? null, service_name: offer?.name ?? null,
                service_reference: offer?.reference ?? null,
            } : null,
            artist_fee: artistFee, delivery_fee: deliveryFee,
            bundle_delivery_fee: bundleDeliveryFee, service_delivery_fee: serviceDeliveryFee,
            total: subtotal + packageFee + serviceFee + artistFee + deliveryFee,
        }));
    });
    vi.stubGlobal('fetch', fetchMock);
});

afterEach(() => {
    app?.unmount();
    app = undefined;
    host.remove();
    document.body.innerHTML = '';
    vi.unstubAllGlobals();
    vi.useRealTimers();
    setPageProps({});
});

async function mount(slug = 'gena'): Promise<void> {
    window.history.pushState({}, '', `/occasions/${slug}`);
    app = createApp(OccasionDetail);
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
    await vi.advanceTimersByTimeAsync(350);
    await nextTick();
}

async function addExtra(productId: number, quantity = 1): Promise<void> {
    const card = host.querySelector<HTMLElement>(`[data-extra-gift][data-product-id="${productId}"]`)!;
    expect(card, `Extra gift ${productId}`).not.toBeNull();
    const input = card.querySelector<HTMLInputElement>('input[type="number"]')!;
    input.value = String(quantity);
    input.dispatchEvent(new Event('input', { bubbles: true }));
    await nextTick();
    const button = [...card.querySelectorAll<HTMLButtonElement>('button')]
        .find((candidate) => candidate.textContent?.includes('Add extra'))!;
    button.click();
    await nextTick();
    await vi.advanceTimersByTimeAsync(350);
    await nextTick();
}

describe('production occasion collections', () => {
    it('uses supplied occasion props without substituting demo collections', () => {
        const summary = { ...demoOccasions[0]!, id: 99, name: 'Server Wedding', slug: 'server-wedding' };
        const detail = { ...summary, productIds: [8], packageIds: [], artistIds: [] };
        installCatalog({ occasions: [summary] }, { occasion: detail });

        expect(occasionCollections()).toEqual([summary]);
        expect(currentOccasion()).toEqual(detail);
        setPageProps({});
        expect(occasionCollections()).toEqual([]);
        expect(currentOccasion()).toBeUndefined();
    });

    it.each([{ label: 'missing', packageIds: undefined }, { label: 'empty', packageIds: [] }])('keeps browsing available but fails closed with $label bundle assignments', async ({ packageIds }) => {
        const detail = { ...demoOccasions[0]!, productIds: [8], packageIds, artistIds: [] };
        installCatalog({ occasions: [detail] }, { occasion: detail });
        const shop = useShop();
        shop.addItem(catalogProducts.find((item) => item.id === 8)!, 1, {}, { openCart: false });
        shop.state.cartOpen = true;

        await mount();
        expect(host.textContent).toContain('Gift bundles are being curated.');
        expect(host.textContent).not.toContain('Choose a preconfigured bundle');
        expect(shop.state.items).toHaveLength(1);
        expect(shop.state.items[0]!.product.id).toBe(8);
        expect(shop.state.config.checkoutMode).toBeNull();
    });

    it('locks presets, separates bundle/tier/artist fees, and switches complete bundles without inheritance', async () => {
        const detail = {
            ...demoHolidayOccasions[0]!,
            packageIds: [201, 202, 203],
            artistIds: [1],
        };
        const packages = catalogPackages.map((item) => item.slug === 'vip-surprise'
            ? { ...item, deliveryFeeEtb: 250, deliveryFeeUsd: 5 }
            : item);
        installCatalog({ occasions: [detail], packages }, { occasion: detail });
        const shop = useShop();
        await mount();

        const bundleCards = [...host.querySelectorAll<HTMLButtonElement>('#occasion-bundles button')];
        expect(bundleCards).toHaveLength(3);
        expect(bundleCards.map((card) => card.textContent)).toEqual([
            expect.stringContaining('Gena / Christmas Basic Bundle'),
            expect.stringContaining('Gena / Christmas Gold Bundle'),
            expect.stringContaining('Gena / Christmas Platinum Bundle'),
        ]);
        expect(bundleCards.map((card) => card.getAttribute('aria-pressed'))).toEqual(['false', 'false', 'false']);
        expect(detail.packageCount).toBe(3);
        expect(detail.startingPriceEtb).toBe(500);

        await click('Gena / Christmas Gold Bundle');
        const gena = demoHolidayPackages.find((item) => item.slug === 'gena-gold-bundle')!;
        const genaIds = new Set(gena.includedItems!.map((item) => item.productId));
        expect(shop.state.config).toMatchObject({
            checkoutMode: 'occasion_bundle', packageSlug: gena.slug, occasionSlug: 'gena',
            servicePackageSlug: 'standard-surprise',
        });
        const defaultStandardCard = host.querySelector<HTMLElement>('[data-tier-slug="standard-surprise"]')!;
        const unselectedVvipCard = host.querySelector<HTMLElement>('[data-tier-slug="vvip-surprise"]')!;
        expect(defaultStandardCard.getAttribute('aria-pressed')).toBe('true');
        expect(defaultStandardCard.className).toContain('from-emerald-deep');
        expect(unselectedVvipCard.getAttribute('aria-pressed')).toBe('false');
        expect(unselectedVvipCard.className).toContain('from-gold/30');
        expect(unselectedVvipCard.className).not.toContain('from-emerald-deep');
        expect(host.querySelectorAll('[data-locked-gift]')).toHaveLength(gena.includedItems!.length);
        expect(host.querySelector('[data-locked-grid]')?.className).toContain('lg:grid-cols-3');
        expect(host.querySelector('[data-extras-scroll]')?.className).toContain('max-h-[400px]');
        expect(host.querySelector('[data-extras-scroll]')?.className).toContain('overflow-y-auto');
        for (const entry of gena.includedItems!) {
            const line = shop.state.items.find((item) => item.packageItemId === entry.id);
            expect(line?.locked).toBe(true);
            expect(line?.quantity).toBe(entry.quantity);
        }
        const locked = shop.state.items.find((item) => item.locked)!;
        shop.updateQuantity(locked.key, locked.quantity + 10);
        shop.removeItem(locked.key);
        expect(shop.state.items.find((item) => item.key === locked.key)?.quantity).toBe(locked.quantity);

        const expectedExtraCount = catalogProducts.filter((product) => (
            detail.productIds!.includes(product.id) && !genaIds.has(product.id)
        )).length;
        const extraCards = [...host.querySelectorAll<HTMLElement>('[data-extra-gift]')];
        expect(extraCards).toHaveLength(expectedExtraCount);
        expect(extraCards.every((card) => detail.productIds!.includes(Number(card.dataset.productId)) && !genaIds.has(Number(card.dataset.productId)))).toBe(true);

        await addExtra(4, 2); // Eligible in both bundles and not preset in either.
        await addExtra(106); // A Gold extra that becomes locked when Platinum is selected.
        expect(shop.state.items.find((item) => !item.packageSlug && item.product.id === 4)?.quantity).toBe(2);
        expect(shop.state.items.some((item) => !item.packageSlug && item.product.id === 106)).toBe(true);

        expect(shop.state.config.servicePackageSlug).toBe('standard-surprise');
        expect(shop.state.config.artistId).toBeNull();
        expect(shop.serviceFee.value).toBe(500);
        expect(host.querySelectorAll('[data-tier-slug]')).toHaveLength(3);
        const selectedTier = host.querySelector<HTMLElement>('[data-tier-slug="standard-surprise"]')!;
        expect(selectedTier.getAttribute('aria-pressed')).toBe('true');
        expect(selectedTier.querySelector('[data-tier-check] svg')).not.toBeNull();
        expect(selectedTier.querySelector('[data-tier-action]')?.textContent).toContain('Selected');
        expect(host.querySelector('[data-tier-slug="vip-surprise"] [data-tier-action]')?.textContent).toContain('Choose this tier');

        await click('VIP Surprise');
        expect(host.querySelector('[data-tier-slug="standard-surprise"]')?.getAttribute('aria-pressed')).toBe('false');
        expect(host.querySelector('[data-tier-slug="vip-surprise"]')?.getAttribute('aria-pressed')).toBe('true');
        const artistGroup = host.querySelector<HTMLElement>('[aria-label="Assigned artists"]')!;
        expect(artistGroup.textContent).toContain('Teddy Afa');
        expect(artistGroup.textContent).not.toContain('Lily Mehret');
        expect(artistGroup.textContent).not.toContain('Dawit Bekele');
        await click('Teddy Afa');
        const serviceGroup = host.querySelector<HTMLElement>('#artist-service');
        expect(serviceGroup?.getAttribute('role')).toBe('radiogroup');
        expect(serviceGroup?.querySelectorAll('input[type="radio"]')).toHaveLength(3);
        expect(serviceGroup?.closest('.app-select')).toBeNull();
        expect(serviceGroup?.querySelector<HTMLInputElement>('input:checked')?.value).toBe('2');
        const date = new Date(Date.now() + 20 * 86400000).toISOString().slice(0, 10);
        const dateInput = host.querySelector<HTMLInputElement>('#delivery-date')!;
        expect(dateInput).not.toBeNull();
        expect(dateInput.type).toBe('text');
        dateInput.value = date.replaceAll('-', '');
        dateInput.dispatchEvent(new Event('input', { bubbles: true }));
        await nextTick();
        dateInput.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        await nextTick();
        await Promise.resolve();
        await nextTick();
        expect(shop.state.config.deliveryDate).toBe(date);
        await vi.advanceTimersByTimeAsync(350);
        await nextTick();

        expect(shop.packageFee.value).toBe(1000);
        expect(shop.serviceFee.value).toBe(2500);
        expect(shop.artistFee.value).toBe(1500);
        expect(shop.bundleDeliveryFee.value).toBe(100);
        expect(shop.serviceDeliveryFee.value).toBe(250);
        expect(shop.deliveryFee.value).toBe(350);
        const quoteCall = fetchMock.mock.calls.filter(([input]) => String(input).includes('/api/v1/cart/calculate')).at(-1)!;
        const quoteBody = JSON.parse(String(quoteCall[1]?.body)) as {
            checkout_mode: string; package_slug: string; service_package_slug: string;
            artist_service_id: number | null; artist_service: string; delivery: { date: string };
            items: Array<{ product_id: number; quantity: number }>; addon_ids?: unknown;
        };
        expect(quoteBody).toMatchObject({
            checkout_mode: 'occasion_bundle', package_slug: gena.slug, service_package_slug: 'vip-surprise',
            artist_service_id: 2, artist_service: demoArtists[0]!.services[1], delivery: { date },
        });
        expect(quoteBody.items).toEqual(expect.arrayContaining([
            { product_id: 4, quantity: 2, options: {} },
            { product_id: 106, quantity: 1, options: {} },
        ]));
        expect(quoteBody.items.every((item) => !genaIds.has(item.product_id))).toBe(true);
        expect(quoteBody).not.toHaveProperty('addon_ids');
        expect(host.textContent).toContain('Gift bundle fee');
        expect(host.textContent).toContain('Surprise tier fee');
        expect(host.textContent).toContain('Artist service');
        expect(host.textContent).toContain('Bundle delivery');
        expect(host.textContent).toContain('Tier delivery / equipment');

        const liveSong = host.querySelector<HTMLInputElement>('[data-artist-service="Live Song Performance"]')!;
        liveSong.checked = true;
        liveSong.dispatchEvent(new Event('change', { bubbles: true }));
        await nextTick();
        await vi.advanceTimersByTimeAsync(350);
        await nextTick();
        await Promise.resolve();
        await nextTick();
        expect(shop.state.config.artistServiceId).toBe(1);
        expect(shop.state.config.artistService).toBe('Live Song Performance');
        expect(shop.artistFee.value).toBe(3500);
        const switchedQuoteCall = fetchMock.mock.calls.filter(([input]) => String(input).includes('/api/v1/cart/calculate')).at(-1)!;
        const switchedBody = JSON.parse(String(switchedQuoteCall[1]?.body)) as { artist_service_id: number; artist_service: string };
        expect(switchedBody).toMatchObject({ artist_service_id: 1, artist_service: 'Live Song Performance' });

        await click('Gena / Christmas Platinum Bundle');
        const platinum = demoHolidayPackages.find((item) => item.slug === 'gena-platinum-bundle')!;
        expect(shop.state.config.packageSlug).toBe(platinum.slug);
        expect(shop.state.config.occasionSlug).toBe('gena');
        expect(shop.state.config.servicePackageSlug).toBe('vip-surprise');
        expect(shop.packageFee.value).toBe(2000);
        expect(shop.serviceFee.value).toBe(2500);
        expect(shop.state.items.some((item) => !item.packageSlug && item.product.id === 106)).toBe(false);
        expect(shop.state.items.some((item) => item.locked && item.product.id === 106)).toBe(true);
        expect(shop.state.items.some((item) => !item.packageSlug && item.product.id === 4)).toBe(true);
        expect(shop.state.items.filter((item) => item.locked)).toHaveLength(platinum.includedItems!.length);
        for (const entry of platinum.includedItems!) {
            expect(shop.state.items.find((item) => item.packageItemId === entry.id)?.quantity).toBe(entry.quantity);
        }
        const platinumCake = platinum.includedItems!.find((item) => item.productId === 105)!;
        expect(shop.state.items.find((item) => item.packageItemId === platinumCake.id)?.selectedOptions).toEqual({ 901: 9012 });
        const continueButton = [...host.querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.includes('Continue to delivery & checkout'))!;
        expect(continueButton.disabled).toBe(false);
    });

    it('offers three Eid presets with increasing authoritative fees and server-owned cake sizes', async () => {
        const detail = demoHolidayOccasions[1]!;
        installCatalog({ occasions: [detail] }, { occasion: detail });
        const shop = useShop();
        await mount('eid-al-fitr');

        expect(host.querySelectorAll('#occasion-bundles button')).toHaveLength(3);
        expect(detail.packageIds).toEqual([204, 205, 206]);
        expect(detail.packageCount).toBe(3);
        expect(detail.startingPriceEtb).toBe(500);
        const expectations = [
            ['eid-al-fitr-basic-bundle', 500, 3, 9011],
            ['eid-al-fitr-gold-bundle', 1200, 6, 9012],
            ['eid-al-fitr-platinum-bundle', 2000, 7, 9012],
        ] as const;
        for (const [slug, fee, itemCount, cakeOption] of expectations) {
            const bundle = demoHolidayPackages.find((item) => item.slug === slug)!;
            await click(bundle.name);
            expect(shop.state.config).toMatchObject({
                checkoutMode: 'occasion_bundle', packageSlug: slug,
                occasionSlug: 'eid-al-fitr', servicePackageSlug: 'standard-surprise',
            });
            expect(shop.packageFee.value).toBe(fee);
            expect(shop.state.items.filter((item) => item.locked)).toHaveLength(itemCount);
            const cake = bundle.includedItems!.find((item) => item.productId === 105)!;
            expect(shop.state.items.find((item) => item.packageItemId === cake.id)?.selectedOptions).toEqual({ 901: cakeOption });
            const quoteCall = fetchMock.mock.calls.filter(([input]) => String(input).includes('/api/v1/cart/calculate')).at(-1)!;
            expect(JSON.parse(String(quoteCall[1]?.body))).toMatchObject({
                checkout_mode: 'occasion_bundle', occasion_slug: 'eid-al-fitr',
                package_slug: slug, service_package_slug: 'standard-surprise',
            });
            expect(host.textContent).toContain('Server-confirmed price');
        }
    });
});
