// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, nextTick, type App as VueApp } from 'vue';
import ProductDetail from '../../resources/js/Pages/ProductDetail.vue';
import Catalog from '../../resources/js/Pages/Catalog.vue';
import SurprisePackages from '../../resources/js/Pages/SurprisePackages.vue';
import Checkout from '../../resources/js/Pages/Checkout.vue';
import Moments from '../../resources/js/Pages/Moments.vue';
import Register from '../../resources/js/Pages/Register.vue';
import Contact from '../../resources/js/Pages/Contact.vue';
import TrackOrder from '../../resources/js/Pages/TrackOrder.vue';
import { demoProducts } from '../../resources/js/Data/demo';
import { legalDocuments } from '../../resources/js/Data/legal';
import { useShop } from '../../resources/js/Stores/useShop';
import { t } from '../../resources/js/Lib/i18n';
import { setLocale } from '../../resources/js/Stores/useLocale';

vi.mock('gsap', () => ({ default: { registerPlugin: vi.fn(), context: (callback: () => void) => { callback(); return { revert: vi.fn() }; }, utils: { toArray: () => [] }, from: vi.fn() } }));
vi.mock('gsap/ScrollTrigger', () => ({ ScrollTrigger: {} }));

let app: VueApp | undefined;
let host: HTMLDivElement;

beforeEach(() => {
    setLocale('en');
    localStorage.clear();
    sessionStorage.clear();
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

afterEach(() => { setLocale('en'); app?.unmount(); app = undefined; host.remove(); });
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
        const addButton = [...host.querySelectorAll('button')].find((button) => button.textContent?.includes('Add gift only'))!;
        addButton.click();
        await nextTick();
        const shop = useShop();
        expect(shop.state.items).toHaveLength(1);
        expect(shop.subtotal.value).toBe(2150);
        expect(document.body.textContent).toContain('Your Bag');
    });

    it('updates an existing parameterized error when the locale changes', async () => {
        const product = demoProducts[0]!;
        const originalStock = product.stock;
        product.stock = 2;
        try {
            const shop = useShop();
            shop.addItem(product, 1, {});
            shop.state.cartOpen = false;
            await mount(ProductDetail, '/products/red-rose-gift-box');
            const increase = [...host.querySelectorAll<HTMLButtonElement>('button')]
                .find((button) => button.getAttribute('aria-label') === 'Increase quantity')!;
            increase.click();
            await nextTick();
            const add = [...host.querySelectorAll<HTMLButtonElement>('button')]
                .find((button) => button.textContent?.includes('Add gift only'))!;
            add.click();
            await nextTick();

            const key = 'Only {added} additional unit was added because of the current stock limit.';
            expect(host.textContent).toContain('Only 1 additional unit was added because of the current stock limit.');
            setLocale('am');
            await nextTick();
            expect(host.textContent).toContain(t(key, { added: 1 }));
            expect(host.textContent).not.toContain('Only 1 additional unit was added because of the current stock limit.');
            setLocale('en');
            await nextTick();
            expect(host.textContent).toContain('Only 1 additional unit was added because of the current stock limit.');
        } finally {
            setLocale('en');
            product.stock = originalStock;
        }
    });

    it('re-resolves attribute names in an existing error after a locale switch', async () => {
        const attribute = demoProducts[0]!.attributes[0]!;
        const originalOptions = attribute.options;
        attribute.options = [];
        try {
            await mount(ProductDetail, '/products/red-rose-gift-box');
            const add = [...host.querySelectorAll<HTMLButtonElement>('button')]
                .find((button) => button.textContent?.includes('Add gift only'))!;
            add.click();
            await nextTick();
            expect(host.textContent).toContain('Please choose flower count.');

            setLocale('am');
            await nextTick();
            expect(host.textContent).toContain(t('Please choose {attribute}.', { attribute: 'የሮዝ ብዛት' }));
            expect(host.textContent).not.toContain('Please choose flower count.');

            setLocale('en');
            await nextTick();
            expect(host.textContent).toContain('Please choose flower count.');
        } finally {
            setLocale('en');
            attribute.options = originalOptions;
        }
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
        const artist = host.querySelector<HTMLElement>('.app-select')!;
        artist.querySelector<HTMLElement>('.multiselect-wrapper')!.click();
        await nextTick();
        const option = [...document.body.querySelectorAll<HTMLElement>('.multiselect-option')]
            .find((item) => item.textContent?.trim() === 'Teddy Afa')!;
        option.click();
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

    it('combines configured individual gifts and package add-ons in the total', async () => {
        await mount(SurprisePackages, '/surprise-packages');
        const giftArticle = () => [...host.querySelectorAll<HTMLElement>('article')]
            .find((article) => article.textContent?.includes('Red Rose Gift Box'))!;
        const choose = async (selectIndex: number, label: string) => {
            const select = giftArticle().querySelectorAll<HTMLElement>('.app-select')[selectIndex]!;
            select.querySelector<HTMLElement>('.multiselect-wrapper')!.click();
            await nextTick();
            const option = [...document.body.querySelectorAll<HTMLElement>('.multiselect-option')]
                .find((item) => item.textContent?.includes(label))!;
            option.click();
            await nextTick();
        };
        await choose(0, '24 Roses');
        await choose(1, 'Luxury Gold');
        const add = [...giftArticle().querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.includes('Add gift'))!;
        add.click();
        await nextTick();

        const shop = useShop();
        expect(shop.state.items).toHaveLength(1);
        expect(shop.state.items[0]!.selectedOptions).toEqual({ 101: 1012, 102: 1022 });
        expect(shop.unitPrice(shop.state.items[0]!)).toBe(2500);

        const standard = [...host.querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.includes('Standard Surprise'))!;
        standard.click();
        await nextTick();
        const addon = [...host.querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.includes('Handwritten Greeting Card'))!;
        addon.click();
        await nextTick();

        expect(shop.state.config.packageSlug).toBe('standard-surprise');
        expect(shop.state.config.addonIds).toEqual([1]);
        expect(host.textContent).toContain('ETB 3,250');
    });

    it('keeps gift options, quantity, and add action together in one control rail', async () => {
        await mount(SurprisePackages, '/surprise-packages');
        const cake = [...host.querySelectorAll<HTMLElement>('article.gift-editor')]
            .find((article) => article.textContent?.includes('Celebration Birthday Cake'))!;
        const rail = cake.querySelector<HTMLElement>(':scope > .gift-editor__controls')!;

        expect(rail).not.toBeNull();
        expect(rail.querySelectorAll(':scope > .gift-editor__attribute')).toHaveLength(2);
        expect(rail.querySelectorAll(':scope > .app-select')).toHaveLength(0);
        expect(rail.querySelectorAll('.gift-editor__attribute .app-select')).toHaveLength(2);
        expect(rail.querySelector(':scope > .gift-editor__quantity')).not.toBeNull();
        expect(rail.querySelector(':scope > .gift-editor__add')?.textContent).toContain('Add gift');
        expect(rail.textContent).toContain('Cake Flavor');
        expect(rail.textContent).toContain('Size');
        expect(rail.textContent).toContain('Quantity');
        expect(host.querySelector('.order-summary')).not.toBeNull();
    });

    it('caps gift quantities across the bag and supports removal from the picker', async () => {
        const product = demoProducts[3]!;
        const originalStock = product.stock;
        product.stock = 2;
        try {
            const shop = useShop();
            shop.addItem(product, 1, {});
            shop.state.cartOpen = false;
            await mount(SurprisePackages, '/surprise-packages');
            const article = () => [...host.querySelectorAll<HTMLElement>('article')]
                .find((item) => item.textContent?.includes('Chocolate Gift Box'))!;
            expect(article().textContent).toContain('1 remaining · 2 total');
            const increase = [...article().querySelectorAll<HTMLButtonElement>('button')]
                .find((button) => button.getAttribute('aria-label') === 'Increase gift quantity')!;
            expect(increase.disabled).toBe(true);

            const add = [...article().querySelectorAll<HTMLButtonElement>('button')]
                .find((button) => button.textContent?.includes('Add gift'))!;
            add.click();
            await nextTick();
            expect(shop.state.items[0]!.quantity).toBe(2);
            expect(article().textContent).toContain('0 remaining · 2 total');
            expect([...article().querySelectorAll<HTMLButtonElement>('button')]
                .find((button) => button.textContent?.includes('Add gift'))!.disabled).toBe(true);

            const remove = [...host.querySelectorAll<HTMLButtonElement>('button')]
                .find((button) => button.getAttribute('aria-label') === 'Remove Chocolate Gift Box')!;
            remove.click();
            await nextTick();
            expect(shop.state.items).toHaveLength(0);
            expect(article().textContent).toContain('2 remaining · 2 total');
        } finally {
            product.stock = originalStock;
        }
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

    it('labels static preview checkout and tracking as simulations, never Chapa charges', async () => {
        await mount(Checkout, '/checkout');
        expect(host.textContent).toContain('Static preview only');
        expect(host.textContent).toContain('Local simulator · never a real charge');
        expect(host.textContent).not.toContain('Chapa encrypted checkout');
        app?.unmount();
        app = undefined;
        host.remove();
        document.body.innerHTML = '';
        host = document.createElement('div');
        document.body.appendChild(host);

        await mount(TrackOrder, '/track-order?order=KG-DEMO-1001&demo=1');
        expect(host.textContent).toContain('Local demo order — no real payment occurred.');
        expect(host.textContent).toContain('No Chapa request or real charge occurred.');
        expect(host.textContent).not.toContain('Your secure Chapa payment has been confirmed.');
        expect(host.textContent).toContain('Live Song Performance');
        setLocale('am');
        await nextTick();
        expect(host.textContent).toContain('የቀጥታ ዘፈን ትዕይንት');
        expect(host.textContent).not.toContain('Live Song Performance');
        setLocale('en');
        await nextTick();
        expect(host.textContent).toContain('Live Song Performance');
    });

    it('requires an artist before continuing a VIP surprise', async () => {
        await mount(SurprisePackages, '/surprise-packages');
        const continueButton = [...host.querySelectorAll('button')].find((button) => button.textContent?.includes('Continue to Checkout'))!;
        continueButton.click();
        await nextTick();
        expect(host.textContent).toContain('Please choose an artist for your surprise.');
    });
});
