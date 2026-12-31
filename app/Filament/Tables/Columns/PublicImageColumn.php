<?php

namespace App\Filament\Tables\Columns;

use Filament\Tables\Columns\ImageColumn;
use Illuminate\Database\Eloquent\Model;

/**
 * Resolves public uploads as disk paths instead of treating URLs as filenames.
 * Seeded storefront assets live under public/images and need no storage lookup.
 */
class PublicImageColumn extends ImageColumn
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->disk('public');
    }

    public function getImageUrl(?string $state = null, ?Model $relatedRecord = null): ?string
    {
        if (is_string($state) && str_starts_with($state, '/')) {
            return str_starts_with($state, '/images/') ? $state : null;
        }

        return parent::getImageUrl($state, $relatedRecord);
    }
}
