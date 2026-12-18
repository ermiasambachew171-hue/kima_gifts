import { previewMode } from '@/Lib/environment';
import { sharedPageProps } from '@/Lib/page';
import { demoAddons, demoArtists, demoCategories, demoMoments, demoPackages, demoProducts } from '@/Data/demo';
import type { Addon, Artist, Category, Moment, Product, SurprisePackage } from '@/Types';

interface PageProps {
    currency?: 'ETB' | 'USD';
    categories?: Category[];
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
        artistName?: string | null; artistAvatar?: string | null; artistBookingStatus?: string | null; artistService?: string | null; proofMedia: string[];
        history: Array<{ status: string; label: string; note?: string | null; createdAt?: string | null }>;
    };
    errors?: Record<string, string[]>;
    flash?: { success?: string | null; error?: string | null; clear_cart?: boolean };
}

export function pageProps(): PageProps {
    if (previewMode) return {};
    return sharedPageProps as PageProps;
}

export function categories(): Category[] {
    return pageProps().categories ?? demoCategories;
}

export function products(): Product[] {
    return pageProps().products ?? demoProducts;
}

export function findProduct(slug?: string | null): Product | undefined {
    const all = pageProps().product ? [pageProps().product as Product] : products();
    return all.find((product) => product.slug === slug) ?? (pageProps().product as Product | undefined) ?? all[0];
}

export function packages(): SurprisePackage[] {
    return pageProps().packages ?? demoPackages;
}

export function addons(): Addon[] {
    return pageProps().addons ?? demoAddons;
}

export function artists(): Artist[] {
    return pageProps().artists ?? demoArtists;
}

export function findArtist(slug?: string | null): Artist | undefined {
    const all = pageProps().artist ? [pageProps().artist as Artist] : artists();
    return all.find((artist) => artist.slug === slug) ?? (pageProps().artist as Artist | undefined) ?? all[0];
}

export function moments(): Moment[] {
    return pageProps().moments ?? demoMoments;
}
