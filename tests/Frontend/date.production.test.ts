// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, defineComponent, h, nextTick, ref, type App as VueApp, type Ref } from 'vue';
import AppDatePicker from '../../resources/js/Components/UI/AppDatePicker.vue';
import { setLocale } from '../../resources/js/Stores/useLocale';
import { storeDateInput, tomorrowStoreDateInput } from '../../resources/js/Lib/dateLocale';

let app: VueApp | undefined;
let model: Ref<string | null>;

beforeEach(() => {
    setLocale('en');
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
    setLocale('en');
    app?.unmount();
    app = undefined;
    document.body.innerHTML = '';
    vi.unstubAllGlobals();
});

describe('store delivery-date boundary', () => {
    it('uses the Addis Ababa calendar when UTC is still on the previous day', () => {
        const instant = new Date('2026-12-18T22:30:00Z'); // 01:30 on December 19 in Addis Ababa.
        expect(storeDateInput(instant)).toBe('2026-12-19');
        expect(tomorrowStoreDateInput(instant)).toBe('2026-12-20');

        const earlier = new Date('2026-12-18T20:30:00Z'); // 23:30 on December 18 in Addis Ababa.
        expect(storeDateInput(earlier)).toBe('2026-12-18');
        expect(tomorrowStoreDateInput(earlier)).toBe('2026-12-19');
    });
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

    it('reparses an existing ISO value when the locale changes', async () => {
        model.value = '2027-01-15';
        await nextTick();
        await Promise.resolve();
        await nextTick();
        const input = document.querySelector<HTMLInputElement>('#delivery-date')!;
        expect(input.value).toBe('Jan 15, 2027');

        setLocale('am');
        await nextTick();
        await Promise.resolve();
        await nextTick();
        expect(model.value).toBe('2027-01-15');
        expect(document.querySelector<HTMLInputElement>('#delivery-date')!.value).toBe('15 ጥር፣ 2027');

        setLocale('en');
        await nextTick();
        await Promise.resolve();
        await nextTick();
        expect(model.value).toBe('2027-01-15');
        expect(document.querySelector<HTMLInputElement>('#delivery-date')!.value).toBe('Jan 15, 2027');
    });

    it('keeps ISO model values with Amharic display labels and no English ordinal', async () => {
        setLocale('am');
        await nextTick();
        const input = document.querySelector<HTMLInputElement>('#delivery-date')!;
        input.value = '20270115';
        input.dispatchEvent(new Event('input', { bubbles: true }));
        await nextTick();
        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        await nextTick();
        await Promise.resolve();
        await nextTick();

        expect(model.value).toBe('2027-01-15');
        expect(input.value).toBe('15 ጥር፣ 2027');
        expect(input.value).not.toMatch(/Jan|st|nd|rd|th|00:00/);
    });
});
