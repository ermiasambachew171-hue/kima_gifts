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
import { demoAddons, demoArtists, demoCategories, demoOccasions, demoPackages, demoProducts } from '../../resources/js/Data/demo';
import { setPageProps } from '../../resources/js/Lib/page';
import { CHECKOUT_DRAFT_KEY, useShop } from '../../resources/js/Stores/useShop';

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
    sessionStorage.clear();
    document.body.innerHTML = '';
    host = document.createElement('div');
    document.body.appendChild(host);
    Object.defineProperty(window, 'matchMedia', { configurable: true, value: vi.fn(() => ({ matches: true })) });
    setPageProps({
        currency: 'ETB', categories: demoCategories, products: demoProducts,
        packages: demoPackages, addons: demoAddons, artists: demoArtists, occasions: demoOccasions,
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

    it('restores a populated selection and tab draft without restoring consent', async () => {
        const shop = useShop();
        const deliveryDate = new Date(Date.now() + 10 * 86400000).toISOString().slice(0, 10);
        const previouslyConfiguredDate = new Date(Date.now() + 11 * 86400000).toISOString().slice(0, 10);
        shop.state.config = {
            packageSlug: 'vip-surprise', occasionSlug: 'wedding', addonIds: [1, 3], artistId: 1,
            artistService: 'Live Song Performance', deliveryDate: previouslyConfiguredDate,
        };
        sessionStorage.setItem(CHECKOUT_DRAFT_KEY, JSON.stringify({
            buyerName: 'Restored Buyer', buyerEmail: 'restored@example.com', buyerPhone: '+251911000000',
            recipientName: 'Restored Recipient', recipientPhone: '+251922000000', alternatePhone: '+251933000000',
            recipientEmail: 'recipient@example.com', address: '24 Restored Avenue', subCity: 'Bole', landmark: 'Restored Landmark',
            deliveryDate, deliveryTimeWindow: '14:00 - 16:00', occasion: 'Anniversary', isAnonymous: true,
            giftMessage: 'A restored message with every detail.', deliveryInstructions: 'Call the recipient on arrival.', agree: true,
        }));

        await mountCheckout();

        expect(shop.state.config.deliveryDate).toBe(deliveryDate);
        expect(JSON.parse(sessionStorage.getItem(CHECKOUT_DRAFT_KEY)!)).not.toHaveProperty('agree');
        const summary = host.querySelector('aside')!.textContent!;
        expect(summary).toContain('VIP Surprise');
        expect(summary).toContain('Wedding collection');
        expect(summary).toContain('Teddy Afa');
        expect(summary).toContain('Live Song Performance');
        expect(summary).toContain('Handwritten Greeting Card');
        expect(summary).toContain('Celebration Decoration');
        expect(summary).toContain('Restored Recipient');
        expect(summary).toContain('24 Restored Avenue, Bole, Addis Ababa');
        expect(summary).toContain('Near Restored Landmark');
        expect(summary).toContain('Call the recipient on arrival.');
        expect(summary).toContain('A restored message with every detail.');
        expect(summary).toContain('Send anonymously');
        expect(deferredQuotes[0]!.body).toMatchObject({
            package_slug: 'vip-surprise', occasion_slug: 'wedding', addon_ids: [1, 3], artist_id: 1,
            artist_service: 'Live Song Performance', delivery: { date: deliveryDate },
        });

        const continueButton = [...host.querySelectorAll('button')].find((button) => button.textContent?.includes('Continue to Recipient'))!;
        continueButton.click();
        await nextTick();
        const reviewButton = [...host.querySelectorAll('button')].find((button) => button.textContent?.includes('Review Your Order'))!;
        reviewButton.click();
        await nextTick();
        expect(host.textContent).toContain('One last look');
        const consent = host.querySelector<HTMLInputElement>('input[type="checkbox"]')!;
        expect(consent.checked).toBe(false);

        deferredQuotes[0]!.resolve(jsonResponse({
            currency: 'ETB', subtotal: 900, package_fee: 2500, artist_fee: 3500,
            addons_fee: 950, delivery_fee: 100, total: 7950,
            items: [{ product_id: 4, total: 900 }],
            addons: [{ id: 1, name: 'Handwritten Greeting Card', unit_price: 150 }, { id: 3, name: 'Celebration Decoration', unit_price: 800 }],
        }));
        await flush();
        expect(host.querySelector('aside')!.textContent).toContain('ETB 150');
        expect(host.querySelector('aside')!.textContent).toContain('ETB 800');
        expect(host.querySelector('aside')!.textContent).toContain('ETB 7,950');
        expect(host.querySelector('aside')!.textContent).toContain('Server-verified total');
    });

    it('writes personal drafts only to session storage and restores them after remounting', async () => {
        await mountCheckout();
        const input = host.querySelector<HTMLInputElement>('#buyer-name')!;
        input.value = 'Tab Scoped Buyer';
        input.dispatchEvent(new Event('input'));
        await flush();

        const stored = JSON.parse(sessionStorage.getItem(CHECKOUT_DRAFT_KEY)!) as Record<string, unknown>;
        expect(stored.buyerName).toBe('Tab Scoped Buyer');
        expect(stored).not.toHaveProperty('agree');
        expect(localStorage.getItem(CHECKOUT_DRAFT_KEY)).toBeNull();

        app!.unmount();
        app = undefined;
        host.innerHTML = '';
        await mountCheckout();
        expect(host.querySelector<HTMLInputElement>('#buyer-name')!.value).toBe('Tab Scoped Buyer');
    });

    it('removes selection lines and confirms Clear bag without erasing personal drafts', async () => {
        const shop = useShop();
        const deliveryDate = new Date(Date.now() + 10 * 86400000).toISOString().slice(0, 10);
        shop.state.config = {
            packageSlug: 'vip-surprise', occasionSlug: 'wedding', addonIds: [1, 3], artistId: 1,
            artistService: 'Live Song Performance', deliveryDate,
        };
        await mountCheckout();
        const aside = () => host.querySelector('aside')!;
        const remove = async (label: string) => {
            const button = [...aside().querySelectorAll<HTMLButtonElement>('button')]
                .find((candidate) => candidate.getAttribute('aria-label') === label)!;
            expect(button, label).toBeDefined();
            button.click();
            await nextTick();
        };

        await remove('Remove Chocolate Gift Box');
        expect(shop.state.items).toHaveLength(0);
        await remove('Remove Handwritten Greeting Card');
        expect(shop.state.config.addonIds).toEqual([3]);
        await remove('Remove package and dependent artist and add-ons');
        expect(shop.state.config).toEqual({
            packageSlug: null, occasionSlug: null, addonIds: [], artistId: null, artistService: null, deliveryDate,
        });
        expect(shop.selectionCount.value).toBe(0);
        expect(aside().textContent).toContain('Your bag is empty');

        shop.addItem(demoProducts[3]!, 1, {});
        shop.state.cartOpen = false;
        shop.state.config.packageSlug = 'standard-surprise';
        shop.state.config.addonIds = [1];
        await flush();
        const buyer = host.querySelector<HTMLInputElement>('#buyer-name')!;
        buyer.value = 'Keep This Draft';
        buyer.dispatchEvent(new Event('input'));
        await flush();
        expect(shop.selectionCount.value).toBe(3);

        const clearButton = () => [...aside().querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.trim() === 'Clear bag')!;
        clearButton().click();
        await nextTick();
        expect(aside().textContent).toContain('Entered contact and delivery details will be kept');
        const cancel = [...aside().querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.trim() === 'Cancel')!;
        cancel.click();
        await nextTick();
        expect(shop.selectionCount.value).toBe(3);

        clearButton().click();
        await nextTick();
        const confirm = [...aside().querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.trim() === 'Yes, clear bag')!;
        confirm.click();
        await flush();

        expect(shop.selectionCount.value).toBe(0);
        expect(shop.state.config.deliveryDate).toBe(deliveryDate);
        expect(host.querySelector<HTMLInputElement>('#buyer-name')!.value).toBe('Keep This Draft');
        expect(JSON.parse(sessionStorage.getItem(CHECKOUT_DRAFT_KEY)!).buyerName).toBe('Keep This Draft');
        expect(aside().textContent).toContain('Your bag is empty');
    });

    it('disables checkout when a required artist is removed', async () => {
        const shop = useShop();
        const deliveryDate = new Date(Date.now() + 10 * 86400000).toISOString().slice(0, 10);
        shop.state.config = {
            packageSlug: 'vip-surprise', occasionSlug: null, addonIds: [1], artistId: 1,
            artistService: 'Live Song Performance', deliveryDate,
        };
        sessionStorage.setItem(CHECKOUT_DRAFT_KEY, JSON.stringify({
            buyerName: 'Valid Buyer', buyerEmail: 'valid@example.com', buyerPhone: '+251911000000',
            recipientName: 'Valid Recipient', recipientPhone: '+251922000000',
            address: '24 Valid Avenue', deliveryDate, deliveryTimeWindow: '10:00 - 12:00',
        }));
        await mountCheckout();
        const removeArtist = [...host.querySelector('aside')!.querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.getAttribute('aria-label') === 'Remove Teddy Afa')!;
        removeArtist.click();
        await nextTick();

        expect(shop.state.config.artistId).toBeNull();
        expect(host.querySelector('aside')!.textContent).toContain('Choose an artist for the VIP Surprise');
        const continueButton = [...host.querySelectorAll('button')].find((button) => button.textContent?.includes('Continue to Recipient'))!;
        continueButton.click();
        await nextTick();
        const reviewButton = [...host.querySelectorAll('button')].find((button) => button.textContent?.includes('Review Your Order'))!;
        reviewButton.click();
        await nextTick();

        expect(host.textContent).toContain('One last look');
        const payment = [...host.querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.includes('Continue to Payment'))!;
        expect(payment.disabled).toBe(true);
        await vi.advanceTimersByTimeAsync(250);
        await flush();
        expect(deferredQuotes).toHaveLength(1);
        expect(host.textContent).toContain('Review selection');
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
