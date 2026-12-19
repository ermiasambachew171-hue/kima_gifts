// @vitest-environment happy-dom
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/Lib/environment', () => ({
    previewMode: false,
    navigate: vi.fn(),
    currentPath: () => window.location.pathname,
    queryParams: () => new URLSearchParams(window.location.search),
}));

import { demoCategories, demoMoments, demoPackages, demoProducts } from '../../resources/js/Data/demo';
import { categories, findProduct, moments, packages, products } from '../../resources/js/Lib/data';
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
});
