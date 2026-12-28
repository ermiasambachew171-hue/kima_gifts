// @vitest-environment happy-dom
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/Lib/environment', () => ({
    previewMode: false,
    navigate: vi.fn(),
    currentPath: () => window.location.pathname,
    queryParams: () => new URLSearchParams(window.location.search),
}));

import { demoArtists, demoCategories, demoMoments, demoOccasions, demoPackages, demoProducts } from '../../resources/js/Data/demo';
import {
    allOccasionCollections, allPackages, allProducts, artists, canonicalProduct,
    categories, findProduct, moments, packages, products,
} from '../../resources/js/Lib/data';
import { setPageProps } from '../../resources/js/Lib/page';

beforeEach(() => setPageProps({}));

describe('production storefront data', () => {
    it('never substitutes demo records for missing Laravel props', () => {
        expect(categories()).toEqual([]);
        expect(products()).toEqual([]);
        expect(packages()).toEqual([]);
        expect(moments()).toEqual([]);
        expect(categories()).not.toEqual(demoCategories);
        expect(products()).not.toEqual(demoProducts);
        expect(packages()).not.toEqual(demoPackages);
        expect(moments()).not.toEqual(demoMoments);
    });

    it('uses the supplied server records instead of demo records', () => {
        const serverProduct = { ...demoProducts[0]!, id: 999, slug: 'server-gift', name: 'Server Gift' };
        const serverPackage = { ...demoPackages[0]!, id: 999, slug: 'server-package', name: 'Server Package' };
        setPageProps({ products: [serverProduct], product: serverProduct, packages: [serverPackage] });

        expect(products()).toEqual([serverProduct]);
        expect(findProduct('server-gift')).toEqual(serverProduct);
        expect(packages()).toEqual([serverPackage]);
        expect(products()).not.toEqual(demoProducts);
        expect(packages()).not.toEqual(demoPackages);
    });

    it('uses the complete shared catalog for saved lines on partial pages', () => {
        const visible = { ...demoProducts[0]!, id: 900, name: 'Visible Gift' };
        const saved = { ...demoProducts[1]!, id: 901, name: 'Saved Holiday Gift' };
        const visiblePackage = { ...demoPackages[0]!, id: 910, slug: 'visible-package' };
        const savedPackage = { ...demoPackages[1]!, id: 911, slug: 'saved-holiday-package' };
        setPageProps({
            products: [visible], packages: [visiblePackage],
            storefrontCatalog: {
                categories: demoCategories, occasions: demoOccasions, products: [visible, saved],
                packages: [visiblePackage, savedPackage], artists: demoArtists,
            },
        });

        expect(allProducts().map((product) => product.id)).toEqual([900, 901]);
        expect(allPackages().map((item) => item.id)).toEqual([910, 911]);
        expect(artists()).toEqual(demoArtists);
        expect(allOccasionCollections()).toEqual(demoOccasions);
        expect(canonicalProduct({ ...saved, name: 'Localized saved name' }).name).toBe('Saved Holiday Gift');
    });
});
