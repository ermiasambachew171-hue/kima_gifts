// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, nextTick, type App as VueApp } from 'vue';
import ProductDetail from '../../resources/js/Pages/ProductDetail.vue';
import Catalog from '../../resources/js/Pages/Catalog.vue';
import SurprisePackages from '../../resources/js/Pages/SurprisePackages.vue';
import Checkout from '../../resources/js/Pages/Checkout.vue';
import Moments from '../../resources/js/Pages/Moments.vue';
import { demoProducts } from '../../resources/js/Data/demo';
import { useShop } from '../../resources/js/Stores/useShop';

vi.mock('gsap', () => ({ default: { registerPlugin: vi.fn(), context: (callback: () => void) => { callback(); return { revert: vi.fn() }; }, utils: { toArray: () => [] }, from: vi.fn() } }));
vi.mock('gsap/ScrollTrigger', () => ({ ScrollTrigger: {} }));

let app: VueApp | undefined;
let host: HTMLDivElement;

beforeEach(() => {
    localStorage.clear();
    document.body.innerHTML = '';
    host = document.createElement('div');
    document.body.appendChild(host);
    Object.defineProperty(window, 'matchMedia', { configurable: true, value: vi.fn(() => ({ matches: true })) });
    const shop = useShop();
    shop.clearCart();
    shop.state.cartOpen = false;
    shop.state.searchOpen = false;
    shop.state.menuOpen = false;
});

afterEach(() => { app?.unmount(); app = undefined; host.remove(); });
async function mount(component: unknown, path: string) {
    window.history.pushState({}, '', path);
    app = createApp(component as never);
    app.mount(host);
    await nextTick();
}

describe('storefront interactions', () => {
    it('adds a product with selected options to the gift bag', async () => {
        await mount(ProductDetail, '/products/red-rose-gift-box');
        const optionButton = [...host.querySelectorAll('button')].find((button) => button.textContent?.includes('24 Roses'))!;
        optionButton.click();
        await nextTick();
        const addButton = [...host.querySelectorAll('button')].find((button) => button.textContent?.includes('Add to Gift Bag'))!;
        addButton.click();
        await nextTick();
        const shop = useShop();
        expect(shop.state.items).toHaveLength(1);
        expect(shop.subtotal.value).toBe(2150);
        expect(document.body.textContent).toContain('Your Gift Bag');
    });

    it('filters the catalog from the search field', async () => {
        await mount(Catalog, '/products');
        const input = host.querySelector<HTMLInputElement>('input[aria-label="Search catalog"]')!;
        input.value = 'birthday cake';
        input.dispatchEvent(new Event('input'));
        await nextTick();
        expect(host.textContent).toContain('Celebration Birthday Cake');
        expect(host.textContent).not.toContain('Wireless Headphones');
    });

    it('includes products above the old fixed default price ceiling', async () => {
        const expensive = { ...demoProducts[0]!, id: 999, name: 'Expensive Server Gift', priceEtb: 25_000 };
        demoProducts.push(expensive);
        try {
            await mount(Catalog, '/products');
            expect(host.textContent).toContain('Expensive Server Gift');
            expect(host.querySelector<HTMLInputElement>('#max-price')!.value).toBe('25000');
        } finally {
            demoProducts.splice(demoProducts.indexOf(expensive), 1);
        }
    });

    it('filters the catalog by occasion and the selected currency price range', async () => {
        await mount(Catalog, '/products?occasion=Graduation&min_price=2000&max_price=3000');

        expect(host.textContent).toContain('Wireless Headphones');
        expect(host.textContent).not.toContain('Red Rose Gift Box');
        expect(host.textContent).not.toContain('Leather Handbag');
    });

    it('filters captured moments by both tier and artist', async () => {
        await mount(Moments, '/moments');
        const artist = host.querySelector<HTMLSelectElement>('select[aria-label="Filter moments by artist"]')!;
        artist.value = 'Teddy Afa';
        artist.dispatchEvent(new Event('change'));
        await nextTick();

        expect(host.textContent).toContain('A Birthday Across Borders');
        expect(host.textContent).toContain('Her Best Birthday Yet');
        expect(host.textContent).not.toContain('A Night to Remember');
    });

    it('keeps local checkout in ETB and diaspora checkout in USD', async () => {
        const shop = useShop();
        shop.state.currency = 'ETB';
        await mount(Checkout, '/checkout');

        const abroad = [...host.querySelectorAll('button')].find((button) => button.textContent?.includes('Buying from abroad'))!;
        abroad.click();
        await nextTick();
        expect(shop.state.currency).toBe('USD');

        const local = [...host.querySelectorAll('button')].find((button) => button.textContent?.includes('Buying in Ethiopia'))!;
        local.click();
        await nextTick();
        expect(shop.state.currency).toBe('ETB');
    });

    it('requires an artist before continuing a VIP surprise', async () => {
        await mount(SurprisePackages, '/surprise-packages');
        const continueButton = [...host.querySelectorAll('button')].find((button) => button.textContent?.includes('Continue to Checkout'))!;
        continueButton.click();
        await nextTick();
        expect(host.textContent).toContain('Please choose an artist for your surprise.');
    });
});
