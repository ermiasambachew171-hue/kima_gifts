import { reactive } from 'vue';

export const sharedPageProps = reactive<Record<string, unknown>>({});

export function setPageProps(props: Record<string, unknown>): void {
    Object.keys(sharedPageProps).forEach((key) => delete sharedPageProps[key]);
    Object.assign(sharedPageProps, props);
}
