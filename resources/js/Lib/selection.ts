import type { Artist, CartConfig, CartItem, Occasion, SurprisePackage } from '@/Types';
import { normalizeOptionSelection } from '@/Lib/options';
import { artistServiceSelection } from '@/Lib/data';

type Translator = (source: string, replacements?: Record<string, string | number>) => string;
const english: Translator = (source, replacements = {}) => {
    let message = source;
    for (const [key, value] of Object.entries(replacements)) message = message.split(`{${key}}`).join(String(value));
    return message;
};

/** Artist behavior comes only from the independent service tier. */
export function tierRequiresArtist(tier: SurprisePackage | undefined): boolean {
    return tier?.type === 'service_tier' && (tier.tier === 'vip' || tier.tier === 'vvip');
}

/**
 * Fast client guidance only. OrderPricing remains authoritative for catalog
 * availability, exact bundle contents, prices, stock, and final totals.
 */
export function selectionConfigurationError(
    config: CartConfig,
    selectedBundle: SurprisePackage | undefined,
    selectedArtist: Artist | undefined,
    translate: Translator = english,
    selectedTier?: SurprisePackage,
    selectedOccasion?: Occasion,
): string | null {
    if (config.checkoutMode !== 'occasion_bundle') return translate('Choose an occasion gift bundle and service tier before checkout.');
    if (!config.occasionSlug) return translate('Choose an active occasion to continue.');
    if (!config.packageSlug) return translate('Choose a preconfigured gift bundle to continue.');
    if (!config.servicePackageSlug) return translate('Choose a Standard, VIP, or VVIP service tier to continue.');
    if (!selectedOccasion) return translate('The selected occasion is no longer available. Choose another occasion.');
    if (selectedOccasion.slug !== config.occasionSlug) return translate('The saved occasion does not match this selection. Review your bundle again.');
    if (!selectedBundle) return translate('The selected gift bundle is no longer available. Choose another bundle.');
    if (!selectedTier) return translate('The selected service tier is no longer available. Choose another tier.');
    if (selectedBundle.type !== 'gift_bundle') return translate('Choose a preconfigured gift bundle for this occasion.');
    if (selectedTier.type !== 'service_tier' || !selectedTier.tier) return translate('Choose a valid Standard, VIP, or VVIP service tier.');
    if (selectedBundle.id === selectedTier.id) return translate('The gift bundle and service tier must be different records.');
    if (!selectedOccasion.packageIds?.includes(selectedBundle.id)) return translate('This gift bundle is not assigned to the selected occasion.');
    if (!(selectedBundle.includedItems?.length)) return translate('This gift bundle has no configured gifts. Choose another bundle.');

    const artistRequired = tierRequiresArtist(selectedTier);
    const selectedService = selectedArtist
        ? artistServiceSelection(selectedArtist, config.artistServiceId, config.artistService)
        : undefined;
    if (!artistRequired && (config.artistId || config.artistServiceId || config.artistService)) return translate('Standard is delivery-person-only. Remove the artist and artist service.');
    if (artistRequired && !config.artistId) return translate('VIP and VVIP require an artist assigned to this occasion.');
    if (config.artistId && !selectedArtist) return translate('The selected artist is no longer available. Choose another artist.');
    if (artistRequired && selectedArtist && !selectedOccasion.artistIds?.includes(selectedArtist.id)) return translate('Choose an artist assigned to this occasion.');
    if (selectedArtist && !artistRequired) return translate('Standard is delivery-person-only. Remove the artist and artist service.');
    if (selectedArtist && !selectedArtist.available) return translate('{artist} is not accepting bookings. Choose another artist.', { artist: selectedArtist.name });
    if (selectedArtist && artistRequired && !selectedService) return translate('Choose a service offered by {artist}.', { artist: selectedArtist.name });
    if (selectedArtist && !config.deliveryDate) return translate('Choose a delivery date for the selected artist.');
    if (selectedArtist && config.deliveryDate && selectedArtist.unavailableDates?.includes(config.deliveryDate)) return translate('{artist} is unavailable on the selected date. Choose another date.', { artist: selectedArtist.name });

    return null;
}

/** Validate customer-controlled extra lines against the selected occasion. */
export function occasionExtrasError(
    items: CartItem[],
    selectedBundle: SurprisePackage | undefined,
    selectedOccasion: Occasion | undefined,
    translate: Translator = english,
): string | null {
    if (!selectedBundle || !selectedOccasion) return null;
    const included = new Set((selectedBundle.includedItems ?? []).map((item) => item.productId));
    const eligible = new Set(selectedOccasion.productIds ?? []);
    for (const item of items) {
        if (item.packageSlug) continue;
        if (included.has(item.product.id)) return translate('{name} is locked in this bundle and cannot also be an extra.', { name: item.product.name });
        if (!eligible.has(item.product.id)) return translate('{name} is not eligible as an extra for this occasion.', { name: item.product.name });
        if (!normalizeOptionSelection(item.product, item.selectedOptions, 'reject')) {
            return translate('Choose valid options for {name}.', { name: item.product.name });
        }
    }
    return null;
}
