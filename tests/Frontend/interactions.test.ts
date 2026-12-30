// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, nextTick, type App as VueApp } from 'vue';

const { navigateMock } = vi.hoisted(() => ({ navigateMock: vi.fn() }));
vi.mock('@/Lib/environment', () => ({
    previewMode: true,
    navigate: navigateMock,
    currentPath: () => window.location.pathname,
    queryParams: () => new URLSearchParams(window.location.search),
}));
vi.mock('gsap', () => ({ default: { registerPlugin: vi.fn(), context: (callback: () => void) => { callback(); return { revert: vi.fn() }; }, utils: { toArray: () => [] }, from: vi.fn() } }));
vi.mock('gsap/ScrollTrigger', () => ({ ScrollTrigger: {} }));

import ProductDetail from '../../resources/js/Pages/ProductDetail.vue';
import ProductCard from '../../resources/js/Components/ProductCard.vue';
import Home from '../../resources/js/Pages/Home.vue';
import Catalog from '../../resources/js/Pages/Catalog.vue';
import Register from '../../resources/js/Pages/Register.vue';
import Contact from '../../resources/js/Pages/Contact.vue';
import { demoProducts } from '../../resources/js/Data/demo';
import { legalDocuments } from '../../resources/js/Data/legal';
import { setPageProps } from '../../resources/js/Lib/page';
import { useShop } from '../../resources/js/Stores/useShop';
import { setLocale } from '../../resources/js/Stores/useLocale';

let app: VueApp | undefined;
let host: HTMLDivElement;

beforeEach(() => {
    setLocale('en');
    localStorage.clear();
    sessionStorage.clear();
    setPageProps({});
    document.body.innerHTML = '';
    host = document.createElement('div');
    document.body.appendChild(host);
    Object.defineProperty(window, 'matchMedia', { configurable: true, value: vi.fn(() => ({ matches: true, addEventListener: vi.fn(), removeEventListener: vi.fn() })) });
    const shop = useShop();
    shop.clearCart();
    shop.state.cartOpen = false;
    shop.state.searchOpen = false;
    shop.state.menuOpen = false;
    navigateMock.mockReset();
});

afterEach(() => {
    setLocale('en');
    app?.unmount();
    app = undefined;
    host.remove();
    document.body.innerHTML = '';
});

async function mount(component: unknown, path: string, props: Record<string, unknown> = {}): Promise<void> {
    window.history.pushState({}, '', path);
    app = createApp(component as never, props);
    app.mount(host);
    await nextTick();
}

describe('current storefront interactions', () => {
    it('requires explicit product options and preserves their canonical IDs and prices', async () => {
        await mount(ProductDetail, '/products/red-rose-gift-box');
        const shop = useShop();
        const add = () => [...host.querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.includes('Add gift to bag'))!;
        add().click();
        await nextTick();
        expect(host.textContent).toContain('Please choose flower count.');
        expect(shop.state.items).toHaveLength(0);

        for (const label of ['24 Roses', 'Luxury Gold']) {
            const option = [...host.querySelectorAll<HTMLButtonElement>('button')]
                .find((button) => button.textContent?.includes(label))!;
            option.click();
            await nextTick();
            expect(option.getAttribute('aria-pressed')).toBe('true');
        }
        add().click();
        await nextTick();
        expect(shop.state.items).toHaveLength(1);
        expect(shop.state.items[0]!.selectedOptions).toEqual({ 101: 1012, 102: 1022 });
        expect(shop.subtotal.value).toBe(2500);
        expect(document.body.textContent).toContain('Your Bag');
    });

    it('routes configurable quick-add products to their detail page but quick-adds simple gifts', async () => {
        const shop = useShop();
        const rose = demoProducts[0]!;
        await mount(ProductCard, '/products', { product: rose });
        const configurable = host.querySelector<HTMLButtonElement>('[aria-label="Choose options for Red Rose Gift Box"]')!;
        expect(configurable).not.toBeNull();
        configurable.click();
        await nextTick();
        expect(navigateMock).toHaveBeenCalledWith('/products/red-rose-gift-box');
        expect(shop.state.items).toHaveLength(0);

        app?.unmount();
        app = undefined;
        host.innerHTML = '';
        navigateMock.mockReset();
        const simple = demoProducts[3]!;
        await mount(ProductCard, '/products', { product: simple });
        const quickAdd = host.querySelector<HTMLButtonElement>('[aria-label="Quick add Chocolate Gift Box"]')!;
        quickAdd.click();
        await nextTick();
        expect(navigateMock).not.toHaveBeenCalled();
        expect(shop.state.items).toHaveLength(1);
        expect(shop.state.items[0]!.product.id).toBe(simple.id);
        expect(shop.state.items[0]!.selectedOptions).toEqual({});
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

    it('includes server products above any old fixed price ceiling', async () => {
        const expensive = { ...demoProducts[0]!, id: 999, slug: 'expensive-server-gift', name: 'Expensive Server Gift', priceEtb: 25_000 };
        demoProducts.push(expensive);
        try {
            await mount(Catalog, '/products');
            expect(host.textContent).toContain('Expensive Server Gift');
            expect(host.querySelector<HTMLInputElement>('#max-price')!.value).toBe('25000');
        } finally {
            demoProducts.splice(demoProducts.indexOf(expensive), 1);
        }
    });

    it('filters the catalog by occasion and selected currency price range', async () => {
        await mount(Catalog, '/products?occasion=Graduation&min_price=2000&max_price=3000');
        expect(host.textContent).toContain('Wireless Headphones');
        expect(host.textContent).not.toContain('Red Rose Gift Box');
        expect(host.textContent).not.toContain('Leather Handbag');
    });

    it('opens reconciled legal copy without clearing registration input', async () => {
        await mount(Register, '/register');
        const values: Record<string, string> = {
            'register-name': 'Aster Bekele',
            'register-email': 'aster@example.com',
            'register-password': 'thoughtful-pass',
            'register-confirm': 'thoughtful-pass',
        };
        for (const [id, value] of Object.entries(values)) {
            const input = host.querySelector<HTMLInputElement>(`#${id}`)!;
            input.value = value;
            input.dispatchEvent(new Event('input'));
        }
        await nextTick();

        const terms = [...host.querySelectorAll<HTMLAnchorElement>('a[href="/terms"]')]
            .find((link) => link.parentElement?.textContent?.includes('By creating an account'))!;
        terms.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
        await nextTick();
        const dialog = document.body.querySelector<HTMLElement>('[role="dialog"]')!;
        expect(dialog).not.toBeNull();
        expect(dialog.textContent).toContain(legalDocuments.terms.title);
        for (const section of legalDocuments.terms.sections) {
            expect(dialog.textContent).toContain(section.title);
            expect(dialog.textContent).toContain(section.body);
        }
        expect(window.location.pathname).toBe('/register');
        for (const [id, value] of Object.entries(values)) {
            expect(host.querySelector<HTMLInputElement>(`#${id}`)!.value).toBe(value);
        }
        const done = [...dialog.querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.includes('Done — return to my form'))!;
        done.click();
        await nextTick();
        for (const [id, value] of Object.entries(values)) {
            expect(host.querySelector<HTMLInputElement>(`#${id}`)!.value).toBe(value);
        }
    });

    it('does not claim a contact message was sent in static preview', async () => {
        await mount(Contact, '/contact');
        for (const [id, value] of Object.entries({
            'contact-name': 'Aster Bekele',
            'contact-email': 'aster@example.com',
            'contact-message': 'Please help with my existing order.',
        })) {
            const input = host.querySelector<HTMLInputElement | HTMLTextAreaElement>(`#${id}`)!;
            input.value = value;
            input.dispatchEvent(new Event('input'));
        }
        host.querySelector('form')!.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
        await nextTick();
        expect(host.textContent).toContain('Static preview only');
        expect(host.textContent).toContain('contact delivery is unavailable');
        expect(host.textContent).not.toContain('Message received.');
        expect(host.querySelector<HTMLInputElement>('#contact-name')!.value).toBe('Aster Bekele');
    });

    it('keeps homepage discovery sections and links the holiday catalog', async () => {
        await mount(Home, '/');
        const main = host.querySelector('main')!;
        expect(main.children).toHaveLength(3);
        expect(main.children[0]!.classList.contains('home-hero')).toBe(true);
        expect(main.children[1]!.id).toBe('occasions');
        expect(main.children[2]!.id).toBe('captured-moments');
        expect(main.nextElementSibling?.tagName).toBe('FOOTER');
        expect(host.textContent).toContain('Gena / Christmas');
        expect(host.textContent).toContain('Eid al-Fitr');
        expect(host.textContent).not.toContain('Eid al-Adha');
        expect(host.querySelector('a[href="/gifts?category=holiday-food-family"]')).not.toBeNull();

        app?.unmount();
        app = undefined;
        host.innerHTML = '';
        await mount(Catalog, '/gifts?category=holiday-food-family');
        expect(host.textContent).toContain('Holiday Sheep');
        expect(host.textContent).toContain('Holiday Food & Family Gifts');
    });
});
