<?php

declare(strict_types=1);

namespace App\Modules\Output\Infrastructure\Persistence\Query;

use App\Modules\Accounting\Domain\Interfaces\TraderRepositoryInterface;
use App\Modules\Accounting\Infrastructure\Models\Trader;
use App\Modules\Catalog\Domain\ValueObjects\AttributeName;
use App\Modules\Catalog\Domain\ValueObjects\AttributeType;
use App\Modules\Catalog\Infrastructure\Models\Category;
use App\Modules\Output\Application\DTOs\Feed\FeedCategoryData;
use App\Modules\Output\Application\DTOs\Feed\FeedInfoData;
use App\Modules\Output\Application\DTOs\Feed\FeedProductData;
use App\Modules\Output\Application\DTOs\Feed\FeedProductParamData;
use App\Modules\Output\Domain\Entities\FeedEntity;
use App\Modules\Shared\Application\Actions\GetGalleryThumbUseCase;
use App\Modules\Shop\Application\DTOs\ClientContext;
use App\Modules\Shop\Infrastructure\Persistence\Query\ProductIndexQueryRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Репозиторий чтения данных для выгрузки фида.
 *
 * Собирает товары из всех связанных с фидом сущностей (товары, теги,
 * категории, комнаты, группы, акции) с минимизацией N+1 и кеширует
 * результат на сутки. Модель Product здесь не используется — карточки
 * товаров загружаются через ProductIndexQueryRepository, а изображения
 * галереи — через GetGalleryThumbUseCase.
 */
class FeedExportQueryRepository
{
    private const string PHOTO_MODEL_TYPE = 'catalog.product';

    public function __construct(
        private readonly ProductIndexQueryRepository $productIndexQueryRepository,
        private readonly GetGalleryThumbUseCase $galleryThumbUseCase,
        private readonly TraderRepositoryInterface $traderRepository,
    ) {}

    /**
     * @return array{info: array, products: FeedProductData[], categories: array}
     */
    public function compute(FeedEntity $feed): array
    {
        $info = $this->getInfo($feed);

        $ins = $this->getProductIds($feed, true);
        $outs = $this->getProductIds($feed, false);
        $ids = array_values(array_diff($ins, $outs));

        $products = $this->productsToArray($ids, $feed->priceMin, $feed->priceMax);

        $categoryIds = array_values(array_unique(array_filter(array_map(
            static fn (FeedProductData $product) => $product->category,
            $products,
        ))));

        return [
            'info' => $info,
            'products' => $products,
            'categories' => $this->categoriesToArray($categoryIds),
        ];
    }

    /**
     * @return array{info: array, products: FeedProductData[], categories: array}
     */
    public function computeAllPublished(): array
    {
        set_time_limit(0);
        $info = $this->getInfo();

        $ids = $this->getPublishedProductIds();
       // dd($ids);
        $products = $this->productsToArray($ids);

     //   dd($products);
        $categoryIds = array_values(array_unique(array_filter(array_map(
            static fn (FeedProductData $product) => $product->category,
            $products,
        ))));

        return [
            'info' => $info,
            'products' => $products,
            'categories' => $this->categoriesToArray($categoryIds),
        ];
    }

    /**
     * @return int[]
     */
    private function getPublishedProductIds(): array
    {
        return DB::table('products')
            ->where('published', true)
            ->whereNull('deleted_at')
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @return int[]
     */
    private function getProductIds(FeedEntity $feed, bool $in): array
    {
        $products = $in ? $feed->productsIn : $feed->productsOut;
        $tags = $in ? $feed->tagsIn : $feed->tagsOut;
        $categories = $in ? $feed->categoriesIn : $feed->categoriesOut;
        $rooms = $in ? $feed->roomsIn : $feed->roomsOut;
        $groups = $in ? $feed->groupsIn : $feed->groupsOut;
        $promotions = $in ? $feed->promotionsIn : $feed->promotionsOut;

        if (!$products && !$tags && !$categories && !$rooms && !$groups && !$promotions) {
            return [];
        }

        return DB::table('products')
            ->select('products.id')
            ->whereNull('products.deleted_at')
            ->where(function ($query) use ($products, $tags, $categories, $rooms, $groups, $promotions) {
                if ($products) {
                    $query->whereIn('products.id', $products);
                }
                if ($tags) {
                    $query->orWhereExists(fn ($q) => $q
                        ->selectRaw('1')
                        ->from('tags_products')
                        ->whereColumn('tags_products.product_id', 'products.id')
                        ->whereIn('tags_products.tag_id', $tags));
                }
                if ($categories) {
                    $query->orWhereExists(fn ($q) => $q
                        ->selectRaw('1')
                        ->from('categories_products')
                        ->whereColumn('categories_products.product_id', 'products.id')
                        ->whereIn('categories_products.category_id', $categories));
                    $query->orWhereIn('products.main_category_id', $categories);
                }
                if ($rooms) {
                    $query->orWhereExists(fn ($q) => $q
                        ->selectRaw('1')
                        ->from('rooms_products')
                        ->whereColumn('rooms_products.product_id', 'products.id')
                        ->whereIn('rooms_products.room_id', $rooms));
                }
                if ($groups) {
                    $query->orWhereExists(fn ($q) => $q
                        ->selectRaw('1')
                        ->from('groups_products')
                        ->whereColumn('groups_products.product_id', 'products.id')
                        ->whereIn('groups_products.group_id', $groups));
                }
                if ($promotions) {
                    $query->orWhereExists(fn ($q) => $q
                        ->selectRaw('1')
                        ->from('promotions_products')
                        ->whereColumn('promotions_products.product_id', 'products.id')
                        ->whereIn('promotions_products.promotion_id', $promotions));
                }
            })
            ->pluck('products.id')
            ->map(static fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @param int[] $ids
     * @return FeedProductData[]
     */
    private function productsToArray(array $ids, ?int $priceMin = null, ?int $priceMax = null): array
    {
        if (empty($ids)) {
            return [];
        }

        // Для фида используем розничные цены, поэтому ClientContext пустой (retail по умолчанию).
        $cards = $this->productIndexQueryRepository->loadProductCards($ids, new ClientContext());

        // Поля, которых нет в карточке товара: описание, основная категория и габариты.
        $meta = DB::table('products')
            ->whereIn('id', $ids)
            ->whereNull('deleted_at')
            ->select(['id', 'description', 'main_category_id', 'dimensions'])
            ->get()
            ->keyBy('id');

        $attributeRows = $this->attributeRows($ids);
        $variantNames = $this->variantNames($attributeRows);
        $roomNames = $this->roomNames($ids);

        $result = [];
        foreach ($cards as $card) {
            $id = (int) $card['id'];
            $isSale = (bool) ($card['is_sale'] ?? true);
            $regular = $isSale ? (float) ($card['price'] ?? 0) : 0.0;
            $previous = $isSale ? (float) ($card['price_previous'] ?? 0) : 0.0;

            $promotion = $card['promotion'] ?? null;
            $promoPrice = ($promotion['has'] ?? false) ? (float) ($promotion['price'] ?? 0) : 0.0;

            // При действующей акции цена по акции выводится как основная,
            // базовая цена уходит в oldprice.
            $price = $promoPrice > 0 ? $promoPrice : $regular;

            // Фильтр по цене, если задан.
            if ($priceMin !== null && $price < $priceMin) {
                continue;
            }
            if ($priceMax !== null && $price > $priceMax) {
                continue;
            }

            $row = $meta->get($id);

            $result[] = new FeedProductData(
                id: $id,
                name: $card['name'],
                description: $row?->description ?? '',
                images: $this->galleryThumbUseCase->execute($id, self::PHOTO_MODEL_TYPE),
                url: route('shop.product.view', $card['slug']),
                price: $price,
                preprice: $promoPrice > 0 ? $regular : $previous,
                category: $row?->main_category_id !== null ? (int) $row?->main_category_id : null,
                store: true,
                pickup: true,
                delivery: true,
                code: $card['code'],
                params: $this->buildParams($id, $row, $attributeRows, $variantNames, $roomNames),
            );
        }

        return $result;
    }

    /**
     * Атрибуты «Цвет» и «Материал» для списка товаров.
     *
     * @param int[] $ids
     * @return Collection<int, Collection<int, object>>
     */
    private function attributeRows(array $ids): Collection
    {
        return DB::table('attributes_products')
            ->join('attributes', 'attributes.id', '=', 'attributes_products.attribute_id')
            ->whereIn('attributes_products.product_id', $ids)
            ->whereIn('attributes.name', [AttributeName::COLOR, AttributeName::MATERIAL])
            ->select(
                'attributes_products.product_id',
                'attributes.id as attribute_id',
                'attributes.name',
                'attributes.type',
                'attributes_products.value',
            )
            ->get()
            ->groupBy('product_id');
    }

    /**
     * Имена вариантов атрибутов по id варианта.
     *
     * @param Collection<int, Collection<int, object>> $attributeRows
     * @return Collection<int, string>
     */
    private function variantNames(Collection $attributeRows): Collection
    {
        $variantIds = [];
        foreach ($attributeRows as $rows) {
            foreach ($rows as $row) {
                if ($row->type !== AttributeType::TYPE_VARIANT) {
                    continue;
                }

                $value = json_decode($row->value, true);
                foreach (is_array($value) ? $value : [$value] as $variantId) {
                    if ($variantId !== null && $variantId !== '') {
                        $variantIds[] = (int) $variantId;
                    }
                }
            }
        }

        if (empty($variantIds)) {
            return collect();
        }

        return DB::table('attribute_variants')
            ->whereIn('id', array_values(array_unique($variantIds)))
            ->pluck('name', 'id');
    }

    /**
     * Названия комнат для списка товаров.
     *
     * @param int[] $ids
     * @return Collection<int, Collection<int, string>>
     */
    private function roomNames(array $ids): Collection
    {
        return DB::table('rooms_products')
            ->join('rooms', 'rooms.id', '=', 'rooms_products.room_id')
            ->whereIn('rooms_products.product_id', $ids)
            ->select('rooms_products.product_id', 'rooms.name')
            ->orderBy('rooms.name')
            ->get()
            ->groupBy('product_id')
            ->map(fn (Collection $rooms) => $rooms->pluck('name')->values());
    }

    /**
     * @param Collection<int, Collection<int, object>> $attributeRows
     * @param Collection<int, string> $variantNames
     * @param Collection<int, Collection<int, string>> $roomNames
     * @return FeedProductParamData[]
     */
    private function buildParams(
        int $id,
        ?object $row,
        Collection $attributeRows,
        Collection $variantNames,
        Collection $roomNames,
    ): array {
        $params = [];

        $dimensions = json_decode($row?->dimensions ?? '{}', true) ?: [];

        $height = (float) ($dimensions['height'] ?? 0);
        $width = (float) ($dimensions['width'] ?? 0);
        $depth = (float) ($dimensions['depth'] ?? 0);

        if ($height > 0) {
            $params[] = new FeedProductParamData('Высота', (string) $height);
        }
        if ($width > 0) {
            $params[] = new FeedProductParamData('Ширина', (string) $width);
        }
        if ($depth > 0) {
            $params[] = new FeedProductParamData('Глубина', (string) $depth);
        }

        foreach ($attributeRows->get($id, collect()) as $attributeRow) {
            foreach ($this->attributeValues($attributeRow, $variantNames) as $value) {
                $params[] = new FeedProductParamData($attributeRow->name, $value);
            }
        }

        foreach ($roomNames->get($id, collect()) as $roomName) {
            $params[] = new FeedProductParamData('Комнаты', (string) $roomName);
        }

        return $params;
    }

    /**
     * @return string[]
     */
    private function attributeValues(object $row, Collection $variantNames): array
    {
        $value = json_decode($row->value, true);

        if ($row->type === AttributeType::TYPE_VARIANT) {
            $values = [];
            foreach (is_array($value) ? $value : [$value] as $variantId) {
                $name = $variantNames->get((int) $variantId);
                if ($name !== null) {
                    $values[] = (string) $name;
                }
            }

            return $values;
        }

        if (is_array($value)) {
            $value = implode(', ', $value);
        }

        $value = trim((string) ($value ?? ''));

        return $value === '' ? [] : [$value];
    }

    /**
     * @param int[] $ids
     * @return FeedCategoryData[]
     */
    private function categoriesToArray(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        // Загружаем все категории одной выборкой, чтобы обойти дерево в памяти без N+1.
        $map = Category::query()
            ->select(['id', 'name', 'parent_id'])
            ->get()
            ->keyBy('id');

        $result = [];
        foreach ($ids as $id) {
            $this->appendCategory($result, $map, $id);
        }

        return array_values($result);
    }

    /**
     * @param array<int, FeedCategoryData> $result
     * @param Collection<int, Category> $map
     */
    private function appendCategory(array &$result, Collection $map, ?int $id): void
    {
        if ($id === null) {
            return;
        }

        /** @var Category|null $category */
        $category = $map->get($id);
        if ($category === null) {
            return;
        }

        // Родитель добавляется раньше дочернего (требование Yandex Market).
        if ($category->parent_id !== null) {
            $this->appendCategory($result, $map, (int) $category->parent_id);
        }

        $result[$id] = new FeedCategoryData(
            id: $category->id,
            name: $category->name,
            parent: $category->parent_id !== null ? (int) $category->parent_id : null,
        );
    }

    /**
     * @return array{name: string, company: string, description: string, url: string, preprice: bool}
     */
    private function getInfo(?FeedEntity $feed = null): FeedInfoData
    {
        $trader = $this->traderRepository->getDefault();

        $name = $feed !== null && !empty($feed->setTitle)
            ? $feed->setTitle
            : ($trader->name ?? '');

        return new FeedInfoData(
            name: $name,
            company: $name,
            description: $feed !== null && !empty($feed->setDescription)
                ? $feed->setDescription
                : ($trader->description ?? ''),
            url: request()->host(),
            preprice: $feed?->setPreprice ?? false,
        );
      /*  return [
            'name' => $name,
            'company' => $name,
            'description' => $feed !== null && !empty($feed->setDescription)
                ? $feed->setDescription
                : ($trader->description ?? ''),
            'url' => request()->host(),
            'preprice' => $feed?->setPreprice ?? false,
        ];
        */
    }
}
