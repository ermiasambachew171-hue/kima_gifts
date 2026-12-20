import { previewMode } from '@/Lib/environment';
import { t } from '@/Lib/i18n';
import { sharedPageProps } from '@/Lib/page';
import { locale } from '@/Stores/useLocale';
import { demoAddons, demoArtists, demoCategories, demoMoments, demoOccasions, demoPackages, demoProducts } from '@/Data/demo';
import {
    demoAddonTranslations, demoArtistTranslations, demoCategoryTranslations, demoMomentTranslations,
    demoOccasionTranslations, demoPackageTranslations, demoProductTranslations,
} from '@/Data/demoTranslations';
import type {
    Addon, Artist, Category, ContentTranslation, Locale, Moment, Occasion, Product, ProofMedia,
    SurprisePackage, TranslatableContent,
} from '@/Types';

interface PageProps {
    locale?: Locale;
    currency?: 'ETB' | 'USD';
    auth?: { user?: { id: number; name: string; email: string; phone?: string | null; country?: string | null } | null };
    paymentMode?: 'chapa' | 'demo';
    demoOrder?: {
        id: number; orderNumber: string; paymentStatus: string; statusLabel: string; currency: 'ETB' | 'USD';
        subtotal: number; packageFee: number; artistFee: number; addonsFee: number; deliveryFee: number; total: number;
        items: Array<{
            name: string; quantity: number; total: number; options: string[];
            translations?: { am?: { name?: string; options?: Record<string, string> } };
        }>;
        package?: { name: string; total: number; translations?: { am?: { name?: string } } } | null;
        addons: Array<{ name: string; total: number; translations?: { am?: { name?: string } } }>;
        artist?: {
            name: string; service?: string | null; total: number;
            translations?: { am?: { name?: string; service?: string } };
        } | null;
    };
    categories?: Category[];
    occasions?: Occasion[];
    occasion?: Occasion;
    products?: Product[];
    product?: Product;
    packages?: SurprisePackage[];
    addons?: Addon[];
    artists?: Artist[];
    artist?: Artist;
    moments?: Moment[];
    customer?: { name: string; email: string; phone?: string | null; country?: string | null };
    dashboardOrders?: Array<{
        number: string; date: string; recipient: string; package: string; status: string; statusKey?: string;
        stage: number; total: number; currency: 'ETB' | 'USD'; image: string;
        translations?: { am?: { package?: string } };
    }>;
    recipients?: Array<{ id: number; name: string; phone: string; city: string; subCity?: string; relation?: string; landmark?: string | null; address?: string | null }>;
    trackingOrder?: {
        orderNumber: string; status: string; statusLabel: string; paymentStatus: string; currency: 'ETB' | 'USD'; total: number;
        recipientName: string; deliveryCity: string; subCity: string; address?: string | null; landmark?: string | null;
        deliveryDate: string; deliveryTimeWindow: string; giftMessage?: string | null; package?: string | null;
        artistName?: string | null; artistAvatar?: string | null; artistBookingStatus?: string | null; artistService?: string | null; proofMedia: ProofMedia[];
        paymentMode?: 'chapa' | 'demo' | 'manual';
        history: Array<{ status: string; label: string; note?: string | null; createdAt?: string | null }>;
        translations?: { am?: { package?: string; artistName?: string; artistService?: string } };
    };
    errors?: Record<string, string[]>;
    flash?: { success?: string | null; error?: string | null; clear_cart?: boolean };
}

type TranslatableRecord = TranslatableContent & { id: number };
type TranslationMap = Record<string, unknown>;

export function pageProps(): PageProps {
    if (previewMode) return {};
    return sharedPageProps as PageProps;
}

function isMap(value: unknown): value is TranslationMap {
    return !!value && typeof value === 'object' && !Array.isArray(value);
}

function translationText(value: unknown): value is string {
    return typeof value === 'string' && value.trim().length > 0;
}

function localizedRecord<T extends TranslatableRecord>(record: T, previewTranslation?: ContentTranslation): T {
    if (locale.value === 'en') return record;
    const am = record.translations?.am ?? previewTranslation;
    if (!am) return record;

    const copy = { ...record } as TranslationMap;
    for (const [key, translated] of Object.entries(am)) {
        // Canonical list values remain unchanged. Display helpers translate them
        // only at render time so booking and filtering never receive Amharic keys.
        if (key === 'attributes' || key === 'services' || key === 'occasions' || !(key in copy)) continue;
        const current = copy[key];
        if (translationText(translated) && (typeof current === 'string' || current === null || current === undefined)) {
            copy[key] = translated;
        }
    }

    const translatedAttributes = am.attributes;
    if (isMap(translatedAttributes) && Array.isArray(copy.attributes)) {
        copy.attributes = copy.attributes.map((value) => {
            if (!isMap(value)) return value;
            const attribute = { ...value };
            const translatedAttribute = translatedAttributes[String(value.id)];
            if (!isMap(translatedAttribute)) return attribute;
            if (translationText(translatedAttribute.name) && typeof attribute.name === 'string') attribute.name = translatedAttribute.name;
            const translatedOptions = translatedAttribute.options;
            if (isMap(translatedOptions) && Array.isArray(attribute.options)) {
                attribute.options = attribute.options.map((optionValue) => {
                    if (!isMap(optionValue)) return optionValue;
                    const option = { ...optionValue };
                    const optionTranslation = translatedOptions[String(optionValue.id)];
                    if (isMap(optionTranslation) && translationText(optionTranslation.label) && typeof option.label === 'string') {
                        option.label = optionTranslation.label;
                    }
                    return option;
                });
            }
            return attribute;
        });
    }

    return copy as T;
}

function localizedRecords<T extends TranslatableRecord>(records: T[], previewTranslations: Record<number, ContentTranslation>): T[] {
    return records.map((record) => localizedRecord(record, previewMode ? previewTranslations[record.id] : undefined));
}

function listLabel(record: TranslatableRecord, field: string, value: string, previewTranslation?: ContentTranslation): string {
    if (locale.value === 'en') return value;
    const am = record.translations?.am ?? previewTranslation;
    const labels = am?.[field];
    if (isMap(labels) && translationText(labels[value])) return labels[value];
    return value;
}

export function artistServiceLabel(artist: Artist, service: string): string {
    return listLabel(artist, 'services', service, previewMode ? demoArtistTranslations[artist.id] : undefined);
}

export function artistServiceOptions(artist: Artist): Array<{ label: string; value: string }> {
    return artist.services.map((service) => ({ label: artistServiceLabel(artist, service), value: service }));
}

export function packageServiceLabel(item: SurprisePackage, service: string): string {
    return listLabel(item, 'includedServices', service, previewMode ? demoPackageTranslations[item.id] : undefined);
}

export function productOccasionLabel(product: Product, occasion: string): string {
    return listLabel(product, 'occasions', occasion, previewMode ? demoProductTranslations[product.id] : undefined);
}

export function occasionLabel(occasion: string): string {
    if (locale.value === 'am') {
        const product = products().find((item) => item.occasions.includes(occasion));
        if (product) return productOccasionLabel(product, occasion);
    }
    return t(occasion);
}

export function productSearchText(product: Product): string {
    const localizedOccasions = product.occasions.map((occasion) => productOccasionLabel(product, occasion)).join(' ');
    return `${product.name} ${product.category} ${product.occasions.join(' ')} ${localizedOccasions}`;
}

// Demo records are isolated to the explicit Vite preview. A missing Laravel
// prop must never silently substitute sample products, prices, or testimonials.
export function categories(): Category[] {
    return localizedRecords(previewMode ? demoCategories : pageProps().categories ?? [], demoCategoryTranslations);
}

export function occasionCollections(): Occasion[] {
    return localizedRecords(previewMode ? demoOccasions : pageProps().occasions ?? [], demoOccasionTranslations);
}

export function currentOccasion(): Occasion | undefined {
    if (!previewMode) {
        const occasion = pageProps().occasion;
        return occasion ? localizedRecord(occasion) : undefined;
    }
    const slug = window.location.pathname.split('/').filter(Boolean).pop();
    return localizedRecords(demoOccasions, demoOccasionTranslations).find((occasion) => occasion.slug === slug);
}

export function products(): Product[] {
    return localizedRecords(previewMode ? demoProducts : pageProps().products ?? [], demoProductTranslations);
}

/** Return the unlocalized server/demo record for canonical cart and payload data. */
export function canonicalProduct(product: Product): Product {
    const props = pageProps();
    const records = previewMode
        ? demoProducts
        : [...(props.products ?? []), ...(props.product ? [props.product] : [])];
    const canonical = records.find((item) => item.id === product.id);
    // Inventory belongs to the runtime product, not its translated display
    // copy. Keep stock overrides (including stock checks in progress) intact.
    return canonical ? { ...canonical, stock: product.stock } : product;
}

/** Localize a persisted cart line at render time without mutating its source. */
export function localizedProduct(product: Product): Product {
    const canonical = canonicalProduct(product);
    return localizedRecord(canonical, previewMode ? demoProductTranslations[canonical.id] : undefined);
}

export function canonicalOccasionName(occasion: Occasion): string {
    const props = pageProps();
    const records = previewMode
        ? demoOccasions
        : [...(props.occasions ?? []), ...(props.occasion ? [props.occasion] : [])];
    return records.find((item) => item.id === occasion.id || item.slug === occasion.slug)?.name ?? occasion.name;
}

export function findProduct(slug?: string | null): Product | undefined {
    const raw = !previewMode ? pageProps().product : undefined;
    const current = raw ? localizedRecord(raw) : undefined;
    const all = current ? [current] : products();
    return all.find((product) => product.slug === slug) ?? current ?? (previewMode ? all[0] : undefined);
}

export function packages(): SurprisePackage[] {
    return localizedRecords(previewMode ? demoPackages : pageProps().packages ?? [], demoPackageTranslations);
}

export function addons(): Addon[] {
    return localizedRecords(previewMode ? demoAddons : pageProps().addons ?? [], demoAddonTranslations);
}

export function canonicalAddon(addon: Addon): Addon {
    const records = previewMode ? demoAddons : pageProps().addons ?? [];
    return records.find((item) => item.id === addon.id) ?? addon;
}

export function artists(): Artist[] {
    return localizedRecords(previewMode ? demoArtists : pageProps().artists ?? [], demoArtistTranslations);
}

export function findArtist(slug?: string | null): Artist | undefined {
    const raw = !previewMode ? pageProps().artist : undefined;
    const current = raw ? localizedRecord(raw) : undefined;
    const all = current ? [current] : artists();
    return all.find((artist) => artist.slug === slug) ?? current ?? (previewMode ? all[0] : undefined);
}

export function moments(): Moment[] {
    return localizedRecords(previewMode ? demoMoments : pageProps().moments ?? [], demoMomentTranslations);
}

export function canonicalMoment(moment: Moment): Moment {
    const records = previewMode ? demoMoments : pageProps().moments ?? [];
    return records.find((item) => item.id === moment.id) ?? moment;
}
