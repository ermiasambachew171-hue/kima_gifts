import type { Locale } from 'date-fns';
import { enUS } from 'date-fns/locale/en-US';

const months = [
    'ጥር', 'የካቲት', 'መጋቢት', 'ሚያዝያ', 'ግንቦት', 'ሰኔ',
    'ሐምሌ', 'ነሐሴ', 'መስከረም', 'ጥቅምት', 'ኅዳር', 'ታኅሣሥ',
];
const days = {
    wide: ['እሑድ', 'ሰኛ', 'ማክሰኞ', 'ረቡዕ', 'ሐሙስ', 'አርብ', 'ቅዳሜ'],
    abbreviated: ['እሑድ', 'ሰኛ', 'ማክሰ', 'ረቡዕ', 'ሐሙስ', 'አርብ', 'ቅዳሜ'],
    narrow: ['እ', 'ሰ', 'ማ', 'ረ', 'ሐ', 'አ', 'ቅ'],
};

/** Gregorian calendar labels only; date values and numeric parsing stay canonical. */
export const amharicDateLocale: Locale = {
    ...enUS,
    code: 'am-ET',
    localize: {
        ...enUS.localize,
        ordinalNumber: (value) => String(value),
        month: (value) => months[value] ?? '',
        day: (value, options) => {
            const width = options?.width;
            const names = width === 'narrow' ? days.narrow
                : width === 'abbreviated' || width === 'short' ? days.abbreviated
                    : days.wide;
            return names[value] ?? '';
        },
    },
    formatLong: {
        ...enUS.formatLong,
        date: (options) => {
            if (options?.width === 'full') return 'EEEE፣ MMMM d፣ y';
            if (options?.width === 'medium') return 'MMM d፣ yyyy';
            if (options?.width === 'short') return 'yyyy-MM-dd';
            return 'MMMM d፣ yyyy';
        },
    },
};

export const storeTimeZone = 'Africa/Addis_Ababa';

/** Format an instant using the store's calendar, not the visitor's UTC offset. */
export function storeDateInput(date: Date): string {
    const parts = new Intl.DateTimeFormat('en-US', {
        timeZone: storeTimeZone,
        year: 'numeric', month: '2-digit', day: '2-digit',
    }).formatToParts(date);
    const values = Object.fromEntries(parts.map((part) => [part.type, part.value]));
    return `${values.year}-${values.month}-${values.day}`;
}

/** Ethiopia has no daylight-saving transitions, so the next store day is 24 hours later. */
export function tomorrowStoreDateInput(now = new Date()): string {
    return storeDateInput(new Date(now.getTime() + 86400000));
}

/** Use local calendar fields so a selected date never shifts across timezones. */
export function canonicalDateInput(date: Date): string {
    const year = String(date.getFullYear()).padStart(4, '0');
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}
