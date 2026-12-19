import { previewMode } from '@/Lib/environment';
import { sharedPageProps } from '@/Lib/page';
import { demoAddons, demoArtists, demoCategories, demoMoments, demoOccasions, demoPackages, demoProducts } from '@/Data/demo';
import type { Addon, Artist, Category, Moment, Occasion, Product, ProofMedia, SurprisePackage } from '@/Types';

interface PageProps {
    currency?: 'ETB' | 'USD';
    auth?: { user?: { id: number; name: string; email: string; phone?: string | null; country?: string | null } | null };
    paymentMode?: 'chapa' | 'demo';
    demoOrder?: {
        id: number; orderNumber: string; paymentStatus: string; statusLabel: string; currency: 'ETB' | 'USD';
        subtotal: number; packageFee: number; artistFee: number; addonsFee: number; deliveryFee: number; total: number;
        items: Array<{ name: string; quantity: number; total: number; options: string[] }>;
        package?: { name: string; total: number } | null;
        addons: Array<{ name: string; total: number }>;
        artist?: { name: string; service?: string | null; total: number } | null;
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
    dashboardOrders?: Array<{ number: string; date: string; recipient: string; package: string; status: string; stage: number; total: number; currency: 'ETB' | 'USD'; image: string }>;
    recipients?: Array<{ id: number; name: string; phone: string; city: string; subCity?: string; relation?: string; landmark?: string | null; address?: string | null }>;
    trackingOrder?: {
        orderNumber: string; status: string; statusLabel: string; paymentStatus: string; currency: 'ETB' | 'USD'; total: number;
        recipientName: string; deliveryCity: string; subCity: string; address?: string | null; landmark?: string | null;
        deliveryDate: string; deliveryTimeWindow: string; giftMessage?: string | null; package?: string | null;
        artistName?: string | null; artistAvatar?: string | null; artistBookingStatus?: string | null; artistService?: string | null; proofMedia: ProofMedia[];
        paymentMode?: 'chapa' | 'demo' | 'manual';
        history: Array<{ status: string; label: string; note?: string | null; createdAt?: string | null }>;
    };
    errors?: Record<string, string[]>;
    flash?: { success?: string | null; error?: string | null; clear_cart?: boolean };
}

export function pageProps(): PageProps {
    if (previewMode) return {};
    return sharedPageProps as PageProps;
}

// Demo records are isolated to the explicit Vite preview. A missing Laravel
// prop must never silently substitute sample products, prices, or testimonials.
export function categories(): Category[] {
    return previewMode ? demoCategories : pageProps().categories ?? [];
}

export function occasionCollections(): Occasion[] {
    return previewMode ? demoOccasions : pageProps().occasions ?? [];
}

export function currentOccasion(): Occasion | undefined {
    if (!previewMode) return pageProps().occasion;
    const slug = window.location.pathname.split('/').filter(Boolean).pop();
    return demoOccasions.find((occasion) => occasion.slug === slug);
}

export function products(): Product[] {
    return previewMode ? demoProducts : pageProps().products ?? [];
}

export function findProduct(slug?: string | null): Product | undefined {
    const all = pageProps().product && !previewMode ? [pageProps().product as Product] : products();
    return all.find((product) => product.slug === slug)
        ?? (!previewMode ? pageProps().product : undefined)
        ?? (previewMode ? all[0] : undefined);
}

export function packages(): SurprisePackage[] {
    return previewMode ? demoPackages : pageProps().packages ?? [];
}

export function addons(): Addon[] {
    return previewMode ? demoAddons : pageProps().addons ?? [];
}

export function artists(): Artist[] {
    return previewMode ? demoArtists : pageProps().artists ?? [];
}

export function findArtist(slug?: string | null): Artist | undefined {
    const all = pageProps().artist && !previewMode ? [pageProps().artist as Artist] : artists();
    return all.find((artist) => artist.slug === slug)
        ?? (!previewMode ? pageProps().artist : undefined)
        ?? (previewMode ? all[0] : undefined);
}

export function moments(): Moment[] {
    return previewMode ? demoMoments : pageProps().moments ?? [];
}
