// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, nextTick, type App as VueApp, type Component } from 'vue';

vi.mock('@/Lib/environment', () => ({
    previewMode: false,
    navigate: vi.fn(),
    currentPath: () => window.location.pathname,
    queryParams: () => new URLSearchParams(window.location.search),
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const actual = await importOriginal<typeof import('@inertiajs/vue3')>();
    const { defineComponent, h } = await import('vue');
    return {
        ...actual,
        Link: defineComponent({
            inheritAttrs: false,
            props: { href: { type: String, required: true } },
            setup(props, { attrs, slots }) {
                return () => h('a', { ...attrs, href: props.href, 'data-inertia-link': 'true' }, slots.default?.());
            },
        }),
    };
});
vi.mock('@/Components/Layout/StoreLayout.vue', async () => {
    const { defineComponent, h } = await import('vue');
    return { default: defineComponent((_, { slots }) => () => h('main', slots.default?.())) };
});

import SiteFooter from '../../resources/js/Components/Layout/SiteFooter.vue';
import SiteHeader from '../../resources/js/Components/Layout/SiteHeader.vue';
import Home from '../../resources/js/Pages/Home.vue';
import Contact from '../../resources/js/Pages/Contact.vue';
import AppLink from '../../resources/js/Components/UI/AppLink.vue';
import { setPageProps } from '../../resources/js/Lib/page';
import { safeSiteLink, siteConfiguration } from '../../resources/js/Lib/siteConfiguration';
import { setLocale } from '../../resources/js/Stores/useLocale';

const configuration = {
    appTitle: 'Kima Custom',
    appSlogan: 'A custom thoughtful slogan',
    appSubtitle: 'Custom gifts & surprises',
    appIcon: '/images/custom-icon.png',
    adminTitle: 'Kima Custom Operations',
    contact: {
        address: 'Bole Road\nAddis Ababa',
        email: 'care@example.com',
        phone: '+251 911 111 222',
        workingHours: 'Mon–Fri, 09:00–17:00 EAT',
    },
    socialLinks: [{ platform: 'instagram', label: 'Instagram', url: 'https://instagram.com/kimacustom' }],
    heroSlides: [
        {
            image: '/images/slide-one.jpg', title: 'First custom slide', description: 'First custom description',
            buttonText: 'Shop the collection', buttonLink: '/gifts',
            secondaryButtonText: 'Plan a surprise', secondaryButtonLink: '/#occasions',
        },
        {
            image: '/images/slide-two.jpg', title: 'Second custom slide', description: 'Second custom description',
            buttonText: 'Explore gifts', buttonLink: '/products',
        },
    ],
};

let app: VueApp | undefined;
let host: HTMLDivElement;

beforeEach(() => {
    localStorage.clear();
    sessionStorage.clear();
    document.body.innerHTML = '';
    host = document.createElement('div');
    document.body.appendChild(host);
    setLocale('en');
    setPageProps({ siteConfiguration: configuration, auth: { user: null }, flash: {}, errors: {} });
    Object.defineProperty(window, 'matchMedia', { configurable: true, value: vi.fn(() => ({ matches: false, addEventListener: vi.fn(), removeEventListener: vi.fn() })) });
});

afterEach(() => {
    app?.unmount();
    app = undefined;
    host.remove();
    setPageProps({});
    setLocale('en');
    vi.restoreAllMocks();
});

async function mount(component: Component, props: Record<string, unknown> = {}): Promise<void> {
    app?.unmount();
    host.innerHTML = '';
    app = createApp(component, props);
    app.mount(host);
    await nextTick();
}

describe('production site configuration', () => {
    it('renders configured brand, social, and contact values in the shared layout', async () => {
        await mount(SiteHeader);
        expect(host.textContent).toContain('Kima Custom');
        expect(host.textContent).toContain('Custom gifts & surprises');
        expect(host.textContent).toContain('A custom thoughtful slogan');
        expect(host.querySelector<HTMLImageElement>('img[src="/images/custom-icon.png"]')).not.toBeNull();

        await mount(SiteFooter);
        expect(host.textContent).toContain('care@example.com');
        expect(host.textContent).toContain('+251 911 111 222');
        expect(host.textContent).toContain('Mon–Fri, 09:00–17:00 EAT');
        expect(host.querySelector<HTMLAnchorElement>('a[aria-label="Instagram"]')?.href).toBe('https://instagram.com/kimacustom');
        expect(host.textContent).not.toContain('hello@kimagifts.com');

        await mount(Contact);
        expect(host.textContent).toContain('care@example.com');
        expect(host.textContent).toContain('Bole Road');
        expect(host.querySelector<HTMLAnchorElement>('a[href="mailto:care@example.com"]')).not.toBeNull();
    });

    it('switches between configured hero slides and uses their dynamic CTAs', async () => {
        await mount(Home);
        expect(host.textContent).toContain('First custom slide');
        expect(host.textContent).toContain('First custom description');
        expect(host.querySelector<HTMLImageElement>('img[src="/images/slide-one.jpg"]')).not.toBeNull();
        expect(host.querySelector('video')).toBeNull();
        expect(host.querySelector<HTMLAnchorElement>('a[href="/gifts"]')?.textContent).toContain('Shop the collection');

        const secondSlide = [...host.querySelectorAll<HTMLButtonElement>('button')]
            .find((button) => button.getAttribute('aria-label')?.startsWith('Show slide 2:'))!;
        secondSlide.click();
        await nextTick();

        expect(host.textContent).toContain('Second custom slide');
        expect(host.textContent).toContain('Second custom description');
        expect(host.querySelector<HTMLImageElement>('img[src="/images/slide-two.jpg"]')).not.toBeNull();
        expect(host.querySelector<HTMLAnchorElement>('a[href="/products"]')?.textContent).toContain('Explore gifts');
        expect(secondSlide.getAttribute('aria-pressed')).toBe('true');
    });

    it('uses a native anchor for external links and keeps Inertia for internal links', async () => {
        await mount(AppLink, { href: 'https://example.com/gifts' });
        expect(host.querySelector('a')?.getAttribute('href')).toBe('https://example.com/gifts');
        expect(host.querySelector('a')?.hasAttribute('data-inertia-link')).toBe(false);

        await mount(AppLink, { href: '/gifts' });
        expect(host.querySelector('a')?.getAttribute('href')).toBe('/gifts');
        expect(host.querySelector('a')?.getAttribute('data-inertia-link')).toBe('true');
    });

    it('retains the existing occasion hero when the configured slide list is empty', async () => {
        setPageProps({
            siteConfiguration: { ...configuration, heroSlides: [] },
            occasions: [{
                id: 'birthday', name: 'Birthday', slug: 'birthday', title: 'Birthday',
                description: 'Birthday gifts', image: '/images/birthday.jpg', video: null,
                featured: true, sortOrder: 1, isActive: true,
            }],
        });
        await mount(Home);

        expect(host.textContent).toContain('Send Love.');
        expect(host.textContent).toContain('Create Memories.');
        expect(host.textContent).toContain('Featured right now');
        expect(host.querySelector('video')).not.toBeNull();
        expect(host.querySelector('img[src="/images/birthday.jpg"]')).not.toBeNull();
    });

    it('normalizes configuration and rejects unsafe links at render time', () => {
        setPageProps({ siteConfiguration: {
            ...configuration,
            socialLinks: [{ platform: 'instagram', label: 'Instagram', url: 'javascript:alert(1)' }],
            heroSlides: [{ image: 'javascript:alert(1)', title: 'Unsafe slide', buttonLink: 'javascript:alert(1)' }],
        } });
        const resolved = siteConfiguration();
        expect(resolved.socialLinks).toEqual([]);
        expect(resolved.heroSlides).toEqual([]);
        expect(safeSiteLink('/gifts')).toBe('/gifts');
        expect(safeSiteLink('https://example.com/gifts')).toBe('https://example.com/gifts');
        expect(safeSiteLink('javascript:alert(1)')).toBeNull();
        expect(safeSiteLink('//attacker.example')).toBeNull();
    });
});
