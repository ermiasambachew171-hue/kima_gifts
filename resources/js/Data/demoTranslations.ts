import type { ContentTranslation } from '@/Types';

const occasionLabels: Record<string, string> = {
    Birthday: 'ልደት', Anniversary: 'በዓለ ሲመት', Holiday: 'በዓል', 'Special Occasion': 'ልዩ ቅጽበት',
    Graduation: 'ምርቃት', Wedding: 'ሰርግ', 'New Baby': 'አዲስ ሕፃን', 'Just Because': 'ያለ ልዩ ምክንያት',
    'Get Well Soon': 'ፈጥነህ ጤና ይመለስ',
    Gena: 'ገና', Christmas: 'ክርስቶስ ልደት', 'Eid al-Fitr': 'ዒድ አል ፊጥር',
};

const serviceLabels: Record<string, string> = {
    'Premium gift wrapping': 'ፕሪሚየም ስጦታ ማሸጊያ',
    'Premium gift packaging': 'ፕሪሚየም ስጦታ ማሸጊያ',
    'Luxury gift packaging': 'የቅንጦት ስጦታ ማሸጊያ',
    'Personalized greeting card': 'ግላዊ የተላበሰ የእንኳን ደስ ያለዎት ካርድ',
    'Handwritten letter': 'በእጅ የተጻፈ ደብዳቤ',
    'Delivery person only': 'ከአርቲስት ውጪ፣ በአደራረስ ሰራተኛ ብቻ',
    'Celebrity greeting or performance': 'የታዋቂ ሰው ሰላምታ ወይም ትዕይንት',
    'Photo and video capture': 'የፎቶ እና የቪዲዮ ቀረፃ',
    'Full celebrity appearance': 'የታዋቂ ሰው ሙሉ ተሳትፎ',
    'Custom packaging and decoration': 'ብጁ ማሸጊያ እና ማስዋብ',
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
    101: { name: 'የበዓል ምግቦች እና የቤተሰብ ስጦታዎች', description: 'ለቤተሰብ ክብረ በዓል የሚሆኑ ምግቦች እና ስጦታዎች።' },
    102: { name: 'መጠጦች', description: 'ለክብረ በዓሉ ጠረጴዛ የሚሆኑ መጠጦች።' },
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
    101: product('የበዓል በግ', 'ለጋራ የቤተሰብ የበዓል ምሳ በጥንቃቄ የተመረጠ በግ።', { category: 'የበዓል ምግቦች እና የቤተሰብ ስጦታዎች' }),
    102: product('የበዓል ዶሮ', 'ለቤተሰብ ክብረ በዓል የተመረጠ ትኩስ ዶሮ።', { category: 'የበዓል ምግቦች እና የቤተሰብ ስጦታዎች' }),
    103: product('የእርሻ እንቁላል (30)', 'ለደህንነቱ የተጠበቀ አደራረስ የታሸጉ ሰላሳ ትኩስ እንቁላል።', { category: 'የበዓል ምግቦች እና የቤተሰብ ስጦታዎች' }),
    104: product('የምግብ ዘይት (5 ሊትር)', 'ለበዓል ምግብ ዝግጅት የአምስት ሊትር የምግብ ዘይት።', { category: 'የበዓል ምግቦች እና የቤተሰብ ስጦታዎች' }),
    105: product('የበዓል ኬክ', 'የአንድ ወይም የሁለት ኪሎ ግራም ምርጫ ያለው የክብረ በዓል ኬክ።', {
        category: 'ኬኮች እና መጋገሪያ',
        attributes: { 901: { name: 'የኬክ መጠን', options: { 9011: { label: '1 ኪ.ግ' }, 9012: { label: '2 ኪ.ግ' } } } },
    }),
    106: product('የተለያዩ የበዓል ጣፋጮች', 'ለእንግዶች እና ለቤተሰብ የሚጋሩ ጣፋጮች ሳጥን።', { category: 'ቾኮሌቶች እና ጣፋጮች' }),
    107: product('የክብረ በዓል መጠጥ', 'ለበዓሉ ጠረጴዛ የሚጨመር ቀዝቃዛ መጠጥ።', { category: 'መጠጦች' }),
};

export const demoPackageTranslations: Record<number, ContentTranslation> = {
    1: {
        name: 'መደበኛ የድንገተኛ ደስታ ጥቅል', tagline: 'በውበት ቀላል። በታሳቢነት የሚደርስ።',
        description: 'ቀላል እና ተመጣጣኝ የሆነ የድንገተኛ ደስታ አማራጭ።', occasionServices: serviceLabels,
    },
    2: {
        name: 'ቪአይፒ የድንገተኛ ደስታ ጥቅል', tagline: 'ከኢትዮጵያዊ አርቲስት ጋር የማይረሳ ቅጽበት።',
        description: 'ከኢትዮጵያዊ አርቲስት ጋር የሚዘጋጅ የማይረሳ የድንገተኛ ደስታ ቅጽበት።', occasionServices: serviceLabels,
    },
    3: {
        name: 'ቪቪአይፒ የድንገተኛ ደስታ ጥቅል', tagline: 'ስለእርሳቸው የተዘጋጀ ልዩ ክብረ በዓል።',
        description: 'ክብረ በዓሉን በእርሳቸው ፍላጎት የተዘጋጀ ልዩ እና አጠቃላይ ልምድ።', occasionServices: serviceLabels,
    },
    11: {
        name: 'የሰርግ ውበት ጥቅል', tagline: 'ለሙሽራው ዘላቂ አበቦች እና ማስታወሻ።',
        description: 'የተመረጠ የአበባ ጥንብ እና የቆዳ ማስታወሻ፣ የሚዋቀሩ ሮዝዎች እንደ ተጨማሪ።',
    },
    12: {
        name: 'የበዓል ማካፈያ ጥቅል', tagline: 'ቅጽበቱን ለማካፈል ቀላል ስጦታዎች።',
        description: 'ቾኮሌቶች እና ለማቋቋዝ የሚያምር ድብ፣ ተጨማሪ የበዓል ስጦታዎች የተለዩ።',
    },
    13: {
        name: 'የልደት ክብረ በዓል ጥቅል', tagline: 'ለልደት ቀንዋ ዝግጁ ኬክ እና ማስታወሻ።',
        description: 'የአንድ ኪሎ ግራም ቫኒላ እና በሪ ኬክ እና ቴዲ ድብ፣ ቾኮሌቶች እና ጆሮ ማዳመጫዎች እንደ ተጨማሪ።',
    },
    14: {
        name: 'የበዓለ ሲመት ፍቅር ጥቅል', tagline: 'ክላሲክ ፍቅር ከግል ሽቶ ጋር።',
        description: 'በክላሲክ ማሸጊያ የአስራ ሁለት ሮዝ ስጦታ ሳጥን እና የቅንጦት ሽቶ ስብስብ፣ ተጨማሪ የፍቅር ስጦታዎች ጋር።',
    },
    201: {
        name: 'የገና / የክርስቶስ ልደት መሠረታዊ ጥቅል', tagline: 'ለመጋራት ቀላል የበዓል ተወዳጅ ስጦታዎች።',
        description: 'ለቀላል የገና ስብሰባ የእርሻ እንቁላል፣ የተለያዩ ጣፋጮች እና ቀዝቃዛ መጠጥ።',
    },
    202: {
        name: 'የገና / የክርስቶስ ልደት የወርቅ ጥቅል', tagline: 'የኢትዮጵያን የገና ጠረጴዛ ለእርስዎ እናስተባብራለን።',
        description: 'ቅድመ የተመረጠ የቤተሰብ ምግቦች እና የአንድ ኪሎ ግራም ኬክ፣ ተጨማሪ ጣፋጮች እና መጠጦች ጋር።',
    },
    203: {
        name: 'የገና / የክርስቶስ ልደት የፕላቲነም ጥቅል', tagline: 'ሁሉንም የቤተሰብ ተወዳጅ ምግቦች የያዘ ልዩ የገና ጠረጴዛ።',
        description: 'የቤተሰብ ምግቦች፣ ተጨማሪ እንቁላል፣ የሁለት ኪሎ ግራም ኬክ፣ ጣፋጮች እና መጠጥ ለትልቅ ክብረ በዓል።',
    },
    204: {
        name: 'የዒድ አል ፊጥር መሠረታዊ ጥቅል', tagline: 'ኬክ እና ቀዝቃዛ መጠጥ የያዘ የዒድ መሠረታዊ ዝግጅት።',
        description: 'ለቀረበ የዒድ ስብሰባ የእርሻ እንቁላል፣ የአንድ ኪሎ ግራም የክብረ በዓል ኬክ እና መጠጥ።',
    },
    205: {
        name: 'የዒድ አል ፊጥር የወርቅ ጥቅል', tagline: 'ለዒድ የቤተሰብ ተወዳጅ ምግቦች።',
        description: 'የቤተሰብ ምግብ፣ የሁለት ኪሎ ኬክ፣ ጣፋጮች እና መጠጥ፣ ተጨማሪ ስጦታዎች ጋር።',
    },
    206: {
        name: 'የዒድ አል ፊጥር የፕላቲነም ጥቅል', tagline: 'የቾኮሌት ስጦታዎችን የያዘ ልዩ የዒድ ጠረጴዛ።',
        description: 'የቤተሰብ ምግብ፣ ተጨማሪ እንቁላል፣ የሁለት ኪሎ ግራም ኬክ፣ ጣፋጮች፣ መጠጥ እና ፕሪሚየም የቾኮሌት ስጦታ ሳጥን።',
    },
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
    101: { name: 'ገና / ክርስቶስ ልደት', description: 'የኦርቶዶክስ የክርስቶስ ልደት ምግቦች፣ ኬክ እና ሦስት የሚዋቀሩ የበዓል ስጦታ ጥቅሎች።' },
    102: { name: 'ዒድ አል ፊጥር', description: 'የሙስሊም የበዓል ምግቦች፣ ጣፋጮች፣ መጠጦች እና ሦስት የሚዋቀሩ የቤተሰብ ስጦታ ጥቅሎች።' },
};

export const demoMomentTranslations: Record<number, ContentTranslation> = {
    1: { title: 'በድንበሮች የሚሻገር ልደት', customerName: 'ቤቴል ቲ.', customerLocation: 'ዋሽንግተን ዲ.ሲ.', recipientCity: 'አዲስ አበባ', artistName: 'ቴዲ አፋ', quote: 'ኪማ የእናቴን ልደት በእውነት ልዩ አደረገው። ዘፈኑ ሁላችንንም እስከ እንባ አደረሰን።' },
    2: { title: 'የሚጣፍጥ አቀባበል', customerName: 'መሰረት ኬ.', customerLocation: 'ቶሮንቶ፣ ካናዳ', recipientCity: 'ሐዋሳ', quote: 'አስደናቂ አገልግሎት! ድንገተኛ ደስታው ፍጹም ነበር እና አደራረሱ በሰዓቱ ነበር።' },
    3: { title: 'ለመዘከር የሚቀር ሌሊት', customerName: 'ዳኒኤል ጂ.', customerLocation: 'ለንደን፣ ዩናይትድ ኪንግደም', recipientCity: 'አዲስ አበባ', artistName: 'ሊሊ መረት', quote: 'ከኢትዮጵያ ቤተሰብ ጋር የተገናኘሁበት አስደሳች መንገድ ነው። እያንዳንዱ ዝርዝር ግላዊ ተሰማ።' },
    4: { title: 'የእሷ ምርጥ ልደት እስከአሁን', customerName: 'ሃና ኤስ.', customerLocation: 'አዲስ አበባ', recipientCity: 'አዲስ አበባ', artistName: 'ቴዲ አፋ', quote: 'ኬኩ፣ አበቦቹ እና ሙዚቃው እያንዳንዱን ዝርዝር በጥንቃቄ አስተባብረዋል።' },
    5: { title: 'ፍቅር፣ ተደርሶ', customerName: 'ሳሙኤል ኤ.', customerLocation: 'ዱባይ፣ ዩናይትድ አረብ ኤሚሬትስ', recipientCity: 'አዳማ', quote: 'ስጦታው በሰዓቱ ደረሰ እና ቤተሰቤ ደስታውን ተጋርቷል።' },
    6: { title: 'ያለ ልዩ ምክንያት', customerName: 'መሮን ዲ.', customerLocation: 'ኦታዋ፣ ካናዳ', recipientCity: 'ባህር ዳር', artistName: 'ሊሊ መረት', quote: 'ቀላሉ መልዕክት ቀንዋን ሁሉ ሰርቷል።' },
};
