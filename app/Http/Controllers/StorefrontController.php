<?php

namespace App\Http\Controllers;

use App\Models\Artist;
use App\Models\Category;
use App\Models\Occasion;
use App\Models\PackageAddon;
use App\Models\Product;
use App\Models\SurprisePackage;
use App\Models\TestimonialShowcase;
use App\Services\DemoPaymentService;
use App\Support\StorefrontData;
use Illuminate\Database\Eloquent\Builder;
use Inertia\Inertia;
use Inertia\Response;

class StorefrontController extends Controller
{
    public function home(): Response
    {
        return Inertia::render('Home', [
            'categories' => $this->categories(),
            'occasions' => $this->occasionSummaries(featuredOnly: true),
            'packages' => SurprisePackage::active()->orderBy('price_etb')->get()->map(StorefrontData::package(...))->values(),
            'products' => $this->products()->featured()->latest()->limit(4)->get()->map(StorefrontData::product(...))->values(),
            'artists' => Artist::query()->where('is_featured', true)->with('unavailabilities')->limit(3)->get()->map(StorefrontData::artist(...))->values(),
            'moments' => TestimonialShowcase::query()->approved()->where('is_featured', true)->with('artist')->latest()->limit(3)->get()->map(StorefrontData::moment(...))->values(),
        ]);
    }

    public function catalog(): Response
    {
        return Inertia::render('Catalog', [
            'categories' => $this->categories(),
            'products' => $this->products()->get()->map(StorefrontData::product(...))->values(),
        ]);
    }

    public function product(string $slug): Response
    {
        $product = $this->products()->where('slug', $slug)->firstOrFail();

        return Inertia::render('ProductDetail', [
            'product' => StorefrontData::product($product),
            'products' => $this->products()->get()->map(StorefrontData::product(...))->values(),
            ...$this->packageData(),
        ]);
    }

    public function packages(): Response
    {
        return Inertia::render('SurprisePackages', [
            ...$this->packageData(),
            'products' => $this->products()->get()->map(StorefrontData::product(...))->values(),
        ]);
    }

    public function occasion(string $slug): Response
    {
        $occasion = Occasion::active()->where('slug', $slug)->firstOrFail();
        $occasion->load([
            'products' => fn ($query) => $query->active(),
            'packages' => fn ($query) => $query->active(),
            'addons' => fn ($query) => $query->active(),
            'artists',
        ]);

        return Inertia::render('OccasionDetail', [
            'occasion' => StorefrontData::occasionCatalog($occasion),
            // Full catalogs keep existing bag lines visible on every page.
            'products' => $this->products()->get()->map(StorefrontData::product(...))->values(),
            ...$this->packageData(),
        ]);
    }

    public function artists(): Response
    {
        return Inertia::render('Artists', [
            'artists' => Artist::query()->with('unavailabilities')->orderByDesc('is_featured')->orderBy('name')->get()->map(StorefrontData::artist(...))->values(),
        ]);
    }

    public function artist(string $slug): Response
    {
        $artist = Artist::query()->with('unavailabilities')->where('slug', $slug)->firstOrFail();

        return Inertia::render('ArtistDetail', [
            'artist' => StorefrontData::artist($artist),
            'artists' => Artist::query()->with('unavailabilities')->orderBy('name')->get()->map(StorefrontData::artist(...))->values(),
            'packages' => SurprisePackage::active()->orderBy('price_etb')->get()->map(StorefrontData::package(...))->values(),
        ]);
    }

    public function moments(): Response
    {
        return Inertia::render('Moments', [
            'moments' => TestimonialShowcase::query()->approved()->with('artist')->latest()->get()->map(StorefrontData::moment(...))->values(),
        ]);
    }

    public function checkout(DemoPaymentService $demo): Response
    {
        return Inertia::render('Checkout', [
            ...$this->packageData(),
            'products' => $this->products()->get()->map(StorefrontData::product(...))->values(),
            'paymentMode' => $demo->available() ? 'demo' : 'chapa',
        ]);
    }

    public function about(): Response
    {
        return Inertia::render('About');
    }

    public function contact(): Response
    {
        return Inertia::render('Contact');
    }

    public function privacy(): Response
    {
        return Inertia::render('Legal');
    }

    public function terms(): Response
    {
        return Inertia::render('Legal');
    }

    /** @return array<int, array<string, mixed>> */
    private function categories(): array
    {
        return Category::active()->get()->map(StorefrontData::category(...))->values()->all();
    }

    private function products(): Builder
    {
        return Product::query()->active()->with(['category', 'attributes.options'])->orderByDesc('is_featured')->orderBy('name');
    }

    /** @return array<int, array<string, mixed>> */
    private function occasionSummaries(bool $featuredOnly = false): array
    {
        return Occasion::active()
            ->with(['packages' => fn ($query) => $query->active()])
            ->when($featuredOnly, fn (Builder $query): Builder => $query->featured())
            ->orderBy('sort_order')->orderBy('name')->get()
            ->map(StorefrontData::occasion(...))->values()->all();
    }

    /** @return array<string, mixed> */
    private function packageData(): array
    {
        return [
            'packages' => SurprisePackage::active()->orderBy('price_etb')->get()->map(StorefrontData::package(...))->values(),
            'addons' => PackageAddon::active()->orderBy('price_etb')->get()->map(StorefrontData::addon(...))->values(),
            'artists' => Artist::query()->with('unavailabilities')->orderByDesc('is_featured')->orderBy('name')->get()->map(StorefrontData::artist(...))->values(),
            'occasions' => $this->occasionSummaries(),
        ];
    }
}
