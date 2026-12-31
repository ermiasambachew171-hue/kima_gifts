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

import TrackOrder from '../../resources/js/Pages/TrackOrder.vue';
import { demoProducts } from '../../resources/js/Data/demo';
import { setPageProps } from '../../resources/js/Lib/page';
import { useShop } from '../../resources/js/Stores/useShop';
import { installCatalog } from './helpers';

const fetchMock = vi.fn();
const visitMock = vi.fn();
let verificationResponses: Response[] = [];
let verificationBodies: Array<Record<string, unknown>> = [];
let app: VueApp | undefined;
let host: HTMLDivElement;

function jsonResponse(body: unknown, status = 200): Response {
    return { ok: status >= 200 && status < 300, status, json: async () => body } as Response;
}

async function flush(): Promise<void> {
    await Promise.resolve();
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
    Object.defineProperty(window, 'matchMedia', { configurable: true, value: vi.fn(() => ({ matches: true, addEventListener: vi.fn(), removeEventListener: vi.fn() })) });
    Object.defineProperty(document, 'visibilityState', { configurable: true, value: 'visible' });
    installCatalog();
    const shop = useShop();
    shop.clearCart();
    shop.state.currency = 'ETB';
    shop.state.cartOpen = false;
    verificationResponses = [];
    verificationBodies = [];
    fetchMock.mockReset();
    fetchMock.mockImplementation((input: RequestInfo | URL, init?: RequestInit) => {
        if (String(input) === '/payment/chapa/verify') {
            verificationBodies.push(JSON.parse(String(init?.body)) as Record<string, unknown>);
            return Promise.resolve(verificationResponses.shift() ?? jsonResponse({ paid: false, message: 'Still pending.' }, 202));
        }
        return Promise.resolve(jsonResponse({}));
    });
    vi.stubGlobal('fetch', fetchMock);
    visitMock.mockReset();
    vi.spyOn(router, 'visit').mockImplementation(visitMock);
});

afterEach(() => {
    app?.unmount();
    app = undefined;
    host.remove();
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
    vi.useRealTimers();
});

async function mountTracking(
    paymentMode: 'chapa' | 'manual' = 'chapa',
    orderOverrides: Record<string, unknown> = {},
    flash: Record<string, unknown> = {},
): Promise<void> {
    installCatalog({}, {
        trackingOrder: {
            orderNumber: 'KG-TEST-1001', status: 'order_received', statusLabel: 'Order Received',
            paymentStatus: 'pending', paymentMode, currency: 'ETB',
            subtotal: 1000, packageFee: 500, serviceFee: 500, artistFee: 0,
            deliveryFee: 100, bundleDeliveryFee: 100, serviceDeliveryFee: 0, total: 2100,
            recipientName: 'Recipient', deliveryCity: 'Addis Ababa', subCity: 'Bole', address: 'Test address',
            deliveryDate: '2026-12-20', deliveryTimeWindow: '10:00 - 12:00',
            occasion: 'Gena / Christmas', giftBundle: 'Gena / Christmas Family Bundle', serviceTier: 'Standard Surprise',
            artistName: null, artistAvatar: null, artistService: null, artistServiceReference: null, proofMedia: [], history: [],
            ...orderOverrides,
        },
        flash, errors: {},
    });
    window.history.pushState({}, '', '/track-order?order=KG-TEST-1001&payment_check=1');
    app = createApp(TrackOrder);
    app.mount(host);
    await flush();
}

describe('production tracking payment verification', () => {
    it('retries a pending verification once scheduled and clears the cart only after paid', async () => {
        const shop = useShop();
        shop.addItem(demoProducts[3]!, 1, {});
        shop.state.cartOpen = false;
        verificationResponses = [
            jsonResponse({ paid: false, message: 'Chapa is processing.' }, 202),
            jsonResponse({ paid: true, status: 'paid', message: 'Payment verified.' }),
        ];
        await mountTracking();

        expect(verificationBodies).toHaveLength(1);
        expect(verificationBodies[0]).toEqual({ order_number: 'KG-TEST-1001' });
        expect(shop.state.items).toHaveLength(1);
        await vi.advanceTimersByTimeAsync(2499);
        expect(verificationBodies).toHaveLength(1);
        await vi.advanceTimersByTimeAsync(1);
        await flush();

        expect(verificationBodies).toHaveLength(2);
        expect(shop.state.items).toHaveLength(0);
        expect(visitMock).toHaveBeenCalledWith('/track-order?order=KG-TEST-1001');
    });

    it('bounds automatic pending retries and preserves the cart while unpaid', async () => {
        const shop = useShop();
        shop.addItem(demoProducts[3]!, 1, {});
        shop.state.cartOpen = false;
        verificationResponses = Array.from({ length: 5 }, () => jsonResponse({ paid: false, message: 'Still pending.' }, 202));
        await mountTracking();

        for (let retry = 0; retry < 4; retry++) {
            await vi.advanceTimersByTimeAsync(2500);
            await flush();
        }
        expect(verificationBodies).toHaveLength(5);
        await vi.advanceTimersByTimeAsync(10_000);
        await flush();
        expect(verificationBodies).toHaveLength(5);
        expect(shop.state.items).toHaveLength(1);
        expect(visitMock).not.toHaveBeenCalled();
        expect(host.textContent).toContain('Still pending.');
    });

    it('ignores a clear-cart flash for another order and shows exact payment guidance', async () => {
        const shop = useShop();
        shop.addItem(demoProducts[3]!, 1, {});
        shop.state.cartOpen = false;
        await mountTracking('chapa', {}, { clear_cart: true, clear_cart_order: 'KG-OTHER-999' });

        expect(shop.state.items).toHaveLength(1);
        expect(host.textContent).toContain('Payment purpose:');
        expect(host.textContent).toContain('ETB 2,100');
        expect(host.textContent).toContain('Gena / Christmas');
        expect(host.textContent).toContain('Gena / Christmas Family Bundle');
        expect(host.textContent).toContain('Standard Surprise');
        expect(host.textContent).toContain('USSD: complete the session on your phone before it expires.');
        expect(host.textContent).toContain('use Check payment status first');
    });

    it('clears the cart only when tracking observes an unpaid-to-paid transition', async () => {
        const shop = useShop();
        shop.addItem(demoProducts[3]!, 1, {});
        shop.state.cartOpen = false;
        let polledPaymentStatus = 'failed';
        const implementation = fetchMock.getMockImplementation()!;
        fetchMock.mockImplementation((input: RequestInfo | URL, init?: RequestInit) => {
            if (String(input).startsWith('/api/v1/orders/track')) {
                return Promise.resolve(jsonResponse({ order: {
                    paymentStatus: polledPaymentStatus,
                    status: polledPaymentStatus === 'paid' ? 'payment_confirmed' : 'order_received',
                } }));
            }
            return implementation(input, init);
        });
        await mountTracking();
        expect(shop.state.items).toHaveLength(1);

        await vi.advanceTimersByTimeAsync(15_000);
        await flush();
        expect(shop.state.items).toHaveLength(1);
        polledPaymentStatus = 'paid';
        await vi.advanceTimersByTimeAsync(15_000);
        await flush();
        expect(shop.state.items).toHaveLength(0);
    });

    it('ignores a polling payload that explicitly belongs to another order', async () => {
        const shop = useShop();
        shop.addItem(demoProducts[3]!, 1, {});
        shop.state.cartOpen = false;
        const implementation = fetchMock.getMockImplementation()!;
        fetchMock.mockImplementation((input: RequestInfo | URL, init?: RequestInit) => {
            if (String(input).startsWith('/api/v1/orders/track')) {
                return Promise.resolve(jsonResponse({ order: {
                    orderNumber: 'KG-OTHER-999', paymentStatus: 'paid', status: 'payment_confirmed',
                } }));
            }
            return implementation(input, init);
        });
        await mountTracking('manual');

        await vi.advanceTimersByTimeAsync(15_000);
        await flush();

        expect(shop.state.items).toHaveLength(1);
        expect(host.textContent).toContain('KG-TEST-1001');
        expect(host.textContent).not.toContain('KG-OTHER-999');
    });

    it('keeps cancelled tracking terminal and preserves the last audited stage', async () => {
        await mountTracking('chapa', {
            status: 'cancelled', statusLabel: 'Cancelled', paymentStatus: 'pending',
            history: [
                { status: 'order_received', label: 'Order Received', note: 'Order received.', createdAt: '2026-12-18T09:00:00Z' },
                { status: 'payment_confirmed', label: 'Payment Confirmed', note: 'Payment confirmed.', createdAt: '2026-12-18T09:05:00Z' },
                { status: 'order_accepted', label: 'Order Accepted', note: 'Accepted by operations.', createdAt: '2026-12-18T10:00:00Z' },
                { status: 'cancelled', label: 'Cancelled', note: 'Customer requested cancellation.', createdAt: '2026-12-18T11:00:00Z' },
            ],
        });

        expect(host.textContent).toContain('This order was cancelled.');
        expect(host.textContent).toContain('Its tracking sequence is closed.');
        expect(host.textContent).toContain('Accepted by operations.');
        expect(host.textContent).toContain('Not reached because this order was cancelled.');
        expect(host.textContent).toContain('Not reached');
        expect(host.textContent).toContain('Order journey');
        expect(host.textContent).not.toContain('Live order journey');
        expect(host.textContent).not.toContain('Check payment status');
        expect(host.textContent).not.toContain('Retry Secure Payment');
        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('does not offer or execute Chapa checks for a manual payment', async () => {
        await mountTracking('manual');

        expect(fetchMock).not.toHaveBeenCalled();
        expect(host.textContent).not.toContain('Check payment status');
        expect(host.textContent).not.toContain('Retry Secure Payment');
        expect(host.textContent).not.toContain('Open Demo Checkout');
    });
});
