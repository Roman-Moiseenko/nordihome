<?php

declare(strict_types=1);

namespace App\Modules\Shop\Infrastructure\Persistence\Query;

use App\Modules\Shop\Application\DTOs\Entities\CategoryRoomMainData;
use App\Modules\Shop\Application\Helpers\ImageInfoDataHelper;
use Illuminate\Support\Facades\DB;

class TagPageQueryRepository
{
    private const string TAG_MODEL_TYPE = 'catalog.tag';

    public function __construct(
        private readonly ImageInfoDataHelper $imageInfoHelper,
    )
    {
    }

    public function getTag(string $slug): ?CategoryRoomMainData
    {
        $row = DB::table('tags')
            ->leftJoin('photos', function ($join) {
                $join->on('tags.id', '=', 'photos.imageable_id')
                    ->where('photos.model_type', '=', self::TAG_MODEL_TYPE)
                    ->where('photos.type', '=', 'image');
            })
            ->where('tags.slug', $slug)
            ->select(
                'tags.id',
                'tags.name',
                'tags.slug',
                'photos.id as photo_id',
                'photos.file as photo_file',
                'photos.alt as photo_alt',
                'photos.title as photo_title',
                'photos.description as photo_description',
                'photos.format as photo_format',
                'photos.width as photo_width',
                'photos.height as photo_height',
                'photos.model_type as model_type',
            )
            ->first();

        if (!$row) {
            return null;
        }

        return new CategoryRoomMainData(
            id: $row->id,
            name: $row->name,
            slug: $row->slug,
            children: [],
            entity: 'tag',
            parent: null,
            totalProducts: 0,
            image: !empty($row->photo_id) ? $this->imageInfoHelper->build($row) : null,
        );
    }

    /**
     * @return int[]
     */
    public function getProductIdsInTag(int $tagId): array
    {
        return DB::table('tags_products')
            ->join('products', 'products.id', '=', 'tags_products.product_id')
            ->where('tags_products.tag_id', $tagId)
            ->where('products.published', true)
            ->where('products.not_sale', false)
            ->pluck('tags_products.product_id')
            ->toArray();
    }
}
