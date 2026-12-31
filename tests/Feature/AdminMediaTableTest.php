<?php

namespace Tests\Feature;

use App\Filament\Resources\ArtistResource;
use App\Filament\Resources\ArtistResource\Pages\ListArtists;
use App\Filament\Resources\CategoryResource;
use App\Filament\Resources\CategoryResource\Pages\ManageCategories;
use App\Filament\Resources\OccasionResource;
use App\Filament\Resources\OccasionResource\Pages\ManageOccasions;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Pages\ListProducts;
use App\Filament\Resources\TestimonialShowcaseResource;
use App\Filament\Resources\TestimonialShowcaseResource\Pages\ManageTestimonialShowcases;
use App\Models\Artist;
use App\Models\Category;
use App\Models\Occasion;
use App\Models\Product;
use App\Models\TestimonialShowcase;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Filament\Tables\Columns\ImageColumn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminMediaTableTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('super_admin');
        $this->actingAs($user);
    }

    #[DataProvider('uploadedMedia')]
    public function test_resource_tables_resolve_uploaded_images_from_the_public_disk(
        string $page,
        string $resource,
        string $columnName,
        string $recordType,
        string $path,
    ): void {
        $record = $this->record($recordType);
        Storage::disk('public')->put($path, 'image');
        $column = $this->column($page, $resource, $columnName, $record);

        $this->assertSame($path, $column->getState());
        $this->assertSame('public', $column->getDiskName($path, $record));
        $this->assertSame(Storage::disk('public')->url($path), $column->getImageUrl($path, $record));
        $this->assertStringContainsString(Storage::disk('public')->url($path), $column->toHtml());
    }

    /** @return array<string, array{string, class-string, string, string, string}> */
    public static function uploadedMedia(): array
    {
        return [
            'product gallery' => [ListProducts::class, ProductResource::class, 'gallery', 'product', 'products/roses.webp'],
            'artist avatar' => [ListArtists::class, ArtistResource::class, 'avatar_path', 'artist', 'artists/teddy.webp'],
            'category image' => [ManageCategories::class, CategoryResource::class, 'image_path', 'category', 'categories/flowers.webp'],
            'occasion image' => [ManageOccasions::class, OccasionResource::class, 'image_path', 'occasion', 'occasions/birthday.webp'],
            'showcase photo' => [ManageTestimonialShowcases::class, TestimonialShowcaseResource::class, 'media_path', 'showcase', 'showcase/smile.webp'],
        ];
    }

    #[DataProvider('staticMedia')]
    public function test_resource_tables_keep_static_images_and_external_urls(
        string $page,
        string $resource,
        string $columnName,
        string $recordType,
        string $url,
    ): void {
        $record = $this->record($recordType);
        $column = $this->column($page, $resource, $columnName, $record);

        $this->assertSame($url, $column->getState());
        $this->assertSame($url, $column->getImageUrl($url, $record));
        $this->assertStringContainsString($url, $column->toHtml());
    }

    /** @return array<string, array{string, class-string, string, string, string}> */
    public static function staticMedia(): array
    {
        return [
            'root-relative product image' => [ListProducts::class, ProductResource::class, 'gallery', 'static_product', '/images/roses.jpg'],
            'external artist image' => [ListArtists::class, ArtistResource::class, 'avatar_path', 'external_artist', 'https://cdn.example.com/teddy.webp'],
        ];
    }

    private function record(string $type): Model
    {
        return match ($type) {
            'product' => new Product(['name' => 'Roses', 'gallery' => ['products/roses.webp']]),
            'artist' => new Artist(['name' => 'Teddy Afa', 'avatar_path' => 'artists/teddy.webp']),
            'category' => new Category(['name' => 'Flowers', 'image_path' => 'categories/flowers.webp']),
            'occasion' => new Occasion(['name' => 'Birthday', 'image_path' => 'occasions/birthday.webp']),
            'showcase' => new TestimonialShowcase(['title' => 'A smile', 'media_type' => 'photo', 'media_path' => 'showcase/smile.webp']),
            'static_product' => new Product(['name' => 'Roses', 'gallery' => ['/images/roses.jpg']]),
            'external_artist' => new Artist(['name' => 'Teddy Afa', 'avatar_path' => 'https://cdn.example.com/teddy.webp']),
        };
    }

    private function column(string $page, string $resource, string $name, Model $record): ImageColumn
    {
        /** @var Testable $component */
        $component = \Livewire\Livewire::test($page);
        $table = $resource::table($component->instance()->getTable());
        $column = $table->getColumns()[$name] ?? null;

        $this->assertInstanceOf(ImageColumn::class, $column, "{$resource} has no {$name} image column.");

        return $column->record($record);
    }
}
