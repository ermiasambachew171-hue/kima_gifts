// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, nextTick, type App as VueApp } from 'vue';

vi.mock('@/Lib/environment', () => ({
    previewMode: false,
    navigate: vi.fn(),
    currentPath: () => window.location.pathname,
    queryParams: () => new URLSearchParams(window.location.search),
}));
vi.mock('gsap', () => ({
    default: {
        registerPlugin: vi.fn(),
        context: (callback: () => void) => { callback(); return { revert: vi.fn() }; },
        utils: { toArray: () => [] }, from: vi.fn(),
    },
}));
vi.mock('gsap/ScrollTrigger', () => ({ ScrollTrigger: {} }));

import SurpriseConfigurator from '../../resources/js/Components/SurpriseConfigurator.vue';
import OccasionDetail from '../../resources/js/Pages/OccasionDetail.vue';
import SurprisePackages from '../../resources/js/Pages/SurprisePackages.vue';
import { demoAddons, demoArtists, demoCategories, demoOccasions, demoPackages, demoProducts } from '../../resources/js/Data/demo';
import { currentOccasion, occasionCollections } from '../../resources/js/Lib/data';
import { setPageProps } from '../../resources/js/Lib/page';
import { CHECKOUT_DRAFT_KEY, useShop } from '../../resources/js/Stores/useShop';
import { setLocale } from '../../resources/js/Stores/useLocale';
import { t } from '../../resources/js/Lib/i18n';

const fetchMock = vi.fn();
let app: VueApp | undefined;
let host: HTMLDivElement;

function jsonResponse(body: unknown, ok = true): Response {
    return { ok, json: async () => body } as Response;
}

function quoteResponse(): Response {
    return jsonResponse({
        currency: 'ETB', subtotal: 0, package_fee: 500, artist_fee: 0,
        addons_fee: 0, delivery_fee: 100, total: 600,
    });
}

beforeEach(() => {
    setLocale('en');
    vi.useFakeTimers();
    localStorage.clear();
    sessionStorage.clear();
    document.body.innerHTML = '';
    host = document.createElement('div');
    document.body.appendChild(host);
    Object.defineProperty(window, 'matchMedia', { configurable: true, value: vi.fn(() => ({ matches: true })) });
    window.history.pushState({}, '', '/occasions/wedding');
    setPageProps({
        currency: 'ETB', categories: demoCategories, products: demoProducts,
        packages: demoPackages, addons: demoAddons, artists: demoArtists,
        occasions: demoOccasions, occasion: demoOccasions[0],
    });
    const shop = useShop();
    shop.clearCart();
    shop.state.currency = 'ETB';
    shop.state.cartOpen = false;
    fetchMock.mockReset();
    fetchMock.mockResolvedValue(quoteResponse());
    vi.stubGlobal('fetch', fetchMock);
});

afterEach(() => {
    setLocale('en');
    app?.unmount();
    app = undefined;
    host.remove();
    document.body.innerHTML = '';
    vi.unstubAllGlobals();
    vi.useRealTimers();
});

async function mount(component: unknown, props: Record<string, unknown> = {}): Promise<void> {
    app = createApp(component as never, props);
    app.mount(host);
    await vi.advanceTimersByTimeAsync(300);
    await nextTick();
}

describe('production occasion collections', () => {
    it('uses supplied occasion props without substituting demo collections', () => {
        const summary = { ...demoOccasions[0]!, id: 99, name: 'Server Wedding', slug: 'server-wedding' };
        const detail = { ...summary, productIds: [8], packageIds: [1], addonIds: [], artistIds: [] };
        setPageProps({ occasions: [summary], occasion: detail });

        expect(occasionCollections()).toEqual([summary]);
        expect(currentOccasion()).toEqual(detail);
        setPageProps({});
        expect(occasionCollections()).toEqual([]);
        expect(currentOccasion()).toBeUndefined();
    });

    it('sends the selected occasion context with the server quote', async () => {
        const shop = useShop();
        shop.state.config = {
            packageSlug: 'standard-surprise', occasionSlug: 'holiday', addonIds: [1],
            artistId: null, artistService: null, deliveryDate: null,
        };

        await mount(SurpriseConfigurator, {
            catalogPackages: [demoPackages[0]], catalogAddons: [demoAddons[0]], catalogArtists: [],
            occasionSlug: 'holiday', occasionName: 'Holiday', giftPicker: false, checkoutAction: true,
        });

        expect(fetchMock).toHaveBeenCalledTimes(1);
        const request = fetchMock.mock.calls[0]![1] as RequestInit;
        expect(JSON.parse(String(request.body))).toMatchObject({
            package_slug: 'standard-surprise', occasion_slug: 'holiday', addon_ids: [1],
        });
        expect(host.textContent).toContain('Configure your Holiday surprise');
        expect(host.textContent).toContain('Standard Surprise');
        expect(host.textContent).not.toContain('VIP Surprise');
    });

    it('switches collections without clearing gifts or drafts and prunes incompatible services', async () => {
        const shop = useShop();
        const deliveryDate = new Date(Date.now() + 10 * 86400000).toISOString().slice(0, 10);
        shop.addItem(demoProducts[0]!, 1, {});
        shop.state.cartOpen = false;
        shop.state.config = {
            packageSlug: 'vvip-surprise', occasionSlug: 'wedding', addonIds: [3, 4], artistId: 1,
            artistService: 'Live Song Performance', deliveryDate,
        };
        sessionStorage.setItem(CHECKOUT_DRAFT_KEY, JSON.stringify({ buyerName: 'Keep This Draft', occasion: 'Wedding' }));

        await mount(SurpriseConfigurator, {
            catalogPackages: [demoPackages[0]], catalogAddons: [demoAddons[0]], catalogArtists: [],
            occasionSlug: 'holiday', occasionName: 'Holiday', giftPicker: false, checkoutAction: true,
        });

        expect(host.textContent).toContain('Your saved surprise services are from another collection');
        expect(fetchMock).not.toHaveBeenCalled();
        const standard = [...host.querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.includes('Standard Surprise'))!;
        standard.click();
        await vi.advanceTimersByTimeAsync(300);
        await nextTick();

        expect(shop.state.config.packageSlug).toBe('standard-surprise');
        expect(shop.state.config.occasionSlug).toBe('holiday');
        expect(shop.state.config.addonIds).toEqual([]);
        expect(shop.state.config.artistId).toBeNull();
        expect(shop.state.items).toHaveLength(1);
        expect(shop.state.items[0]!.product.id).toBe(demoProducts[0]!.id);
        const preservedDraft = JSON.parse(sessionStorage.getItem(CHECKOUT_DRAFT_KEY)!);
        expect(preservedDraft.buyerName).toBe('Keep This Draft');
        expect(preservedDraft.occasion).toBe('Wedding'); // Order details are distinct from collection context.
        expect(host.textContent).not.toContain('Your saved surprise services are from another collection');
        const request = fetchMock.mock.calls[0]![1] as RequestInit;
        expect(JSON.parse(String(request.body)).occasion_slug).toBe('holiday');
    });

    it('updates an existing collection-context message when the locale changes', async () => {
        const shop = useShop();
        shop.state.config = {
            packageSlug: 'standard-surprise', occasionSlug: 'wedding', addonIds: [],
            artistId: null, artistService: null, deliveryDate: null,
        };
        await mount(SurpriseConfigurator, {
            catalogPackages: [demoPackages[0]], catalogAddons: [], catalogArtists: [],
            occasionSlug: 'holiday', occasionName: '', giftPicker: false,
        });
        const source = 'Your saved surprise services are from another collection. Choose a {occasion} package below to switch; your gifts and delivery details will stay in the bag.';
        expect(host.textContent).toContain(t(source, { occasion: 'occasion' }));

        setLocale('am');
        await nextTick();
        expect(host.textContent).toContain(t(source, { occasion: t('occasion') }));
        expect(host.textContent).not.toContain('Your saved surprise services are from another collection');

        setLocale('en');
        await nextTick();
        expect(host.textContent).toContain(t(source, { occasion: 'occasion' }));
    });

    it('switches back to Wedding while retaining compatible services and the separate order draft', async () => {
        const shop = useShop();
        const deliveryDate = new Date(Date.now() + 10 * 86400000).toISOString().slice(0, 10);
        shop.addItem(demoProducts[7]!, 1, {});
        shop.state.cartOpen = false;
        shop.state.config = {
            packageSlug: 'vip-surprise', occasionSlug: 'holiday', addonIds: [1, 4], artistId: 2,
            artistService: 'Live Song Performance', deliveryDate,
        };
        sessionStorage.setItem(CHECKOUT_DRAFT_KEY, JSON.stringify({ buyerName: 'Reverse Draft', occasion: 'Holiday' }));
        fetchMock.mockImplementation((input) => Promise.resolve(String(input).includes('/availability')
            ? jsonResponse({ available: true })
            : quoteResponse()));

        await mount(SurpriseConfigurator, {
            catalogPackages: [demoPackages[1], demoPackages[2]],
            catalogAddons: [demoAddons[0], demoAddons[1], demoAddons[2]],
            catalogArtists: [demoArtists[0], demoArtists[1]],
            occasionSlug: 'wedding', occasionName: 'Wedding', giftPicker: false, checkoutAction: true,
        });

        expect(fetchMock).not.toHaveBeenCalled();
        const vip = [...host.querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.includes('VIP Surprise'))!;
        vip.click();
        await vi.advanceTimersByTimeAsync(300);
        await nextTick();

        expect(shop.state.config).toMatchObject({
            packageSlug: 'vip-surprise', occasionSlug: 'wedding', addonIds: [1], artistId: 2,
            artistService: 'Live Song Performance', deliveryDate,
        });
        expect(shop.state.items).toHaveLength(1);
        expect(shop.state.items[0]!.product.id).toBe(demoProducts[7]!.id);
        expect(JSON.parse(sessionStorage.getItem(CHECKOUT_DRAFT_KEY)!)).toMatchObject({
            buyerName: 'Reverse Draft', occasion: 'Holiday',
        });
        const quoteCall = fetchMock.mock.calls.find((call) => call[0] === '/api/v1/cart/calculate')!;
        expect(JSON.parse(String((quoteCall[1] as RequestInit).body))).toMatchObject({
            package_slug: 'vip-surprise', occasion_slug: 'wedding', addon_ids: [1], artist_id: 2,
        });
    });

    it('applies the same dependent-service cleanup during general package initialization', async () => {
        const shop = useShop();
        shop.addItem(demoProducts[0]!, 1, {});
        shop.state.cartOpen = false;
        shop.state.config = {
            packageSlug: 'vip-surprise', occasionSlug: 'holiday', addonIds: [3, 4], artistId: 3,
            artistService: 'Personalized Comedy Message', deliveryDate: null,
        };
        sessionStorage.setItem(CHECKOUT_DRAFT_KEY, JSON.stringify({ buyerName: 'General Draft', occasion: 'Holiday' }));
        window.history.pushState({}, '', '/surprise-packages?tier=standard');

        await mount(SurprisePackages);

        expect(shop.state.config).toMatchObject({
            packageSlug: 'standard-surprise', occasionSlug: null, addonIds: [4], artistId: null,
            artistService: null,
        });
        expect(shop.state.items).toHaveLength(1);
        expect(JSON.parse(sessionStorage.getItem(CHECKOUT_DRAFT_KEY)!)).toMatchObject({
            buyerName: 'General Draft', occasion: 'Holiday',
        });
        const request = fetchMock.mock.calls[0]![1] as RequestInit;
        expect(JSON.parse(String(request.body))).toMatchObject({
            package_slug: 'standard-surprise', occasion_slug: null, addon_ids: [4], artist_id: null,
        });
    });

    it('curates the page while keeping existing bag lines visible', async () => {
        const detail = {
            ...demoOccasions[0]!, productIds: [8], packageIds: [1], addonIds: [1], artistIds: [],
        };
        setPageProps({
            currency: 'ETB', categories: demoCategories, products: demoProducts,
            packages: demoPackages, addons: demoAddons, artists: demoArtists,
            occasions: demoOccasions, occasion: detail,
        });
        const shop = useShop();
        shop.addItem(demoProducts[0]!, 1, {}); // Existing Red Rose line from another collection.

        await mount(OccasionDetail);

        expect(host.textContent).toContain('Leather Handbag');
        expect(host.textContent).not.toContain('Red Rose Gift Box');
        expect(host.textContent).toContain('Standard Surprise');
        expect(host.textContent).not.toContain('VIP Surprise');
        const drawer = document.body.querySelector<HTMLElement>('aside[aria-label="Shopping bag"]');
        expect(drawer?.textContent).toContain('Red Rose Gift Box');
    });
});
