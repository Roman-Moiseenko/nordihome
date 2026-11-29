<?php

namespace App\Modules\Shop\Infrastructure\Observers;

use App\Modules\Catalog\Infrastructure\Models\Tag;
use App\Modules\Shop\Infrastructure\Persistence\CacheInvalidationRegistry;

class TagCacheObserver
{
    public function __construct(
        private readonly CacheInvalidationRegistry $registry
    ) {}

    public function saved(Tag $tag): void
    {
        $this->registry->forgetTag($tag->id);
    }

    public function deleted(Tag $tag): void
    {
        $this->registry->forgetTag($tag->id);
    }
}
