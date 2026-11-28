<?php

namespace App\Modules\Catalog\Application\Actions\TagProduct;

use App\Modules\Catalog\Application\DTOs\Product\ProductTagData;
use App\Modules\Catalog\Domain\Interfaces\ProductRepositoryInterface;
use App\Modules\Catalog\Domain\Interfaces\TagProductRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

readonly class ListProductByTagQuery
{
    public function __construct(
        private TagProductRepositoryInterface $tagProductRepository,
        private ProductRepositoryInterface $productRepository
    )
    {
    }
    public function execute(int $tagId, int $perPage = 15, int $page = 1): LengthAwarePaginator
    {
        $idPaginator = $this->tagProductRepository->getProductIdsByTag($tagId, $perPage, $page);
        $productIds = $idPaginator->getCollection()->pluck('product_id')->toArray();

        if (empty($productIds)) {
            return new LengthAwarePaginator(
                items: collect(),
                total: $idPaginator->total(),
                perPage: $idPaginator->perPage(),
                currentPage: $idPaginator->currentPage(),
                options: $idPaginator->getOptions(),
            );
        }

        $products = $this->productRepository->findByIds($productIds);
        $dtoCollection = collect($products)->map(fn($product) => ProductTagData::fromEntity($product));

        // Преобразуем каждый элемент в DTO, сохраняя пагинацию
        return new LengthAwarePaginator(
            items: $dtoCollection,
            total: $idPaginator->total(),
            perPage: $idPaginator->perPage(),
            currentPage: $idPaginator->currentPage(),
            options: $idPaginator->getOptions()
        );
    }
}
