// @vitest-environment happy-dom
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { demoProducts } from '../../resources/js/Data/demo';
import { catalogOccasions, completeConfig } from './helpers';

vi.mock('@/Lib/environment', () => ({
    previewMode: false,
    navigate: vi.fn(),
    currentPath: () => window.location.pathname,
    queryParams: () => new URLSearchParams(window.location.search),
}));

const CONFIG_KEY = 'kima-surprise-config-v1';
const CART_KEY = 'kima-cart-v1';
const DRAFT_KEY = 'kima-checkout-draft-v1';

beforeEach(() => {
    vi.resetModules();
    localStorage.clear();
    sessionStorage.clear();
});

async function loadShop(catalogOverrides: Record<string, unknown> = {}) {
    const helpers = await import('./helpers');
    helpers.installCatalog(catalogOverrides);
    const { nextTick } = await import('vue');
    const store = await import('../../resources/js/Stores/useShop');
    const selection = await import('../../resources/js/Lib/selection');
    const data = await import('../../resources/js/Lib/data');
    return { ...store, ...helpers, nextTick, ...selection, data };
}

describe('occasion configuration persistence', () => {
    it('rehydrates only canonical extras and rebuilds locked presets from the selected bundle', async () => {
        const deliveryDate = new Date(Date.now() + 10 * 86400000).toISOString().slice(0, 10);
        localStorage.setItem(CONFIG_KEY, JSON.stringify(completeConfig({
            servicePackageSlug: 'vip-surprise', artistId: 1,
            artistService: 'Live Song Performance', deliveryDate, addonIds: [1, 2],
        })));
        localStorage.setItem(CART_KEY, JSON.stringify([
            {
                key: 'forged-preset', product: { ...demoProducts[0]!, id: 101, name: 'Forged Sheep' },
                quantity: 50, selectedOptions: {}, packageSlug: 'gena-gold-bundle', locked: true,
            },
            {
                key: 'saved-extra', product: { id: 106, name: 'Stale local name', priceEtb: 1 },
                quantity: 2, selectedOptions: {},
            },
        ]));
        const { useShop, nextTick } = await loadShop();
        const shop = useShop();

        expect(shop.state.config).toEqual(completeConfig({
            servicePackageSlug: 'vip-surprise', artistId: 1, artistServiceId: 1,
            artistService: 'Live Song Performance', deliveryDate,
        }));
        expect(shop.state.config).not.toHaveProperty('addonIds');
        const presets = shop.state.items.filter((item) => item.packageSlug === 'gena-gold-bundle');
        expect(presets).toHaveLength(5);
        expect(presets.every((item) => item.locked && item.packageItemId)).toBe(true);
        expect(presets.find((item) => item.product.id === 101)?.quantity).toBe(1);
        const extra = shop.state.items.find((item) => !item.packageSlug);
        expect(extra).toMatchObject({ quantity: 2, selectedOptions: {} });
        expect(extra?.product.name).toBe('Assorted Holiday Sweets');
        expect(extra?.product.priceEtb).toBe(750);

        shop.state.config.artistServiceId = 2;
        shop.state.config.artistService = 'Personal Greeting & Gift Handover';
        await nextTick();
        expect(JSON.parse(localStorage.getItem(CONFIG_KEY)!).artistService).toBe('Personal Greeting & Gift Handover');
        expect(JSON.parse(localStorage.getItem(CONFIG_KEY)!).artistServiceId).toBe(2);
        expect(JSON.parse(localStorage.getItem(CONFIG_KEY)!)).not.toHaveProperty('addonIds');
    });

    it('drops unknown products, malformed lines, and missing or invalid required options', async () => {
        const rose = demoProducts[0]!;
        const attribute = rose.attributes[0]!;
        localStorage.setItem(CART_KEY, JSON.stringify([
            { key: 'unknown', product: { id: 99999, name: 'Unknown' }, quantity: 1, selectedOptions: {} },
            { key: 'missing', product: rose, quantity: 1, selectedOptions: {} },
            { key: 'invalid', product: rose, quantity: 1, selectedOptions: { [attribute.id]: 999999 } },
            { key: 'unknown-attribute', product: rose, quantity: 1, selectedOptions: { 99999: attribute.options[0]!.id } },
            { key: 'valid', product: { id: 106, name: 'Stale' }, quantity: 500, selectedOptions: {} },
            { key: 'bad-quantity', product: { id: 107 }, quantity: 1.5, selectedOptions: {} },
        ]));
        const { useShop } = await loadShop();
        const shop = useShop();

        expect(shop.state.items).toHaveLength(1);
        expect(shop.state.items[0]).toMatchObject({ key: 'valid', quantity: 50, selectedOptions: {} });
        expect(shop.state.items[0]!.product.name).toBe('Assorted Holiday Sweets');
        expect(shop.addItem(rose, 1, {})).toBe(0);
        expect(shop.state.mutationError).toContain('Choose valid options');
        expect(shop.addItem({ ...rose, id: 99999 }, 1, {})).toBe(0);
        expect(shop.state.mutationError).toContain('no longer available');
    });

    it('rejects incomplete legacy configuration instead of converting it to a package-only mode', async () => {
        localStorage.setItem(CONFIG_KEY, JSON.stringify({
            checkoutMode: 'package', packageSlug: 'vip-surprise', servicePackageSlug: null,
            occasionSlug: 'wedding', addonIds: [1, 2], artistId: 1,
        }));
        const { useShop } = await loadShop();
        expect(useShop().state.config).toEqual(completeConfig({
            checkoutMode: null, packageSlug: null, servicePackageSlug: null, occasionSlug: null,
        }));
    });

    it.each([{ label: 'missing', assignment: undefined }, { label: 'empty', assignment: [] }])('fails closed when assignment lists are $label', async ({ assignment }) => {
        const deliveryDate = new Date(Date.now() + 10 * 86400000).toISOString().slice(0, 10);
        localStorage.setItem(CONFIG_KEY, JSON.stringify(completeConfig({ deliveryDate })));
        const occasions = catalogOccasions.map((occasion) => occasion.slug === 'gena'
            ? { ...occasion, packageIds: assignment, productIds: assignment, artistIds: assignment }
            : occasion);
        const { useShop, selectionConfigurationError, data } = await loadShop({ occasions });
        const shop = useShop();
        expect(shop.state.config.checkoutMode).toBeNull();

        const occasion = data.allOccasionCollections().find((item) => item.slug === 'gena');
        const bundle = data.allPackages().find((item) => item.slug === 'gena-gold-bundle');
        const tier = data.allPackages().find((item) => item.slug === 'standard-surprise');
        expect(selectionConfigurationError(
            completeConfig(), bundle, undefined, undefined, tier, occasion,
        )).toContain('not assigned');
    });

    it('clears purchasable selections without erasing drafts, and clearCart erases both', async () => {
        const { useShop, nextTick } = await loadShop();
        const shop = useShop();
        const deliveryDate = new Date(Date.now() + 10 * 86400000).toISOString().slice(0, 10);
        shop.state.config = completeConfig({ deliveryDate });
        sessionStorage.setItem(DRAFT_KEY, JSON.stringify({ buyerName: 'Keep This Draft' }));
        expect(shop.selectionCount.value).toBe(2);

        shop.clearSelection();
        await nextTick();
        expect(shop.selectionCount.value).toBe(0);
        expect(shop.state.config).toEqual(completeConfig({
            checkoutMode: null, packageSlug: null, servicePackageSlug: null, occasionSlug: null, deliveryDate,
        }));
        expect(JSON.parse(sessionStorage.getItem(DRAFT_KEY)!).buyerName).toBe('Keep This Draft');

        shop.clearCart();
        await nextTick();
        expect(shop.state.config.deliveryDate).toBeNull();
        expect(sessionStorage.getItem(DRAFT_KEY)).toBeNull();
        expect(JSON.parse(localStorage.getItem(CONFIG_KEY)!)).toEqual(shop.state.config);
    });

    it('preserves a mismatched saved service ID and name for review instead of applying the tier default', async () => {
        const deliveryDate = new Date(Date.now() + 10 * 86400000).toISOString().slice(0, 10);
        localStorage.setItem(CONFIG_KEY, JSON.stringify(completeConfig({
            servicePackageSlug: 'vip-surprise', artistId: 1,
            artistServiceId: 1, artistService: 'Personal Greeting & Gift Handover', deliveryDate,
        })));
        const { useShop, selectionConfigurationError, data } = await loadShop();
        const shop = useShop();

        expect(shop.state.config.artistServiceId).toBe(1);
        expect(shop.state.config.artistService).toBe('Personal Greeting & Gift Handover');
        expect(shop.artistFee.value).toBe(0);
        const artist = data.artists().find((item) => item.id === 1);
        const bundle = data.allPackages().find((item) => item.slug === 'gena-gold-bundle');
        const tier = data.allPackages().find((item) => item.slug === 'vip-surprise');
        const occasion = data.allOccasionCollections().find((item) => item.slug === 'gena');
        expect(selectionConfigurationError(shop.state.config, bundle, artist, undefined, tier, occasion))
            .toContain('Choose a service offered by Teddy Afa');
    });

    it('canonicalizes a valid legacy reference slug without replacing it with another tier default', async () => {
        const deliveryDate = new Date(Date.now() + 10 * 86400000).toISOString().slice(0, 10);
        localStorage.setItem(CONFIG_KEY, JSON.stringify(completeConfig({
            servicePackageSlug: 'vip-surprise', artistId: 1,
            artistServiceId: null, artistService: 'live-song-performance', deliveryDate,
        })));
        const { useShop } = await loadShop();
        const shop = useShop();

        expect(shop.state.config.artistServiceId).toBe(1);
        expect(shop.state.config.artistService).toBe('Live Song Performance');
        expect(shop.artistFee.value).toBe(3500);
    });
});
