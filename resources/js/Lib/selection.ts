import type { Addon, Artist, CartConfig, SurprisePackage } from '@/Types';

interface PackageCatalog {
    packages: SurprisePackage[];
    addons: Addon[];
    artists: Artist[];
}

/**
 * Switch package context without touching gifts, delivery details, or checkout
 * drafts. Compatible services survive; services outside the destination
 * catalog or package tier are removed. The server still validates every quote.
 */
export function applyPackageSelection(
    config: CartConfig,
    slug: string | null,
    occasionSlug: string | null,
    catalog: PackageCatalog,
): boolean {
    const selected = catalog.packages.find((item) => item.slug === slug);
    if (slug && !selected) return false;

    config.packageSlug = slug;
    config.occasionSlug = slug ? occasionSlug : null;
    config.addonIds = config.addonIds.filter((id) => catalog.addons.some((addon) => (
        addon.id === id && selected && addon.applicableTiers.includes(selected.tier)
    )));

    const artist = catalog.artists.find((item) => item.id === config.artistId);
    if (!selected?.requiresArtist || !artist) {
        config.artistId = null;
        config.artistService = null;
    } else if (!artist.services.includes(config.artistService ?? '')) {
        config.artistService = artist.services[0] ?? null;
    }

    return true;
}

/**
 * Fast client-side guidance only. OrderPricing remains authoritative for
 * catalog availability, prices, stock, artist availability, and final totals.
 */
export function selectionConfigurationError(
    config: CartConfig,
    selectedPackage: SurprisePackage | undefined,
    selectedArtist: Artist | undefined,
    selectedAddons: Addon[],
): string | null {
    if (config.packageSlug && !selectedPackage) return 'The selected package is no longer available. Choose another package.';
    if (config.artistId && !selectedArtist) return 'The selected artist is no longer available. Choose another artist.';
    if (config.addonIds.length !== selectedAddons.length) return 'One or more selected add-ons are no longer available. Review your selection.';
    if (selectedArtist && !selectedPackage) return 'Artist services require a surprise package. Choose a package or remove the artist.';
    if (selectedArtist && selectedPackage && !selectedPackage.requiresArtist) return `${selectedPackage.name} does not include artist services. Choose an artist-assisted package or remove the artist.`;
    if (selectedAddons.length && !selectedPackage) return 'Add-ons require a surprise package. Choose a package or remove the add-ons.';
    if (selectedPackage?.requiresArtist && !selectedArtist) return `Choose an artist for the ${selectedPackage.name} or remove the package.`;
    if (selectedArtist && !selectedArtist.available) return `${selectedArtist.name} is not accepting bookings. Choose another artist.`;
    if (selectedArtist && !config.artistService) return `Choose a service offered by ${selectedArtist.name}.`;
    if (selectedArtist && config.artistService && !selectedArtist.services.includes(config.artistService)) return 'Choose a service offered by the selected artist.';
    if (selectedArtist && !config.deliveryDate) return 'Choose a delivery date for the selected artist.';
    if (selectedArtist && config.deliveryDate && selectedArtist.unavailableDates?.includes(config.deliveryDate)) return `${selectedArtist.name} is unavailable on the selected date. Choose another date.`;
    if (selectedPackage && selectedAddons.some((addon) => !addon.applicableTiers.includes(selectedPackage.tier))) return 'One or more add-ons do not apply to this package. Review your selection.';

    return null;
}
