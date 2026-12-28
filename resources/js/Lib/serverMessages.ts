import { canonicalProduct, localizedProduct, products } from '@/Lib/data';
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

function namedProductMessage(
    message: string,
    productName: string,
    template: string,
    replacements: Record<string, TranslationReplacement> = {},
): string {
    const product = productNamed(productName);
    return product
        ? t(template, { ...replacements, name: product.display.name, product: product.display.name })
        : t(message, replacements);
}

/** Translate recognized server templates and canonical catalog values only. */
export function serverMessage(
    message: string | null | undefined,
    replacements: Record<string, TranslationReplacement> = {},
): string {
    if (!message) return '';
    let match = message.match(/^Only (\d+) units are available across the bundle and all extra configurations of (.+)\.$/);
    if (match) {
        const product = productNamed(match[2]!);
        return product ? t('Only {stock} units are available across the bundle and all extra configurations of {product}.', {
            stock: Number(match[1]), product: product.display.name,
        }) : t(message, replacements);
    }

    match = message.match(/^Choose valid options for (.+)\.$/);
    if (match) return namedProductMessage(message, match[1]!, 'Choose valid options for {name}.', replacements);

    match = message.match(/^Choose (.+?) for (.+)\.$/);
    if (match) return attributeMessage(message, match[1]!, match[2]!, false, replacements);

    match = message.match(/^Invalid (.+?) option for (.+)\.$/);
    if (match) return attributeMessage(message, match[1]!, match[2]!, true, replacements);

    match = message.match(/^No additional stock is available for (.+)\.$/);
    if (match) return namedProductMessage(message, match[1]!, 'No additional stock is available for {name}.', replacements);

    match = message.match(/^Each gift configuration is limited to (\d+) units of (.+)\.$/);
    if (match) return namedProductMessage(message, match[2]!, 'Each gift configuration is limited to {count} units of {name}.', {
        ...replacements, count: Number(match[1]),
    });

    match = message.match(/^The selected configuration for (.+) conflicts with another bag line\. Review your bag\.$/);
    if (match) return namedProductMessage(message, match[1]!, 'The selected configuration for {name} conflicts with another bag line. Review your bag.', replacements);

    match = message.match(/^(.+) is locked in this bundle and cannot be added as an extra\.$/);
    if (match) return namedProductMessage(message, match[1]!, '{name} is locked in this bundle and cannot be added as an extra.', replacements);

    match = message.match(/^(.+) is not eligible as an extra for this occasion\.$/);
    if (match) return namedProductMessage(message, match[1]!, '{name} is not eligible as an extra for this occasion.', replacements);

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
