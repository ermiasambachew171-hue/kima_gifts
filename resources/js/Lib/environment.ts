import { router } from '@inertiajs/vue3';

export const previewMode = __PREVIEW__;

export function navigate(href: string): void {
    if (previewMode) window.location.assign(href);
    else router.visit(href);
}

export function currentPath(): string {
    return window.location.pathname;
}

export function queryParams(): URLSearchParams {
    return new URLSearchParams(window.location.search);
}
