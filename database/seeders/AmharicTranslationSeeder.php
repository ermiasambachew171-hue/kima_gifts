<?php

namespace Database\Seeders;

use App\Models\Artist;
use App\Models\ArtistService;
use App\Models\Category;
use App\Models\Occasion;
use App\Models\Product;
use App\Models\SurprisePackage;
use App\Models\TestimonialShowcase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

class AmharicTranslationSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedCategories();
        $this->seedPackages();
        $this->seedProducts();
        $this->seedArtists();
        $this->seedArtistServices();
        $this->seedOccasions();
        $this->seedMoments();
    }

    private function seedCategories(): void
    {
        $translations = [
            'flowers-bouquets' => ['አበቦች እና የአበባ ጥንቦች', 'ለተፈጥሮ ውበት እና ለፍቅር ቅጽበቶች የተመረጠ ትኩስ አበቦች እና ጥንቦች።'],
            'cakes-bakery' => ['ኬኮች እና መጋገሪያ', 'ለልደት እና ለክብረ በዓላት በጥንቃቄ የተጋገሩ ኬኮች እና ጣፋጮች።'],
            'perfumes-cosmetics' => ['ሽቶዎች እና የመዋቢያ ምርቶች', 'ለዕለት ተዕለት እና ለልዩ ቅጽበቶች የተመረጠ ሽቶዎች እና የመዋቢያ ምርቶች።'],
            'chocolates-sweets' => ['ቾኮሌቶች እና ጣፋጮች', 'ለማካፈል እና ለማስደሰት የተመረጠ ቾኮሌቶች እና ጣፋጮች።'],
            'electronics-gadgets' => ['ኤሌክትሮኒክስ እና ጋጅቶች', 'ለዘመናዊ ሕይወት የሚሆኑ ጠቃሚ ኤሌክትሮኒክስ እና ጋጅቶች።'],
            'fashion-accessories' => ['ፋሽን እና መለዋወጫዎች', 'ለዕለት ተዕለት እና ለልዩ ቀናት ውብ ፋሽን እና መለዋወጫዎች።'],
        ];

        foreach ($translations as $slug => [$name, $description]) {
            $category = Category::query()->where('slug', $slug)->first();
            if ($category) {
                $this->fillBlank($category, ['name_am' => $name, 'description_am' => $description]);
            }
        }
    }

    private function seedPackages(): void
    {
        $services = $this->serviceTranslations();
        $translations = [
            'standard-surprise' => [
                'name_am' => 'መደበኛ የድንገተኛ ደስታ ጥቅል',
                'tagline_am' => 'በውበት ቀላል። በታሳቢነት የሚደርስ።',
                'description_am' => 'ቀላል እና ተመጣጣኝ የሆነ የድንገተኛ ደስታ አማራጭ።',
                'services' => ['Delivery person only', 'Premium gift packaging', 'Handwritten letter', 'Delivery photo proof'],
            ],
            'vip-surprise' => [
                'name_am' => 'ቪአይፒ የድንገተኛ ደስታ ጥቅል',
                'tagline_am' => 'ከኢትዮጵያዊ አርቲስት ጋር የማይረሳ ቅጽበት።',
                'description_am' => 'ከኢትዮጵያዊ አርቲስት ጋር የሚዘጋጅ የማይረሳ የድንገተኛ ደስታ ቅጽበት።',
                'services' => ['Celebrity greeting or performance', 'Luxury gift packaging', 'Handwritten letter', 'Photo and video capture'],
            ],
            'vvip-surprise' => [
                'name_am' => 'ቪቪአይፒ የድንገተኛ ደስታ ጥቅል',
                'tagline_am' => 'ስለእርሳቸው የተዘጋጀ ልዩ ክብረ በዓል።',
                'description_am' => 'ክብረ በዓሉን በእርሳቸው ፍላጎት የተዘጋጀ ልዩ እና አጠቃላይ ልምድ።',
                'services' => ['Dedicated event coordinator', 'Full celebrity appearance', 'Custom packaging and decoration', 'Premium photo and film coverage'],
            ],
            'wedding-elegance-bundle' => [
                'name_am' => 'የሰርግ ውበት ጥቅል',
                'tagline_am' => 'ለሙሽራው ዘላቂ አበቦች እና ማስታወሻ።',
                'description_am' => 'የተመረጠ የአበባ ጥንብ እና የቆዳ ማስታወሻ፣ የሚዋቀሩ ሮዝዎች እንደ ተጨማሪ።',
                'services' => [],
            ],
            'holiday-sharing-bundle' => [
                'name_am' => 'የበዓል ማካፈያ ጥቅል',
                'tagline_am' => 'ቅጽበቱን ለማካፈል ቀላል ስጦታዎች።',
                'description_am' => 'ቾኮሌቶች እና ለማቋቋዝ የሚያምር ድብ፣ ተጨማሪ የበዓል ስጦታዎች የተለዩ።',
                'services' => [],
            ],
            'birthday-celebration-bundle' => [
                'name_am' => 'የልደት ክብረ በዓል ጥቅል',
                'tagline_am' => 'ለልደት ቀንዋ ዝግጁ ኬክ እና ማስታወሻ።',
                'description_am' => 'የአንድ ኪሎ ግራም ቫኒላ እና በሪ ኬክ እና ቴዲ ድብ፣ ቾኮሌቶች እና ጆሮ ማዳመጫዎች እንደ ተጨማሪ።',
                'services' => [],
            ],
            'anniversary-romance-bundle' => [
                'name_am' => 'የበዓለ ሲመት ፍቅር ጥቅል',
                'tagline_am' => 'ክላሲክ ፍቅር ከግል ሽቶ ጋር።',
                'description_am' => 'በክላሲክ ማሸጊያ የአስራ ሁለት ሮዝ ስጦታ ሳጥን እና የቅንጦት ሽቶ ስብስብ፣ ተጨማሪ የፍቅር ስጦታዎች ጋር።',
                'services' => [],
            ],
        ];

        foreach ($translations as $slug => $translation) {
            $package = SurprisePackage::query()->where('slug', $slug)->first();
            if (! $package) {
                continue;
            }

            $canonicalOccasionServices = $package->occasion_services ?? [];
            $this->fillBlank($package, [
                'name_am' => $translation['name_am'],
                'tagline_am' => $translation['tagline_am'],
                'description_am' => $translation['description_am'],
                'occasion_services_am' => $this->onlyCanonical($services, $canonicalOccasionServices),
            ]);
        }
    }

    private function seedProducts(): void
    {
        $translations = [
            'red-rose-gift-box' => ['የቀይ ሮዝ ስጦታ ሳጥን', 'ትኩስ ቀይ ሮዝዎች እና ፕሪሚየም ቾኮሌቶች በውብ ማስታወሻ ሳጥን።'],
            'red-rose-bouquet' => ['የቀይ ሮዝ ጥንብ', 'በወርቅ ፊታ የተጠመጠኑ ሁለት ዳዘን ትኩስ ቀይ ሮዝዎች።'],
            'celebration-birthday-cake' => ['የልደት ክብረ በዓል ኬክ', 'አይቮሪ ክሬም፣ የነጭ ቾኮሌት ድሪፕ እና ትኩስ ወቅታዊ በሪዎች።'],
            'chocolate-gift-box' => ['የቾኮሌት ስጦታ ሳጥን', 'በዳግም ጥቅም ላይ በሚውል ጥቁር እና ወርቃማ ሳጥን ውስጥ የተለያዩ ጥራት ያላቸው ቾኮሌቶች።'],
            'luxury-perfume-set' => ['የቅንጦት ሽቶ ስብስብ', 'ለዕለት ተዕለት ልማዶች የተመረጠ የሽቶ ስብስብ።'],
            'cuddly-teddy-bear' => ['ለመያዝ የሚያምር ቴዲ ድብ', 'በጥልቅ ቀይ ሳቲን ሪባን የታሰረ ለስላሳ የማስታወሻ አሻንጉሊት።'],
            'wireless-headphones' => ['ገመድ አልባ የጆሮ ማዳመጫዎች', 'በቅንጦት ስጦታ ሳጥን ውስጥ የሚመጣ ሁለንተናዊ ድምፅ እና ምቾት።'],
            'leather-handbag' => ['የቆዳ የእጅ ቦርሳ', 'ለዕለት ተዕለት የተዋቀረ ዲዛይን እና የተቀለመ የወርቅ ማሰሪያዎች።'],
        ];
        $occasionLabels = $this->occasionTranslations();

        foreach ($translations as $slug => [$nameAm, $shortDescriptionAm]) {
            $product = Product::query()->with('category')->where('slug', $slug)->first();
            if (! $product) {
                continue;
            }

            $this->fillBlank($product, [
                'name_am' => $nameAm,
                'short_description_am' => $shortDescriptionAm,
                'description_am' => $shortDescriptionAm.' እያንዳንዱ የኪማ ስጦታ ጥራት ተረጋግጦ፣ በጥንቃቄ ታሽጎ እና ግላዊ በሆነ መልኩ በኢትዮጵያ ሁሉ ይደርሳል።',
                'occasions_am' => $this->onlyCanonical($occasionLabels, $product->occasions ?? []),
            ]);
        }

        $this->seedProductOptions();
    }

    private function seedProductOptions(): void
    {
        $translations = [
            'red-rose-gift-box' => [
                'Flower Count' => ['የሮዝ ብዛት', ['12 Roses' => 'አስራ ሁለት ሮዝ', '24 Roses' => 'ሃያ አራት ሮዝ', '36 Roses' => 'ሰላሳ ስድስት ሮዝ']],
                'Packaging' => ['ማሸጊያ', ['Classic Black' => 'ክላሲክ ጥቁር', 'Luxury Gold' => 'የቅንጦት ወርቅ']],
            ],
            'celebration-birthday-cake' => [
                'Cake Flavor' => ['የኬክ ጣዕም', ['Vanilla Berry' => 'ቫኒላ እና በሪ', 'Red Velvet' => 'ቀይ ቬልቬት', 'Chocolate Fudge' => 'የቾኮሌት ፋጅ']],
                'Size' => ['መጠን', ['1 KG' => '1 ኪ.ግ', '2 KG' => '2 ኪ.ግ']],
            ],
        ];

        foreach ($translations as $slug => $attributes) {
            $product = Product::query()->with('attributes.options')->where('slug', $slug)->first();
            if (! $product) {
                continue;
            }

            foreach ($product->attributes as $attribute) {
                $translation = $attributes[$attribute->name] ?? null;
                if (! $translation) {
                    continue;
                }

                $this->fillBlank($attribute, ['name_am' => $translation[0]]);
                foreach ($attribute->options as $option) {
                    $label = $translation[1][$option->label] ?? null;
                    if ($label) {
                        $this->fillBlank($option, ['label_am' => $label]);
                    }
                }
            }
        }
    }

    private function seedArtists(): void
    {
        $translations = [
            'teddy-afa' => ['ቴዲ አፋ', 'ቴዲ አፋ'],
            'lily-mehret' => ['ሊሊ መረት', 'ሊሊ'],
            'dawit-bekele' => ['ዳዊት በቀለ', 'ዳዊት ቢ.'],
        ];
        $services = $this->serviceTranslations();

        foreach ($translations as $slug => [$nameAm, $stageNameAm]) {
            $artist = Artist::query()->where('slug', $slug)->first();
            if (! $artist) {
                continue;
            }

            $this->fillBlank($artist, [
                'name_am' => $nameAm,
                'stage_name_am' => $stageNameAm,
                'bio_am' => "{$nameAm} ሞቅ ያለ እና የማይረሳ ተሞክሮዎችን ከኢትዮጵያዊ መንፈስ ጋር ይፈጥራሉ። ለግላዊ ሰላምታዎች፣ ለቀረቡ ትዕይንቶች እና ለሙሉ የክብረ በዓል ተሳትፎ ዝግጁ ናቸው።",
                'available_services_am' => $this->onlyCanonical($services, $artist->available_services ?? []),
            ]);
        }
    }

    private function seedArtistServices(): void
    {
        foreach ($this->serviceTranslations() as $name => $translation) {
            $service = ArtistService::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
            if ($service) {
                $this->fillBlank($service, ['name_am' => $translation]);
            }
        }
    }

    private function seedOccasions(): void
    {
        $translations = [
            'wedding' => ['ሰርግ', 'ለሙሽራው እና ለቤተሰቦቻቸው ውብ ስጦታዎች፣ የተስተካከሉ ጥቅሎች እና ግላዊ የአርቲስት ቅጽበቶች።'],
            'holiday' => ['በዓል', 'ለበዓላት እና ለቤተሰብ ስብሰባዎች የሚሆኑ ሞቅ ያሉ ስጦታዎች እና ቀላል የክብረ በዓል አማራጮች።'],
            'birthday' => ['ልደት', 'ለሁሉም ዕድሜዎች የሚሆኑ ኬኮች፣ ማስታወሻዎች እና የአርቲስት የልደት ድንገተኛ ደስታዎች።'],
            'anniversary' => ['በዓለ ሲመት', 'ለፍቅር ወቅቶች አበቦች፣ የማስታወስ ስጦታዎች እና የቀረበ ትዕይንቶች።'],
        ];

        foreach ($translations as $slug => [$nameAm, $descriptionAm]) {
            $occasion = Occasion::query()->where('slug', $slug)->first();
            if ($occasion) {
                $this->fillBlank($occasion, ['name_am' => $nameAm, 'description_am' => $descriptionAm]);
            }
        }
    }

    private function seedMoments(): void
    {
        $translations = [
            'A Birthday Across Borders' => [
                'title_am' => 'በድንበሮች የሚሻገር ልደት', 'customer_name_am' => 'ቤቴል ቲ.',
                'customer_location_am' => 'ዋሽንግተን ዲ.ሲ.', 'recipient_city_am' => 'አዲስ አበባ',
                'quote_am' => 'ኪማ የእናቴን ልደት በእውነት ልዩ አደረገው። ዘፈኑ ሁላችንንም እስከ እንባ አደረሰን።',
            ],
            'The Sweetest Homecoming' => [
                'title_am' => 'የሚጣፍጥ አቀባበል', 'customer_name_am' => 'መሰረት ኬ.',
                'customer_location_am' => 'ቶሮንቶ፣ ካናዳ', 'recipient_city_am' => 'ሐዋሳ',
                'quote_am' => 'አስደናቂ አገልግሎት! ድንገተኛ ደስታው ፍጹም ነበር እና አደራረሱ በሰዓቱ ነበር።',
            ],
            'A Night to Remember' => [
                'title_am' => 'ለመዘከር የሚቀር ሌሊት', 'customer_name_am' => 'ዳኒኤል ጂ.',
                'customer_location_am' => 'ለንደን፣ ዩናይትድ ኪንግደም', 'recipient_city_am' => 'አዲስ አበባ',
                'quote_am' => 'ከኢትዮጵያ ቤተሰብ ጋር የተገናኘሁበት አስደሳች መንገድ ነው። እያንዳንዱ ዝርዝር ግላዊ ተሰማ።',
            ],
        ];

        foreach ($translations as $title => $values) {
            $moment = TestimonialShowcase::query()->where('title', $title)->first();
            if ($moment) {
                $this->fillBlank($moment, $values);
            }
        }
    }

    /** @return array<string, string> */
    private function occasionTranslations(): array
    {
        return [
            'Birthday' => 'ልደት',
            'Anniversary' => 'በዓለ ሲመት',
            'Holiday' => 'በዓል',
            'Special Occasion' => 'ልዩ ቅጽበት',
            'Graduation' => 'ምርቃት',
            'Wedding' => 'ሰርግ',
            'New Baby' => 'አዲስ ሕፃን',
            'Just Because' => 'ያለ ልዩ ምክንያት',
            'Get Well Soon' => 'ፈጥነህ ጤና ይመለስ',
        ];
    }

    /** @return array<string, string> */
    private function serviceTranslations(): array
    {
        return [
            'Premium gift wrapping' => 'ፕሪሚየም ስጦታ ማሸጊያ',
            'Premium gift packaging' => 'ፕሪሚየም ስጦታ ማሸጊያ',
            'Luxury gift packaging' => 'የቅንጦት ስጦታ ማሸጊያ',
            'Personalized greeting card' => 'ግላዊ የተላበሰ የእንኳን ደስ ያለዎት ካርድ',
            'Handwritten letter' => 'በእጅ የተጻፈ ደብዳቤ',
            'Delivery person only' => 'ከአርቲስት ውጪ፣ በአደራረስ ሰራተኛ ብቻ',
            'Celebrity greeting or performance' => 'የታዋቂ ሰው ሰላምታ ወይም ትዕይንት',
            'Photo and video capture' => 'የፎቶ እና የቪዲዮ ቀረፃ',
            'Full celebrity appearance' => 'የታዋቂ ሰው ሙሉ ተሳትፎ',
            'Custom packaging and decoration' => 'ብጁ ማሸጊያ እና ማስዋብ',
            'Delivery photo proof' => 'የመስጠት ፎቶ ማረጋገጫ',
            'Luxury gift presentation' => 'የቅንጦት ስጦታ አቀራረብ',
            'Personal artist greeting' => 'የአርቲስት ግላዊ ሰላምታ',
            'Live song or message' => 'ቀጥታ ዘፈን ወይም መልዕክት',
            'Photo and video proof' => 'የፎቶ እና የቪዲዮ ማረጋገጫ',
            'Dedicated event coordinator' => 'ለዝግጅቱ የተመደበ አስተባባሪ',
            'Full Event Appearance' => 'የዝግጅቱ ሙሉ ተሳትፎ',
            'Full artist appearance' => 'የአርቲስት ሙሉ ተሳትፎ',
            'Custom venue decoration' => 'የዝግጅት ቦታ ብጁ ማስዋብ',
            'Premium photo and film coverage' => 'ፕሪሚየም የፎቶ እና የፊልም ሽፋን',
            'Live Song Performance' => 'የቀጥታ ዘፈን ትዕይንት',
            'Personal Greeting & Gift Handover' => 'ግላዊ ሰላምታ እና ስጦታ ማድረስ',
            'Personalized Comedy Message' => 'ግላዊ የተላበሰ የቀልድ መልዕክት',
        ];
    }

    /** @return array<string, string> */
    private function onlyCanonical(array $translations, array $canonicalValues): array
    {
        return array_intersect_key($translations, array_flip($canonicalValues));
    }

    /** @param array<string, mixed> $values */
    private function fillBlank(Model $model, array $values): void
    {
        $updates = [];
        foreach ($values as $key => $value) {
            if (blank($model->getAttribute($key)) && filled($value)) {
                $updates[$key] = $value;
            }
        }

        if ($updates !== []) {
            $model->forceFill($updates)->save();
        }
    }
}
