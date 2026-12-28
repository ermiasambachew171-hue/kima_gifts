// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, nextTick, type App as VueApp } from 'vue';

vi.mock('@/Lib/environment', () => ({
    previewMode: false,
    navigate: vi.fn(),
    currentPath: () => window.location.pathname,
    queryParams: () => new URLSearchParams(window.location.search),
}));

import CartDrawer from '../../resources/js/Components/CartDrawer.vue';
import { demoArtists, demoHolidayOccasions } from '../../resources/js/Data/demo';
import { formatMoney } from '../../resources/js/Lib/pricing';
import { selectionConfigurationError } from '../../resources/js/Lib/selection';
import { setPageProps } from '../../resources/js/Lib/page';
import { CHECKOUT_DRAFT_KEY, useShop } from '../../resources/js/Stores/useShop';
import { catalogPackages, catalogProducts, completeConfig, installCatalog } from './helpers';

let app: VueApp | undefined;
let host: HTMLDivElement;

beforeEach(() => {
    localStorage.clear();
    sessionStorage.clear();
    document.body.innerHTML = '';
    host = document.createElement('div');
    document.body.appendChild(host);
    installCatalog();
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
    setPageProps({});
});

async function mount(): Promise<void> {
    useShop().state.cartOpen = true;
    app = createApp(CartDrawer);
    app.mount(host);
    await nextTick();
}

function drawer(): HTMLElement {
    return document.body.querySelector<HTMLElement>('aside[aria-label="Shopping bag"]')!;
}

function selectBundle(tier = 'standard-surprise') {
    const shop = useShop();
    const deliveryDate = new Date(Date.now() + 20 * 86400000).toISOString().slice(0, 10);
    shop.state.config = completeConfig({
        servicePackageSlug: tier,
        artistId: tier === 'standard-surprise' ? null : 1,
        artistService: tier === 'standard-surprise' ? null : 'Live Song Performance',
        deliveryDate,
    });
    const bundle = catalogPackages.find((item) => item.slug === 'gena-gold-bundle')!;
    expect(shop.syncPackageItems(bundle, catalogProducts)).toBe(true);
    return { shop, deliveryDate };
}

describe('shared occasion bag', () => {
    it('itemizes locked gifts, extras, bundle and tier, then clears without erasing drafts', async () => {
        const { shop, deliveryDate } = selectBundle();
        shop.addItem(catalogProducts.find((item) => item.id === 106)!, 2, {}, { openCart: false });
        sessionStorage.setItem(CHECKOUT_DRAFT_KEY, JSON.stringify({ buyerName: 'Keep This Draft' }));
        await mount();

        expect(drawer().textContent).toContain('Gena / Christmas Gold Bundle');
        expect(drawer().textContent).toContain('Standard Surprise');
        expect(drawer().textContent).toContain('Gena / Christmas');
        expect(drawer().textContent).toContain('Holiday Sheep');
        expect(drawer().textContent).toContain('Assorted Holiday Sweets');
        expect(drawer().textContent).toContain('Locked in bundle');
        expect(drawer().textContent).toContain('Optional occasion extra');
        expect(drawer().textContent).not.toContain('Teddy Afa');
        expect(drawer().textContent).toContain(formatMoney(shop.packageFee.value, 'ETB'));
        expect(drawer().textContent).toContain(formatMoney(shop.serviceFee.value, 'ETB'));
        expect(drawer().textContent).toContain(formatMoney(shop.total.value, 'ETB'));
        expect(drawer().querySelector('[aria-label="Remove Holiday Sheep"]')).toBeNull();

        const remove = drawer().querySelector<HTMLButtonElement>('[aria-label="Remove Assorted Holiday Sweets"]')!;
        remove.click();
        await nextTick();
        expect(shop.state.items.some((item) => !item.packageSlug && item.product.id === 106)).toBe(false);
        expect(shop.state.items.filter((item) => item.packageSlug)).toHaveLength(5);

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

    it('shows selected options and recalculates the shared bag after an extra edit', async () => {
        const { shop } = selectBundle();
        const cake = catalogProducts.find((item) => item.id === 3)!;
        const initial = { 201: 2011, 202: 2021 };
        const updated = { 201: 2012, 202: 2022 };
        shop.addItem(cake, 2, initial, { openCart: false });
        const key = shop.state.items.find((item) => !item.packageSlug)!.key;
        await mount();

        expect(drawer().textContent).toContain('Cake Flavor: Vanilla Berry');
        expect(drawer().textContent).toContain('Size: 1 KG');
        const initialTotal = shop.total.value;
        expect(shop.updateItemOptions(key, updated)).toBe(true);
        await nextTick();

        expect(drawer().textContent).toContain('Cake Flavor: Red Velvet');
        expect(drawer().textContent).toContain('Size: 2 KG');
        expect(drawer().textContent).not.toContain('Cake Flavor: Vanilla Berry');
        expect(drawer().textContent).toContain(formatMoney(shop.total.value, 'ETB'));
        expect(shop.total.value).toBe(initialTotal + 2000);
        const labels = [...drawer().querySelectorAll('[data-cart-option-summary]')].map((element) => element.textContent).join(' ');
        expect(labels).toContain('Cake Flavor: Red Velvet');
        expect(labels).toContain('Size: 2 KG');
    });

    it('synchronizes complete presets atomically and rejects duplicate products without changing the bag', () => {
        const { shop } = selectBundle();
        shop.addItem(catalogProducts.find((item) => item.id === 106)!, 1, {}, { openCart: false });
        const before = JSON.parse(JSON.stringify(shop.state.items));
        const bundle = catalogPackages.find((item) => item.slug === 'gena-gold-bundle')!;
        const duplicate = {
            ...bundle,
            includedItems: [...bundle.includedItems!, { ...bundle.includedItems![0]!, id: 9999 }],
        };
        expect(shop.syncPackageItems(duplicate, catalogProducts)).toBe(false);
        expect(shop.state.items).toEqual(before);

        const missingProduct = {
            ...bundle,
            includedItems: bundle.includedItems!.map((item, index) => index === 2
                ? { ...item, productId: 999999 }
                : item),
        };
        expect(shop.syncPackageItems(missingProduct, catalogProducts)).toBe(false);
        expect(shop.state.items).toEqual(before);
        expect(shop.syncPackageItems(bundle, catalogProducts)).toBe(true);
        expect(shop.state.items.filter((item) => item.locked)).toHaveLength(bundle.includedItems!.length);
    });

    it('shows an assigned VIP artist only while required and blocks invalid artist configurations', async () => {
        const { shop } = selectBundle('vip-surprise');
        await mount();
        expect(drawer().textContent).toContain('Teddy Afa');
        expect(drawer().textContent).toContain('Live Song Performance');
        expect(drawer().textContent).toContain(formatMoney(shop.artistFee.value, 'ETB'));

        const remove = [...drawer().querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.textContent?.trim() === 'Remove artist')!;
        remove.click();
        await nextTick();
        expect(shop.state.config.artistId).toBeNull();
        expect(shop.artistFee.value).toBe(0);
        expect(drawer().textContent).not.toContain('Assigned occasion artist');
        expect(drawer().textContent).toContain('VIP and VVIP require an artist');

        const artist = demoArtists[0]!;
        const bundle = catalogPackages.find((item) => item.slug === 'gena-gold-bundle')!;
        const vip = catalogPackages.find((item) => item.slug === 'vip-surprise')!;
        const standard = catalogPackages.find((item) => item.slug === 'standard-surprise')!;
        const occasion = demoHolidayOccasions[0]!;
        const base = completeConfig({
            servicePackageSlug: 'vip-surprise', artistId: artist.id,
            artistService: artist.services[0], deliveryDate: artist.unavailableDates![0],
        });
        expect(selectionConfigurationError(base, bundle, artist, undefined, vip, occasion))
            .toContain('unavailable on the selected date');
        expect(selectionConfigurationError(
            { ...base, servicePackageSlug: 'standard-surprise' }, bundle, artist, undefined, standard, occasion,
        )).toContain('Standard is delivery-person-only');
        expect(selectionConfigurationError(
            base, bundle, artist, undefined, vip, { ...occasion, artistIds: [] },
        )).toContain('assigned to this occasion');
        expect(selectionConfigurationError(
            base, bundle, artist, undefined, vip, { ...occasion, artistIds: undefined },
        )).toContain('assigned to this occasion');
    });
});
