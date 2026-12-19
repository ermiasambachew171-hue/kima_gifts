export const countryOptions = [
    'Ethiopia', 'United States', 'Canada', 'United Kingdom', 'Germany',
    'United Arab Emirates', 'Australia', 'Other',
].map((value) => ({ label: value, value }));

export const cityOptions = [
    'Addis Ababa', 'Adama', 'Hawassa', 'Bahir Dar', 'Dire Dawa',
    'Mekelle', 'Jimma', 'Gondar',
].map((value) => ({ label: value, value }));

export function defaultPhoneCountry(country: string, fallback = 'ET'): string {
    return ({
        Ethiopia: 'ET', 'United States': 'US', Canada: 'CA', 'United Kingdom': 'GB',
        Germany: 'DE', 'United Arab Emirates': 'AE', Australia: 'AU',
    } as Record<string, string>)[country] ?? fallback;
}
