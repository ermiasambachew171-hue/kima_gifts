import type { Addon, Artist, CartConfig, SurprisePackage } from '@/Types';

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
