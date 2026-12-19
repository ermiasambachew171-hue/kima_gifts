import type { Addon, Artist, Category, Moment, Occasion, Product, SurprisePackage } from '@/Types';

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

export const demoPackages: SurprisePackage[] = [
    { id: 1, slug: 'standard-surprise', name: 'Standard Surprise', tier: 'standard', tagline: 'Beautifully simple. Thoughtfully delivered.', description: 'A simple and affordable way to make someone feel special.', priceEtb: 500, priceUsd: 9, includedServices: ['Premium gift wrapping', 'Personalized greeting card', 'Delivery photo proof'], requiresArtist: false, popular: false },
    { id: 2, slug: 'vip-surprise', name: 'VIP Surprise', tier: 'vip', tagline: 'A memorable moment with an Ethiopian artist.', description: 'A memorable surprise with an Ethiopian artist.', priceEtb: 2500, priceUsd: 45, includedServices: ['Luxury gift presentation', 'Personal artist greeting', 'Live song or message', 'Photo and video proof'], requiresArtist: true, popular: true },
    { id: 3, slug: 'vvip-surprise', name: 'VVIP Surprise', tier: 'vvip', tagline: 'An exclusive celebration, directed around them.', description: 'An exclusive celebration for an unforgettable experience.', priceEtb: 7500, priceUsd: 135, includedServices: ['Dedicated event coordinator', 'Full artist appearance', 'Custom venue decoration', 'Premium photo and film coverage'], requiresArtist: true, popular: false },
];

export const demoAddons: Addon[] = [
    { id: 1, name: 'Handwritten Greeting Card', description: 'A personal note, carefully handwritten and presented.', priceEtb: 150, priceUsd: 3, applicableTiers: ['standard', 'vip', 'vvip'] },
    { id: 2, name: 'Reaction Photo & Video', description: 'Capture and share the recipient’s genuine reaction.', priceEtb: 300, priceUsd: 6, applicableTiers: ['standard', 'vip', 'vvip'] },
    { id: 3, name: 'Celebration Decoration', description: 'Balloons, fresh flowers, and elegant event styling.', priceEtb: 800, priceUsd: 15, applicableTiers: ['vip', 'vvip'] },
    { id: 4, name: 'Premium Chocolate Box', description: 'An extra box of assorted fine chocolates.', priceEtb: 450, priceUsd: 8, applicableTiers: ['standard', 'vip', 'vvip'] },
];

const dateAfter = (days: number) => new Date(Date.now() + days * 86400000).toISOString().slice(0, 10);

export const demoArtists: Artist[] = [
    { id: 1, slug: 'teddy-afa', name: 'Teddy Afa', stageName: 'Teddy Afa', role: 'musician', bio: 'Teddy creates warm, unforgettable musical moments with a distinctly Ethiopian spirit. From an intimate birthday song to a full event appearance, every performance is shaped around your person and their story.', avatar: '/images/ethiopian-artist.jpg', previewVideoUrl: '/media/artist-intro.mp4', feeEtb: 3500, feeUsd: 63, services: ['Live Song Performance', 'Personal Greeting & Gift Handover', 'Full Event Appearance'], available: true, featured: true, unavailableDates: [dateAfter(3)] },
    { id: 2, slug: 'lily-mehret', name: 'Lily Mehret', stageName: 'Lily', role: 'musician', bio: 'Lily brings soulful vocals and genuine warmth to birthdays, anniversaries, and family celebrations. Her personalized greetings make distance feel a little smaller.', avatar: '/images/artist-lily.jpg', previewVideoUrl: '/media/artist-intro.mp4', feeEtb: 3000, feeUsd: 54, services: ['Live Song Performance', 'Personal Greeting & Gift Handover'], available: true, featured: true, unavailableDates: [dateAfter(6)] },
    { id: 3, slug: 'dawit-bekele', name: 'Dawit Bekele', stageName: 'Dawit B.', role: 'comedian', bio: 'Dawit combines quick wit, heartfelt storytelling, and personalized comedy to turn an ordinary gift handover into a story they will retell for years.', avatar: '/images/artist-dawit.jpg', previewVideoUrl: '/media/artist-intro.mp4', feeEtb: 2500, feeUsd: 45, services: ['Personalized Comedy Message', 'Full Event Appearance', 'Personal Greeting & Gift Handover'], available: true, featured: true, unavailableDates: [dateAfter(8)] },
];

export const demoOccasions: Occasion[] = [
    {
        id: 1, name: 'Wedding', slug: 'wedding', image: '/images/hero-surprise.jpg', featured: true, sortOrder: 1,
        description: 'Elegant gifts, coordinated packages, and personal artist moments for the couple and their families.',
        packageCount: 2, startingPriceEtb: 2500, startingPriceUsd: 45,
        productIds: [1, 2, 8], packageIds: [2, 3], addonIds: [1, 2, 3], artistIds: [1, 2],
    },
    {
        id: 2, name: 'Holiday', slug: 'holiday', image: '/images/chocolate-gift-box.jpg', featured: true, sortOrder: 2,
        description: 'Warm, ready-to-share gifts and simpler celebration options for holidays and family gatherings.',
        packageCount: 2, startingPriceEtb: 500, startingPriceUsd: 9,
        productIds: [4, 6, 7, 5], packageIds: [1, 2], addonIds: [1, 2, 4], artistIds: [3, 2],
    },
    {
        id: 3, name: 'Birthday', slug: 'birthday', image: '/images/birthday-cake.jpg', featured: true, sortOrder: 3,
        description: 'Cakes, keepsakes, and artist-assisted surprises for birthdays at every age.',
        packageCount: 3, startingPriceEtb: 500, startingPriceUsd: 9,
        productIds: [3, 6, 4, 7], packageIds: [1, 2, 3], addonIds: [1, 2, 3, 4], artistIds: [1, 2, 3],
    },
    {
        id: 4, name: 'Anniversary', slug: 'anniversary', image: '/images/red-rose-bouquet.jpg', featured: true, sortOrder: 4,
        description: 'Romantic flowers, thoughtful keepsakes, and intimate performances for your shared story.',
        packageCount: 2, startingPriceEtb: 2500, startingPriceUsd: 45,
        productIds: [1, 2, 5, 8], packageIds: [2, 3], addonIds: [1, 2, 3], artistIds: [1, 2],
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
