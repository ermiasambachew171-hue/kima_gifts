import type { PackageIncludedItem, Product } from '@/Types';

function validId(value: unknown): boolean {
    if (typeof value === 'number') return Number.isSafeInteger(value) && value > 0;
    if (typeof value !== 'string' || value.trim() === '') return false;
    // Match the server's numeric-ID intent without accepting hex, Infinity,
    // booleans, arrays, fractions, zero, or negative identifiers.
    if (!/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:e[+-]?\d+)?$/i.test(value.trim())) return false;
    const numeric = Number(value);
    return Number.isSafeInteger(numeric) && numeric > 0;
}

/**
 * Normalize canonical attribute => option IDs using the same rules as
 * OrderPricing. Extra lines must supply every required option. Administrator
 * presets may omit a required option, in which case its first option is used.
 * Unknown attributes, unknown options, and malformed supplied IDs always fail.
 */
export function normalizeOptionSelection(
    product: Product,
    selected: unknown,
    missingRequired: 'reject' | 'first' = 'reject',
): Record<string, number> | null {
    // PHP encodes an empty selected-options map as JSON []. Treat only that
    // empty-array representation as an empty map; reject every other array.
    if (Array.isArray(selected)) {
        if (selected.length !== 0) return null;
        selected = {};
    }
    if (!selected || typeof selected !== 'object') return null;
    const requested = new Map<number, number>();
    for (const [attributeId, optionId] of Object.entries(selected)) {
        if (!validId(attributeId) || !validId(optionId)) return null;
        const attribute = product.attributes.find((candidate) => candidate.id === Number(attributeId));
        if (!attribute || requested.has(attribute.id)) return null;
        requested.set(attribute.id, Number(optionId));
    }

    const normalized: Record<string, number> = {};
    for (const attribute of product.attributes) {
        const optionId = requested.get(attribute.id);
        const option = optionId === undefined
            ? (missingRequired === 'first' && attribute.required ? attribute.options[0] : undefined)
            : attribute.options.find((candidate) => candidate.id === optionId);
        if (optionId !== undefined && !option) return null;
        if (attribute.required && !option) return null;
        if (option) normalized[attribute.id] = option.id;
    }
    return normalized;
}

export function normalizePresetOptions(product: Product, entry: PackageIncludedItem): Record<string, number> | null {
    return normalizeOptionSelection(product, entry.options ?? {}, 'first');
}
