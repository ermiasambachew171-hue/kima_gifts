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

type Translator = (source: string, replacements?: Record<string, string | number>) => string;
const english: Translator = (source, replacements = {}) => {
    let message = source;
    for (const [key, value] of Object.entries(replacements)) message = message.split(`{${key}}`).join(String(value));
    return message;
};

/**
 * Fast client-side guidance only. OrderPricing remains authoritative for
 * catalog availability, prices, stock, artist availability, and final totals.
 * The optional translator changes display text only, never configuration data.
 */
export function selectionConfigurationError(
    config: CartConfig,
    selectedPackage: SurprisePackage | undefined,
    selectedArtist: Artist | undefined,
    selectedAddons: Addon[],
    translate: Translator = english,
): string | null {
    if (config.packageSlug && !selectedPackage) return translate('The selected package is no longer available. Choose another package.');
    if (config.artistId && !selectedArtist) return translate('The selected artist is no longer available. Choose another artist.');
    if (config.addonIds.length !== selectedAddons.length) return translate('One or more selected add-ons are no longer available. Review your selection.');
    if (selectedArtist && !selectedPackage) return translate('Artist services require a surprise package. Choose a package or remove the artist.');
    if (selectedArtist && selectedPackage && !selectedPackage.requiresArtist) return translate('{package} does not include artist services. Choose an artist-assisted package or remove the artist.', { package: selectedPackage.name });
    if (selectedAddons.length && !selectedPackage) return translate('Add-ons require a surprise package. Choose a package or remove the add-ons.');
    if (selectedPackage?.requiresArtist && !selectedArtist) return translate('Choose an artist for the {package} or remove the package.', { package: selectedPackage.name });
    if (selectedArtist && !selectedArtist.available) return translate('{artist} is not accepting bookings. Choose another artist.', { artist: selectedArtist.name });
    if (selectedArtist && !config.artistService) return translate('Choose a service offered by {artist}.', { artist: selectedArtist.name });
    if (selectedArtist && config.artistService && !selectedArtist.services.includes(config.artistService)) return translate('Choose a service offered by the selected artist.');
    if (selectedArtist && !config.deliveryDate) return translate('Choose a delivery date for the selected artist.');
    if (selectedArtist && config.deliveryDate && selectedArtist.unavailableDates?.includes(config.deliveryDate)) return translate('{artist} is unavailable on the selected date. Choose another date.', { artist: selectedArtist.name });
    if (selectedPackage && selectedAddons.some((addon) => !addon.applicableTiers.includes(selectedPackage.tier))) return translate('One or more add-ons do not apply to this package. Review your selection.');

    return null;
}
