// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, nextTick, type App as VueApp } from 'vue';

vi.mock('@/Lib/environment', () => ({
    previewMode: false,
    navigate: vi.fn(),
    currentPath: () => window.location.pathname,
    queryParams: () => new URLSearchParams(window.location.search),
}));

import SurpriseConfigurator from '../../resources/js/Components/SurpriseConfigurator.vue';
import { demoAddons, demoArtists, demoCategories, demoPackages, demoProducts } from '../../resources/js/Data/demo';
import { setPageProps } from '../../resources/js/Lib/page';
import { useShop } from '../../resources/js/Stores/useShop';

const fetchMock = vi.fn();
let app: VueApp | undefined;
let host: HTMLDivElement;

beforeEach(() => {
    vi.useFakeTimers();
    localStorage.clear();
    sessionStorage.clear();
    document.body.innerHTML = '';
    host = document.createElement('div');
    document.body.appendChild(host);
    setPageProps({
        currency: 'ETB', categories: demoCategories, products: demoProducts,
        packages: demoPackages, addons: demoAddons, artists: demoArtists,
    });
    const shop = useShop();
    shop.clearCart();
    shop.state.currency = 'ETB';
    fetchMock.mockReset();
    vi.stubGlobal('fetch', fetchMock);
});

afterEach(() => {
    app?.unmount();
    app = undefined;
    host.remove();
    vi.unstubAllGlobals();
    vi.useRealTimers();
});

async function mount(props: Record<string, unknown> = {}): Promise<void> {
    app = createApp(SurpriseConfigurator, props);
    app.mount(host);
    await vi.advanceTimersByTimeAsync(300);
    await nextTick();
}

function jsonResponse(body: unknown, ok = true): Response {
    return { ok, json: async () => body } as Response;
}

describe('production surprise configurator', () => {
    it('renders the itemized total returned by the server', async () => {
        const shop = useShop();
        shop.state.config.packageSlug = 'standard-surprise';
        fetchMock.mockResolvedValue(jsonResponse({
            currency: 'ETB', subtotal: 1800, package_fee: 500, artist_fee: 0,
            addons_fee: 0, delivery_fee: 100, total: 2400,
        }));

        await mount({ quoteItems: [{ product_id: 4, quantity: 2, options: {} }] });

        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(fetchMock.mock.calls[0]![0]).toBe('/api/v1/cart/calculate');
        const request = fetchMock.mock.calls[0]![1] as RequestInit;
        expect(JSON.parse(String(request.body))).toMatchObject({
            currency: 'ETB', package_slug: 'standard-surprise',
            items: [{ product_id: 4, quantity: 2, options: {} }],
        });
        expect(host.textContent).toContain('Server calculated');
        expect(host.textContent).toContain('ETB 2,400');
    });

    it('stops at a live unavailable result without calculating or emitting checkout', async () => {
        const shop = useShop();
        shop.state.config.packageSlug = 'vip-surprise';
        shop.state.config.artistId = 1;
        shop.state.config.artistService = demoArtists[0]!.services[0]!;
        shop.state.config.deliveryDate = new Date(Date.now() + 2 * 86400000).toISOString().slice(0, 10);
        fetchMock.mockResolvedValue(jsonResponse({ available: false }));
        const checkout = vi.fn();

        await mount({ quoteItems: [], checkoutAction: true, onCheckout: checkout });

        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(String(fetchMock.mock.calls[0]![0])).toContain('/api/v1/artists/1/availability?date=');
        expect(host.textContent).toContain('already booked or unavailable');
        expect(host.textContent).not.toContain('Server calculated');
        expect(checkout).not.toHaveBeenCalled();
    });
});
