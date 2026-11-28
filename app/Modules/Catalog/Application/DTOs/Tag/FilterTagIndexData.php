<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\DTOs\Tag;

use Spatie\LaravelData\Attributes\WithoutValidation;
use Spatie\LaravelData\Data;

class FilterTagIndexData extends Data
{
    public function __construct(
        public readonly ?string $name = null,
        #[WithoutValidation]
        public readonly ?bool   $unassigned = null,
        public readonly int     $perPage = 20,
        public ?int             $count = 0,
    ) {}
}
