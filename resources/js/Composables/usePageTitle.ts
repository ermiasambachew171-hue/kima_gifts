import { watchEffect, type Ref } from 'vue';
import { t } from '@/Lib/i18n';
import { siteConfiguration } from '@/Lib/siteConfiguration';

export function usePageTitle(title: string | Ref<string>): void {
    watchEffect(() => {
        const value = typeof title === 'string' ? title : title.value;
        const configuration = siteConfiguration();
        document.title = value
            ? `${t(value)} · ${configuration.appTitle}`
            : `${configuration.appTitle} — ${configuration.appSlogan}`;
    });
}
