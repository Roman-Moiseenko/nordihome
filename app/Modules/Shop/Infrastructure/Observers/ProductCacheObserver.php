<?php

namespace App\Modules\Shop\Infrastructure\Observers;

use App\Modules\Catalog\Infrastructure\Models\Product;
use App\Modules\Shop\Infrastructure\Persistence\CacheInvalidationRegistry;

readonly class ProductCacheObserver
{
    public function __construct(
        private CacheInvalidationRegistry $registry
    ) {}

    public function saved(Product $product): void
    {
        $this->registry->forgetSitemap();
        $this->registry->forgetFeeds();
    }

    public function deleted(Product $product): void
    {
        $this->registry->forgetSitemap();
        $this->registry->forgetFeeds();
    }
}
