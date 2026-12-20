// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, defineComponent, h, nextTick, type App as VueApp } from 'vue';
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { parse as parseSfc } from '@vue/compiler-sfc';
import { baseParse, NodeTypes, type TemplateChildNode } from '@vue/compiler-dom';
import SiteHeader from '../../resources/js/Components/Layout/SiteHeader.vue';
import SiteFooter from '../../resources/js/Components/Layout/SiteFooter.vue';
import CountryFlag from '../../resources/js/Components/UI/CountryFlag.vue';
import GoldenIcon, { type GoldenIconName } from '../../resources/js/Components/UI/GoldenIcon.vue';
import IconLabel from '../../resources/js/Components/UI/IconLabel.vue';
import RatingStars from '../../resources/js/Components/UI/RatingStars.vue';
import { t } from '../../resources/js/Lib/i18n';
import { locale, setLocale } from '../../resources/js/Stores/useLocale';
import { useShop } from '../../resources/js/Stores/useShop';

vi.mock('gsap', () => ({ default: { registerPlugin: vi.fn(), context: (callback: () => void) => { callback(); return { revert: vi.fn() }; }, utils: { toArray: () => [] }, from: vi.fn() } }));
vi.mock('gsap/ScrollTrigger', () => ({ ScrollTrigger: {} }));

let app: VueApp | undefined;
let host: HTMLDivElement;

beforeEach(() => {
    setLocale('en');
    localStorage.clear();
    sessionStorage.clear();
    document.body.innerHTML = '';
    host = document.createElement('div');
    document.body.appendChild(host);
    Object.defineProperty(window, 'matchMedia', { configurable: true, value: vi.fn(() => ({ matches: true, addEventListener: vi.fn(), removeEventListener: vi.fn() })) });
    const shop = useShop();
    shop.clearCart();
    shop.state.cartOpen = false;
    shop.state.searchOpen = false;
    shop.state.menuOpen = false;
});

afterEach(() => {
    setLocale('en');
    app?.unmount();
    app = undefined;
    host.remove();
});

async function mount(component: unknown, props: Record<string, unknown> = {}): Promise<void> {
    app = createApp(component as never, props);
    app.mount(host);
    await nextTick();
}

function vueFiles(directory: string): string[] {
    return readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
        const path = join(directory, entry.name);
        return entry.isDirectory() ? vueFiles(path) : entry.name.endsWith('.vue') ? [path] : [];
    });
}

function expectFlagSource(image: Element | null, country: string): void {
    const source = image?.getAttribute('src') ?? '';
    if (source.startsWith('data:image/svg+xml')) {
        expect(decodeURIComponent(source)).toContain(`id='flag-icons-${country}'`);
    } else {
        expect(source).toMatch(new RegExp(`${country}\\.svg(?:$|\\?)`));
    }
}

describe('library icon integration', () => {
    it('contains no hand-written inline SVG templates', () => {
        const root = join(process.cwd(), 'resources/js');
        const inlineSvgFiles = vueFiles(root).filter((path) => readFileSync(path, 'utf8').includes('<svg'));
        expect(inlineSvgFiles).toEqual([]);
    });

    it('contains no raw Unicode icon text in templates, including hidden states', () => {
        const root = join(process.cwd(), 'resources/js');
        const symbolPattern = /[✓★♥◇♡−↗←→▶🌍🇪🇹]/u;
        const findings: string[] = [];
        const visit = (node: TemplateChildNode, path: string): void => {
            if (node.type === NodeTypes.TEXT && symbolPattern.test(node.content)) findings.push(`${path}: ${node.content.trim()}`);
            if (node.type === NodeTypes.INTERPOLATION && symbolPattern.test(node.content.loc.source)) findings.push(`${path}: ${node.content.loc.source}`);
            if (node.type === NodeTypes.ELEMENT) node.children.forEach((child) => visit(child, path));
        };
        for (const path of vueFiles(root)) {
            const { descriptor, errors } = parseSfc(readFileSync(path, 'utf8'), { filename: path });
            expect(errors).toEqual([]);
            if (descriptor.template) baseParse(descriptor.template.content).children.forEach((node) => visit(node, path));
        }
        expect(findings).toEqual([]);
    });

    it('groups adjacent currency and language controls with flag assets and working switches', async () => {
        await mount(SiteHeader);
        const group = host.querySelector('[role="group"][aria-label="Currency and language"]')!;
        const currency = group.querySelector<HTMLButtonElement>('[data-currency-switch]')!;
        const language = group.querySelector<HTMLButtonElement>('[data-locale-switch]')!;
        expect(currency.parentElement).toBe(language.parentElement);
        expect(currency.textContent).toContain('ETB');
        expect(language.textContent).toContain('EN');
        expect(currency.querySelector('svg')).not.toBeNull();
        expect(language.querySelector('svg')).not.toBeNull();
        expectFlagSource(currency.querySelector('img'), 'et');
        expectFlagSource(language.querySelector('img'), 'gb');

        currency.click();
        await nextTick();
        expect(useShop().state.currency).toBe('USD');
        expect(currency.textContent).toContain('USD');
        expectFlagSource(currency.querySelector('img'), 'us');

        language.click();
        await nextTick();
        expect(locale.value).toBe('am');
        expect(language.textContent).toContain('አማ');
        expectFlagSource(language.querySelector('img'), 'et');
        expect(useShop().state.currency).toBe('USD');
    });

    it.each([['et', 'et'], ['gb', 'gb'], ['us', 'us']] as const)('renders the %s flag as a decorative library asset', async (country, file) => {
        await mount(CountryFlag, { country });
        const image = host.querySelector('img')!;
        expectFlagSource(image, file);
        expect(image.getAttribute('alt')).toBe('');
        expect(image.getAttribute('aria-hidden')).toBe('true');
    });

    it('uses brand SVG icons instead of social text placeholders', async () => {
        await mount(SiteFooter);
        for (const network of ['Instagram', 'Facebook', 'TikTok']) {
            const link = host.querySelector(`a[aria-label="${network}"]`)!;
            expect(link.querySelector('svg')).not.toBeNull();
            expect(link.textContent?.trim()).toBe('');
        }
    });

    it.each(['crown', 'star', 'flower', 'wine', 'ring', 'butterfly', 'gift'] as GoldenIconName[])('renders the decorative %s icon from Phosphor', async (name) => {
        await mount(GoldenIcon, { name });
        expect(host.querySelector('svg.golden-icon')).not.toBeNull();
        expect(host.querySelector('svg')?.getAttribute('aria-hidden')).toBe('true');
    });

    it('renders five accessible library stars with the rated stars filled', async () => {
        await mount(RatingStars, { rating: 4 });
        expect(host.querySelectorAll('svg')).toHaveLength(5);
        expect(host.querySelectorAll('svg[fill="currentColor"]')).toHaveLength(4);
        expect(host.textContent).not.toContain('★');
        expect(host.querySelector('[role="img"]')?.getAttribute('aria-label')).toBe('4 out of 5 stars');
    });

    it('replaces emoji in localized buyer labels with flag and globe library icons', async () => {
        const Root = defineComponent(() => () => h('div', [
            h(IconLabel, { text: t('🇪🇹 Buying in Ethiopia'), icon: 'flag-et' }),
            h(IconLabel, { text: t('🌍 Buying from abroad'), icon: 'globe' }),
        ]));
        await mount(Root);
        expect(host.querySelector('img')).not.toBeNull();
        expect(host.querySelector('svg')).not.toBeNull();
        expect(host.textContent).toContain('Buying in Ethiopia');
        expect(host.textContent).toContain('Buying from abroad');
        expect(host.textContent).not.toMatch(/[🇪🇹🌍]/u);

        setLocale('am');
        await nextTick();
        expect(host.textContent).not.toMatch(/[🇪🇹🌍]/u);
        expect(host.textContent).toContain(t('🇪🇹 Buying in Ethiopia').replace(/^🇪🇹\s*/u, ''));
    });

    it('keeps translated CTA text while rendering arrows and plus signs as icons', async () => {
        const Root = defineComponent(() => () => h('div', [
            h(IconLabel, { text: t('Continue to Checkout →'), icon: 'arrow-right' }),
            h(IconLabel, { text: t('+ Add'), icon: 'plus' }),
            h(IconLabel, { text: t('← Back'), icon: 'arrow-left' }),
        ]));
        await mount(Root);
        expect(host.textContent).toContain('Continue to Checkout');
        expect(host.textContent).toContain('Add');
        expect(host.textContent).toContain('Back');
        expect(host.textContent).not.toMatch(/[→←+]/);
        expect(host.querySelectorAll('svg')).toHaveLength(3);

        setLocale('am');
        await nextTick();
        expect(host.textContent).toContain(t('Continue to Checkout'));
        expect(host.textContent).toContain(t('+ Add').replace(/^\+\s*/u, ''));
        expect(host.textContent).not.toMatch(/[→←+]/);
    });
});
