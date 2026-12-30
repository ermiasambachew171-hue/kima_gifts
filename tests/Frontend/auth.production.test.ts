// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, nextTick, type App as VueApp } from 'vue';
import { router } from '@inertiajs/vue3';

vi.mock('@/Lib/environment', () => ({
    previewMode: false,
    navigate: vi.fn(),
    currentPath: () => window.location.pathname,
    queryParams: () => new URLSearchParams(window.location.search),
}));
vi.mock('gsap', () => ({ default: { registerPlugin: vi.fn(), context: (callback: () => void) => { callback(); return { revert: vi.fn() }; }, utils: { toArray: () => [] }, from: vi.fn() } }));
vi.mock('gsap/ScrollTrigger', () => ({ ScrollTrigger: {} }));

import Login from '../../resources/js/Pages/Login.vue';
import Register from '../../resources/js/Pages/Register.vue';
import ForgotPassword from '../../resources/js/Pages/ForgotPassword.vue';
import ResetPassword from '../../resources/js/Pages/ResetPassword.vue';
import { setPageProps } from '../../resources/js/Lib/page';
import { setLocale } from '../../resources/js/Stores/useLocale';
import { useShop } from '../../resources/js/Stores/useShop';
import { installCatalog } from './helpers';

const postMock = vi.fn();
let app: VueApp | undefined;
let host: HTMLDivElement;

beforeEach(() => {
    localStorage.clear();
    sessionStorage.clear();
    document.body.innerHTML = '';
    host = document.createElement('div');
    document.body.appendChild(host);
    Object.defineProperty(window, 'matchMedia', { configurable: true, value: vi.fn(() => ({ matches: true, addEventListener: vi.fn(), removeEventListener: vi.fn() })) });
    Object.defineProperty(window, 'scrollTo', { configurable: true, value: vi.fn() });
    setLocale('en');
    installCatalog({}, { auth: { user: null }, flash: {}, errors: {} });
    const shop = useShop();
    shop.clearCart();
    shop.state.cartOpen = false;
    shop.state.searchOpen = false;
    shop.state.menuOpen = false;
    postMock.mockReset();
    vi.spyOn(router, 'post').mockImplementation(postMock);
});

afterEach(() => {
    app?.unmount();
    app = undefined;
    host.remove();
    vi.restoreAllMocks();
    setPageProps({});
    setLocale('en');
});

async function mount(component: unknown, path: string, props: Record<string, unknown> = {}): Promise<void> {
    window.history.pushState({}, '', path);
    app = createApp(component as never, props);
    app.mount(host);
    await nextTick();
}

function input(selector: string, value: string): void {
    const field = host.querySelector<HTMLInputElement>(selector)!;
    field.value = value;
    field.dispatchEvent(new Event('input'));
}

async function submit(selector: string): Promise<void> {
    host.querySelector<HTMLFormElement>(selector)!.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    await nextTick();
}

describe('production customer account pages', () => {
    it('signs in with the safe checkout return path and preserves it on registration', async () => {
        installCatalog({}, {
            auth: { user: null },
            flash: { status: 'Your password has been reset.', warning: 'Welcome email delayed.' },
        });
        await mount(Login, '/login?redirect_to=%2Fcheckout', { redirectTo: '/checkout' });

        expect(host.textContent).toContain('Your password has been reset.');
        expect(host.textContent).toContain('Welcome email delayed.');
        expect(host.querySelector<HTMLAnchorElement>('a[href="/forgot-password"]')).not.toBeNull();
        expect(host.querySelector<HTMLAnchorElement>('a[href="/register?redirect_to=%2Fcheckout"]')).not.toBeNull();
        input('#login-email', 'aster@example.com');
        input('#login-password', 'thoughtful-pass');
        await submit('form');

        expect(postMock).toHaveBeenCalledOnce();
        expect(postMock.mock.calls[0]![0]).toBe('/login');
        expect(postMock.mock.calls[0]![1]).toMatchObject({
            email: 'aster@example.com', password: 'thoughtful-pass', redirect_to: '/checkout',
        });
    });

    it('shows server login errors without losing the entered email', async () => {
        postMock.mockImplementation((_url, _payload, options) => {
            options.onError({ email: 'These credentials do not match our records.' });
            options.onFinish();
        });
        await mount(Login, '/login', { redirectTo: null });
        input('#login-email', 'aster@example.com');
        input('#login-password', 'wrong-pass');
        await submit('form');

        expect(host.textContent).toContain('These credentials do not match our records.');
        expect(host.querySelector<HTMLInputElement>('#login-email')!.value).toBe('aster@example.com');
        expect(host.querySelector<HTMLButtonElement>('button[type="submit"], form button')!.disabled).toBe(false);
    });

    it('registers without a verification barrier and preserves the checkout return path', async () => {
        await mount(Register, '/register?redirect_to=%2Fcheckout', { redirectTo: '/checkout' });

        expect(host.textContent).toContain('No email verification is required');
        expect(host.querySelector<HTMLAnchorElement>('a[href="/login?redirect_to=%2Fcheckout"]')).not.toBeNull();
        input('#register-name', 'Aster Bekele');
        input('#register-email', 'aster@example.com');
        input('#register-password', 'thoughtful-pass');
        input('#register-confirm', 'thoughtful-pass');
        await submit('form');

        expect(postMock).toHaveBeenCalledOnce();
        expect(postMock.mock.calls[0]![0]).toBe('/register');
        expect(postMock.mock.calls[0]![1]).toMatchObject({
            name: 'Aster Bekele', email: 'aster@example.com', country: 'Ethiopia',
            password: 'thoughtful-pass', password_confirmation: 'thoughtful-pass', redirect_to: '/checkout',
        });
    });

    it('does not submit mismatched registration passwords', async () => {
        await mount(Register, '/register', { redirectTo: null });
        input('#register-name', 'Aster Bekele');
        input('#register-email', 'aster@example.com');
        input('#register-password', 'thoughtful-pass');
        input('#register-confirm', 'different-pass');
        await submit('form');

        expect(postMock).not.toHaveBeenCalled();
        expect(host.textContent).toContain('Passwords do not match.');
    });

    it('requests a reset link and submits the emailed token with the new password', async () => {
        installCatalog({}, { flash: { status: 'If the email matches an account, a reset link has been sent.' } });
        await mount(ForgotPassword, '/forgot-password');
        expect(host.textContent).toContain('If the email matches an account, a reset link has been sent.');
        input('#forgot-email', 'aster@example.com');
        await submit('form');
        expect(postMock).toHaveBeenCalledOnce();
        expect(postMock.mock.calls[0]![0]).toBe('/forgot-password');
        expect(postMock.mock.calls[0]![1]).toEqual({ email: 'aster@example.com' });

        app?.unmount();
        host.innerHTML = '';
        postMock.mockReset();
        await mount(ResetPassword, '/reset-password/secure-token?email=aster%40example.com', {
            token: 'secure-token', email: 'aster@example.com',
        });
        expect(host.querySelector<HTMLInputElement>('#reset-email')!.value).toBe('aster@example.com');
        input('#reset-password', 'new-thoughtful-pass');
        input('#reset-confirm', 'new-thoughtful-pass');
        await submit('form');

        expect(postMock).toHaveBeenCalledOnce();
        expect(postMock.mock.calls[0]![0]).toBe('/reset-password');
        expect(postMock.mock.calls[0]![1]).toEqual({
            token: 'secure-token', email: 'aster@example.com',
            password: 'new-thoughtful-pass', password_confirmation: 'new-thoughtful-pass',
        });
    });
});
