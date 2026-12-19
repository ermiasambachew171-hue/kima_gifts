<?php

namespace Tests\Feature;

use App\Support\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Livewire\Mechanisms\HandleRequests\EndpointResolver;
use Tests\TestCase;

class StorefrontRenderingTest extends TestCase
{
    use RefreshDatabase;

    private string $buildDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildDirectory = 'build-test-'.bin2hex(random_bytes(6));
        $directory = public_path($this->buildDirectory);
        mkdir($directory, 0777, true);
        file_put_contents($directory.'/manifest.json', json_encode([
            'resources/js/app.ts' => [
                'file' => 'assets/app-test.js',
                'name' => 'app',
                'src' => 'resources/js/app.ts',
                'isEntry' => true,
                'css' => ['assets/app-test.css'],
            ],
        ], JSON_THROW_ON_ERROR));
        Vite::useBuildDirectory($this->buildDirectory);
    }

    protected function tearDown(): void
    {
        $directory = public_path($this->buildDirectory);
        if (is_file($directory.'/manifest.json')) {
            unlink($directory.'/manifest.json');
        }
        if (is_dir($directory)) {
            rmdir($directory);
        }

        parent::tearDown();
    }

    public function test_storefront_assets_do_not_depend_on_the_proxy_host_or_scheme(): void
    {
        $response = $this->get('http://localhost:8000/');
        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('href="/favicon.svg"', $html);
        $this->assertStringContainsString('href="/'.$this->buildDirectory.'/assets/app-test.css"', $html);
        $this->assertStringContainsString('src="/'.$this->buildDirectory.'/assets/app-test.js"', $html);
        $this->assertStringNotContainsString('href="http://localhost:8000/', $html);
        $this->assertStringNotContainsString('src="http://localhost:8000/', $html);
    }

    public function test_local_media_urls_stay_on_the_request_origin(): void
    {
        $this->assertSame('/images/red-rose-bouquet.jpg', Media::url('/images/red-rose-bouquet.jpg'));
        $this->assertSame('/storage/showcase/celebration.jpg', Media::url('showcase/celebration.jpg'));
        $this->assertSame('https://cdn.example.com/celebration.jpg', Media::url('https://cdn.example.com/celebration.jpg'));
        $this->assertSame('data:image/gif;base64,R0lGODlhAQABAIAAAAUEBAAAACwAAAAAAQABAAACAkQBADs=', Media::url('data:image/gif;base64,R0lGODlhAQABAIAAAAUEBAAAACwAAAAAAQABAAACAkQBADs='));
    }

    public function test_local_preview_livewire_endpoints_stay_on_the_current_origin(): void
    {
        $this->app['env'] = 'local';

        $response = $this->call('GET', 'http://8000-preview.e2b.app/admin/login', server: [
            'REMOTE_ADDR' => '127.0.0.1',
        ]);
        $response->assertOk();
        $html = $response->getContent();
        $modulePath = app('livewire')->getUriPrefix();
        $updatePath = app('livewire')->getUpdateUri();

        $this->assertStringContainsString('data-module-url="'.$modulePath.'"', $html);
        $this->assertStringContainsString('data-update-uri="'.$updatePath.'"', $html);
        $this->assertStringNotContainsString('data-module-url="http', $html);
        $this->assertStringNotContainsString('data-update-uri="http', $html);
    }

    public function test_production_response_urls_are_not_normalized(): void
    {
        $this->app['env'] = 'production';

        $response = $this->call('GET', 'http://shop.example/admin/login', server: [
            'REMOTE_ADDR' => '127.0.0.1',
        ]);
        $response->assertOk();

        $this->assertStringContainsString(
            'data-update-uri="http://shop.example'.app('livewire')->getUpdateUri().'"',
            $response->getContent(),
        );
    }

    public function test_cdn_and_livewire_urls_keep_their_intended_behavior(): void
    {
        $this->assertSame('https://cdn.example.com/livewire.js', asset('https://cdn.example.com/livewire.js'));
        $this->assertSame(EndpointResolver::scriptPath(minified: ! config('app.debug')), config('livewire.asset_url'));
        $this->assertSame(rtrim(config('app.url'), '/').'/admin', url('/admin'));
        $this->assertSame(rtrim(config('app.url'), '/').'/livewire-unit-test-endpoint/test', url('/livewire-unit-test-endpoint/test'));

        URL::useAssetOrigin('https://cdn.example.com/static');
        try {
            $this->assertSame('https://cdn.example.com/static/css/filament/app.css', asset('css/filament/app.css'));
        } finally {
            URL::useAssetOrigin(null);
        }
    }
}
