export type Currency = 'ETB' | 'USD';
export type SurpriseTier = 'standard' | 'vip' | 'vvip';

export interface Category {
    id: number;
    name: string;
    slug: string;
    description?: string;
    image: string;
}

export interface Occasion {
    id: number;
    name: string;
    slug: string;
    description: string;
    image?: string | null;
    featured: boolean;
    sortOrder: number;
    packageCount: number;
    startingPriceEtb?: number | null;
    startingPriceUsd?: number | null;
    productIds?: number[];
    packageIds?: number[];
    addonIds?: number[];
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

export interface Product {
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

export interface SurprisePackage {
    id: number;
    slug: string;
    name: string;
    tier: SurpriseTier;
    tagline: string;
    description: string;
    priceEtb: number;
    priceUsd: number;
    includedServices: string[];
    requiresArtist: boolean;
    popular: boolean;
}

export interface Addon {
    id: number;
    name: string;
    description: string;
    priceEtb: number;
    priceUsd: number;
    applicableTiers: SurpriseTier[];
}

export interface Artist {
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
    available: boolean;
    featured: boolean;
    unavailableDates?: string[];
}

export interface CartItem {
    key: string;
    product: Product;
    quantity: number;
    selectedOptions: Record<string, number>;
}

export interface CartQuoteItem {
    product_id: number;
    quantity: number;
    options: Record<string, number>;
}

export interface CartConfig {
    packageSlug: string | null;
    occasionSlug: string | null;
    addonIds: number[];
    artistId: number | null;
    artistService: string | null;
    deliveryDate: string | null;
}

export interface Moment {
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
    artistFee: number;
    addonsFee: number;
    deliveryFee: number;
    total: number;
}
