// @vitest-environment happy-dom
import { afterEach, describe, expect, it } from 'vitest';
import { createApp, defineComponent, h, nextTick, reactive, type App as VueApp } from 'vue';
import { setPageProps, withPageProps } from '../../resources/js/Lib/page';
import { demoProducts } from '../../resources/js/Data/demo';

// The production data helpers are tested separately with preview mode mocked.
// This suite verifies the wrapper's render ordering with the reactive prop bag.
import { sharedPageProps } from '../../resources/js/Lib/page';

let app: VueApp | undefined;
let host: HTMLDivElement;

afterEach(() => {
    app?.unmount();
    app = undefined;
    host?.remove();
    setPageProps({});
});

describe('Inertia page prop synchronization', () => {
    it('reuses a page wrapper so Inertia preserveState does not remount the page', () => {
        const Page = defineComponent(() => () => h('main', 'Catalog'));
        const OtherPage = defineComponent(() => () => h('main', 'Checkout'));

        expect(withPageProps(Page)).toBe(withPageProps(Page));
        expect(withPageProps(Page)).not.toBe(withPageProps(OtherPage));
    });

    it('updates shared props in the parent render before a preserved page reads them', async () => {
        host = document.createElement('div');
        document.body.appendChild(host);
        const current = reactive<Record<string, unknown>>({ marker: 'first' });
        const observed: string[] = [];
        const rendered: string[] = [];
        const Page = defineComponent({
            setup() {
                observed.push(String(sharedPageProps.marker));
                return () => {
                    const marker = String(sharedPageProps.marker);
                    rendered.push(marker);
                    return h('div', marker);
                };
            },
        });
        const Wrapped = withPageProps(Page);
        const Root = defineComponent(() => () => h(Wrapped, current));
        app = createApp(Root);
        app.mount(host);
        await nextTick();

        expect(observed).toEqual(['first']);
        expect(host.textContent).toBe('first');

        current.marker = 'second';
        await nextTick();
        expect(host.textContent).toBe('second');
        expect(rendered).toEqual(['first', 'second']);
        expect(sharedPageProps.marker).toBe('second');
    });

    it('does not leak page props as attrs onto the page root', async () => {
        host = document.createElement('div');
        document.body.appendChild(host);
        const Page = defineComponent(() => () => h('main', 'Catalog'));
        const Wrapped = withPageProps(Page);
        app = createApp(Wrapped, { products: demoProducts, packages: [] });
        app.mount(host);
        await nextTick();

        expect(host.querySelector('main')!.attributes).toHaveLength(0);
    });
});
