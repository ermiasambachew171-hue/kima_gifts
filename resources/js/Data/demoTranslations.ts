import type { ContentTranslation } from '@/Types';

const occasionLabels: Record<string, string> = {
    Birthday: 'ልደት', Anniversary: 'በዓለ ሲመት', Holiday: 'በዓል', 'Special Occasion': 'ልዩ ቅጽበት',
    Graduation: 'ምርቃት', Wedding: 'ሰርግ', 'New Baby': 'አዲስ ሕፃን', 'Just Because': 'ያለ ልዩ ምክንያት',
    'Get Well Soon': 'ፈጥነህ ጤና ይመለስ',
};

const serviceLabels: Record<string, string> = {
    'Premium gift wrapping': 'ፕሪሚየም ስጦታ ማሸጊያ',
    'Personalized greeting card': 'ግላዊ የተላበሰ የእንኳን ደስ ያለዎት ካርድ',
    'Delivery photo proof': 'የመስጠት ፎቶ ማረጋገጫ',
    'Luxury gift presentation': 'የቅንጦት ስጦታ አቀራረብ',
    'Personal artist greeting': 'የአርቲስት ግላዊ ሰላምታ',
    'Live song or message': 'ቀጥታ ዘፈን ወይም መልዕክት',
    'Photo and video proof': 'የፎቶ እና የቪዲዮ ማረጋገጫ',
    'Dedicated event coordinator': 'ለዝግጅቱ የተመደበ አስተባባሪ',
    'Full artist appearance': 'የአርቲስት ሙሉ ተሳትፎ',
    'Full Event Appearance': 'የዝግጅቱ ሙሉ ተሳትፎ',
    'Custom venue decoration': 'የዝግጅት ቦታ ብጁ ማስዋብ',
    'Premium photo and film coverage': 'ፕሪሚየም የፎቶ እና የፊልም ሽፋን',
    'Live Song Performance': 'የቀጥታ ዘፈን ትዕይንት',
    'Personal Greeting & Gift Handover': 'ግላዊ ሰላምታ እና ስጦታ ማድረስ',
    'Personalized Comedy Message': 'ግላዊ የተላበሰ የቀልድ መልዕክት',
};

const withOccasions = (values: ContentTranslation): ContentTranslation => ({ ...values, occasions: occasionLabels });
const descriptionSuffix = ' እያንዳንዱ የኪማ ስጦታ ጥራት ተረጋግጦ፣ በጥንቃቄ ታሽጎ እና ግላዊ በሆነ መልኩ በኢትዮጵያ ሁሉ ይደርሳል።';
const product = (name: string, shortDescription: string, extra: ContentTranslation = {}): ContentTranslation => withOccasions({
    name, shortDescription, description: `${shortDescription}${descriptionSuffix}`, ...extra,
});

export const demoCategoryTranslations: Record<number, ContentTranslation> = {
    1: { name: 'አበቦች እና የአበባ ጥንቦች', description: 'ለተፈጥሮ ውበት እና ለፍቅር ቅጽበቶች የተመረጠ ትኩስ አበቦች እና ጥንቦች።' },
    2: { name: 'ኬኮች እና መጋገሪያ', description: 'ለልደት እና ለክብረ በዓላት በጥንቃቄ የተጋገሩ ኬኮች እና ጣፋጮች።' },
    3: { name: 'ሽቶዎች እና የመዋቢያ ምርቶች', description: 'ለዕለት ተዕለት እና ለልዩ ቅጽበቶች የተመረጠ ሽቶዎች እና የመዋቢያ ምርቶች።' },
    4: { name: 'ቾኮሌቶች እና ጣፋጮች', description: 'ለማካፈል እና ለማስደሰት የተመረጠ ቾኮሌቶች እና ጣፋጮች።' },
    5: { name: 'ኤሌክትሮኒክስ እና ጋጅቶች', description: 'ለዘመናዊ ሕይወት የሚሆኑ ጠቃሚ ኤሌክትሮኒክስ እና ጋጅቶች።' },
    6: { name: 'ፋሽን እና መለዋወጫዎች', description: 'ለዕለት ተዕለት እና ለልዩ ቀናት ውብ ፋሽን እና መለዋወጫዎች።' },
};

export const demoProductTranslations: Record<number, ContentTranslation> = {
    1: product('የቀይ ሮዝ ስጦታ ሳጥን', 'ትኩስ ቀይ ሮዝዎች እና ፕሪሚየም ቾኮሌቶች በውብ ማስታወሻ ሳጥን።', {
        category: 'አበቦች እና የአበባ ጥንቦች',
        attributes: {
            101: { name: 'የሮዝ ብዛት', options: { 1011: { label: 'አስራ ሁለት ሮዝ' }, 1012: { label: 'ሃያ አራት ሮዝ' }, 1013: { label: 'ሰላሳ ስድስት ሮዝ' } } },
            102: { name: 'ማሸጊያ', options: { 1021: { label: 'ክላሲክ ጥቁር' }, 1022: { label: 'የቅንጦት ወርቅ' } } },
        },
    }),
    2: product('የቀይ ሮዝ ጥንብ', 'በወርቅ ፊታ የተጠመጠኑ ሁለት ዳዘን ትኩስ ቀይ ሮዝዎች።', { category: 'አበቦች እና የአበባ ጥንቦች' }),
    3: product('የልደት ክብረ በዓል ኬክ', 'አይቮሪ ክሬም፣ የነጭ ቾኮሌት ድሪፕ እና ትኩስ ወቅታዊ በሪዎች።', {
        category: 'ኬኮች እና መጋገሪያ',
        attributes: {
            201: { name: 'የኬክ ጣዕም', options: { 2011: { label: 'ቫኒላ እና በሪ' }, 2012: { label: 'ቀይ ቬልቬት' }, 2013: { label: 'የቾኮሌት ፋጅ' } } },
            202: { name: 'መጠን', options: { 2021: { label: '1 ኪ.ግ' }, 2022: { label: '2 ኪ.ግ' } } },
        },
    }),
    4: product('የቾኮሌት ስጦታ ሳጥን', 'በዳግም ጥቅም ላይ በሚውል ጥቁር እና ወርቃማ ሳጥን ውስጥ የተለያዩ ጥራት ያላቸው ቾኮሌቶች።', { category: 'ቾኮሌቶች እና ጣፋጮች' }),
    5: product('የቅንጦት ሽቶ ስብስብ', 'ለዕለት ተዕለት ልማዶች የተመረጠ የሽቶ ስብስብ።', { category: 'ሽቶዎች እና የመዋቢያ ምርቶች' }),
    6: product('ለመያዝ የሚያምር ቴዲ ድብ', 'በጥልቅ ቀይ ሳቲን ሪባን የታሰረ ለስላሳ የማስታወሻ አሻንጉሊት።', { category: 'ፋሽን እና መለዋወጫዎች' }),
    7: product('ገመድ አልባ የጆሮ ማዳመጫዎች', 'በቅንጦት ስጦታ ሳጥን ውስጥ የሚመጣ ሁለንተናዊ ድምፅ እና ምቾት።', { category: 'ኤሌክትሮኒክስ እና ጋጅቶች' }),
    8: product('የቆዳ የእጅ ቦርሳ', 'ለዕለት ተዕለት የተዋቀረ ዲዛይን እና የተቀለመ የወርቅ ማሰሪያዎች።', { category: 'ፋሽን እና መለዋወጫዎች' }),
};

export const demoPackageTranslations: Record<number, ContentTranslation> = {
    1: {
        name: 'መደበኛ የድንገተኛ ደስታ ጥቅል', tagline: 'በውበት ቀላል። በታሳቢነት የሚደርስ።',
        description: 'ቀላል እና ተመጣጣኝ የሆነ የድንገተኛ ደስታ አማራጭ።', includedServices: serviceLabels,
    },
    2: {
        name: 'ቪአይፒ የድንገተኛ ደስታ ጥቅል', tagline: 'ከኢትዮጵያዊ አርቲስት ጋር የማይረሳ ቅጽበት።',
        description: 'ከኢትዮጵያዊ አርቲስት ጋር የሚዘጋጅ የማይረሳ የድንገተኛ ደስታ ቅጽበት።', includedServices: serviceLabels,
    },
    3: {
        name: 'ቪቪአይፒ የድንገተኛ ደስታ ጥቅል', tagline: 'ስለእርሳቸው የተዘጋጀ ልዩ ክብረ በዓል።',
        description: 'ክብረ በዓሉን በእርሳቸው ፍላጎት የተዘጋጀ ልዩ እና አጠቃላይ ልምድ።', includedServices: serviceLabels,
    },
};

export const demoAddonTranslations: Record<number, ContentTranslation> = {
    1: { name: 'በእጅ የተጻፈ የእንኳን ደስ ያለዎት ካርድ', description: 'ግላዊ መልዕክት፣ በጥንቃቄ በእጅ ተጽፎ የቀረበ።' },
    2: { name: 'የምላሽ ፎቶ እና ቪዲዮ', description: 'የተቀባዩን ትክክለኛ ምላሽ ቀርፀን እናካፍላለን።' },
    3: { name: 'የክብረ በዓል ማስዋብ', description: 'ቡሉንዎች፣ ትኩስ አበቦች እና ውብ የዝግጅት ማስዋብ።' },
    4: { name: 'ፕሪሚየም የቾኮሌት ሳጥን', description: 'ተጨማሪ የታሸገ ጥራት ያላቸው ቾኮሌቶች ሳጥን።' },
};

export const demoArtistTranslations: Record<number, ContentTranslation> = {
    1: { name: 'ቴዲ አፋ', stageName: 'ቴዲ አፋ', bio: 'ቴዲ አፋ ሞቅ ያለ እና የማይረሳ ተሞክሮዎችን ከኢትዮጵያዊ መንፈስ ጋር ይፈጥራሉ። ለግላዊ ሰላምታዎች፣ ለቀረቡ ትዕይንቶች እና ለሙሉ የክብረ በዓል ተሳትፎ ዝግጁ ናቸው።', services: serviceLabels },
    2: { name: 'ሊሊ መረት', stageName: 'ሊሊ', bio: 'ሊሊ መረት ሞቅ ያለ እና የማይረሳ ተሞክሮዎችን ከኢትዮጵያዊ መንፈስ ጋር ይፈጥራሉ። ለግላዊ ሰላምታዎች፣ ለቀረቡ ትዕይንቶች እና ለሙሉ የክብረ በዓል ተሳትፎ ዝግጁ ናቸው።', services: serviceLabels },
    3: { name: 'ዳዊት በቀለ', stageName: 'ዳዊት ቢ.', bio: 'ዳዊት በቀለ ሞቅ ያለ እና የማይረሳ ተሞክሮዎችን ከኢትዮጵያዊ መንፈስ ጋር ይፈጥራሉ። ለግላዊ ሰላምታዎች፣ ለቀረቡ ትዕይንቶች እና ለሙሉ የክብረ በዓል ተሳትፎ ዝግጁ ናቸው።', services: serviceLabels },
};

export const demoOccasionTranslations: Record<number, ContentTranslation> = {
    1: { name: 'ሰርግ', description: 'ለሙሽራው እና ለቤተሰቦቻቸው ውብ ስጦታዎች፣ የተስተካከሉ ጥቅሎች እና ግላዊ የአርቲስት ቅጽበቶች።' },
    2: { name: 'በዓል', description: 'ለበዓላት እና ለቤተሰብ ስብሰባዎች የሚሆኑ ሞቅ ያሉ ስጦታዎች እና ቀላል የክብረ በዓል አማራጮች።' },
    3: { name: 'ልደት', description: 'ለሁሉም ዕድሜዎች የሚሆኑ ኬኮች፣ ማስታወሻዎች እና የአርቲስት የልደት ድንገተኛ ደስታዎች።' },
    4: { name: 'በዓለ ሲመት', description: 'ለፍቅር ወቅቶች አበቦች፣ የማስታወስ ስጦታዎች እና የቀረበ ትዕይንቶች።' },
};

export const demoMomentTranslations: Record<number, ContentTranslation> = {
    1: { title: 'በድንበሮች የሚሻገር ልደት', customerName: 'ቤቴል ቲ.', customerLocation: 'ዋሽንግተን ዲ.ሲ.', recipientCity: 'አዲስ አበባ', artistName: 'ቴዲ አፋ', quote: 'ኪማ የእናቴን ልደት በእውነት ልዩ አደረገው። ዘፈኑ ሁላችንንም እስከ እንባ አደረሰን።' },
    2: { title: 'የሚጣፍጥ አቀባበል', customerName: 'መሰረት ኬ.', customerLocation: 'ቶሮንቶ፣ ካናዳ', recipientCity: 'ሐዋሳ', quote: 'አስደናቂ አገልግሎት! ድንገተኛ ደስታው ፍጹም ነበር እና አደራረሱ በሰዓቱ ነበር።' },
    3: { title: 'ለመዘከር የሚቀር ሌሊት', customerName: 'ዳኒኤል ጂ.', customerLocation: 'ለንደን፣ ዩናይትድ ኪንግደም', recipientCity: 'አዲስ አበባ', artistName: 'ሊሊ መረት', quote: 'ከኢትዮጵያ ቤተሰብ ጋር የተገናኘሁበት አስደሳች መንገድ ነው። እያንዳንዱ ዝርዝር ግላዊ ተሰማ።' },
    4: { title: 'የእሷ ምርጥ ልደት እስከአሁን', customerName: 'ሃና ኤስ.', customerLocation: 'አዲስ አበባ', recipientCity: 'አዲስ አበባ', artistName: 'ቴዲ አፋ', quote: 'ኬኩ፣ አበቦቹ እና ሙዚቃው እያንዳንዱን ዝርዝር በጥንቃቄ አስተባብረዋል።' },
    5: { title: 'ፍቅር፣ ተደርሶ', customerName: 'ሳሙኤል ኤ.', customerLocation: 'ዱባይ፣ ዩናይትድ አረብ ኤሚሬትስ', recipientCity: 'አዳማ', quote: 'ስጦታው በሰዓቱ ደረሰ እና ቤተሰቤ ደስታውን ተጋርቷል።' },
    6: { title: 'ያለ ልዩ ምክንያት', customerName: 'መሮን ዲ.', customerLocation: 'ኦታዋ፣ ካናዳ', recipientCity: 'ባህር ዳር', artistName: 'ሊሊ መረት', quote: 'ቀላሉ መልዕክት ቀንዋን ሁሉ ሰርቷል።' },
};
