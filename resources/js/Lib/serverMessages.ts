import { addons, canonicalAddon, canonicalProduct, localizedProduct, products } from '@/Lib/data';
import { t, type TranslationReplacement } from '@/Lib/i18n';
import { useShop } from '@/Stores/useShop';
import type { Product } from '@/Types';

interface ProductMatch {
    display: Product;
    canonical: Product;
}

function productNamed(name: string): ProductMatch | undefined {
    const catalog = products().map((product) => ({ display: product, canonical: canonicalProduct(product) }));
    const bag = useShop().state.items.map((item) => ({
        display: localizedProduct(item.product), canonical: canonicalProduct(item.product),
    }));
    return [...catalog, ...bag].find((match) => match.canonical.name === name);
}

function addonNamed(name: string) {
    return addons().find((addon) => canonicalAddon(addon).name === name);
}

/**
 * Translate only recognized server templates and canonical catalog values.
 * Unknown messages and unmatched snapshot names retain their original text.
 */
export function serverMessage(
    message: string | null | undefined,
    replacements: Record<string, TranslationReplacement> = {},
): string {
    if (!message) return '';
    let match = message.match(/^Only (\d+) units are available across all configurations of (.+)\.$/);
    if (match) {
        const product = productNamed(match[2]!);
        return product ? t('Only {stock} units are available across all configurations of {product}.', {
            stock: Number(match[1]), product: product.display.name,
        }) : t(message, replacements);
    }

    match = message.match(/^Choose (.+?) for (.+)\.$/);
    if (match) return attributeMessage(message, match[1]!, match[2]!, false, replacements);

    match = message.match(/^Invalid (.+?) option for (.+)\.$/);
    if (match) return attributeMessage(message, match[1]!, match[2]!, true, replacements);

    match = message.match(/^(.+) is not part of the selected occasion collection\.$/);
    if (match) {
        const addon = addonNamed(match[1]!);
        return addon ? t('{addon} is not part of the selected occasion collection.', { addon: addon.name }) : t(message, replacements);
    }

    match = message.match(/^(.+) does not apply to this package\.$/);
    if (match) {
        const addon = addonNamed(match[1]!);
        return addon ? t('{addon} does not apply to this package.', { addon: addon.name }) : t(message, replacements);
    }

    return t(message, replacements);
}

function attributeMessage(
    message: string,
    attributeName: string,
    productName: string,
    invalid: boolean,
    replacements: Record<string, TranslationReplacement>,
): string {
    const match = productNamed(productName);
    if (!match) return t(message, replacements);
    const { display: product, canonical } = match;
    const canonicalAttribute = canonical.attributes.find((attribute) => attribute.name === attributeName);
    const attribute = product.attributes.find((item) => item.id === canonicalAttribute?.id);
    if (!attribute) return t(message, replacements);

    return invalid
        ? t('Invalid {attribute} option for {product}.', { attribute: attribute.name, product: product.name })
        : t('Choose {attribute} for {product}.', { attribute: attribute.name, product: product.name });
}
