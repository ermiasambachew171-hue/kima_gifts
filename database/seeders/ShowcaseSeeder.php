<?php

namespace Database\Seeders;

use App\Models\Artist;
use App\Models\TestimonialShowcase;
use Illuminate\Database\Seeder;

class ShowcaseSeeder extends Seeder
{
    public function run(): void
    {
        $moments = [
            ['A Birthday Across Borders', 'Bethel T.', 'Washington, D.C.', 'Addis Ababa', 'vip', 'teddy-afa', 'Kima made my mother’s birthday feel truly special. The song brought us all to tears.', '/images/hero-surprise.jpg'],
            ['The Sweetest Homecoming', 'Meseret K.', 'Toronto, Canada', 'Hawassa', 'standard', null, 'Amazing service! The surprise was perfect and delivery was right on time.', '/images/red-rose-bouquet.jpg'],
            ['A Night to Remember', 'Daniel G.', 'London, UK', 'Addis Ababa', 'vvip', 'lily-mehret', 'A wonderful way to stay connected with family in Ethiopia. Every detail felt personal.', '/images/ethiopian-artist.jpg'],
        ];

        foreach ($moments as [$title, $customer, $location, $city, $tier, $artist, $quote, $media]) {
            TestimonialShowcase::updateOrCreate(['title' => $title], [
                'customer_name' => $customer, 'customer_location' => $location,
                'recipient_city' => $city, 'surprise_tier' => $tier,
                'artist_id' => $artist ? Artist::where('slug', $artist)->value('id') : null,
                'quote' => $quote, 'rating' => 5, 'media_type' => 'photo',
                'media_path' => $media, 'is_featured' => true, 'is_approved' => true,
            ]);
        }
    }
}
