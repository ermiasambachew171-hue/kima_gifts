import {
    demoArtists, demoCategories, demoGeneralPackages, demoHolidayCategories, demoHolidayOccasions,
    demoHolidayPackages, demoHolidayProducts, demoOccasions, demoPackages, demoProducts,
} from '../../resources/js/Data/demo';
import { setPageProps } from '../../resources/js/Lib/page';
import type { Artist, Category, Occasion, Product, SurprisePackage } from '../../resources/js/Types';

export const catalogProducts = [...demoProducts, ...demoHolidayProducts];
export const catalogPackages = [...demoPackages, ...demoGeneralPackages, ...demoHolidayPackages];
export const catalogOccasions = [...demoOccasions, ...demoHolidayOccasions];

export interface CatalogOverrides {
    categories?: Category[];
    products?: Product[];
    packages?: SurprisePackage[];
    artists?: Artist[];
    occasions?: Occasion[];
}

/** Install a complete canonical server catalog; missing records never fall back to demos. */
export function installCatalog(overrides: CatalogOverrides = {}, page: Record<string, unknown> = {}) {
    const catalog = {
        categories: [...demoCategories, ...demoHolidayCategories],
        products: catalogProducts,
        packages: catalogPackages,
        artists: demoArtists,
        occasions: catalogOccasions,
        ...overrides,
    };
    setPageProps({ ...catalog, ...page, storefrontCatalog: catalog });
    return catalog;
}

export function requiredOptions(product: Product, optionIndex = 0): Record<string, number> {
    return Object.fromEntries(product.attributes.flatMap((attribute) => (
        attribute.required && attribute.options[optionIndex]
            ? [[attribute.id, attribute.options[optionIndex]!.id]]
            : []
    )));
}

export function completeConfig(overrides: Record<string, unknown> = {}) {
    return {
        checkoutMode: 'occasion_bundle' as const,
        packageSlug: 'gena-gold-bundle',
        servicePackageSlug: 'standard-surprise',
        occasionSlug: 'gena',
        artistId: null,
        artistServiceId: null,
        artistService: null,
        deliveryDate: null,
        ...overrides,
    };
}
