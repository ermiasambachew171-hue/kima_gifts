// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, nextTick } from 'vue';

vi.mock('@/Lib/environment', () => ({
    previewMode: false,
    navigate: vi.fn(),
    currentPath: () => window.location.pathname,
    queryParams: () => new URLSearchParams(window.location.search),
}));
vi.mock('@/Components/Layout/StoreLayout.vue', async () => {
    const { defineComponent, h } = await import('vue');
    return { default: defineComponent((_, { slots }) => () => h('main', slots.default?.())) };
});
import {
    artistServiceLabel, artistServiceOptions, canonicalOccasionName, categories, localizedProduct, occasionCollections, packageServiceLabel, packages, productOccasionLabel,
    products,
} from '../../resources/js/Lib/data';
import { t } from '../../resources/js/Lib/i18n';
import { serverMessage } from '../../resources/js/Lib/serverMessages';
import { setPageProps } from '../../resources/js/Lib/page';
import { LOCALE_STORAGE_KEY, setLocale } from '../../resources/js/Stores/useLocale';
import { useShop } from '../../resources/js/Stores/useShop';
import { demoAddons, demoArtists, demoCategories, demoOccasions, demoPackages, demoProducts } from '../../resources/js/Data/demo';
import Dashboard from '../../resources/js/Pages/Dashboard.vue';
import DemoPayment from '../../resources/js/Pages/DemoPayment.vue';
import TrackOrder from '../../resources/js/Pages/TrackOrder.vue';

beforeEach(() => {
    setLocale('en');
    localStorage.clear();
    sessionStorage.clear();
    setPageProps({});
});

afterEach(() => {
    setLocale('en');
    setPageProps({});
});

describe('production storefront localization', () => {
    it('localizes display content and nested options while preserving canonical values and fallbacks', () => {
        const product = {
            ...demoProducts[0]!,
            translations: { am: {
                name: 'የሰርቨር ሮዝ', shortDescription: '', category: 'የሰርቨር አበቦች',
                occasions: { Birthday: 'ልደት' },
                attributes: { 101: { name: 'የሮዝ ብዛት', options: { 1012: { label: 'ሃያ አራት ሮዝ' } } } },
            } },
        };
        const artist = {
            ...demoArtists[0]!,
            translations: { am: { name: 'ቴዲ አፋ', services: { 'Live Song Performance': 'የቀጥታ ዘፈን ትዕይንት' } } },
        };
        setPageProps({
            categories: [{ ...demoCategories[0]!, translations: { am: { name: 'አበቦች' } } }],
            products: [product],
            packages: [{ ...demoPackages[0]!, translations: { am: { name: 'መደበኛ ጥቅል', includedServices: { 'Premium gift wrapping': 'ፕሪሚየም ማሸጊያ' } } } }],
            artists: [artist],
            occasions: [{ ...demoOccasions[0]!, translations: { am: { name: 'ሰርግ' } } }],
        });
        setLocale('am');

        expect(categories()[0]).toMatchObject({ name: 'አበቦች', slug: 'flowers-bouquets', description: demoCategories[0]!.description });
        expect(occasionCollections()[0]).toMatchObject({ name: 'ሰርግ', slug: 'wedding' });
        expect(packages()[0]).toMatchObject({
            name: 'መደበኛ ጥቅል', slug: 'standard-surprise', tier: 'standard',
            includedServices: demoPackages[0]!.includedServices,
        });
        expect(packageServiceLabel(packages()[0]!, 'Premium gift wrapping')).toBe('ፕሪሚየም ማሸጊያ');
        expect(packageServiceLabel(packages()[0]!, 'Personalized greeting card')).toBe('Personalized greeting card');

        const localized = products()[0]!;
        expect(localized).toMatchObject({
            name: 'የሰርቨር ሮዝ', shortDescription: demoProducts[0]!.shortDescription,
            category: 'የሰርቨር አበቦች', slug: 'red-rose-gift-box', priceEtb: demoProducts[0]!.priceEtb,
            occasions: demoProducts[0]!.occasions,
        });
        expect(localized.attributes[0]!.name).toBe('የሮዝ ብዛት');
        expect(localized.attributes[0]!.options[0]!.label).toBe('12 Roses');
        expect(localized.attributes[0]!.options[1]).toMatchObject({ id: 1012, label: 'ሃያ አራት ሮዝ', extraPriceEtb: 500 });
        expect(productOccasionLabel(localized, 'Birthday')).toBe('ልደት');
        expect(productOccasionLabel(localized, 'Anniversary')).toBe('Anniversary');

        expect(artist.services).toContain('Live Song Performance');
        expect(artistServiceLabel(artist, 'Live Song Performance')).toBe('የቀጥታ ዘፈን ትዕይንት');
        expect(artistServiceLabel(artist, 'Full Event Appearance')).toBe('Full Event Appearance');
        expect(artistServiceOptions(artist)[0]).toEqual({ label: 'የቀጥታ ዘፈን ትዕይንት', value: 'Live Song Performance' });
    });

    it('uses current admin translations in recognized server messages', () => {
        const product = { ...demoProducts[0]!, translations: { am: {
            name: 'የአስተዳዳደር ስጦታ',
            attributes: { 101: { name: 'የአስተዳዳደር ባህሪ' } },
        } } };
        const addon = { ...demoAddons[0]!, translations: { am: { name: 'የአስተዳዳደር ተጨማሪ' } } };
        setPageProps({ products: [product], addons: [addon] });
        setLocale('am');

        expect(serverMessage('Choose Flower Count for Red Rose Gift Box.')).toBe(t(
            'Choose {attribute} for {product}.',
            { attribute: 'የአስተዳዳደር ባህሪ', product: 'የአስተዳዳደር ስጦታ' },
        ));
        expect(serverMessage('Handwritten Greeting Card does not apply to this package.')).toBe(t(
            '{addon} does not apply to this package.', { addon: 'የአስተዳዳደር ተጨማሪ' },
        ));
    });

    it('resolves server product messages from canonical bag lines when the page has no catalog', () => {
        const product = { ...demoProducts[0]!, translations: { am: {
            name: 'የቦርሳ ስጦታ',
            attributes: { 101: { name: 'የቦርሳ ባህሪ' } },
        } } };
        const shop = useShop();
        const previousItems = shop.state.items;
        try {
            setPageProps({ products: [] });
            shop.state.items = [];
            shop.addItem(product);
            setLocale('am');
            expect(serverMessage('Choose Flower Count for Red Rose Gift Box.')).toBe(t(
                'Choose {attribute} for {product}.',
                { attribute: 'የቦርሳ ባህሪ', product: 'የቦርሳ ስጦታ' },
            ));
            expect(shop.state.items[0]!.product.name).toBe('Red Rose Gift Box');
        } finally {
            shop.state.items = previousItems;
        }
    });

    it('persists locale independently from currency and keeps canonical cart and occasion data', async () => {
        const product = { ...demoProducts[0]!, stock: 3, translations: { am: { name: 'የቀይ ሮዝ ስጦታ ሳጥን' } } };
        const occasion = { ...demoOccasions[0]!, translations: { am: { name: 'ሰርግ' } } };
        setPageProps({ products: [product], packages: demoPackages, addons: [], artists: demoArtists, occasions: [occasion] });
        const shop = useShop();
        shop.clearCart();
        shop.state.currency = 'USD';
        shop.addItem(products()[0]!, 1, {});
        shop.state.config.artistService = 'Live Song Performance';
        shop.state.cartOpen = false;

        setLocale('am');
        await nextTick();

        expect(localStorage.getItem(LOCALE_STORAGE_KEY)).toBe('"am"');
        expect(document.documentElement.lang).toBe('am');
        expect(document.documentElement.dir).toBe('ltr');
        expect(shop.state.currency).toBe('USD');
        expect(shop.state.config.artistService).toBe('Live Song Performance');
        expect(shop.state.items[0]!.product).toMatchObject({ id: 1, slug: 'red-rose-gift-box', name: demoProducts[0]!.name });
        expect(localizedProduct(shop.state.items[0]!.product).name).toBe('የቀይ ሮዝ ስጦታ ሳጥን');
        expect(localizedProduct(shop.state.items[0]!.product).stock).toBe(3);
        expect(products()[0]!.stock).toBe(3);
        expect(canonicalOccasionName(occasionCollections()[0]!)).toBe(demoOccasions[0]!.name);
        expect(shop.state.items[0]!.selectedOptions).toEqual({});
        expect(t('Switch currency, currently {currency}', { currency: shop.state.currency })).toBe('ምንዛሪ ቀይር፣ አሁን USD');
        expect(t('Untranslated interface text')).toBe('Untranslated interface text');

        setLocale('en');
        await nextTick();
        expect(localizedProduct(shop.state.items[0]!.product).name).toBe(demoProducts[0]!.name);
        expect(shop.state.items[0]!.product.name).toBe(demoProducts[0]!.name);
        expect(shop.state.currency).toBe('USD');
    });

    it('never substitutes demo dashboard data in production', async () => {
        setPageProps({
            customer: { name: 'Real Customer', email: 'real@example.com', phone: '', country: 'Ethiopia' },
            dashboardOrders: [], recipients: [],
        });
        const host = document.createElement('div');
        document.body.appendChild(host);
        const app = createApp(Dashboard);
        try {
            app.mount(host);
            await nextTick();
            expect(host.textContent).toContain('Welcome back, Real.');
            expect(host.textContent).not.toContain('Bethel Tesfaye');
            expect(host.textContent).not.toContain('KG-DEMO-1001');
            expect(host.textContent).not.toContain('Sara Bekele');
        } finally {
            app.unmount();
            host.remove();
        }
    });

    it('uses dashboard display translations without translating free-text relationships', async () => {
        setLocale('am');
        setPageProps({
            customer: { name: 'Real Customer', email: 'real@example.com', phone: '', country: 'Ethiopia' },
            dashboardOrders: [{
                number: 'KG-REAL-1', date: '2026-12-18', recipient: 'Customer Name', package: 'VIP Surprise',
                status: 'Artist & Surprise Arrangement', statusKey: 'surprise_arrangement', stage: 4,
                total: 100, currency: 'ETB', image: '/images/hero-surprise.jpg',
                translations: { am: { package: 'የአስተዳዳደር ጥቅል' } },
            }],
            recipients: [{ id: 1, name: 'Customer Recipient', phone: '+251911000000', city: 'Addis Ababa', relation: 'Sister' }],
        });
        const host = document.createElement('div');
        document.body.appendChild(host);
        const app = createApp(Dashboard);
        try {
            app.mount(host);
            await nextTick();
            expect(host.textContent).toContain('የአስተዳዳደር ጥቅል');
            expect(host.textContent).toContain(t('surprise_arrangement'));
            const recipientsTab = [...host.querySelectorAll<HTMLButtonElement>('button')]
                .find((button) => button.textContent?.includes(t('Saved Recipients')))!;
            recipientsTab.click();
            await nextTick();
            expect(host.textContent).toContain('Sister');
            expect(host.textContent).not.toContain('እህት');
            const overviewTab = [...host.querySelectorAll<HTMLButtonElement>('button')]
                .find((button) => button.textContent?.includes(t('Overview')))!;
            overviewTab.click();
            setLocale('en');
            await nextTick();
            expect(host.textContent).toContain('VIP Surprise');
            expect(host.textContent).not.toContain('የአስተዳዳደር ጥቅል');
        } finally {
            app.unmount();
            host.remove();
        }
    });

    it('renders optional demo catalog translations without changing canonical options', async () => {
        setLocale('am');
        setPageProps({ demoOrder: {
            id: 1, orderNumber: 'KG-DEMO-REAL', paymentStatus: 'pending', statusLabel: 'Order Received',
            currency: 'ETB', subtotal: 100, packageFee: 20, artistFee: 30, addonsFee: 10, deliveryFee: 5, total: 165,
            items: [{
                name: 'Red Rose Gift Box', quantity: 1, total: 100, options: ['Flower Count: 24 Roses'],
                translations: { am: {
                    name: 'የአስተዳዳደር ስጦታ',
                    options: { 'Flower Count: 24 Roses': 'የአስተዳዳደር ምርጫ' },
                } },
            }],
            package: { name: 'VIP Surprise', total: 20, translations: { am: { name: 'የአስተዳዳደር ጥቅል' } } },
            addons: [{ name: 'Handwritten Greeting Card', total: 10, translations: { am: { name: 'የአስተዳዳደር ተጨማሪ' } } }],
            artist: {
                name: 'Teddy Afa', service: 'Live Song Performance', total: 30,
                translations: { am: { name: 'የአስተዳዳደር አርቲስት', service: 'የአስተዳዳደር አገልግሎት' } },
            },
        } });
        const host = document.createElement('div');
        document.body.appendChild(host);
        const app = createApp(DemoPayment);
        try {
            app.mount(host);
            await nextTick();
            for (const label of [
                'የአስተዳዳደር ስጦታ', 'የአስተዳዳደር ምርጫ', 'የአስተዳዳደር ጥቅል',
                'የአስተዳዳደር ተጨማሪ', 'የአስተዳዳደር አርቲስት', 'የአስተዳዳደር አገልግሎት',
            ]) expect(host.textContent).toContain(label);
            expect(host.textContent).not.toContain('Flower Count: 24 Roses');
            setLocale('en');
            await nextTick();
            for (const label of [
                'Red Rose Gift Box', 'Flower Count: 24 Roses', 'VIP Surprise',
                'Handwritten Greeting Card', 'Teddy Afa', 'Live Song Performance',
            ]) expect(host.textContent).toContain(label);
            expect(host.textContent).not.toContain('የአስተዳዳደር');
        } finally {
            app.unmount();
            host.remove();
        }
    });

    it('uses tracking snapshots only in Amharic and restores canonical text in English', async () => {
        window.history.replaceState({}, '', '/track-order?order=KG-REAL-2');
        setLocale('am');
        setPageProps({ trackingOrder: {
            orderNumber: 'KG-REAL-2', status: 'surprise_arrangement', statusLabel: 'Artist & Surprise Arrangement',
            paymentStatus: 'paid', paymentMode: 'chapa', currency: 'ETB', total: 165,
            recipientName: 'Customer Recipient', deliveryCity: 'Addis Ababa', subCity: 'Bole', address: 'Customer Address',
            deliveryDate: '2026-12-18', deliveryTimeWindow: '14:00 - 16:00', package: 'VIP Surprise',
            artistName: 'Teddy Afa', artistService: 'Live Song Performance', proofMedia: [], history: [],
            translations: { am: {
                package: 'የአስተዳዳደር ጥቅል', artistName: 'የአስተዳዳደር አርቲስት', artistService: 'የአስተዳዳደር አገልግሎት',
            } },
        } });
        const host = document.createElement('div');
        document.body.appendChild(host);
        const app = createApp(TrackOrder);
        try {
            app.mount(host);
            await nextTick();
            for (const label of ['የአስተዳዳደር ጥቅል', 'የአስተዳዳደር አርቲስት', 'የአስተዳዳደር አገልግሎት']) {
                expect(host.textContent).toContain(label);
            }
            setLocale('en');
            await nextTick();
            for (const label of ['VIP Surprise', 'Teddy Afa', 'Live Song Performance']) {
                expect(host.textContent).toContain(label);
            }
            expect(host.textContent).not.toContain('የአስተዳዳደር');
        } finally {
            app.unmount();
            host.remove();
            window.history.replaceState({}, '', '/');
        }
    });
});
