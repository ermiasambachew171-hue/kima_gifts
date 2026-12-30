import { locale } from '@/Stores/useLocale';
import { storefrontTranslations } from '@/Data/storefrontTranslations';
import { flowTranslations } from '@/Data/flowTranslations';
import { dynamicTranslations } from '@/Data/dynamicTranslations';
import { validationTranslations } from '@/Data/validationTranslations';
import { orderTranslations } from '@/Data/orderTranslations';
import { occasionTranslations } from '@/Data/occasionTranslations';

const amharic: Record<string, string> = {
    ...storefrontTranslations,
    ...flowTranslations,
    ...dynamicTranslations,
    ...validationTranslations,
    ...orderTranslations,
    ...occasionTranslations,
    'Skip to content': 'ወደ ይዘቱ ቀጥታ ይሄዱ',
    'Thoughtful gifts & unforgettable surprises, delivered across Ethiopia': 'በኢትዮጵያ ሁሉ የሚደርሱ፣ በጥንቃቄ የተመረጠ ስጦታዎች እና የማይረሱ ድንገተኛ ደስታዎች',
    'Track your order': 'ትዕዛዝዎን ይከታተሉ',
    'Kima Gifts home': 'የኪማ ስጦታዎች መነሻ',
    'Gifts & Surprises': 'ስጦታዎች እና ድንገተኛ ደስታዎች',
    'Shop Gifts': 'ስጦታ ይግዙ',
    'Our Artists': 'አርቲስቶቻችን',
    'Captured Moments': 'የተቀረፁ ቅጽበቶች',
    'Main navigation': 'ዋና አሰሳ',
    'Mobile navigation': 'የሞባይል አሰሳ',
    'Mobile quick navigation': 'የሞባይል ፈጣን አሰሳ',
    'Search gifts': 'ስጦታ ፈልግ',
    'Search': 'ፈልግ',
    'My account': 'የኔ መለያ',
    'My Account': 'የኔ መለያ',
    'Login': 'ግባ',
    'Open shopping bag': 'የሸቀጥ ቦርሳ ክፈት',
    'Open menu': 'መኑን ክፈት',
    'Close menu': 'መኑን ዝጋ',
    'Gifts': 'ስጦታዎች',
    'Track order': 'ትዕዛዝ ይከታተሉ',
    'Switch to Amharic': 'ወደ አማርኛ ቀይር',
    'Switch to English': 'ወደ እንግሊዝኛ ቀይር',
    'Language': 'ቋንቋ',
    'Currency and language': 'ምንዛሪ እና ቋንቋ',
    'English': 'እንግሊዝኛ',
    'Amharic': 'አማርኛ',
    'Switch currency, currently {currency}': 'ምንዛሪ ቀይር፣ አሁን {currency}',
    'Home': 'መነሻ',
    'View gift': 'ስጦታውን ይመልከቱ',
    'View gift →': 'ስጦታውን ይመልከቱ →',
    'Popular': 'ታዋቂ',
    'Quick add {name}': 'በፈጣን መንገድ {name} አክል',
    'Find the perfect gift': 'ፍጹም የሆነውን ስጦታ ፈልግ',
    'Search roses, cakes, birthdays…': 'ሮዝ፣ ኬክ፣ ልደቶችን ፈልግ…',
    'Search products': 'ሸቀጦችን ፈልግ',
    'Popular right now': 'አሁን ታዋቂ የሆኑ',
    '{count} matching gifts': '{count} የሚገናኙ ስጦታዎች',
    'No gifts found': 'ስጦታ አልተገኘም',
    'Try “roses”, “cake”, or “birthday”.': '“ሮዝ”، “ኬክ” ወይም “ልደት” ብለው ይሞክሩ።',
    '+ Add': '+ አክል',
    'Available': 'ዝግጁ',
    'Fully booked': 'ሙሉ ተይዟል',
    'musician': 'ሙዚቀኛ',
    'actor': 'ተዋናይ',
    'comedian': 'ቀልድ አቅራቢ',
    'influencer': 'ማህበራዊ ተጽዕኖ ፈጣሪ',
    'standard': 'መደበኛ',
    'vip': 'ቪአይፒ',
    'vvip': 'ቪቪአይፒ',
    'Birthday': 'ልደት',
    'Anniversary': 'በዓለ ሲመት',
    'Wedding': 'ሰርግ',
    'Graduation': 'ምርቃት',
    'New Baby': 'አዲስ ሕፃን',
    'Holiday': 'በዓል',
    'Just Because': 'ያለ ልዩ ምክንያት',
    'Get Well Soon': 'ፈጥነህ ጤና ይመለስ',
    'Special Occasion': 'ልዩ ቅጽበት',
    'Addis Ababa': 'አዲስ አበባ',
    'Adama': 'አዳማ',
    'Hawassa': 'ሐዋሳ',
    'Bahir Dar': 'ባህር ዳር',
    'Dire Dawa': 'ድሬ ዳዋ',
    'Mekelle': 'መቀሌ',
    'Jimma': 'ጅማ',
    'Gondar': 'ጎንደር',
    'Ethiopia': 'ኢትዮጵያ',
    'United States': 'ዩናይትድ ስቴትስ',
    'Canada': 'ካናዳ',
    'United Kingdom': 'ዩናይትድ ኪንግደም',
    'Germany': 'ጀርመን',
    'United Arab Emirates': 'ተባበሩት አረብ ኤሚሬትስ',
    'Australia': 'ኦስትራሊያ',
    'Other': 'ሌላ',
    'Required': 'አስፈላጊ',
    'Optional': 'አማራጭ',
    'Clear bag': 'ቦርሳውን አጽዳ',
    'Yes, clear bag': 'አዎ፣ ቦርሳውን አጽዳ',
    'Cancel': 'ሰርዝ',
    'Close': 'ዝጋ',
    'Continue to Checkout': 'ወደ ክፍያ ሂድ',
    'Keep shopping': 'ግዢውን ቀጥል',
    'Your Bag': 'የእርስዎ ቦርሳ',
    'Your Selection': 'የእርስዎ ምርጫ',
    'Selection total': 'የምርጫ ድምር',
    'Subtotal': 'ንዑስ ድምር',
    'Delivery': 'አደራረስ',
    'Artist': 'አርቲስት',
    'Service': 'አገልግሎት',
    'Date': 'ቀን',
    'Occasion': 'የዝግጅት ዓይነት',
    'Occasion Bundles': 'የዝግጅት ጥቅሎች',
    'Occasion Gift Order': 'የዝግጅት ስጦታ ትዕዛዝ',
    'categories': 'ምድቦች',
    'Email address': 'የኢሜል አድራሻ',
    'Phone / WhatsApp': 'ስልክ / ዋትስአፕ',
    'Country': 'ሀገር',
    'City': 'ከተማ',
    'Recipient': 'ተቀባይ',
    'Buyer': 'ገዢ',
    'Review': 'ገምግም',
    'Secure Checkout': 'ደህንነቱ የተጠበቀ ክፍያ',
    'Address': 'አድራሻ',
    'Landmark': 'የታወቀ ምልክት',
    'Delivery date': 'የመድረሻ ቀን',
    'Time window': 'የሰዓት ክልል',
    'Gift message': 'የስጦታ መልዕክት',
    'Delivery instructions': 'የአደራረስ መመሪያ',
};

export type TranslationReplacement = string | number | (() => string);

export function t(source: string, replacements: Record<string, TranslationReplacement> = {}): string {
    let message = locale.value === 'am' ? amharic[source] ?? source : source;
    for (const [key, replacement] of Object.entries(replacements)) {
        const value = typeof replacement === 'function' ? replacement() : replacement;
        message = message.split(`{${key}}`).join(String(value));
    }
    return message;
}

/** Format known dates for display without changing the canonical date value. */
export function formatDisplayDate(value: string, includeTime = false): string {
    const date = new Date(value.length === 10 ? `${value}T00:00:00Z` : value);
    if (Number.isNaN(date.getTime())) return t(value);
    if (locale.value === 'en') return includeTime ? date.toLocaleString('en-ET') : value;
    return new Intl.DateTimeFormat('am-ET-u-ca-gregory-nu-latn', {
        dateStyle: 'long',
        ...(includeTime ? { timeStyle: 'short' } : {}),
        timeZone: 'UTC',
    }).format(date);
}
