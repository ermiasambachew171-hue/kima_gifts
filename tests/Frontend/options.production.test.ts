import { describe, expect, it } from 'vitest';
import { demoGeneralPackages, demoOccasions, demoProducts } from '../../resources/js/Data/demo';
import { normalizeOptionSelection, normalizePresetOptions } from '../../resources/js/Lib/options';

describe('canonical option normalization', () => {
    it('rejects duplicate normalized attributes instead of silently overwriting them', () => {
        const rose = demoProducts[0]!;
        const duplicate = { '+101': 1012, 101: 1011, 102: 1021 };
        expect(normalizeOptionSelection(rose, duplicate, 'reject')).toBeNull();
        expect(normalizePresetOptions(rose, {
            id: 1, productId: rose.id, quantity: 1, options: duplicate,
        })).toBeNull();
    });

    it('accepts Laravel empty option maps without accepting malformed arrays', () => {
        const product = { ...demoProducts[0]!, attributes: [] };
        expect(normalizePresetOptions(product, {
            id: 1, productId: product.id, quantity: 1, options: [],
        })).toEqual({});
        expect(normalizeOptionSelection(product, [], 'reject')).toEqual({});
        expect(normalizeOptionSelection(product, [{ unexpected: true }], 'reject')).toBeNull();
    });

    it('provides a complete assigned bundle and eligible extras for every general preview occasion', () => {
        for (const occasion of demoOccasions) {
            expect(occasion.packageIds).toHaveLength(1);
            expect(occasion.packageCount).toBe(1);
            const bundle = demoGeneralPackages.find((item) => item.id === occasion.packageIds![0]);
            expect(bundle?.type).toBe('gift_bundle');
            expect(bundle?.includedItems).toHaveLength(2);
            for (const entry of bundle!.includedItems!) {
                const product = demoProducts.find((item) => item.id === entry.productId);
                expect(product, `${occasion.slug} preset product`).toBeDefined();
                expect(normalizePresetOptions(product!, entry), `${occasion.slug} preset options`).not.toBeNull();
            }
            const included = new Set(bundle!.includedItems!.map((item) => item.productId));
            expect(occasion.productIds!.some((id) => !included.has(id)), `${occasion.slug} extras`).toBe(true);
        }
    });

    it('keeps customer required options explicit while allowing complete administrator fallbacks', () => {
        const rose = demoProducts[0]!;
        expect(normalizeOptionSelection(rose, {}, 'reject')).toBeNull();
        expect(normalizeOptionSelection(rose, { 101: 1012, 102: 1022 }, 'reject'))
            .toEqual({ 101: 1012, 102: 1022 });
        expect(normalizePresetOptions(rose, {
            id: 1, productId: rose.id, quantity: 1, options: {},
        })).toEqual({ 101: 1011, 102: 1021 });
    });
});
