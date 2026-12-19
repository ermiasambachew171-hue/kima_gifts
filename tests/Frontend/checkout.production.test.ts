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

import Checkout from '../../resources/js/Pages/Checkout.vue';
import { demoAddons, demoArtists, demoCategories, demoPackages, demoProducts } from '../../resources/js/Data/demo';
import { setPageProps } from '../../resources/js/Lib/page';
import { useShop } from '../../resources/js/Stores/useShop';

interface DeferredQuote {
    body: Record<string, unknown>;
    resolve: (response: Response) => void;
}

const fetchMock = vi.fn();
const deferredQuotes: DeferredQuote[] = [];
let app: VueApp | undefined;
let host: HTMLDivElement;

function jsonResponse(body: unknown, ok = true): Response {
    return { ok, json: async () => body } as Response;
}

function quoteResponse(currency: 'ETB' | 'USD', total: number, itemTotal: number): Response {
    return jsonResponse({
        currency, subtotal: itemTotal, package_fee: 0, artist_fee: 0, addons_fee: 0,
        delivery_fee: currency === 'ETB' ? 100 : 2, total,
        items: [{ product_id: 4, quantity: 1, total: itemTotal }],
    });
}

async function flush(): Promise<void> {
    await Promise.resolve();
    await Promise.resolve();
    await nextTick();
}

beforeEach(() => {
    vi.useFakeTimers();
    localStorage.clear();
    document.body.innerHTML = '';
    host = document.createElement('div');
    document.body.appendChild(host);
    Object.defineProperty(window, 'matchMedia', { configurable: true, value: vi.fn(() => ({ matches: true })) });
    setPageProps({
        currency: 'ETB', categories: demoCategories, products: demoProducts,
        packages: demoPackages, addons: demoAddons, artists: demoArtists,
    });
    const shop = useShop();
    shop.clearCart();
    shop.state.currency = 'ETB';
    shop.addItem(demoProducts[3]!, 1, {});
    shop.state.cartOpen = false;
    deferredQuotes.length = 0;
    fetchMock.mockReset();
    fetchMock.mockImplementation((input: RequestInfo | URL, init?: RequestInit) => {
        const url = String(input);
        if (url === '/api/v1/currency') return Promise.resolve(jsonResponse({ currency: JSON.parse(String(init?.body)).currency }));
        if (url === '/api/v1/cart/calculate') {
            return new Promise<Response>((resolve) => {
                deferredQuotes.push({ body: JSON.parse(String(init?.body)) as Record<string, unknown>, resolve });
            });
        }
        return Promise.reject(new Error(`Unexpected request: ${url}`));
    });
    vi.stubGlobal('fetch', fetchMock);
});

afterEach(() => {
    app?.unmount();
    app = undefined;
    host.remove();
    vi.unstubAllGlobals();
    vi.useRealTimers();
});

async function mountCheckout(): Promise<void> {
    window.history.pushState({}, '', '/checkout');
    app = createApp(Checkout);
    app.mount(host);
    await vi.advanceTimersByTimeAsync(250);
    await flush();
}

describe('production checkout server quotes', () => {
    it('refreshes persisted line-item display data from the server catalog', async () => {
        const current = { ...demoProducts[3]!, name: 'Current Server Chocolate', image: '/images/current-server.png' };
        setPageProps({
            currency: 'ETB', categories: demoCategories, products: demoProducts.map((product) => product.id === current.id ? current : product),
            packages: demoPackages, addons: demoAddons, artists: demoArtists,
        });
        const shop = useShop();
        shop.state.items[0]!.product = { ...demoProducts[3]!, name: 'Stale Local Name', image: '/images/stale.png' };

        await mountCheckout();

        expect(shop.state.items[0]!.product).toEqual(current);
        expect(host.textContent).toContain('Current Server Chocolate');
        expect(host.textContent).not.toContain('Stale Local Name');
        expect(host.querySelector('img[src="/images/current-server.png"]')).not.toBeNull();
    });

    it('keeps server totals distinct for two configurations of one product', async () => {
        const shop = useShop();
        const product = demoProducts[0]!;
        const attribute = product.attributes[0]!;
        shop.clearCart();
        shop.addItem(product, 2, { [attribute.id]: attribute.options[0]!.id });
        shop.addItem(product, 3, { [attribute.id]: attribute.options[1]!.id });
        shop.state.cartOpen = false;

        await mountCheckout();

        expect(deferredQuotes[0]!.body.items).toHaveLength(2);
        deferredQuotes[0]!.resolve(jsonResponse({
            currency: 'ETB', subtotal: 5700, package_fee: 0, artist_fee: 0, addons_fee: 0,
            delivery_fee: 100, total: 5800,
            items: [
                { product_id: product.id, total: 2400 },
                { product_id: product.id, total: 3300 },
            ],
        }));
        await flush();

        expect(host.querySelector('aside')!.textContent).toContain('ETB 2,400');
        expect(host.querySelector('aside')!.textContent).toContain('ETB 3,300');
        expect(host.querySelector('aside')!.textContent).toContain('ETB 5,800');
    });

    it('uses itemized server totals instead of client estimates', async () => {
        await mountCheckout();

        expect(deferredQuotes).toHaveLength(1);
        expect(deferredQuotes[0]!.body).toMatchObject({
            currency: 'ETB', items: [{ product_id: 4, quantity: 1, options: {} }],
            package_slug: null, delivery: { date: null },
        });
        expect(host.textContent).toContain('Updating exact server total…');

        deferredQuotes[0]!.resolve(quoteResponse('ETB', 1_200, 1_100));
        await flush();

        expect(host.textContent).toContain('Server-verified total');
        expect(host.textContent).toContain('ETB 1,200');
        expect(host.textContent).toContain('ETB 1,100');
        expect(host.textContent).not.toContain('ETB 1,000');
        expect(host.textContent).not.toContain('Updating exact server total…');
    });

    it('discards a late older-currency response after the buyer mode changes', async () => {
        await mountCheckout();
        const abroad = [...host.querySelectorAll('button')].find((button) => button.textContent?.includes('Buying from abroad'))!;
        abroad.click();
        await nextTick();
        await vi.advanceTimersByTimeAsync(250);
        await flush();

        expect(deferredQuotes).toHaveLength(2);
        expect(deferredQuotes[0]!.body.currency).toBe('ETB');
        expect(deferredQuotes[1]!.body.currency).toBe('USD');

        deferredQuotes[1]!.resolve(quoteResponse('USD', 12, 10));
        await flush();
        expect(host.textContent).toContain('Server-verified total');
        expect(host.textContent).toContain('USD 12');

        deferredQuotes[0]!.resolve(quoteResponse('ETB', 1_000, 900));
        await flush();
        expect(host.textContent).toContain('USD 12');
        expect(host.textContent).not.toContain('ETB 1,000');
        expect(host.textContent).toContain('Server-verified total');
    });
});
