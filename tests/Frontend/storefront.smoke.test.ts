// @vitest-environment happy-dom
import { beforeEach, afterEach, describe, expect, it, vi } from 'vitest';
import { createApp, nextTick, type App as VueApp } from 'vue';

vi.mock('gsap', () => ({
    default: {
        registerPlugin: vi.fn(),
        context: (callback: () => void) => { callback(); return { revert: vi.fn() }; },
        utils: { toArray: () => [] },
        from: vi.fn(),
    },
}));
vi.mock('gsap/ScrollTrigger', () => ({ ScrollTrigger: {} }));

const pages = [
    ['/', 'Home', 'Send Love.'],
    ['/products', 'Catalog', 'thoughtful gifts'],
    ['/products/red-rose-gift-box', 'ProductDetail', 'Red Rose Gift Box'],
    ['/occasions/gena', 'OccasionDetail', 'Gena / Christmas'],
    ['/occasions/wedding', 'OccasionDetail', 'Wedding gift bundles'],
    ['/artists', 'Artists', 'Meet Our Artists'],
    ['/artists/teddy-afa', 'ArtistDetail', 'Teddy Afa'],
    ['/moments', 'Moments', 'Captured Moments'],
    ['/checkout', 'Checkout', 'Secure Checkout'],
    ['/track-order?order=KG-DEMO-1001&demo=1', 'TrackOrder', 'Track Your Surprise'],
    ['/dashboard', 'Dashboard', 'Welcome back'],
    ['/about', 'About', 'Distance should never'],
    ['/contact', 'Contact', 'We’re here for you.'],
    ['/privacy', 'Legal', 'Privacy Policy'],
    ['/terms', 'Legal', 'Terms of Service'],
    ['/login', 'Login', 'Good to see you.'],
    ['/register', 'Register', 'Create your account'],
    ['/missing', 'NotFound', 'We can’t find that page.'],
] as const;

let app: VueApp | undefined;
let host: HTMLDivElement;

beforeEach(() => {
    localStorage.clear();
    sessionStorage.clear();
    document.body.innerHTML = '';
    host = document.createElement('div');
    document.body.appendChild(host);
    Object.defineProperty(window, 'matchMedia', { configurable: true, value: vi.fn(() => ({ matches: true, addEventListener: vi.fn(), removeEventListener: vi.fn() })) });
});

afterEach(() => {
    app?.unmount();
    app = undefined;
    host.remove();
});

describe('storefront page runtime smoke tests', () => {
    it.each([
        ['/gifts', 'thoughtful gifts'],
        ['/gifts/red-rose-gift-box', 'Red Rose Gift Box'],
        ['/captured-moments', 'Captured Moments'],
        ['/occasions/wedding', 'Wedding gift bundles'],
        ['/track?order=KG-DEMO-1001&demo=1', 'Track Your Surprise'],
    ] as const)('resolves the preview alias %s', async (path, expectedText) => {
        window.history.pushState({}, '', path);
        app = createApp((await import('../../resources/js/App.vue')).default);
        const routeErrors: unknown[] = [];
        app.config.errorHandler = (error) => { routeErrors.push(error); };
        app.mount(host);
        await vi.waitFor(() => {
            expect(routeErrors).toEqual([]);
            expect(host.textContent).toContain(expectedText);
        }, { timeout: 5_000 });
        expect(host.textContent).not.toContain('We can’t find that page.');
    });

    it.each(pages)('mounts %s without runtime errors', async (path, page, expectedText) => {
        window.history.pushState({}, '', path);
        const component = (await import(`../../resources/js/Pages/${page}.vue`)).default;
        app = createApp(component);
        app.config.warnHandler = (message) => { throw new Error(message); };
        app.mount(host);
        await nextTick();
        expect(host.textContent).toContain(expectedText);
        expect(document.querySelector('header')).not.toBeNull();
        expect(document.querySelector('footer')).not.toBeNull();
    });
});
