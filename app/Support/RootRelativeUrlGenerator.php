<?php

namespace App\Support;

use Illuminate\Routing\UrlGenerator;

class RootRelativeUrlGenerator extends UrlGenerator
{
    public function asset($path, $secure = null)
    {
        if ($this->assetRoot || $this->isValidUrl($path)) {
            return parent::asset($path, $secure);
        }

        return '/'.ltrim($path, '/');
    }
}
