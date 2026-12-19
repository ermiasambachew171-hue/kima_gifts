import { defineComponent, h, reactive, type Component, type DefineComponent } from 'vue';
import { pauseTracking, resetTracking } from '@vue/reactivity';

export const sharedPageProps = reactive<Record<string, unknown>>({});

export function setPageProps(props: Record<string, unknown>): void {
    // This function is called by a parent render. Do not let that render track
    // the very prop bag it is replacing, which would cause recursive updates.
    pauseTracking();
    try {
        Object.keys(sharedPageProps).forEach((key) => delete sharedPageProps[key]);
        Object.assign(sharedPageProps, props);
    } finally {
        resetTracking();
    }
}

/**
 * Inertia supplies the current page props as attrs. Synchronize them in the
 * parent render, immediately before the resolved page is created or updated.
 * The later `navigate` event is too late: the new page may already have read
 * the previous page's catalog, package, artist, or tracking props.
 */
const pageWrappers = new WeakMap<Component, DefineComponent>();

export function withPageProps(component: Component): DefineComponent {
    const existing = pageWrappers.get(component);
    if (existing) return existing;

    // Inertia resolves a page again on later visits. Reusing the wrapper is
    // essential: a fresh component type would remount preserveState pages.
    const wrapper: DefineComponent = defineComponent({
        name: 'StorefrontPageProps',
        inheritAttrs: false,
        setup(_, { attrs }) {
            return () => {
                setPageProps(attrs);
                return h(component);
            };
        },
    });
    pageWrappers.set(component, wrapper);

    return wrapper;
}
