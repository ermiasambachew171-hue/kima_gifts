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
vi.mock('@/Components/Layout/StoreLayout.vue', async () => {
    const { defineComponent, h } = await import('vue');
    return { default: defineComponent((_, { slots }) => () => h('main', slots.default?.())) };
});

import Dashboard from '../../resources/js/Pages/Dashboard.vue';
import { setPageProps } from '../../resources/js/Lib/page';
import { setLocale } from '../../resources/js/Stores/useLocale';

const postMock = vi.fn();
const putMock = vi.fn();
let app: VueApp | undefined;
let host: HTMLDivElement;

beforeEach(() => {
    localStorage.clear();
    sessionStorage.clear();
    document.body.innerHTML = '';
    host = document.createElement('div');
    document.body.appendChild(host);
    setLocale('en');
    setPageProps({
        auth: { user: { id: 1, name: 'Aster Bekele', email: 'aster@example.com' } },
        customer: { name: 'Aster Bekele', email: 'aster@example.com', phone: '', country: 'Ethiopia' },
        dashboardOrders: [], recipients: [], flash: {}, errors: {},
    });
    postMock.mockReset();
    putMock.mockReset();
    vi.spyOn(router, 'post').mockImplementation(postMock);
    vi.spyOn(router, 'put').mockImplementation(putMock);
});

afterEach(() => {
    app?.unmount();
    app = undefined;
    host.remove();
    vi.restoreAllMocks();
    setPageProps({});
    setLocale('en');
});

async function mountDashboard(): Promise<void> {
    window.history.pushState({}, '', '/dashboard');
    app = createApp(Dashboard);
    app.mount(host);
    await nextTick();
    const profileTab = [...host.querySelectorAll<HTMLButtonElement>('button')]
        .find((button) => button.textContent?.includes('Profile & Settings'))!;
    profileTab.click();
    await nextTick();
}

function input(selector: string, value: string): void {
    const field = host.querySelector<HTMLInputElement>(selector)!;
    field.value = value;
    field.dispatchEvent(new Event('input'));
}

describe('production dashboard account security', () => {
    it('submits logout through the authenticated endpoint', async () => {
        await mountDashboard();

        host.querySelector<HTMLButtonElement>('#logout-button')!.click();
        await nextTick();

        expect(postMock).toHaveBeenCalledOnce();
        expect(postMock.mock.calls[0]![0]).toBe('/logout');
        expect(postMock.mock.calls[0]![1]).toEqual({});
    });

    it('submits logout from the profile and settings tab', async () => {
        await mountDashboard();
        const button = host.querySelector<HTMLButtonElement>('#profile-logout-button')!;
        expect(button).not.toBeNull();
        expect(button.getAttribute('aria-describedby')).toBe('profile-logout-description');

        button.click();
        await nextTick();

        expect(postMock).toHaveBeenCalledOnce();
        expect(postMock.mock.calls[0]![0]).toBe('/logout');
        expect(postMock.mock.calls[0]![1]).toEqual({});
    });

    it('submits a confirmed password change and clears the form on success', async () => {
        putMock.mockImplementation((_url, _payload, options) => {
            options.onSuccess({});
            options.onFinish({});
        });
        await mountDashboard();
        input('#current-password', 'old-password');
        input('#new-password', 'new-thoughtful-pass');
        input('#confirm-new-password', 'new-thoughtful-pass');

        host.querySelector<HTMLFormElement>('form[data-password-form]')!
            .dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
        await nextTick();

        expect(putMock).toHaveBeenCalledOnce();
        expect(putMock.mock.calls[0]![0]).toBe('/dashboard/password');
        expect(putMock.mock.calls[0]![1]).toEqual({
            current_password: 'old-password',
            password: 'new-thoughtful-pass',
            password_confirmation: 'new-thoughtful-pass',
        });
        expect(host.querySelector<HTMLInputElement>('#current-password')!.value).toBe('');
        expect(host.textContent).toContain('Password updated. Other devices have been signed out.');
    });

    it('does not submit mismatched new passwords', async () => {
        await mountDashboard();
        input('#current-password', 'old-password');
        input('#new-password', 'new-thoughtful-pass');
        input('#confirm-new-password', 'different-pass');

        host.querySelector<HTMLFormElement>('form[data-password-form]')!
            .dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
        await nextTick();

        expect(putMock).not.toHaveBeenCalled();
        expect(host.textContent).toContain('Passwords do not match.');
    });
});
