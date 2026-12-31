<?php

namespace Tests\Feature;

use App\Filament\Resources\ProductResource\Pages\CreateProduct;
use App\Filament\Resources\ProductResource\Pages\EditProduct;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ProductFormTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('super_admin');
        $this->actingAs($user);
        $this->category = Category::create(['name' => 'Flowers', 'slug' => 'flowers']);
    }

    public function test_product_form_renders_and_persists_nested_attributes_and_options(): void
    {
        Livewire::test(CreateProduct::class)
            ->assertSee('Gift details')
            ->assertSee('Custom options')
            ->assertSee('Add attribute')
            ->fillForm($this->productData())
            ->assertSee('Flower Count')
            ->assertSee('12 Roses')
            ->assertSee('Additional price (ETB)')
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::query()->where('slug', 'admin-roses')->sole();
        $this->assertSame(1, $product->attributes()->count());
        $attribute = $product->attributes()->sole();
        $this->assertSame('Flower Count', $attribute->name);
        $this->assertTrue($attribute->is_required);
        $this->assertSame(2, $attribute->options()->count());
        $this->assertSame('12 Roses', $attribute->options()->orderBy('id')->first()->label);
        $this->assertEquals(500, $attribute->options()->orderBy('id')->skip(1)->first()->extra_price_etb);

        $optionIds = $attribute->options()->pluck('id')->all();
        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->assertSee('Flower Count')
            ->assertSee('12 Roses')
            ->assertSee('Attribute name')
            ->assertSee('Option label')
            ->assertSee('Required customer selection')
            ->fillForm(function (array $state) use ($attribute, $optionIds): array {
                $attributeKey = "record-{$attribute->id}";
                $this->assertArrayHasKey($attributeKey, $state['attributes']);
                $this->assertSame(
                    ["record-{$optionIds[0]}", "record-{$optionIds[1]}"],
                    array_keys($state['attributes'][$attributeKey]['options']),
                );

                $state['name_am'] = 'ሮዝ';
                $state['price_etb'] = 1200;
                $state['stock_quantity'] = 9;
                $state['attributes'][$attributeKey]['is_required'] = false;
                $state['attributes'][$attributeKey]['options']["record-{$optionIds[0]}"]['extra_price_etb'] = 100;
                $state['attributes'][$attributeKey]['options']["record-{$optionIds[1]}"]['extra_price_usd'] = 12;

                return $state;
            })
            ->call('save')
            ->assertHasNoFormErrors();

        $product->refresh();
        $this->assertSame('ሮዝ', $product->name_am);
        $this->assertEquals(1200, $product->price_etb);
        $this->assertSame(9, $product->stock_quantity);
        $this->assertSame(1, $product->attributes()->count());
        $attribute->refresh();
        $this->assertFalse($attribute->is_required);
        $this->assertSame($optionIds, $attribute->options()->pluck('id')->all());
        $this->assertEquals(100, $attribute->options()->find($optionIds[0])->extra_price_etb);
        $this->assertEquals(12, $attribute->options()->find($optionIds[1])->extra_price_usd);
    }

    /** @return array<string, mixed> */
    private function productData(): array
    {
        return [
            'category_id' => $this->category->id,
            'sku' => 'ADMIN-ROSES',
            'name' => 'Admin Roses',
            'slug' => 'admin-roses',
            'short_description' => 'A thoughtful administrator-created gift.',
            'description' => '<p>A complete gift description.</p>',
            'occasions' => ['Birthday'],
            'name_am' => null,
            'short_description_am' => null,
            'description_am' => null,
            'occasions_am' => [],
            'price_etb' => 1000,
            'price_usd' => 20,
            'discount_price_etb' => null,
            'discount_price_usd' => null,
            'procurement_cost_etb' => 400,
            'procurement_cost_usd' => 8,
            'stock_quantity' => 5,
            'is_featured' => false,
            'is_active' => true,
            'gallery' => [],
            'attributes' => [[
                'name' => 'Flower Count',
                'name_am' => 'የሮዝ ብዛት',
                'is_required' => true,
                'options' => [
                    ['label' => '12 Roses', 'label_am' => null, 'extra_price_etb' => 0, 'extra_price_usd' => 0],
                    ['label' => '24 Roses', 'label_am' => 'ሃያ አራት රෝዝ', 'extra_price_etb' => 500, 'extra_price_usd' => 10],
                ],
            ]],
        ];
    }
}
