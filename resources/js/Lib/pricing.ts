import type { Currency, CartItem, Product } from '@/Types';

export function productPrice(product: Product, currency: Currency): number {
    return currency === 'USD' ? product.priceUsd : product.priceEtb;
}

export function compareAtPrice(product: Product, currency: Currency): number | null {
    return currency === 'USD' ? product.compareAtUsd ?? null : product.compareAtEtb ?? null;
}

export function selectedOptionsPrice(product: Product, selected: Record<string, number>, currency: Currency): number {
    return product.attributes.reduce((total, attribute) => {
        const option = attribute.options.find((item) => item.id === Number(selected[attribute.id]));
        if (!option) return total;
        return total + (currency === 'USD' ? option.extraPriceUsd : option.extraPriceEtb);
    }, 0);
}

export function cartSubtotal(items: CartItem[], currency: Currency): number {
    return items.reduce((total, item) => {
        const unit = productPrice(item.product, currency) + selectedOptionsPrice(item.product, item.selectedOptions, currency);
        return total + unit * item.quantity;
    }, 0);
}

export function formatMoney(value: number, currency: Currency): string {
    return `${currency} ${Number(value || 0).toLocaleString('en-US', {
        minimumFractionDigits: currency === 'USD' ? 2 : 0,
        maximumFractionDigits: currency === 'USD' ? 2 : 0,
    })}`;
}

export function discountPercent(product: Product, currency: Currency): number {
    const compare = compareAtPrice(product, currency);
    const price = productPrice(product, currency);
    return compare && compare > price ? Math.round((1 - price / compare) * 100) : 0;
}
