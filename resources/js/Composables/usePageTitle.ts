import { watchEffect, type Ref } from 'vue';

export function usePageTitle(title: string | Ref<string>): void {
    watchEffect(() => {
        const value = typeof title === 'string' ? title : title.value;
        document.title = value ? `${value} · Kima Gifts` : 'Kima Gifts — Send Love. Create Memories.';
    });
}
