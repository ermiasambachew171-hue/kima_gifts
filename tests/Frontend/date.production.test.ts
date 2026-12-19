// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, defineComponent, h, nextTick, ref, type App as VueApp, type Ref } from 'vue';
import AppDatePicker from '../../resources/js/Components/UI/AppDatePicker.vue';

let app: VueApp | undefined;
let model: Ref<string | null>;

beforeEach(() => {
    vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });
    document.body.innerHTML = '<div id="app"></div>';
    model = ref(null);
    app = createApp(defineComponent({
        setup() {
            return () => h(AppDatePicker, {
                id: 'delivery-date',
                modelValue: model.value,
                minDate: '2026-12-19',
                'onUpdate:modelValue': (value: string) => { model.value = value; },
            });
        },
    }));
    app.mount('#app');
});

afterEach(() => {
    app?.unmount();
    app = undefined;
    document.body.innerHTML = '';
    vi.unstubAllGlobals();
});

describe('date picker text input', () => {
    it('accepts digits with the v14 uppercase mask and emits an ISO date', async () => {
        const input = document.querySelector<HTMLInputElement>('#delivery-date')!;
        input.value = '20270115';
        input.dispatchEvent(new Event('input', { bubbles: true }));
        await nextTick();
        expect(input.value).toBe('2027-01-15');

        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        await nextTick();
        await Promise.resolve();
        await nextTick();
        expect(model.value).toBe('2027-01-15');
        expect(input.value).toBe('Jan 15, 2027');
        expect(input.value).not.toContain('00:00');
    });
});
