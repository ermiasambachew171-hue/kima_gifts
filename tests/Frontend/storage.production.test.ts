// @vitest-environment happy-dom
import { beforeEach, describe, expect, it, vi } from 'vitest';

const CONFIG_KEY = 'kima-surprise-config-v1';
const DRAFT_KEY = 'kima-checkout-draft-v1';

beforeEach(() => {
    vi.resetModules();
    localStorage.clear();
    sessionStorage.clear();
});

async function loadShop() {
    const { nextTick } = await import('vue');
    const store = await import('../../resources/js/Stores/useShop');
    return { ...store, nextTick };
}

describe('surprise configuration persistence', () => {
    it('rehydrates a valid selection and persists subsequent changes', async () => {
        const deliveryDate = new Date(Date.now() + 10 * 86400000).toISOString().slice(0, 10);
        localStorage.setItem(CONFIG_KEY, JSON.stringify({
            packageSlug: 'vip-surprise', occasionSlug: 'wedding', addonIds: [1, 3], artistId: 1,
            artistService: 'Live Song Performance', deliveryDate,
        }));
        const { useShop, nextTick } = await loadShop();
        const shop = useShop();

        expect(shop.state.config).toEqual({
            packageSlug: 'vip-surprise', occasionSlug: 'wedding', addonIds: [1, 3], artistId: 1,
            artistService: 'Live Song Performance', deliveryDate,
        });

        shop.state.config.addonIds.push(4);
        await nextTick();
        expect(JSON.parse(localStorage.getItem(CONFIG_KEY)!).addonIds).toEqual([1, 3, 4]);
        expect(JSON.parse(localStorage.getItem(CONFIG_KEY)!).occasionSlug).toBe('wedding');
    });

    it('sanitizes malformed storage without trusting it as catalog or price data', async () => {
        localStorage.setItem(CONFIG_KEY, JSON.stringify({
            packageSlug: 'x'.repeat(191), occasionSlug: 'x'.repeat(191), addonIds: [1, 1, '2', 0, -2, 2.5, 2],
            artistId: 1.5, artistService: '', deliveryDate: '2027-02-31',
        }));
        const { useShop } = await loadShop();

        expect(useShop().state.config).toEqual({
            packageSlug: null, occasionSlug: null, addonIds: [1, 2], artistId: null,
            artistService: null, deliveryDate: null,
        });
    });

    it('clears the configuration and tab draft together', async () => {
        const { useShop, nextTick } = await loadShop();
        const shop = useShop();
        shop.state.config.packageSlug = 'standard-surprise';
        shop.state.config.occasionSlug = 'birthday';
        sessionStorage.setItem(DRAFT_KEY, JSON.stringify({ buyerName: 'Private Buyer' }));
        await nextTick();

        shop.clearCart();
        await nextTick();

        expect(shop.state.config).toEqual({
            packageSlug: null, occasionSlug: null, addonIds: [], artistId: null, artistService: null, deliveryDate: null,
        });
        expect(JSON.parse(localStorage.getItem(CONFIG_KEY)!)).toEqual(shop.state.config);
        expect(sessionStorage.getItem(DRAFT_KEY)).toBeNull();
        expect(localStorage.getItem(DRAFT_KEY)).toBeNull();
    });

    it('clears only purchasable selections when the customer clears the bag', async () => {
        const { useShop, nextTick } = await loadShop();
        const shop = useShop();
        const deliveryDate = new Date(Date.now() + 10 * 86400000).toISOString().slice(0, 10);
        shop.state.config = {
            packageSlug: 'vip-surprise', occasionSlug: 'wedding', addonIds: [1, 3], artistId: 1,
            artistService: 'Live Song Performance', deliveryDate,
        };
        sessionStorage.setItem(DRAFT_KEY, JSON.stringify({ buyerName: 'Keep This Draft' }));
        expect(shop.selectionCount.value).toBe(4);

        shop.clearSelection();
        await nextTick();

        expect(shop.selectionCount.value).toBe(0);
        expect(shop.state.config).toEqual({
            packageSlug: null, occasionSlug: null, addonIds: [], artistId: null, artistService: null, deliveryDate,
        });
        expect(JSON.parse(sessionStorage.getItem(DRAFT_KEY)!).buyerName).toBe('Keep This Draft');

        shop.clearCart();
        expect(shop.state.config.deliveryDate).toBeNull();
        expect(sessionStorage.getItem(DRAFT_KEY)).toBeNull();
    });
});
