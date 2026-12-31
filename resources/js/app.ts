import '../css/app.css';
import '@fontsource/plus-jakarta-sans/400.css';
import '@fontsource/plus-jakarta-sans/500.css';
import '@fontsource/plus-jakarta-sans/600.css';
import '@fontsource/plus-jakarta-sans/700.css';
import '@fontsource/playfair-display/500.css';
import '@fontsource/playfair-display/600.css';
import '@fontsource/playfair-display/700.css';
import '@fontsource/playfair-display/600-italic.css';
import '@fontsource/noto-sans-ethiopic/400.css';
import '@fontsource/noto-sans-ethiopic/500.css';
import '@fontsource/noto-sans-ethiopic/600.css';
import '@fontsource/noto-sans-ethiopic/700.css';
import { createApp, h, type DefineComponent } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { setPageProps, withPageProps } from '@/Lib/page';
import { initializeLocale } from '@/Stores/useLocale';
import { pageProps } from '@/Lib/data';

const pages = import.meta.glob<{ default: DefineComponent }>('./Pages/**/*.vue');

createInertiaApp({
    title: (title) => {
        const configuration = pageProps().siteConfiguration;
        const appTitle = configuration?.appTitle || 'Kima Gifts';
        const slogan = configuration?.appSlogan || 'Send Love. Create Memories.';
        return title ? `${title} · ${appTitle}` : `${appTitle} — ${slogan}`;
    },
    resolve: async (name) => {
        const loadPage = pages[`./Pages/${name}.vue`];
        if (!loadPage) throw new Error(`Page not found: ${name}`);
        const page = await loadPage();

        return withPageProps(page.default);
    },
    setup({ el, App, props, plugin }) {
        setPageProps(props.initialPage.props as Record<string, unknown>);
        initializeLocale();
        createApp({ render: () => h(App, props) }).use(plugin).mount(el);
    },
    progress: { color: '#d4af37', showSpinner: false },
});
