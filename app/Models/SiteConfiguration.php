<?php

namespace App\Models;

use App\Support\Media;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class SiteConfiguration extends Model
{
    protected $fillable = [
        'app_title', 'app_slogan', 'app_subtitle', 'app_icon_path', 'admin_title',
        'contact_address', 'contact_email', 'contact_phone', 'working_hours',
        'social_links', 'hero_slides',
    ];

    protected function casts(): array
    {
        return [
            'social_links' => 'array',
            'hero_slides' => 'array',
        ];
    }

    /**
     * The settings page and all storefront requests share one singleton row.
     */
    public static function current(): self
    {
        $record = static::query()->find(1);

        if ($record) {
            return $record;
        }

        $record = new static;
        $record->forceFill(['id' => 1, ...static::defaults()])->save();

        return $record;
    }

    /**
     * Read settings without requiring the table during installation or early
     * panel boot. Once migrated, the same defaults are stored in the singleton.
     *
     * @return array<string, mixed>
     */
    public static function shared(): array
    {
        $record = new static;

        if (! Schema::hasTable($record->getTable())) {
            return $record->forceFill(static::defaults())->toFrontend();
        }

        return static::current()->toFrontend();
    }

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'app_title' => 'Kima Gifts',
            'app_slogan' => 'Thoughtful gifts. Unforgettable moments.',
            'app_subtitle' => 'Gifts & Surprises',
            'app_icon_path' => null,
            'admin_title' => 'Kima Gifts · Operations',
            'contact_address' => "Bole, Addis Ababa\nEthiopia",
            'contact_email' => 'hello@kimagifts.com',
            'contact_phone' => '+251 911 234 567',
            'working_hours' => 'Mon–Sat, 8:00–18:00 EAT',
            'social_links' => [
                ['platform' => 'instagram', 'url' => 'https://instagram.com', 'is_active' => true],
                ['platform' => 'facebook', 'url' => 'https://facebook.com', 'is_active' => true],
                ['platform' => 'tiktok', 'url' => 'https://tiktok.com', 'is_active' => true],
            ],
            'hero_slides' => [],
        ];
    }

    /** @return array<int, string> */
    public static function formFields(): array
    {
        return [
            'app_title', 'app_slogan', 'app_subtitle', 'app_icon_path', 'admin_title',
            'contact_address', 'contact_email', 'contact_phone', 'working_hours',
            'social_links', 'hero_slides',
        ];
    }

    /** @return array<string, mixed> */
    public function formData(): array
    {
        $data = [];

        foreach (self::formFields() as $field) {
            $data[$field] = $this->exists && array_key_exists($field, $this->getAttributes())
                ? $this->getAttribute($field)
                : $this->getAttribute($field) ?? self::defaults()[$field];
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function toFrontend(): array
    {
        $defaults = self::defaults();
        $value = function (string $key) use ($defaults): mixed {
            if ($this->exists && array_key_exists($key, $this->getAttributes())) {
                return $this->getAttribute($key);
            }

            return $this->getAttribute($key) ?? $defaults[$key];
        };
        $socialLinks = collect($value('social_links'))
            ->filter(fn ($link): bool => is_array($link) && ($link['is_active'] ?? true))
            ->map(fn (array $link): ?array => self::socialLink($link))
            ->filter()
            ->values()
            ->all();
        $heroSlides = collect($value('hero_slides'))
            ->filter(fn ($slide): bool => is_array($slide) && ($slide['is_active'] ?? true))
            ->sortBy(fn (array $slide): int => (int) ($slide['sort_order'] ?? 0))
            ->map(fn (array $slide): ?array => self::heroSlide($slide))
            ->filter()
            ->values()
            ->all();

        return [
            'appTitle' => (string) $value('app_title'),
            'appSlogan' => (string) $value('app_slogan'),
            'appSubtitle' => (string) $value('app_subtitle'),
            'appIcon' => self::mediaUrl($value('app_icon_path')),
            'adminTitle' => (string) $value('admin_title'),
            'contact' => [
                'address' => (string) $value('contact_address'),
                'email' => (string) $value('contact_email'),
                'phone' => (string) $value('contact_phone'),
                'workingHours' => (string) $value('working_hours'),
            ],
            'socialLinks' => $socialLinks,
            'heroSlides' => $heroSlides,
        ];
    }

    /** @param array<string, mixed> $link
     * @return array{platform: string, label: string, url: string}|null
     */
    private static function socialLink(array $link): ?array
    {
        $url = self::safeLink($link['url'] ?? null, false);
        $platform = strtolower(trim((string) ($link['platform'] ?? 'website')));

        if (! $url || ! preg_match('/^[a-z0-9_-]+$/', $platform)) {
            return null;
        }

        return [
            'platform' => $platform,
            'label' => ucwords(str_replace(['_', '-'], ' ', $platform)),
            'url' => $url,
        ];
    }

    /** @param array<string, mixed> $slide
     * @return array<string, mixed>|null
     */
    private static function heroSlide(array $slide): ?array
    {
        $image = self::mediaUrl($slide['image'] ?? null)
            ?: self::mediaUrl($slide['image_url'] ?? null);
        $title = trim((string) ($slide['title'] ?? ''));

        if (! $image || $title === '') {
            return null;
        }

        return [
            'image' => $image,
            'title' => $title,
            'description' => trim((string) ($slide['description'] ?? '')),
            'buttonText' => trim((string) ($slide['button_text'] ?? '')),
            'buttonLink' => self::safeLink($slide['button_link'] ?? null),
            'secondaryButtonText' => trim((string) ($slide['secondary_button_text'] ?? '')),
            'secondaryButtonLink' => self::safeLink($slide['secondary_button_link'] ?? null),
        ];
    }

    private static function mediaUrl(mixed $path): ?string
    {
        if (! is_string($path) || trim($path) === '') {
            return null;
        }

        $path = trim($path);

        if (preg_match('#^https?://#i', $path)) {
            return filter_var($path, FILTER_VALIDATE_URL) ? $path : null;
        }

        // Only local paths and paths on the public disk are accepted. In
        // particular, never turn a javascript/data URL into an image source.
        if (str_starts_with($path, '/') && ! str_starts_with($path, '//')) {
            return Media::url($path);
        }

        if (preg_match('#^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9._-]+)+$#', $path)) {
            return Media::url($path);
        }

        return null;
    }

    private static function safeLink(mixed $url, bool $allowRelative = true): ?string
    {
        if (! is_string($url) || trim($url) === '' || preg_match('/[\r\n\0]/', $url)) {
            return null;
        }

        $url = trim($url);

        if ($allowRelative && preg_match('#^/(?!/)#', $url)) {
            return $url;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) && filter_var($url, FILTER_VALIDATE_URL)
            ? $url
            : null;
    }
}
