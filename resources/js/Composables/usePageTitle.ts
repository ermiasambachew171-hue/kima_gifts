import { watchEffect, type Ref } from 'vue';
import { t } from '@/Lib/i18n';

export function usePageTitle(title: string | Ref<string>): void {
    watchEffect(() => {
        const value = typeof title === 'string' ? title : title.value;
        document.title = value ? `${t(value)} · Kima Gifts` : t('Kima Gifts — Send Love. Create Memories.');
    });
}
