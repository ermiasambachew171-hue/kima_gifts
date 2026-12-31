export interface SiteContact {
    address: string;
    email: string;
    phone: string;
    workingHours: string;
}

export interface SiteSocialLink {
    platform: string;
    label: string;
    url: string;
    isActive?: boolean;
}

export interface SiteHeroSlide {
    image: string;
    title: string;
    description?: string;
    buttonText?: string;
    buttonLink?: string | null;
    secondaryButtonText?: string;
    secondaryButtonLink?: string | null;
    isActive?: boolean;
}

export interface SiteConfiguration {
    appTitle: string;
    appSlogan: string;
    appSubtitle: string;
    appIcon: string | null;
    adminTitle: string;
    contact: SiteContact;
    socialLinks: SiteSocialLink[];
    heroSlides: SiteHeroSlide[];
}

export type SiteConfigurationInput = Partial<Omit<SiteConfiguration, 'contact'>> & {
    contact?: Partial<SiteContact>;
};

export type Currency = 'ETB' | 'USD';
export type SurpriseTier = 'standard' | 'vip' | 'vvip';

export type Locale = 'en' | 'am';
export type ContentTranslation = Record<string, unknown>;

export interface TranslatableContent {
    translations?: { am?: ContentTranslation };
}

export interface Category extends TranslatableContent {
    id: number;
    name: string;
    slug: string;
    description?: string;
    image: string;
}

export interface Occasion extends TranslatableContent {
    id: number;
    name: string;
    slug: string;
    description: string;
    image?: string | null;
    video?: string | null;
    featured: boolean;
    sortOrder: number;
    packageCount: number;
    startingPriceEtb?: number | null;
    startingPriceUsd?: number | null;
    productIds?: number[];
    packageIds?: number[];
    artistIds?: number[];
}

export interface ProductAttributeOption {
    id: number;
    label: string;
    extraPriceEtb: number;
    extraPriceUsd: number;
}

export interface ProductAttribute {
    id: number;
    name: string;
    required: boolean;
    options: ProductAttributeOption[];
}

export interface Product extends TranslatableContent {
    id: number;
    slug: string;
    name: string;
    sku?: string;
    category: string;
    categorySlug: string;
    shortDescription: string;
    description: string;
    priceEtb: number;
    priceUsd: number;
    compareAtEtb?: number | null;
    compareAtUsd?: number | null;
    image: string;
    gallery: string[];
    rating: number;
    reviews: number;
    stock: number;
    featured: boolean;
    occasions: string[];
    attributes: ProductAttribute[];
}

export interface PackageIncludedItem {
    id: number;
    productId: number;
    quantity: number;
    /** Laravel encodes an empty options map as [] in JSON. */
    options: Record<string, number> | [];
}

export interface ArtistServiceSummary {
    id: number;
    name: string;
    reference?: string;
}

export interface ArtistServiceOffer {
    id: number;
    serviceId: number;
    name: string;
    reference?: string;
    priceEtb: number;
    priceUsd: number;
}

export interface SurprisePackage extends TranslatableContent {
    id: number;
    slug: string;
    name: string;
    type: 'gift_bundle' | 'service_tier';
    /** Null for independent gift bundles; required for global service tiers. */
    tier: SurpriseTier | null;
    tagline: string;
    description: string;
    priceEtb: number;
    priceUsd: number;
    deliveryFeeEtb: number;
    deliveryFeeUsd: number;
    defaultArtistService?: ArtistServiceSummary | null;
    occasionServices: string[];
    includedItems?: PackageIncludedItem[];
    popular: boolean;
}

export interface Artist extends TranslatableContent {
    id: number;
    slug: string;
    name: string;
    stageName?: string | null;
    role: 'musician' | 'actor' | 'comedian' | 'influencer';
    bio: string;
    avatar: string;
    previewVideoUrl?: string | null;
    feeEtb: number;
    feeUsd: number;
    services: string[];
    serviceOffers: ArtistServiceOffer[];
    available: boolean;
    featured: boolean;
    unavailableDates?: string[];
}

export interface CartItem {
    key: string;
    product: Product;
    quantity: number;
    selectedOptions: Record<string, number>;
    /** Present only on server-owned lines rebuilt from the selected bundle. */
    packageItemId?: number;
    packageSlug?: string;
    locked?: boolean;
}

export interface CartQuoteItem {
    product_id: number;
    quantity: number;
    options: Record<string, number>;
}

export interface CartConfig {
    checkoutMode: 'occasion_bundle' | null;
    packageSlug: string | null;
    servicePackageSlug: string | null;
    occasionSlug: string | null;
    artistId: number | null;
    /** Stable catalog ID; artistService remains a readable legacy/name snapshot. */
    artistServiceId: number | null;
    artistService: string | null;
    deliveryDate: string | null;
}

export interface Moment extends TranslatableContent {
    id: number;
    title: string;
    customerName: string;
    customerLocation: string;
    recipientCity: string;
    tier: SurpriseTier;
    artistName?: string | null;
    quote: string;
    rating: number;
    mediaType: 'photo' | 'video';
    media: string;
    videoUrl?: string | null;
    featured: boolean;
}

export interface ProofMedia {
    url: string;
    type: 'image' | 'video';
}

export interface CartTotals {
    currency: Currency;
    subtotal: number;
    packageFee: number;
    serviceFee: number;
    artistFee: number;
    deliveryFee: number;
    bundleDeliveryFee: number;
    serviceDeliveryFee: number;
    total: number;
}
