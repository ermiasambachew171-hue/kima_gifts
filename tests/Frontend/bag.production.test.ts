// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { createApp, nextTick, type App as VueApp } from 'vue';
import CartDrawer from '../../resources/js/Components/CartDrawer.vue';
import { demoAddons, demoArtists, demoPackages, demoProducts } from '../../resources/js/Data/demo';
import { selectionConfigurationError } from '../../resources/js/Lib/selection';
import { CHECKOUT_DRAFT_KEY, useShop } from '../../resources/js/Stores/useShop';

let app: VueApp | undefined;
let host: HTMLDivElement;

beforeEach(() => {
    localStorage.clear();
    sessionStorage.clear();
    document.body.innerHTML = '';
    host = document.createElement('div');
    document.body.appendChild(host);
    const shop = useShop();
    shop.clearCart();
    shop.state.currency = 'ETB';
    shop.state.cartOpen = false;
});

afterEach(() => {
    app?.unmount();
    app = undefined;
    host.remove();
    document.body.innerHTML = '';
});

describe('shared gift and surprise bag', () => {
    it('itemizes the full selection and clears it without erasing drafts', async () => {
        const shop = useShop();
        const deliveryDate = new Date(Date.now() + 20 * 86400000).toISOString().slice(0, 10);
        shop.addItem(demoProducts[5]!, 1, {}); // Cuddly Teddy Bear: ETB 750.
        shop.state.config = {
            packageSlug: 'vvip-surprise', occasionSlug: 'wedding', addonIds: [2, 4], artistId: 1,
            artistService: 'Live Song Performance', deliveryDate,
        };
        shop.state.cartOpen = true;
        sessionStorage.setItem(CHECKOUT_DRAFT_KEY, JSON.stringify({ buyerName: 'Keep This Draft' }));
        app = createApp(CartDrawer);
        app.mount(host);
        await nextTick();

        const drawer = () => document.body.querySelector<HTMLElement>('aside[aria-label="Shopping bag"]')!;
        expect(shop.selectionCount.value).toBe(5);
        expect(drawer().textContent).toContain('Cuddly Teddy Bear');
        expect(drawer().textContent).toContain('VVIP Surprise');
        expect(drawer().textContent).toContain('Wedding collection');
        expect(drawer().textContent).toContain('Teddy Afa');
        expect(drawer().textContent).toContain('Reaction Photo & Video');
        expect(drawer().textContent).toContain('Premium Chocolate Box');
        expect(drawer().textContent).toContain('Current selection total');
        expect(drawer().textContent).toContain('ETB 12,600');

        const removeAddon = [...drawer().querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.getAttribute('aria-label') === 'Remove Reaction Photo & Video')!;
        removeAddon.click();
        await nextTick();
        expect(shop.state.config.addonIds).toEqual([4]);
        expect(drawer().textContent).toContain('ETB 12,300');

        const clear = [...drawer().querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.trim() === 'Clear bag')!;
        clear.click();
        await nextTick();
        const confirm = [...drawer().querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.trim() === 'Yes, clear bag')!;
        confirm.click();
        await nextTick();

        expect(shop.selectionCount.value).toBe(0);
        expect(shop.state.config.deliveryDate).toBe(deliveryDate);
        expect(JSON.parse(sessionStorage.getItem(CHECKOUT_DRAFT_KEY)!).buyerName).toBe('Keep This Draft');
        expect(drawer().textContent).toContain('Your bag is waiting');
    });

    it('rejects incompatible artist packages and unavailable artist dates', () => {
        const artist = demoArtists[0]!;
        const unavailableDate = artist.unavailableDates![0]!;
        const base = {
            packageSlug: 'standard-surprise', occasionSlug: null, addonIds: [], artistId: artist.id,
            artistService: artist.services[0]!, deliveryDate: unavailableDate,
        };
        expect(selectionConfigurationError(base, demoPackages[0], artist, demoAddons.slice(0, 0)))
            .toContain('does not include artist services');

        expect(selectionConfigurationError(
            { ...base, packageSlug: 'vip-surprise' }, demoPackages[1], artist, [],
        )).toContain('unavailable on the selected date');
    });
});
