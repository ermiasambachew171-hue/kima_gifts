import '../css/app.css';
import '@fontsource/plus-jakarta-sans/400.css';
import '@fontsource/plus-jakarta-sans/500.css';
import '@fontsource/plus-jakarta-sans/600.css';
import '@fontsource/plus-jakarta-sans/700.css';
import '@fontsource/playfair-display/500.css';
import '@fontsource/playfair-display/600.css';
import '@fontsource/playfair-display/700.css';
import '@fontsource/playfair-display/600-italic.css';
import { createApp, h, type DefineComponent } from 'vue';
import { createInertiaApp, router } from '@inertiajs/vue3';
import { setPageProps } from '@/Lib/page';

const pages = import.meta.glob<DefineComponent>('./Pages/**/*.vue');

createInertiaApp({
    title: (title) => title ? `${title} · Kima Gifts` : 'Kima Gifts — Send Love. Create Memories.',
    resolve: async (name) => {
        const loadPage = pages[`./Pages/${name}.vue`];
        if (!loadPage) throw new Error(`Page not found: ${name}`);
        return loadPage();
    },
    setup({ el, App, props, plugin }) {
        setPageProps(props.initialPage.props as Record<string, unknown>);
        router.on('navigate', (event) => {
            setPageProps(event.detail.page.props as Record<string, unknown>);
        });
        createApp({ render: () => h(App, props) }).use(plugin).mount(el);
    },
    progress: { color: '#d4af37', showSpinner: false },
});
