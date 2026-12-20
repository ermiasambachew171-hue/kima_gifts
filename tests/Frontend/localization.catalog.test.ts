// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { format } from 'date-fns';
import {
    addons, artistServiceLabel, artists, categories, moments, occasionCollections, packages, products,
} from '../../resources/js/Lib/data';
import { formatDisplayDate, t } from '../../resources/js/Lib/i18n';
import { amharicDateLocale, canonicalDateInput } from '../../resources/js/Lib/dateLocale';
import { serverMessage } from '../../resources/js/Lib/serverMessages';
import { setLocale } from '../../resources/js/Stores/useLocale';
import { legalDocuments } from '../../resources/js/Data/legal';
import {
    demoAddons, demoArtists, demoCategories, demoMoments, demoOccasions, demoPackages, demoProducts,
} from '../../resources/js/Data/demo';

const ethiopic = /[\u1200-\u137f]/;

beforeEach(() => {
    localStorage.clear();
    sessionStorage.clear();
    setLocale('am');
});

afterEach(() => setLocale('en'));

describe('storefront translation catalog coverage', () => {
    it('translates every legal title and section without translating the email address', () => {
        for (const document of Object.values(legalDocuments)) {
            const values = [document.title, ...document.sections.flatMap((section) => [section.title, section.body])];
            for (const value of values) {
                expect(t(value), value.slice(0, 80)).not.toBe(value);
                expect(t(value)).toMatch(ethiopic);
            }
            expect(formatDisplayDate(document.updated)).toMatch(ethiopic);
        }
        expect(t('You may request access, correction, export, or deletion of your personal information by contacting hello@kimagifts.com with the subject “Privacy request.” Some transaction records may be retained where required for accounting, fraud prevention, or law.')).toContain('hello@kimagifts.com');
    });

    it('provides Amharic demo display content while preserving canonical catalog data', () => {
        const localizedProducts = products();
        const localizedPackages = packages();
        const localizedArtists = artists();
        const localizedMoments = moments();

        expect(categories().map((item) => item.name)).toEqual(demoCategories.map(() => expect.stringMatching(ethiopic)));
        expect(occasionCollections().map((item) => item.name)).toEqual(demoOccasions.map(() => expect.stringMatching(ethiopic)));
        expect(localizedProducts.map((item) => item.name)).toEqual(demoProducts.map(() => expect.stringMatching(ethiopic)));
        expect(localizedPackages.map((item) => item.name)).toEqual(demoPackages.map(() => expect.stringMatching(ethiopic)));
        expect(addons().map((item) => item.name)).toEqual(demoAddons.map(() => expect.stringMatching(ethiopic)));
        expect(localizedArtists.map((item) => item.name)).toEqual(demoArtists.map(() => expect.stringMatching(ethiopic)));
        expect(localizedMoments.map((item) => item.title)).toEqual(demoMoments.map(() => expect.stringMatching(ethiopic)));

        expect(localizedProducts.map((item) => item.slug)).toEqual(demoProducts.map((item) => item.slug));
        expect(localizedProducts.map((item) => item.occasions)).toEqual(demoProducts.map((item) => item.occasions));
        expect(localizedProducts.flatMap((item) => item.attributes).map((item) => item.id)).toEqual(demoProducts.flatMap((item) => item.attributes).map((item) => item.id));
        expect(localizedProducts.flatMap((item) => item.attributes).flatMap((item) => item.options).map((item) => item.id)).toEqual(demoProducts.flatMap((item) => item.attributes).flatMap((item) => item.options).map((item) => item.id));
        expect(localizedPackages.map((item) => item.includedServices)).toEqual(demoPackages.map((item) => item.includedServices));
        expect(localizedArtists.map((item) => item.services)).toEqual(demoArtists.map((item) => item.services));

        for (const product of localizedProducts) {
            for (const attribute of product.attributes) {
                expect(attribute.name).toMatch(ethiopic);
                for (const option of attribute.options) expect(option.label).toMatch(ethiopic);
            }
        }
        for (const artist of localizedArtists) {
            expect(t(artist.role)).toMatch(ethiopic);
            for (const service of artist.services) expect(artistServiceLabel(artist, service)).toMatch(ethiopic);
        }
    });

    it('translates known server templates and preserves unknown message fallbacks', () => {
        const product = products()[0]!;
        const attribute = product.attributes[0]!;
        const addon = addons()[0]!;
        expect(serverMessage('Only 2 units are available across all configurations of Red Rose Gift Box.')).toBe(t(
            'Only {stock} units are available across all configurations of {product}.',
            { stock: 2, product: product.name },
        ));
        expect(serverMessage('Choose Flower Count for Red Rose Gift Box.')).toBe(t(
            'Choose {attribute} for {product}.', { attribute: attribute.name, product: product.name },
        ));
        expect(serverMessage('Invalid Flower Count option for Red Rose Gift Box.')).toBe(t(
            'Invalid {attribute} option for {product}.', { attribute: attribute.name, product: product.name },
        ));
        expect(serverMessage('Handwritten Greeting Card is not part of the selected occasion collection.')).toBe(t(
            '{addon} is not part of the selected occasion collection.', { addon: addon.name },
        ));
        expect(serverMessage('Handwritten Greeting Card does not apply to this package.')).toBe(t(
            '{addon} does not apply to this package.', { addon: addon.name },
        ));

        const unknownProduct = 'Only 2 units are available across all configurations of Customer Entered Gift.';
        const unknownAddon = 'Customer Entered Addon does not apply to this package.';
        expect(serverMessage(unknownProduct)).toBe(unknownProduct);
        expect(serverMessage(unknownAddon)).toBe(unknownAddon);
        expect(serverMessage('Unrecognized server response')).toBe('Unrecognized server response');

        setLocale('en');
        expect(serverMessage('Choose Flower Count for Red Rose Gift Box.')).toBe('Choose Flower Count for Red Rose Gift Box.');
        setLocale('am');
        expect(serverMessage('Choose Flower Count for Red Rose Gift Box.')).toContain(attribute.name);
    });

    it('localizes calendar labels without changing canonical date input', () => {
        const date = new Date(2026, 11, 18);
        expect(canonicalDateInput(date)).toBe('2026-12-18');
        expect(format(date, 'MMMM', { locale: amharicDateLocale })).toBe('ታኅሣሥ');
        expect(format(date, 'EEE', { locale: amharicDateLocale })).toMatch(ethiopic);
        expect(format(date, 'MMMM do, yyyy', { locale: amharicDateLocale })).not.toMatch(/\d(?:st|nd|rd|th)/);
        expect(format(date, 'yyyy-MM-dd', { locale: amharicDateLocale })).toBe('2026-12-18');
    });

    it('falls back safely for unknown content and untranslated optional fields', () => {
        expect(t('Customer entered text that is not in the catalog')).toBe('Customer entered text that is not in the catalog');
        expect(t('') ).toBe('');
        expect(formatDisplayDate('not-a-date')).toBe('not-a-date');
    });
});
