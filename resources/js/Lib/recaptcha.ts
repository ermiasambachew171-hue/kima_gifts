import { router } from '@inertiajs/vue3';
import type { RequestPayload, VisitOptions } from '@inertiajs/core';
import { pageProps } from '@/Lib/data';
import { previewMode } from '@/Lib/environment';

export type RecaptchaAction = 'checkout' | 'payment_retry' | 'contact' | 'login' | 'register' | 'password_email' | 'password_reset';

interface RecaptchaGlobal {
    ready: (callback: () => void) => void;
    execute: (siteKey: string, options: { action: RecaptchaAction }) => Promise<string>;
}

declare global {
    interface Window {
        grecaptcha?: RecaptchaGlobal;
    }
}

let scriptLoader: { siteKey: string; promise: Promise<void> } | null = null;

function loadScript(siteKey: string): Promise<void> {
    if (window.grecaptcha?.execute) return Promise.resolve();
    if (scriptLoader?.siteKey === siteKey) return scriptLoader.promise;

    const promise = new Promise<void>((resolve, reject) => {
        const script = document.createElement('script');
        script.src = `https://www.google.com/recaptcha/api.js?render=${encodeURIComponent(siteKey)}`;
        script.async = true;
        script.defer = true;
        script.dataset.kimaRecaptcha = 'true';
        const timeout = window.setTimeout(() => {
            script.remove();
            scriptLoader = null;
            reject(new Error('reCAPTCHA could not be loaded before the timeout.'));
        }, 15000);
        script.onload = () => {
            window.clearTimeout(timeout);
            // Future submissions can use the loaded global directly. Clearing
            // the loader also lets a later attempt recover from a bad load.
            scriptLoader = null;
            try {
                if (!window.grecaptcha?.ready) throw new Error('reCAPTCHA loaded without its browser API.');
                window.grecaptcha.ready(resolve);
            } catch (error) {
                reject(error);
            }
        };
        script.onerror = () => {
            window.clearTimeout(timeout);
            script.remove();
            scriptLoader = null;
            reject(new Error('reCAPTCHA could not be loaded.'));
        };
        document.head.appendChild(script);
    });
    scriptLoader = { siteKey, promise };
    return promise;
}

async function requestToken(siteKey: string, action: RecaptchaAction): Promise<string> {
    await loadScript(siteKey);
    const token = await new Promise<string>((resolve, reject) => {
        try {
            window.grecaptcha?.ready(() => {
                try {
                    if (!window.grecaptcha?.execute) {
                        reject(new Error('reCAPTCHA is unavailable.'));
                        return;
                    }
                    window.grecaptcha.execute(siteKey, { action }).then(resolve, reject);
                } catch (error) {
                    reject(error);
                }
            });
        } catch (error) {
            reject(error);
        }
    });
    if (!token) throw new Error('reCAPTCHA returned an empty token.');
    return token;
}

async function execute(siteKey: string, action: RecaptchaAction): Promise<string> {
    let timer: number | undefined;
    const timeout = new Promise<never>((_, reject) => {
        timer = window.setTimeout(() => reject(new Error('reCAPTCHA timed out.')), 15000);
    });
    try {
        return await Promise.race([requestToken(siteKey, action), timeout]);
    } finally {
        if (timer !== undefined) window.clearTimeout(timer);
    }
}

/** Post immediately when unconfigured; otherwise obtain a fresh token first. */
export function postProtected<T extends RequestPayload>(
    action: RecaptchaAction,
    url: string,
    payload: T,
    options: VisitOptions<T> = {},
): void {
    const siteKey = pageProps().recaptcha?.siteKey;
    if (previewMode || !siteKey) {
        router.post(url, payload, options);
        return;
    }

    void execute(siteKey, action).then((token) => {
        let protectedPayload: T;
        if (payload instanceof FormData) {
            const data = new FormData();
            payload.forEach((value, key) => data.append(key, value));
            data.set('recaptcha_token', token);
            protectedPayload = data as T;
        } else {
            protectedPayload = { ...payload, recaptcha_token: token } as T;
        }
        router.post(url, protectedPayload, options);
    }).catch(() => {
        options.onError?.({
            recaptcha_token: 'Secure verification could not be loaded. Check your connection and try again.',
        });
        // There is no Inertia visit to supply when token generation fails.
        options.onFinish?.({} as never);
    });
}
