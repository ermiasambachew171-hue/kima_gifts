// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { router } from '@inertiajs/vue3';

vi.mock('@/Lib/environment', () => ({
    previewMode: false,
    navigate: vi.fn(),
    currentPath: () => window.location.pathname,
    queryParams: () => new URLSearchParams(window.location.search),
}));

import { postProtected } from '../../resources/js/Lib/recaptcha';
import { setPageProps } from '../../resources/js/Lib/page';

const postMock = vi.fn();
const executeMock = vi.fn();

async function flush(): Promise<void> {
    for (let turn = 0; turn < 10; turn++) await Promise.resolve();
}

beforeEach(() => {
    postMock.mockReset();
    executeMock.mockReset();
    executeMock.mockImplementation((_siteKey: string, { action }: { action: string }) => Promise.resolve(`token-${action}`));
    window.grecaptcha = {
        ready: (callback: () => void) => callback(),
        execute: executeMock,
    };
    setPageProps({ recaptcha: { siteKey: 'public-site-key' } });
    vi.spyOn(router, 'post').mockImplementation(postMock);
});

afterEach(() => {
    delete window.grecaptcha;
    document.querySelectorAll('script[data-kima-recaptcha]').forEach((script) => script.remove());
    setPageProps({});
    vi.restoreAllMocks();
    vi.useRealTimers();
});

describe('reCAPTCHA v3 protected posts', () => {
    it('obtains a fresh action-bound token before posting it with the form', async () => {
        postProtected('checkout', '/checkout', { checkout_key: 'checkout-123', total: 2500 });
        await flush();

        expect(executeMock).toHaveBeenCalledWith('public-site-key', { action: 'checkout' });
        expect(postMock).toHaveBeenCalledOnce();
        expect(postMock.mock.calls[0]![0]).toBe('/checkout');
        expect(postMock.mock.calls[0]![1]).toEqual({
            checkout_key: 'checkout-123', total: 2500, recaptcha_token: 'token-checkout',
        });
    });

    it('uses the specific account action instead of accepting a checkout token', async () => {
        postProtected('login', '/login', { email: 'buyer@example.com', password: 'secret' });
        await flush();

        expect(executeMock).toHaveBeenCalledWith('public-site-key', { action: 'login' });
        expect(postMock.mock.calls[0]![1]).toMatchObject({ recaptcha_token: 'token-login' });
    });

    it('loads the v3 browser API with only the public site key when needed', async () => {
        delete window.grecaptcha;
        let script: HTMLScriptElement | null = null;
        vi.spyOn(document.head, 'appendChild').mockImplementation((node) => {
            if (node instanceof HTMLScriptElement && node.dataset.kimaRecaptcha) script = node;
            return node;
        });

        postProtected('contact', '/contact', { email: 'buyer@example.com' });
        expect(script).not.toBeNull();
        expect(script!.src).toBe('https://www.google.com/recaptcha/api.js?render=public-site-key');
        expect(script!.src).not.toContain('private');
        window.grecaptcha = {
            ready: (callback: () => void) => callback(),
            execute: executeMock,
        };
        script!.dispatchEvent(new Event('load'));
        await flush();

        expect(executeMock).toHaveBeenCalledWith('public-site-key', { action: 'contact' });
        expect(postMock.mock.calls[0]![1]).toMatchObject({ recaptcha_token: 'token-contact' });
    });

    it('posts synchronously without Google when reCAPTCHA is not configured', () => {
        setPageProps({});

        postProtected('contact', '/contact', { email: 'buyer@example.com' });

        expect(executeMock).not.toHaveBeenCalled();
        expect(postMock).toHaveBeenCalledWith('/contact', { email: 'buyer@example.com' }, {});
    });

    it('times out a stalled token request and re-enables the form', async () => {
        vi.useFakeTimers();
        executeMock.mockReturnValue(new Promise<string>(() => {}));
        const onError = vi.fn();
        const onFinish = vi.fn();

        postProtected('checkout', '/checkout', { checkout_key: 'checkout-123' }, { onError, onFinish });
        await flush();
        expect(onFinish).not.toHaveBeenCalled();
        await vi.advanceTimersByTimeAsync(15000);
        await flush();

        expect(postMock).not.toHaveBeenCalled();
        expect(onError).toHaveBeenCalledOnce();
        expect(onFinish).toHaveBeenCalledOnce();
    });

    it('fails closed and re-enables the form when token generation fails', async () => {
        executeMock.mockRejectedValue(new Error('blocked script'));
        const onError = vi.fn();
        const onFinish = vi.fn();

        postProtected('register', '/register', { email: 'buyer@example.com' }, { onError, onFinish });
        await flush();

        expect(postMock).not.toHaveBeenCalled();
        expect(onError).toHaveBeenCalledWith({
            recaptcha_token: 'Secure verification could not be loaded. Check your connection and try again.',
        });
        expect(onFinish).toHaveBeenCalledOnce();
    });
});
