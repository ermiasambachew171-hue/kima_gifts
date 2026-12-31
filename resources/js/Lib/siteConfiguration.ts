import { pageProps } from '@/Lib/data';
import type { SiteConfiguration, SiteHeroSlide, SiteSocialLink } from '@/Types';

export const defaultSiteConfiguration: SiteConfiguration = {
    appTitle: 'Kima Gifts',
    appSlogan: 'Thoughtful gifts. Unforgettable moments.',
    appSubtitle: 'Gifts & Surprises',
    appIcon: null,
    adminTitle: 'Kima Gifts · Operations',
    contact: {
        address: 'Bole, Addis Ababa\nEthiopia',
        email: 'hello@kimagifts.com',
        phone: '+251 911 234 567',
        workingHours: 'Mon–Sat, 8:00–18:00 EAT',
    },
    socialLinks: [
        { platform: 'instagram', label: 'Instagram', url: 'https://instagram.com' },
        { platform: 'facebook', label: 'Facebook', url: 'https://facebook.com' },
        { platform: 'tiktok', label: 'TikTok', url: 'https://tiktok.com' },
    ],
    heroSlides: [],
};

export function safeSiteLink(value: unknown, allowRelative = true): string | null {
    if (typeof value !== 'string' || !value.trim() || /[\r\n\0]/.test(value)) return null;
    const link = value.trim();
    if (allowRelative && /^\/(?!\/)/.test(link)) return link;
    try {
        const url = new URL(link);
        return ['http:', 'https:'].includes(url.protocol) ? url.toString() : null;
    } catch {
        return null;
    }
}

function safeImage(value: unknown): string | null {
    if (typeof value !== 'string' || !value.trim() || /[\r\n\0]/.test(value)) return null;
    const image = value.trim();
    if (/^\/(?!\/)/.test(image)) return image;
    return safeSiteLink(image, false);
}

function socialLink(value: SiteSocialLink): SiteSocialLink | null {
    const url = safeSiteLink(value.url, false);
    const platform = typeof value.platform === 'string' ? value.platform.toLowerCase() : 'website';
    if (!url || !/^[a-z0-9_-]+$/.test(platform) || value.isActive === false) return null;
    return {
        platform,
        label: value.label || platform.replace(/[_-]/g, ' ').replace(/\b\w/g, (letter) => letter.toUpperCase()),
        url,
    };
}

function heroSlide(value: SiteHeroSlide): SiteHeroSlide | null {
    const image = safeImage(value.image);
    const title = typeof value.title === 'string' ? value.title.trim() : '';
    if (!image || !title || value.isActive === false) return null;
    return {
        image,
        title,
        description: typeof value.description === 'string' ? value.description : '',
        buttonText: typeof value.buttonText === 'string' ? value.buttonText : '',
        buttonLink: safeSiteLink(value.buttonLink),
        secondaryButtonText: typeof value.secondaryButtonText === 'string' ? value.secondaryButtonText : '',
        secondaryButtonLink: safeSiteLink(value.secondaryButtonLink),
    };
}

/** Resolve server configuration without ever replacing it with demo catalog data. */
export function siteConfiguration(): SiteConfiguration {
    const input = pageProps().siteConfiguration;
    const defaults = defaultSiteConfiguration;
    const socialLinks = Array.isArray(input?.socialLinks)
        ? input.socialLinks.map(socialLink).filter((link): link is SiteSocialLink => link !== null)
        : defaults.socialLinks.map((link) => ({ ...link }));
    const heroSlides = Array.isArray(input?.heroSlides)
        ? input.heroSlides.map(heroSlide).filter((slide): slide is SiteHeroSlide => slide !== null)
        : [];

    return {
        appTitle: input?.appTitle?.trim() || defaults.appTitle,
        appSlogan: input?.appSlogan?.trim() || defaults.appSlogan,
        appSubtitle: input?.appSubtitle?.trim() || defaults.appSubtitle,
        appIcon: safeImage(input?.appIcon) ?? defaults.appIcon,
        adminTitle: input?.adminTitle?.trim() || `${input?.appTitle?.trim() || defaults.appTitle} · Operations`,
        contact: {
            address: input?.contact?.address ?? defaults.contact.address,
            email: input?.contact?.email ?? defaults.contact.email,
            phone: input?.contact?.phone ?? defaults.contact.phone,
            workingHours: input?.contact?.workingHours ?? defaults.contact.workingHours,
        },
        socialLinks,
        heroSlides,
    };
}

export function phoneHref(phone: string): string | null {
    const normalized = phone.replace(/[^+\d]/g, '');
    return normalized.replace(/\D/g, '').length >= 7 ? `tel:${normalized}` : null;
}
