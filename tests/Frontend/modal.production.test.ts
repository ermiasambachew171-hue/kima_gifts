// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, defineComponent, h, nextTick, ref, type App as VueApp, type Ref } from 'vue';
import AppModal from '../../resources/js/Components/UI/AppModal.vue';

let app: VueApp | undefined;
let open: Ref<boolean>;

beforeEach(() => {
    document.body.innerHTML = '<button id="trigger" type="button">Open dialog</button><div id="app"></div>';
    document.body.style.overflow = 'clip';
    open = ref(false);
    app = createApp(defineComponent({
        setup() {
            return () => h(AppModal, {
                open: open.value,
                title: 'Accessible test dialog',
                onClose: () => { open.value = false; },
            }, { default: () => [
                h('button', { id: 'first-action', type: 'button' }, 'First action'),
                h('button', { id: 'last-action', type: 'button' }, 'Last action'),
            ] });
        },
    }));
    app.mount('#app');
});

afterEach(() => {
    app?.unmount();
    app = undefined;
    document.body.innerHTML = '';
    document.body.style.overflow = '';
    vi.restoreAllMocks();
});

async function settle(): Promise<void> {
    await nextTick();
    await Promise.resolve();
    await nextTick();
}

describe('shared modal keyboard accessibility', () => {
    it('contains focus, closes with Escape, restores trigger focus, and unlocks scrolling', async () => {
        const trigger = document.querySelector<HTMLButtonElement>('#trigger')!;
        trigger.focus();
        open.value = true;
        await settle();

        const close = document.querySelector<HTMLButtonElement>('button[aria-label="Close"]')!;
        const first = document.querySelector<HTMLButtonElement>('#first-action')!;
        const last = document.querySelector<HTMLButtonElement>('#last-action')!;
        expect(document.activeElement).toBe(close);
        expect(document.body.style.overflow).toBe('hidden');

        last.focus();
        last.dispatchEvent(new KeyboardEvent('keydown', { key: 'Tab', bubbles: true, cancelable: true }));
        expect(document.activeElement).toBe(close);

        close.focus();
        close.dispatchEvent(new KeyboardEvent('keydown', { key: 'Tab', shiftKey: true, bubbles: true, cancelable: true }));
        expect(document.activeElement).toBe(last);

        first.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }));
        await settle();
        expect(open.value).toBe(false);
        expect(document.activeElement).toBe(trigger);
        expect(document.body.style.overflow).toBe('clip');
    });
});
