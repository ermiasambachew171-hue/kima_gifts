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

afterEach(() => {
    setLocale('en');
    app?.unmount();
    app = undefined;
    host.remove();
    vi.unstubAllGlobals();
});
async function mount(component: unknown, path: string) {
    window.history.pushState({}, '', path);
    app = createApp(component as never);
    app.mount(host);
    await nextTick();
}

function giftCard(id: number): HTMLElement {
    return host.querySelector<HTMLElement>(`article.gift-card[data-product-id="${id}"]`)!;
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
        const choose = async (label: string) => {
            const option = [...giftArticle().querySelectorAll<HTMLButtonElement>('.gift-option-chip')]
                .find((item) => item.textContent?.includes(label))!;
            option.click();
            await nextTick();
            expect(option.getAttribute('aria-pressed')).toBe('true');
        };
        await choose('24 Roses');
        await choose('Luxury Gold');
        expect(giftArticle().querySelectorAll('.app-select')).toHaveLength(0);
        expect(giftArticle().textContent).toContain('+ETB 500');
        expect(giftArticle().textContent).toContain('+ETB 350');
        const add = giftArticle().querySelector<HTMLButtonElement>('.gift-card__add')!;
        expect(add.textContent).toContain('Add to Bag');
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

    it('renders product cards with default option chips, quantity, and add actions', async () => {
        await mount(SurprisePackages, '/surprise-packages');
        const cake = giftCard(3);
        const rows = cake.querySelectorAll<HTMLElement>('.gift-option-row');

        expect(cake.querySelector('.gift-card__media img')).not.toBeNull();
        expect(cake.querySelector('.gift-card__description')?.textContent).toContain('Ivory cream');
        expect(rows).toHaveLength(2);
        expect(rows[0]!.querySelectorAll('.gift-option-chip')).toHaveLength(3);
        expect(rows[1]!.querySelectorAll('.gift-option-chip')).toHaveLength(2);
        expect(cake.querySelectorAll('.app-select')).toHaveLength(0);
        expect(rows[0]!.querySelector('.gift-option-chip[aria-pressed="true"]')?.getAttribute('data-option-id')).toBe('2011');
        expect(rows[1]!.querySelector('.gift-option-chip[aria-pressed="true"]')?.getAttribute('data-option-id')).toBe('2021');
        expect(rows[0]!.textContent).toContain('Cake Flavor');
        expect(rows[1]!.textContent).toContain('Size');
        expect(cake.querySelector('.gift-quantity output')?.getAttribute('aria-label')).toBe('Quantity for Celebration Birthday Cake');
        expect(cake.querySelector('.gift-card__add')?.textContent).toContain('Add to Bag');
        expect(host.querySelector('.order-summary')).not.toBeNull();
    });

    it('scrolls each overflowing option rail independently with accessible chevrons', async () => {
        let notifyResize: (() => void) | undefined;
        vi.stubGlobal('ResizeObserver', class {
            constructor(callback: () => void) { notifyResize = callback; }
            observe() {}
            unobserve() {}
            disconnect() {}
        });
        await mount(SurprisePackages, '/surprise-packages');
        const rows = [...giftCard(3).querySelectorAll<HTMLElement>('.gift-option-row')];
        const positions = [0, 0];
        rows.forEach((row, index) => {
            const rail = row.querySelector<HTMLElement>('.gift-option-row__rail')!;
            Object.defineProperties(rail, {
                clientWidth: { configurable: true, value: 100 },
                scrollWidth: { configurable: true, value: 260 },
                scrollLeft: {
                    configurable: true,
                    get: () => positions[index],
                    set: (value: number) => { positions[index] = value; },
                },
            });
        });
        notifyResize?.();
        await nextTick();

        const firstRail = rows[0]!.querySelector<HTMLElement>('.gift-option-row__rail')!;
        const secondRail = rows[1]!.querySelector<HTMLElement>('.gift-option-row__rail')!;
        const firstRight = rows[0]!.querySelector<HTMLButtonElement>('button[aria-label="Scroll Cake Flavor options for Celebration Birthday Cake right"]')!;
        const secondRight = rows[1]!.querySelector<HTMLButtonElement>('button[aria-label="Scroll Size options for Celebration Birthday Cake right"]')!;
        expect(firstRight.disabled).toBe(false);
        expect(secondRight.disabled).toBe(false);

        firstRight.click();
        await nextTick();
        expect(firstRail.scrollLeft).toBe(120);
        expect(secondRail.scrollLeft).toBe(0);
        expect(rows[0]!.querySelector<HTMLButtonElement>('button[aria-label$="left"]')!.disabled).toBe(false);

        firstRight.click();
        await nextTick();
        expect(firstRail.scrollLeft).toBe(160);
        expect(firstRight.disabled).toBe(true);
        expect(secondRail.scrollLeft).toBe(0);
        secondRight.click();
        await nextTick();
        expect(secondRail.scrollLeft).toBe(120);
        expect(firstRail.scrollLeft).toBe(160);
    });

    it('updates gift quantity with the stepper and resets it after adding to the bag', async () => {
        await mount(SurprisePackages, '/surprise-packages');
        const card = giftCard(4);
        const output = card.querySelector<HTMLOutputElement>('.gift-quantity output')!;
        const decrease = card.querySelector<HTMLButtonElement>('button[aria-label="Decrease Chocolate Gift Box quantity"]')!;
        const increase = card.querySelector<HTMLButtonElement>('button[aria-label="Increase Chocolate Gift Box quantity"]')!;
        expect(output.textContent).toBe('1');
        expect(decrease.disabled).toBe(true);

        increase.click();
        await nextTick();
        expect(output.textContent).toBe('2');
        expect(decrease.disabled).toBe(false);
        decrease.click();
        await nextTick();
        expect(output.textContent).toBe('1');
        increase.click();
        await nextTick();
        card.querySelector<HTMLButtonElement>('.gift-card__add')!.click();
        await nextTick();

        expect(useShop().state.items[0]!.quantity).toBe(2);
        expect(output.textContent).toBe('1');
    });

    it('sorts and searches the responsive gift card listing', async () => {
        await mount(SurprisePackages, '/surprise-packages');
        const names = () => [...host.querySelectorAll<HTMLElement>('.gift-card__title')].map((title) => title.textContent);
        expect(names()[0]).toBe('Red Rose Gift Box');
        const sort = host.querySelector<HTMLSelectElement>('.gift-sort__select')!;
        sort.value = 'price-low';
        sort.dispatchEvent(new Event('change'));
        await nextTick();
        expect(names()[0]).toBe('Cuddly Teddy Bear');
        expect(names()).toHaveLength(8);

        const search = host.querySelector<HTMLInputElement>('input[type="search"]')!;
        search.value = 'cake';
        search.dispatchEvent(new Event('input'));
        await nextTick();
        expect(names()).toEqual(['Celebration Birthday Cake']);
        expect(host.textContent).toContain('1 item');
    });

    it('keeps Amharic card labels and canonical option IDs together', async () => {
        await mount(SurprisePackages, '/surprise-packages');
        setLocale('am');
        await nextTick();
        const card = giftCard(1);
        expect(card.querySelector('.gift-card__title')?.textContent).toBe('የቀይ ሮዝ ስጦታ ሳጥን');
        expect(card.querySelector('.gift-card__add')?.textContent).toContain('ወደ ቦርሳ አክል');
        const option = [...card.querySelectorAll<HTMLButtonElement>('.gift-option-chip')]
            .find((button) => button.textContent?.includes('ሃያ አራት ሮዝ'))!;
        option.click();
        await nextTick();
        card.querySelector<HTMLButtonElement>('.gift-card__add')!.click();
        await nextTick();

        const item = useShop().state.items[0]!;
        expect(item.selectedOptions).toEqual({ 101: 1012, 102: 1021 });
        expect(item.product.id).toBe(1);
        expect(useShop().unitPrice(item)).toBe(2150);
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
            const article = () => giftCard(4);
            expect(article().textContent).toContain('1 remaining · 2 total');
            const increase = article().querySelector<HTMLButtonElement>('button[aria-label="Increase Chocolate Gift Box quantity"]')!;
            expect(increase.disabled).toBe(true);

            const add = article().querySelector<HTMLButtonElement>('.gift-card__add')!;
            add.click();
            await nextTick();
            expect(shop.state.items[0]!.quantity).toBe(2);
            expect(article().textContent).toContain('0 remaining · 2 total');
            expect(article().querySelector<HTMLButtonElement>('.gift-card__add')!.disabled).toBe(true);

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
