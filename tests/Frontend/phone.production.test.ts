// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { createApp, defineComponent, h, nextTick, ref, type App as VueApp, type Ref } from 'vue';
import PhoneField from '../../resources/js/Components/UI/PhoneField.vue';

let app: VueApp | undefined;
let model: Ref<string>;
let validity: Ref<boolean | null>;
let required: Ref<boolean>;

beforeEach(() => {
    document.body.innerHTML = '<div id="app"></div>';
    model = ref('');
    validity = ref(null);
    required = ref(true);
    app = createApp(defineComponent({
        setup() {
            return () => h(PhoneField, {
                id: 'phone',
                modelValue: model.value,
                defaultCountry: 'ET',
                required: required.value,
                'onUpdate:modelValue': (value: string) => { model.value = value; },
                onValidity: (value: boolean) => { validity.value = value; },
            });
        },
    }));
    app.mount('#app');
});

afterEach(() => {
    app?.unmount();
    app = undefined;
    document.body.innerHTML = '';
});

async function enter(value: string): Promise<void> {
    const input = document.querySelector<HTMLInputElement>('#phone')!;
    input.value = value;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    await nextTick();
    await Promise.resolve();
    await nextTick();
}

describe('international phone field', () => {
    it('uses actual model metadata for national, pasted international, and invalid numbers', async () => {
        expect(validity.value).toBe(false);
        await enter('911000000');
        expect(validity.value).toBe(true);
        document.querySelector<HTMLInputElement>('#phone')!.dispatchEvent(new FocusEvent('blur'));
        await nextTick();
        expect(model.value).toBe('+251911000000');

        await enter('+251 91 100 0000');
        expect(model.value).toContain('+251');
        expect(validity.value).toBe(true);

        await enter('123');
        expect(validity.value).toBe(false);
    });

    it('keeps an optional blank phone blank and valid without an automatic dial-code value', async () => {
        required.value = false;
        await nextTick();
        expect(model.value).toBe('');
        expect(validity.value).toBe(true);
    });
});
