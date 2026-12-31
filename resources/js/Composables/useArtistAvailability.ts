import { computed, onBeforeUnmount, ref, watch, type Ref } from 'vue';
import { tomorrowStoreDateInput } from '@/Lib/dateLocale';
import { previewMode } from '@/Lib/environment';

type AvailabilityPayload = Record<string, unknown> & {
    artist_id?: number | null;
    delivery?: { date?: string | null };
};
type AvailabilityErrors = Record<string, string[]>;

interface AvailabilityResponse {
    message?: string;
    errors?: Record<string, string | string[]>;
    unavailable_dates?: unknown;
    artist_available?: boolean;
}

function normalizeErrors(value: AvailabilityResponse['errors']): AvailabilityErrors {
    const normalized: AvailabilityErrors = {};
    for (const [key, message] of Object.entries(value ?? {})) {
        const messages = (Array.isArray(message) ? message : [message])
            .filter((item): item is string => typeof item === 'string' && !!item);
        if (messages.length) normalized[key] = messages;
    }
    return normalized;
}

function xsrfToken(): string {
    const cookie = document.cookie.split('; ').find((entry) => entry.startsWith('XSRF-TOKEN='));
    return cookie ? decodeURIComponent(cookie.slice(cookie.indexOf('=') + 1)) : '';
}

/** Load disabled dates for the exact quote payload, never just artist + date. */
export function useArtistAvailability(
    payload: Ref<AvailabilityPayload>,
    enabled: Ref<boolean>,
    fallbackDates: Ref<string[] | undefined>,
) {
    const serverDates = ref<string[]>([]);
    const errors = ref<AvailabilityErrors>({});
    const loading = ref(false);
    const error = computed(() => Object.values(errors.value).flat().join(' '));
    const unavailableDates = computed(() => [...new Set([
        ...(fallbackDates.value ?? []),
        ...serverDates.value,
    ])].sort());
    let version = 0;
    let timer: number | undefined;

    async function refresh(currentVersion: number): Promise<boolean> {
        if (currentVersion !== version || !enabled.value || previewMode || typeof window === 'undefined') return false;
        const artistId = Number(payload.value.artist_id);
        if (!Number.isInteger(artistId) || artistId < 1) return false;
        const from = tomorrowStoreDateInput();
        const body = {
            ...payload.value,
            artist_id: artistId,
            from,
            delivery: {
                ...(typeof payload.value.delivery === 'object' && payload.value.delivery !== null ? payload.value.delivery : {}),
                date: payload.value.delivery?.date || from,
            },
        };
        try {
            const response = await fetch(`/api/v1/artists/${artistId}/availability/configuration`, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
                body: JSON.stringify(body),
            });
            const result = await response.json() as AvailabilityResponse;
            if (currentVersion !== version) return false;
            if (!response.ok) {
                errors.value = normalizeErrors(result.errors);
                if (!Object.keys(errors.value).length) {
                    errors.value = { availability: [result.message || 'Artist availability could not be confirmed. Review the selection and try again.'] };
                }
                return false;
            }
            if (!Array.isArray(result.unavailable_dates)) {
                errors.value = { availability: ['The server returned an invalid artist availability calendar. Please try again.'] };
                return false;
            }
            serverDates.value = result.unavailable_dates.filter((date): date is string => (
                typeof date === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(date)
            ));
            if (typeof result.artist_available !== 'boolean') {
                errors.value = { availability: ['The server returned an incomplete artist availability response. Please try again.'] };
                return false;
            }
            if (!result.artist_available) {
                errors.value = { artist_id: ['This artist is not currently available. Choose another artist or contact Kima Gifts.'] };
                return false;
            }
            const selectedDate = payload.value.delivery?.date;
            if (selectedDate && serverDates.value.includes(selectedDate)) {
                errors.value = { 'delivery.date': ['The selected artist is unavailable on this date. Choose another date or configuration.'] };
                return false;
            }
            errors.value = {};
            return true;
        } catch {
            if (currentVersion === version) {
                errors.value = { availability: ['Artist availability could not be confirmed. Check your connection and try again; your selection has not been submitted.'] };
            }
            return false;
        } finally {
            if (currentVersion === version) loading.value = false;
        }
    }

    function schedule(): void {
        const currentVersion = ++version;
        if (timer !== undefined) window.clearTimeout(timer);
        serverDates.value = [];
        errors.value = {};
        if (!enabled.value || previewMode || typeof window === 'undefined') {
            loading.value = false;
            return;
        }
        loading.value = true;
        timer = window.setTimeout(() => void refresh(currentVersion), 200);
    }

    watch([payload, enabled], schedule, { immediate: true });
    onBeforeUnmount(() => {
        version++;
        if (timer !== undefined && typeof window !== 'undefined') window.clearTimeout(timer);
    });

    return {
        unavailableDates,
        errors,
        error,
        loading,
        refresh: async (): Promise<boolean> => {
            if (timer !== undefined) window.clearTimeout(timer);
            serverDates.value = [];
            errors.value = {};
            loading.value = enabled.value && !previewMode;
            return refresh(++version);
        },
    };
}
