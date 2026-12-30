import type { Artist, Category, Moment, Occasion, Product, SurprisePackage } from '@/Types';
import { storeDateInput } from '@/Lib/dateLocale';

export const demoCategories: Category[] = [
    { id: 1, name: 'Flowers & Bouquets', slug: 'flowers-bouquets', image: '/images/red-rose-bouquet.jpg', description: 'Fresh flowers, arranged by hand.' },
    { id: 2, name: 'Cakes & Bakery', slug: 'cakes-bakery', image: '/images/birthday-cake.jpg', description: 'Celebration cakes made to remember.' },
    { id: 3, name: 'Perfumes & Cosmetics', slug: 'perfumes-cosmetics', image: '/images/perfume-set.jpg', description: 'Signature scents and self-care.' },
    { id: 4, name: 'Chocolates & Sweets', slug: 'chocolates-sweets', image: '/images/chocolate-gift-box.jpg', description: 'Fine chocolates and sweet treats.' },
    { id: 5, name: 'Electronics & Gadgets', slug: 'electronics-gadgets', image: '/images/headphones.jpg', description: 'Useful technology, beautifully gifted.' },
    { id: 6, name: 'Fashion & Accessories', slug: 'fashion-accessories', image: '/images/handbag.jpg', description: 'Timeless style and keepsakes.' },
];

const roseOptions = [
    { id: 101, name: 'Flower Count', required: true, options: [
        { id: 1011, label: '12 Roses', extraPriceEtb: 0, extraPriceUsd: 0 },
        { id: 1012, label: '24 Roses', extraPriceEtb: 500, extraPriceUsd: 9 },
        { id: 1013, label: '36 Roses', extraPriceEtb: 1000, extraPriceUsd: 18 },
    ] },
    { id: 102, name: 'Packaging', required: true, options: [
        { id: 1021, label: 'Classic Black', extraPriceEtb: 0, extraPriceUsd: 0 },
        { id: 1022, label: 'Luxury Gold', extraPriceEtb: 350, extraPriceUsd: 6 },
    ] },
];

const cakeOptions = [
    { id: 201, name: 'Cake Flavor', required: true, options: [
        { id: 2011, label: 'Vanilla Berry', extraPriceEtb: 0, extraPriceUsd: 0 },
        { id: 2012, label: 'Red Velvet', extraPriceEtb: 150, extraPriceUsd: 3 },
        { id: 2013, label: 'Chocolate Fudge', extraPriceEtb: 150, extraPriceUsd: 3 },
    ] },
    { id: 202, name: 'Size', required: true, options: [
        { id: 2021, label: '1 KG', extraPriceEtb: 0, extraPriceUsd: 0 },
        { id: 2022, label: '2 KG', extraPriceEtb: 850, extraPriceUsd: 15 },
    ] },
];

const product = (value: Partial<Product> & Pick<Product, 'id' | 'slug' | 'name' | 'category' | 'categorySlug' | 'priceEtb' | 'priceUsd' | 'image'>): Product => ({
    sku: `KG-${value.id}`,
    shortDescription: value.shortDescription ?? 'A thoughtful Kima gift, quality checked and carefully packaged.',
    description: value.description ?? 'Make their day unforgettable with this carefully selected Kima gift. Every order is quality checked, elegantly packaged, and delivered with a personal touch anywhere in Ethiopia.',
    gallery: [value.image],
    rating: 4.8,
    reviews: 24,
    stock: 25,
    featured: true,
    occasions: ['Birthday', 'Anniversary', 'Holiday', 'Special Occasion'],
    attributes: [],
    ...value,
});

export const demoProducts: Product[] = [
    product({ id: 1, slug: 'red-rose-gift-box', name: 'Red Rose Gift Box', category: 'Flowers & Bouquets', categorySlug: 'flowers-bouquets', priceEtb: 1650, priceUsd: 29.99, compareAtEtb: 1950, compareAtUsd: 34.99, image: '/images/red-rose-gift-box.jpg', gallery: ['/images/red-rose-gift-box.jpg', '/images/red-rose-bouquet.jpg', '/images/chocolate-gift-box.jpg', '/images/hero-surprise.jpg'], shortDescription: 'Fresh red roses and premium chocolates in an elegant keepsake box.', description: 'A timeless expression of love and care. Our Red Rose Gift Box combines long-lasting fresh roses with assorted premium chocolates, elegant packaging, and a personalized greeting card.', attributes: roseOptions, rating: 4.8, reviews: 124 }),
    product({ id: 2, slug: 'red-rose-bouquet', name: 'Red Rose Bouquet', category: 'Flowers & Bouquets', categorySlug: 'flowers-bouquets', priceEtb: 1850, priceUsd: 32, image: '/images/red-rose-bouquet.jpg', shortDescription: 'Two dozen fresh red roses, wrapped by hand with a gold ribbon.', rating: 4.9, reviews: 86 }),
    product({ id: 3, slug: 'celebration-birthday-cake', name: 'Celebration Birthday Cake', category: 'Cakes & Bakery', categorySlug: 'cakes-bakery', priceEtb: 1950, priceUsd: 34, image: '/images/birthday-cake.jpg', gallery: ['/images/birthday-cake.jpg', '/images/hero-surprise.jpg', '/images/red-rose-bouquet.jpg'], shortDescription: 'Ivory cream, white chocolate drip, and fresh seasonal berries.', attributes: cakeOptions, rating: 4.9, reviews: 98 }),
    product({ id: 4, slug: 'chocolate-gift-box', name: 'Chocolate Gift Box', category: 'Chocolates & Sweets', categorySlug: 'chocolates-sweets', priceEtb: 900, priceUsd: 16, image: '/images/chocolate-gift-box.jpg', shortDescription: 'Assorted fine chocolates in a reusable black and gold gift box.', rating: 4.7, reviews: 72 }),
    product({ id: 5, slug: 'luxury-perfume-set', name: 'Luxury Perfume Set', category: 'Perfumes & Cosmetics', categorySlug: 'perfumes-cosmetics', priceEtb: 1750, priceUsd: 31, image: '/images/perfume-set.jpg', shortDescription: 'A refined fragrance collection for their everyday rituals.', rating: 4.8, reviews: 64 }),
    product({ id: 6, slug: 'cuddly-teddy-bear', name: 'Cuddly Teddy Bear', category: 'Fashion & Accessories', categorySlug: 'fashion-accessories', priceEtb: 750, priceUsd: 13, image: '/images/teddy-bear.jpg', shortDescription: 'A soft keepsake companion tied with a deep red satin bow.', occasions: ['Birthday', 'Holiday', 'Special Occasion'], rating: 4.9, reviews: 51 }),
    product({ id: 7, slug: 'wireless-headphones', name: 'Wireless Headphones', category: 'Electronics & Gadgets', categorySlug: 'electronics-gadgets', priceEtb: 2750, priceUsd: 49, image: '/images/headphones.jpg', shortDescription: 'Immersive sound and all-day comfort in a luxury gift box.', occasions: ['Birthday', 'Graduation', 'Holiday'], rating: 4.7, reviews: 43 }),
    product({ id: 8, slug: 'leather-handbag', name: 'Leather Handbag', category: 'Fashion & Accessories', categorySlug: 'fashion-accessories', priceEtb: 2200, priceUsd: 39, image: '/images/handbag.jpg', shortDescription: 'Structured everyday elegance with polished gold hardware.', occasions: ['Birthday', 'Anniversary', 'Wedding'], rating: 4.8, reviews: 37 }),
];

type DemoPackage = Omit<SurprisePackage, 'deliveryFeeEtb' | 'deliveryFeeUsd' | 'defaultArtistService'>
    & Partial<Pick<SurprisePackage, 'deliveryFeeEtb' | 'deliveryFeeUsd' | 'defaultArtistService'>>;

function demoPackageList(values: DemoPackage[]): SurprisePackage[] {
    return values.map((value) => {
        const { deliveryFeeEtb, deliveryFeeUsd, defaultArtistService, ...record } = value;
        const tierDefault = value.tier === 'vip'
            ? { id: 2, name: 'Personal Greeting & Gift Handover', reference: 'personal-greeting-gift-handover' }
            : value.tier === 'vvip'
                ? { id: 1, name: 'Live Song Performance', reference: 'live-song-performance' }
                : null;
        return {
            ...record,
            deliveryFeeEtb: deliveryFeeEtb ?? (value.type === 'gift_bundle' ? 100 : 0),
            deliveryFeeUsd: deliveryFeeUsd ?? (value.type === 'gift_bundle' ? 2 : 0),
            defaultArtistService: defaultArtistService === undefined ? tierDefault : defaultArtistService,
        };
    });
}

export const demoPackages = demoPackageList([
    { id: 1, slug: 'standard-surprise', name: 'Standard Surprise', type: 'service_tier', tier: 'standard', tagline: 'Beautifully simple. Thoughtfully delivered.', description: 'A simple and affordable way to make someone feel special.', priceEtb: 500, priceUsd: 9, occasionServices: ['Delivery person only', 'Premium gift packaging', 'Handwritten letter', 'Delivery photo proof'], popular: false },
    { id: 2, slug: 'vip-surprise', name: 'VIP Surprise', type: 'service_tier', tier: 'vip', tagline: 'A memorable moment with an Ethiopian artist.', description: 'A memorable surprise with an Ethiopian artist.', priceEtb: 2500, priceUsd: 45, occasionServices: ['Celebrity greeting or performance', 'Luxury gift packaging', 'Handwritten letter', 'Photo and video capture'], popular: true },
    { id: 3, slug: 'vvip-surprise', name: 'VVIP Surprise', type: 'service_tier', tier: 'vvip', tagline: 'An exclusive celebration, directed around them.', description: 'An exclusive celebration for an unforgettable experience.', priceEtb: 7500, priceUsd: 135, occasionServices: ['Dedicated event coordinator', 'Full celebrity appearance', 'Custom packaging and decoration', 'Premium photo and film coverage'], popular: false },
]);

/** Complete starter bundles for the four general occasions in the preview catalog. */
export const demoGeneralPackages = demoPackageList([
    {
        id: 11, slug: 'wedding-elegance-bundle', name: 'Wedding Elegance Bundle', type: 'gift_bundle', tier: null,
        tagline: 'Timeless flowers and a keepsake for the couple.', description: 'A curated bouquet and leather keepsake, with configurable roses available as an extra.',
        priceEtb: 1200, priceUsd: 22, occasionServices: [], popular: true,
        includedItems: [
            { id: 1101, productId: 2, quantity: 1, options: {} },
            { id: 1102, productId: 8, quantity: 1, options: {} },
        ],
    },
    {
        id: 12, slug: 'holiday-sharing-bundle', name: 'Holiday Sharing Bundle', type: 'gift_bundle', tier: null,
        tagline: 'Simple gifts for sharing the moment.', description: 'Chocolates and a cuddly keepsake, with additional holiday gifts available separately.',
        priceEtb: 600, priceUsd: 11, occasionServices: [], popular: false,
        includedItems: [
            { id: 1103, productId: 4, quantity: 1, options: {} },
            { id: 1104, productId: 6, quantity: 1, options: {} },
        ],
    },
    {
        id: 13, slug: 'birthday-celebration-bundle', name: 'Birthday Celebration Bundle', type: 'gift_bundle', tier: null,
        tagline: 'A cake and keepsake ready for their day.', description: 'A one-kilogram vanilla berry cake and teddy bear, with chocolates and headphones available as extras.',
        priceEtb: 800, priceUsd: 14, occasionServices: [], popular: true,
        includedItems: [
            { id: 1105, productId: 3, quantity: 1, options: { 201: 2011, 202: 2021 } },
            { id: 1106, productId: 6, quantity: 1, options: {} },
        ],
    },
    {
        id: 14, slug: 'anniversary-romance-bundle', name: 'Anniversary Romance Bundle', type: 'gift_bundle', tier: null,
        tagline: 'Classic romance with a personal fragrance.', description: 'A twelve-rose gift box in classic packaging and a luxury perfume set, with more romantic gifts available separately.',
        priceEtb: 1000, priceUsd: 18, occasionServices: [], popular: true,
        includedItems: [
            { id: 1107, productId: 1, quantity: 1, options: { 101: 1011, 102: 1021 } },
            { id: 1108, productId: 5, quantity: 1, options: {} },
        ],
    },
]);

const dateAfter = (days: number) => storeDateInput(new Date(Date.now() + days * 86400000));

export const demoArtists: Artist[] = [
    {
        id: 1, slug: 'teddy-afa', name: 'Teddy Afa', stageName: 'Teddy Afa', role: 'musician',
        bio: 'Teddy creates warm, unforgettable musical moments with a distinctly Ethiopian spirit. From an intimate birthday song to a full event appearance, every performance is shaped around your person and their story.',
        avatar: '/images/ethiopian-artist.jpg', previewVideoUrl: null, feeEtb: 1500, feeUsd: 27,
        services: ['Live Song Performance', 'Personal Greeting & Gift Handover', 'Full Event Appearance'],
        serviceOffers: [
            { id: 101, serviceId: 1, name: 'Live Song Performance', reference: 'live-song-performance', priceEtb: 3500, priceUsd: 63 },
            { id: 102, serviceId: 2, name: 'Personal Greeting & Gift Handover', reference: 'personal-greeting-gift-handover', priceEtb: 1500, priceUsd: 27 },
            { id: 103, serviceId: 3, name: 'Full Event Appearance', reference: 'full-event-appearance', priceEtb: 7500, priceUsd: 135 },
        ],
        available: true, featured: true, unavailableDates: [dateAfter(3)],
    },
    {
        id: 2, slug: 'lily-mehret', name: 'Lily Mehret', stageName: 'Lily', role: 'musician',
        bio: 'Lily brings soulful vocals and genuine warmth to birthdays, anniversaries, and family celebrations. Her personalized greetings make distance feel a little smaller.',
        avatar: '/images/artist-lily.jpg', previewVideoUrl: null, feeEtb: 1200, feeUsd: 22,
        services: ['Live Song Performance', 'Personal Greeting & Gift Handover'],
        serviceOffers: [
            { id: 201, serviceId: 1, name: 'Live Song Performance', reference: 'live-song-performance', priceEtb: 3000, priceUsd: 54 },
            { id: 202, serviceId: 2, name: 'Personal Greeting & Gift Handover', reference: 'personal-greeting-gift-handover', priceEtb: 1200, priceUsd: 22 },
        ],
        available: true, featured: true, unavailableDates: [dateAfter(6)],
    },
    {
        id: 3, slug: 'dawit-bekele', name: 'Dawit Bekele', stageName: 'Dawit B.', role: 'comedian',
        bio: 'Dawit combines quick wit, heartfelt storytelling, and personalized comedy to turn an ordinary gift handover into a story they will retell for years.',
        avatar: '/images/artist-dawit.jpg', previewVideoUrl: null, feeEtb: 1500, feeUsd: 27,
        services: ['Personalized Comedy Message', 'Full Event Appearance', 'Personal Greeting & Gift Handover'],
        serviceOffers: [
            { id: 301, serviceId: 4, name: 'Personalized Comedy Message', reference: 'personalized-comedy-message', priceEtb: 2500, priceUsd: 45 },
            { id: 302, serviceId: 3, name: 'Full Event Appearance', reference: 'full-event-appearance', priceEtb: 5000, priceUsd: 90 },
            { id: 303, serviceId: 2, name: 'Personal Greeting & Gift Handover', reference: 'personal-greeting-gift-handover', priceEtb: 1500, priceUsd: 27 },
        ],
        available: true, featured: true, unavailableDates: [dateAfter(8)],
    },
];

export const demoOccasions: Occasion[] = [
    {
        id: 1, name: 'Wedding', slug: 'wedding', image: '/images/hero-surprise.jpg', featured: true, sortOrder: 1,
        description: 'Elegant gifts, coordinated bundles, and personal artist moments for the couple and their families.',
        packageCount: 1, startingPriceEtb: 1200, startingPriceUsd: 22,
        productIds: [1, 2, 8], packageIds: [11], artistIds: [1, 2],
    },
    {
        id: 2, name: 'Holiday', slug: 'holiday', image: '/images/chocolate-gift-box.jpg', featured: true, sortOrder: 2,
        description: 'Warm, ready-to-share gifts and simpler celebration bundles for holidays and family gatherings.',
        packageCount: 1, startingPriceEtb: 600, startingPriceUsd: 11,
        productIds: [4, 6, 7, 5], packageIds: [12], artistIds: [3, 2],
    },
    {
        id: 3, name: 'Birthday', slug: 'birthday', image: '/images/birthday-cake.jpg', featured: true, sortOrder: 3,
        description: 'Cakes, keepsakes, and artist-assisted surprise bundles for birthdays at every age.',
        packageCount: 1, startingPriceEtb: 800, startingPriceUsd: 14,
        productIds: [3, 6, 4, 7], packageIds: [13], artistIds: [1, 2, 3],
    },
    {
        id: 4, name: 'Anniversary', slug: 'anniversary', image: '/images/red-rose-bouquet.jpg', featured: true, sortOrder: 4,
        description: 'Romantic flowers, thoughtful keepsake bundles, and intimate performances for your shared story.',
        packageCount: 1, startingPriceEtb: 1000, startingPriceUsd: 18,
        productIds: [1, 2, 5, 8], packageIds: [14], artistIds: [1, 2],
    },
];

// Preview-only holiday examples. Production records are managed in Filament;
// these samples make the occasion-bundle flow reviewable without a PHP server.
export const demoHolidayCategories: Category[] = [
    { id: 101, name: 'Holiday Food & Family Gifts', slug: 'holiday-food-family', image: '/images/holiday-sheep.jpg', description: 'Shared holiday food and family gifts.' },
    { id: 102, name: 'Beverages', slug: 'beverages', image: '/images/holiday-beverage.jpg', description: 'Drinks for celebrating together.' },
];

const holidayCakeOptions = [{ id: 901, name: 'Cake Size', required: true, options: [
    { id: 9011, label: '1 KG', extraPriceEtb: 0, extraPriceUsd: 0 },
    { id: 9012, label: '2 KG', extraPriceEtb: 850, extraPriceUsd: 15 },
] }];

const holidayProduct = (value: Parameters<typeof product>[0]): Product => product({
    sku: `KG-HOL-${String(value.id - 100).padStart(3, '0')}`,
    rating: 0,
    reviews: 0,
    description: value.description ?? value.shortDescription,
    ...value,
});

export const demoHolidayProducts: Product[] = [
    holidayProduct({ id: 101, slug: 'holiday-sheep', name: 'Holiday Sheep', category: 'Holiday Food & Family Gifts', categorySlug: 'holiday-food-family', priceEtb: 6500, priceUsd: 120, image: '/images/holiday-sheep.jpg', shortDescription: 'A carefully selected sheep for a shared holiday meal.', featured: false, occasions: ['Gena', 'Holiday'] }),
    holidayProduct({ id: 102, slug: 'holiday-hen', name: 'Holiday Hen', category: 'Holiday Food & Family Gifts', categorySlug: 'holiday-food-family', priceEtb: 1800, priceUsd: 32, image: '/images/holiday-hen.jpg', shortDescription: 'A farm-fresh hen for the family celebration.', featured: false, occasions: ['Gena', 'Eid al-Fitr', 'Holiday'] }),
    holidayProduct({ id: 103, slug: 'farm-eggs-30', name: 'Farm Eggs (30)', category: 'Holiday Food & Family Gifts', categorySlug: 'holiday-food-family', priceEtb: 900, priceUsd: 16, image: '/images/holiday-eggs.jpg', shortDescription: 'Thirty fresh farm eggs, packed for safe delivery.', featured: false, occasions: ['Gena', 'Eid al-Fitr', 'Holiday'] }),
    holidayProduct({ id: 104, slug: 'cooking-oil-5-litres', name: 'Cooking Oil (5 Litres)', category: 'Holiday Food & Family Gifts', categorySlug: 'holiday-food-family', priceEtb: 2400, priceUsd: 43, image: '/images/holiday-oil.jpg', shortDescription: 'One five-litre bottle of cooking oil for holiday cooking.', featured: false, occasions: ['Gena', 'Eid al-Fitr', 'Holiday'] }),
    holidayProduct({ id: 105, slug: 'holiday-celebration-cake', name: 'Holiday Celebration Cake', category: 'Cakes & Bakery', categorySlug: 'cakes-bakery', priceEtb: 1950, priceUsd: 34, image: '/images/birthday-cake.jpg', shortDescription: 'A celebration cake with a choice of one or two kilograms.', featured: false, occasions: ['Gena', 'Eid al-Fitr', 'Holiday'], attributes: holidayCakeOptions }),
    holidayProduct({ id: 106, slug: 'assorted-holiday-sweets', name: 'Assorted Holiday Sweets', category: 'Chocolates & Sweets', categorySlug: 'chocolates-sweets', priceEtb: 750, priceUsd: 14, image: '/images/chocolate-gift-box.jpg', shortDescription: 'A shareable box of sweets for guests and family.', featured: false, occasions: ['Gena', 'Eid al-Fitr', 'Holiday'] }),
    holidayProduct({ id: 107, slug: 'celebration-beverage', name: 'Celebration Beverage', category: 'Beverages', categorySlug: 'beverages', priceEtb: 600, priceUsd: 11, image: '/images/holiday-beverage.jpg', shortDescription: 'A chilled beverage to add to the holiday table.', featured: false, occasions: ['Gena', 'Eid al-Fitr', 'Holiday'] }),
];

export const demoHolidayPackages = demoPackageList([
    {
        id: 201, slug: 'gena-basic-bundle', name: 'Gena / Christmas Basic Bundle', type: 'gift_bundle', tier: null,
        tagline: 'Simple holiday favorites for sharing.', description: 'Farm eggs, assorted sweets, and a chilled beverage for a simple Gena gathering.',
        priceEtb: 500, priceUsd: 9, occasionServices: [], popular: false,
        includedItems: [
            { id: 2001, productId: 103, quantity: 1, options: {} },
            { id: 2002, productId: 106, quantity: 1, options: {} },
            { id: 2003, productId: 107, quantity: 1, options: {} },
        ],
    },
    {
        id: 202, slug: 'gena-gold-bundle', name: 'Gena / Christmas Gold Bundle', type: 'gift_bundle', tier: null,
        tagline: 'A shared Ethiopian Christmas table, coordinated for you.', description: 'Preselected family foods and a one-kilogram cake, with room for extra sweets and drinks.',
        priceEtb: 1000, priceUsd: 18, occasionServices: [], popular: true,
        includedItems: [
            { id: 2004, productId: 101, quantity: 1, options: {} },
            { id: 2005, productId: 102, quantity: 1, options: {} },
            { id: 2006, productId: 103, quantity: 1, options: {} },
            { id: 2007, productId: 104, quantity: 1, options: {} },
            { id: 2008, productId: 105, quantity: 1, options: { 901: 9011 } },
        ],
    },
    {
        id: 203, slug: 'gena-platinum-bundle', name: 'Gena / Christmas Platinum Bundle', type: 'gift_bundle', tier: null,
        tagline: 'A generous Gena table with every family favorite.', description: 'Family foods, extra eggs, a two-kilogram cake, sweets, and a beverage for a larger celebration.',
        priceEtb: 2000, priceUsd: 36, occasionServices: [], popular: true,
        includedItems: [
            { id: 2009, productId: 101, quantity: 1, options: {} },
            { id: 2010, productId: 102, quantity: 1, options: {} },
            { id: 2011, productId: 103, quantity: 2, options: {} },
            { id: 2012, productId: 104, quantity: 1, options: {} },
            { id: 2013, productId: 105, quantity: 1, options: { 901: 9012 } },
            { id: 2014, productId: 106, quantity: 1, options: {} },
            { id: 2015, productId: 107, quantity: 1, options: {} },
        ],
    },
    {
        id: 204, slug: 'eid-al-fitr-basic-bundle', name: 'Eid al-Fitr Basic Bundle', type: 'gift_bundle', tier: null,
        tagline: 'Eid essentials with a cake and chilled drinks.', description: 'Farm eggs, a one-kilogram celebration cake, and a beverage for an intimate Eid gathering.',
        priceEtb: 500, priceUsd: 9, occasionServices: [], popular: false,
        includedItems: [
            { id: 2016, productId: 103, quantity: 1, options: {} },
            { id: 2017, productId: 105, quantity: 1, options: { 901: 9011 } },
            { id: 2018, productId: 107, quantity: 1, options: {} },
        ],
    },
    {
        id: 205, slug: 'eid-al-fitr-gold-bundle', name: 'Eid al-Fitr Gold Bundle', type: 'gift_bundle', tier: null,
        tagline: 'A generous Eid table with family favorites.', description: 'Family food, a two-kilogram cake, sweets, and a beverage, with additional gifts welcome.',
        priceEtb: 1200, priceUsd: 22, occasionServices: [], popular: true,
        includedItems: [
            { id: 2019, productId: 102, quantity: 1, options: {} },
            { id: 2020, productId: 103, quantity: 2, options: {} },
            { id: 2021, productId: 104, quantity: 1, options: {} },
            { id: 2022, productId: 105, quantity: 1, options: { 901: 9012 } },
            { id: 2023, productId: 106, quantity: 1, options: {} },
            { id: 2024, productId: 107, quantity: 1, options: {} },
        ],
    },
    {
        id: 206, slug: 'eid-al-fitr-platinum-bundle', name: 'Eid al-Fitr Platinum Bundle', type: 'gift_bundle', tier: null,
        tagline: 'An abundant Eid table with chocolate gifts.', description: 'Family food, extra eggs, a two-kilogram cake, sweets, a beverage, and a premium chocolate gift box.',
        priceEtb: 2000, priceUsd: 36, occasionServices: [], popular: true,
        includedItems: [
            { id: 2025, productId: 102, quantity: 1, options: {} },
            { id: 2026, productId: 103, quantity: 2, options: {} },
            { id: 2027, productId: 104, quantity: 1, options: {} },
            { id: 2028, productId: 105, quantity: 1, options: { 901: 9012 } },
            { id: 2029, productId: 106, quantity: 1, options: {} },
            { id: 2030, productId: 107, quantity: 1, options: {} },
            { id: 2031, productId: 4, quantity: 1, options: {} },
        ],
    },
]);

export const demoHolidayOccasions: Occasion[] = [
    {
        id: 101, name: 'Gena / Christmas', slug: 'gena', image: '/images/gena-poster.jpg', video: '/media/kima-hero.mp4', featured: true, sortOrder: 5,
        description: 'An Orthodox Christmas collection with family foods, cake, and three configurable holiday gift bundles.',
        packageCount: 3, startingPriceEtb: 500, startingPriceUsd: 9,
        productIds: [101, 102, 103, 104, 105, 106, 107, 3, 4], packageIds: [201, 202, 203], artistIds: [1, 2, 3],
    },
    {
        id: 102, name: 'Eid al-Fitr', slug: 'eid-al-fitr', image: '/images/eid-poster.jpg', video: '/media/kima-hero.mp4', featured: true, sortOrder: 6,
        description: 'A Muslim holiday collection with shared food, sweets, beverages, and three configurable family gift bundles.',
        packageCount: 3, startingPriceEtb: 500, startingPriceUsd: 9,
        productIds: [102, 103, 104, 105, 106, 107, 4], packageIds: [204, 205, 206], artistIds: [1, 2, 3],
    },
];

export const demoMoments: Moment[] = [
    { id: 1, title: 'A Birthday Across Borders', customerName: 'Bethel T.', customerLocation: 'Washington, D.C.', recipientCity: 'Addis Ababa', tier: 'vip', artistName: 'Teddy Afa', quote: 'Kima made my mother’s birthday feel truly special. The song brought us all to tears.', rating: 5, mediaType: 'photo', media: '/images/hero-surprise.jpg', featured: true },
    { id: 2, title: 'The Sweetest Homecoming', customerName: 'Meseret K.', customerLocation: 'Toronto, Canada', recipientCity: 'Hawassa', tier: 'standard', artistName: null, quote: 'Amazing service! The surprise was perfect and delivery was right on time.', rating: 5, mediaType: 'photo', media: '/images/red-rose-bouquet.jpg', featured: true },
    { id: 3, title: 'A Night to Remember', customerName: 'Daniel G.', customerLocation: 'London, UK', recipientCity: 'Addis Ababa', tier: 'vvip', artistName: 'Lily Mehret', quote: 'A wonderful way to stay connected with family in Ethiopia. Every detail felt personal.', rating: 5, mediaType: 'photo', media: '/images/ethiopian-artist.jpg', videoUrl: null, featured: true },
    { id: 4, title: 'Her Best Birthday Yet', customerName: 'Hana S.', customerLocation: 'Addis Ababa', recipientCity: 'Addis Ababa', tier: 'vip', artistName: 'Teddy Afa', quote: 'The cake, flowers, and music were all perfectly coordinated.', rating: 5, mediaType: 'photo', media: '/images/birthday-cake.jpg', featured: true },
    { id: 5, title: 'Love, Delivered', customerName: 'Samuel A.', customerLocation: 'Dubai, UAE', recipientCity: 'Adama', tier: 'standard', artistName: null, quote: 'I could see her smile even from thousands of miles away.', rating: 5, mediaType: 'photo', media: '/images/red-rose-gift-box.jpg', featured: false },
    { id: 6, title: 'Just Because', customerName: 'Meron D.', customerLocation: 'Ottawa, Canada', recipientCity: 'Bahir Dar', tier: 'vip', artistName: 'Lily Mehret', quote: 'It was thoughtful, beautiful, and completely surprise-filled.', rating: 5, mediaType: 'photo', media: '/images/artist-lily.jpg', featured: false },
];

export const demoTestimonials = [
    { quote: 'Kima Gifts made my mother’s birthday truly special. Thank you!', name: 'Bethel T.', location: 'Washington, D.C.', initials: 'BT' },
    { quote: 'Amazing service! The surprise was perfect and delivery was on time.', name: 'Meseret K.', location: 'Toronto, Canada', initials: 'MK' },
    { quote: 'A wonderful way to stay connected with family in Ethiopia.', name: 'Daniel G.', location: 'London, UK', initials: 'DG' },
];
