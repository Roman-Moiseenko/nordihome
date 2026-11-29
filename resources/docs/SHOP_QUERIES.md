# Инструкция по построению Query для фронтенда (модуль Shop)

Данный документ описывает, как устроены Query-классы витрины (публичной части сайта) в модуле `Shop`:
как они получают данные **минимальным количеством запросов**, формируют **Page Data** и передают её в шаблон.

В отличие от админ-панели (Inertia/Vue), витрина модуля `Shop` рендерится **Blade-шаблонами**.
Контроллер возвращает `view(...)` и передаёт в неё единственный объект страницы — **Page Data** (`$pageData`).

---

## 1. Общая картина: путь запроса

```
Browser
  → Route (app/Modules/Shop/routes/web.php)
    → Middleware group 'storefront' (bootstrap/app.php)
        → InjectClientContextMiddleware (создаёт ClientContext)
    → Controller (Presentation/Http/Controllers/Web/*)
        → Query (Application/Queries/{Entity}/{Entity}PageQuery)
            → Query-Repository (Infrastructure/Persistence/Query/*)
                → DB::table / Eloquent (только чтение)
            → DTO (Application/DTOs/**)
            → SeoAdapter / SchemaBuilder / PaginatorBuilder
        → возвращает PageData
    → view('shop...', ['pageData' => $data])
```

Ключевое отличие от админки: фронтовые Query **не работают с Domain Entity**. Они используют:
- **DTO** из `Application/DTOs/**` как результат;
- **Query-репозитории** из `Infrastructure/Persistence/Query/*` (сырые `DB::table`-запросы / Eloquent `Builder` только на чтение).

---

## 2. Маршруты

Файл маршрутов: [`app/Modules/Shop/routes/web.php`](app/Modules/Shop/routes/web.php:18).

Все маршруты обёрнуты в группу с префиксом имени `shop.`:

| Имя маршрута | URL | Контроллер@метод | Query |
|---|---|---|---|
| `shop.home` | `/` | `PageController@home` | — |
| `shop.category.index` | `/catalog` | `CatalogController@index` | `CategoryIndexQuery` |
| `shop.category.view` | `/catalog/{slug}` | `CatalogController@view` | `CategoryPageQuery::execute()` |
| `shop.novelty` | `/novelty` | `CatalogController@novelty` | `CategoryPageQuery::executeNew()` |
| `shop.product.view` | `/shop/{slug}` | `ProductController@view` | `ProductViewQuery` |
| `shop.product.view-draft` | `/shop/draft/{product}` | `ProductController@view_draft` | `ProductViewQuery` (published=false) |
| `shop.product.search-index` | `/shop/search` | `ProductController@searchIndex` | `PageProductSearchQuery` |
| `shop.room.index` / `shop.room.view` | `/room`, `/room/{slug}` | `RoomController` | `RoomIndexQuery` / `RoomPageQuery` |
| `shop.brand.view` | `/brand/{slug}` | `BrandController@view` | `BrandPageQuery` |
| `shop.group.view` | `/group/{slug}` | `GroupController@view` | `GroupPageQuery` |
| `shop.tag.view` | `/tag/{slug}` | `TagController@view` | `TagPageQuery` |
| `shop.promotion.view` | `/promotion/{slug}` | `PromotionController@view` | `PromotionPageQuery` |
| `shop.ikea.*` | `/ikea/*` | `IkeaController` | `Ikea*Query` |

Пример группы категории: [`routes/web.php`](app/Modules/Shop/routes/web.php:52).

---

## 3. Middleware и контекст клиента (ClientContext)

Группа middleware `storefront` объявлена в [`bootstrap/app.php`](bootstrap/app.php:98):

```
web,
InjectClientContextMiddleware,
IdentifyVisitorMiddleware,
LinkVisitorToClientMiddleware,
TrackPageViewMiddleware
```

[`InjectClientContextMiddleware`](app/Modules/Shop/Presentation/Http/Middlewares/InjectClientContextMiddleware.php:11) создаёт
[`ClientContext`](app/Modules/Shop/Application/DTOs/ClientContext.php:7) через [`ClientContextFactory`](app/Modules/Shop/Application/Services/ClientContextFactory.php:10)
и кладёт его в `$request->attributes->get('client_context')` (а также в контейнер как singleton).

Состав `ClientContext`:
- `id` — ID клиента (если авторизован как клиент);
- `uuid` — cookie `user_cookie_id` (для корзины/избранного неавторизованного);
- `priceType` — тип цены клиента (`PriceType::retail()` по умолчанию);
- `ip`, `region` — cookie `user_cookie_region`.

Контроллеры витрины наследуют [`ShopAbstractController`](app/Modules/Shop/Presentation/Http/Controllers/Web/ShopAbstractController.php:11),
метод `getClient(Request $request)` возвращает `ClientContext` (или новый пустой, если middleware не отработал).

> **Важно:** все Query, загружающие цены/флаги корзины/избранного, обязаны принимать `ClientContext`
> и прокидывать его в репозитории, чтобы цены и флаги (`is_wish`, `in_cart`) считались для конкретного клиента/региона.

---

## 4. Контроллеры

Контроллер «тонкий»: получает входные параметры, вызывает Query, рендерит view. Примеры:

[`CatalogController::view()`](app/Modules/Shop/Presentation/Http/Controllers/Web/CatalogController.php:33):

```php
public function view(Request $request, $slug): View|Factory|\Illuminate\View\View
{
    $data = $this->categoryPageQuery->execute($slug, $request->all(), $this->getClient($request));
    if (is_null($data)) abort(404, 'Категория не найдена');

    return view('shop.product.index', [
        'pageData' => $data,
        'request' => $request->all(),
    ]);
}
```

[`ProductController::view()`](app/Modules/Shop/Presentation/Http/Controllers/Web/ProductController.php:29):

```php
public function view(Request $request, $slug)
{
    $client = $this->getClient($request);
    $data = $this->productViewQuery->execute($slug, $client);

    if (is_null($data)) abort(404, 'Товар не найден');
    return view('shop.product.view', [
        'pageData' => $data,
    ]);
}
```

Правила:
- `null` из Query означает «сущность не найдена» → контроллер делает `abort(404)`.
- Параметры запроса (`$request->all()`) передаются в Query как **массив** `$params` (для фильтров/сортировки/пагинации).
- `$request->all()` дополнительно кладётся в view как `$request`, чтобы Blade мог подсветить активные фильтры.

---

## 5. Page Data (объект страницы)

Расположение: `app/Modules/Shop/Application/DTOs/Pages/`.

Базовый (пустой) класс — [`AbstractPageData`](app/Modules/Shop/Application/DTOs/Pages/AbstractPageData.php:5).
Каждая страница имеет собственный Page Data, который **целиком** передаётся в view как `$pageData`.

Два эталонных примера:

### 5.1 Список товаров с фильтрами — [`ProductIndexPageData`](app/Modules/Shop/Application/DTOs/Pages/ProductIndexPageData.php:15)

```php
class ProductIndexPageData
{
    public function __construct(
        public CategoryRoomMainData    $mainInfo,    // заголовок/категория (или комната/бренд)
        public ?CategoryRoomSecondData $secondInfo,  // вторичная навигация (например, «по комнатам»)
        public array                   $blocks,      // ContentBlockPageData[] — контент-блоки
        public array                   $products,    // ProductCardData[] — карточки товаров
        public PaginatorData           $paginator,   // пагинация
        public FilterProductsData      $filters,     // фильтры + активная сортировка
        public SeoData                 $meta,        // SEO/OG
        public SchemaData              $schema,      // Schema.org (JSON-LD)
    ) {}
}
```

### 5.2 Страница товара — [`ProductViewPageData`](app/Modules/Shop/Application/DTOs/Pages/ProductViewPageData.php:11)

```php
class ProductViewPageData
{
    public function __construct(
        public ProductData  $product,      // полные данные товара
        public SeoData      $meta,
        public SchemaData   $schema,
        public ?array $attributes = null,  // характеристики (группы => [name, value])
        public ?array $equivalents = null, // ProductCardData[] — аналоги
        public ?array $bonus = null,
        public ?array $series = null,      // товары той же серии
        public ?array $reviews = null,
        public ?array $related = null,     // связанные (аксессуары)
        public ?array $modification = null,// ProductModificationData[] — модификации
    ) {}
}
```

Правила:
- Page Data — обычный `class` (не `Spatie\LaravelData\Data`), т.к. это **вывод** без валидации.
- Все поля — `public` (мутабельные допускаются: например, `mainInfo->back`, `mainInfo->totalProducts` донаполняются после создания).
- `meta` и `schema` — обязательные поля каждой страницы (рендерятся в общем layout).
- Списки товаров — всегда массив `ProductCardData` (лёгкие карточки), страница товара — `ProductData` (полная сущность).

---

## 6. Структура Query-класса

Расположение: `app/Modules/Shop/Application/Queries/{Entity}/`.

Именование:
- `{Entity}PageQuery` — страница со списком/фильтрами (`CategoryPageQuery`, `RoomPageQuery`, `BrandPageQuery`, `GroupPageQuery`, `PromotionPageQuery`, `PostPageQuery`).
- `{Entity}ViewQuery` — одиночная сущность (`ProductViewQuery`, `PageViewQuery`).
- `{Entity}IndexQuery` — индексная страница (корень каталога/комнат).
- `Get{Entity}TreeQuery` — деревья для меню/composer (`GetCategoryTreeQuery`, `GetRoomTreeQuery`).

Правила:
- Класс `readonly`; зависимости — только через конструктор (репозитории, билдеры, сервисы).
- Один публичный метод `execute(...)`.
- Возвращает **Page Data** либо `null` (если сущность не найдена).
- Никакой записи в БД, только чтение.
- Для «неизменных» данных применяется кэширование (`cache_remember`).

---

## 7. Разбор CategoryPageQuery (список товаров с фильтрами)

Файл: [`CategoryPageQuery.php`](app/Modules/Shop/Application/Queries/Category/CategoryPageQuery.php:47).

Сигнатура:

```php
public function execute(string $slug, array $params, ClientContext $clientContext): ?ProductIndexPageData
```

Пошаговый алгоритм (это и есть эталонная схема для любой страницы-списка):

### Шаг 1. Веб-настройки
```php
$web = $this->webSettingsUseCase->execute();
```
Нужны для `ogSiteName`. См. [`GetWebSettingsUseCase`](app/Modules/Setting/Application/Actions/GetWebSettingsUseCase.php:11).

### Шаг 2. Основная сущность страницы
```php
$mainInfo = $this->repository->getCategory($slug);
if (is_null($mainInfo)) return null;
```
[`CategoryPageQueryRepository::getCategory()`](app/Modules/Shop/Infrastructure/Persistence/Query/CategoryPageQueryRepository.php:27) —
**один** `DB::table`-запрос, который join-ит родителя (`categories as parent`) и главное фото (`photos`), затем отдельным
запросом выбирает `children` (подкатегории). Возвращает [`CategoryRoomMainData`](app/Modules/Shop/Application/DTOs/Entities/CategoryRoomMainData.php:9).

### Шаг 3. Все ID товаров категории (без фильтров) — кэш
```php
$allProductIds = cache_remember(
    str_replace('{id}', (string)$mainInfo->id, CacheInvalidationRegistry::CATEGORY_PRODUCTS_ID),
    now()->addDay(),
    fn() => $this->repository->getProductIdsInCategory($mainInfo->id),
);
```
[`getProductIdsInCategory()`](app/Modules/Shop/Infrastructure/Persistence/Query/CategoryPageQueryRepository.php:76) учитывает
вложенность категорий через NestedSet (`_lft`/`_rgt`) и обе связи: `products.main_category_id` и pivot `categories_products`.
Возвращает **только `id`** — это ключевой приём: список страницы оперирует ID, а не полными моделями.

### Шаг 4. Вторичная навигация (комнаты)
```php
$roomsRaw = $this->repository->getRoomsByProductIds($allProductIds, $params);
```
[`getRoomsByProductIds()`](app/Modules/Shop/Infrastructure/Persistence/Query/CategoryPageQueryRepository.php:119) применяет
текущие фильтры к товарам и через `rooms_products` + NestedSet получает корневые комнаты. Результат упаковывается в
[`CategoryRoomSecondData`](app/Modules/Shop/Application/DTOs/Entities/CategoryRoomSecondData.php:7).

### Шаг 5. Фильтрация + сортировка + пагинация по ID
```php
$idPaginator = $this->productIndexQueryRepository->getFilterSortPaginationProducts($params, $allProductIds, $page, $perPage);
```
[`getFilterSortPaginationProducts()`](app/Modules/Shop/Infrastructure/Persistence/Query/ProductIndexQueryRepository.php:25):
- `Product::whereIn('id', $allIds)` → [`applyFilters()`](app/Modules/Shop/Infrastructure/Persistence/Query/AttributeQueryRepository.php:349)
  → [`applySorting()`](app/Modules/Shop/Infrastructure/Persistence/Query/AttributeQueryRepository.php:449);
- `paginate($perPage, ['id'], 'page', $page)` — выбирается **только колонка `id`**;
- возвращается `LengthAwarePaginator`, где `items` — коллекция **ID** (не моделей).

Таким образом на этом шаге у нас есть `total` (общее число с учётом фильтров) и массив ID текущей страницы.

### Шаг 6. Загрузка карточек товаров (массово, по ID)
```php
$productCardsRaw = $this->productIndexQueryRepository->loadProductCards($productIds, $clientContext);
```
[`loadProductCards()`](app/Modules/Shop/Infrastructure/Persistence/Query/ProductIndexQueryRepository.php:66) — **один** основной запрос
по `whereIn('products.id', $ids)` (с сохранением порядка через `FIELD(...)`), плюс **4 агрегатных запроса** по тем же ID:
- количество отзывов (`product_reviews`);
- активные акции (`promotions_products` + `promotions`);
- остатки (`storage_items`);
- предыдущая цена (`product_prices`).

Фото в карточках подбираются **подзапросами в SELECT** (два первых фото галереи `sort = 0` и `sort = 1`), а не отдельными запросами.
Результат — массив сырых массивов, который затем маппится в [`ProductCardData`](app/Modules/Shop/Application/DTOs/Entities/ProductCardData.php:10).

### Шаг 7. Региональная цена
```php
$productCards = array_map(
    fn(array $item) => $this->regionalPriceCalculator->productCardData(
        ProductCardData::fromArray($item),
        $clientContext->region
    ),
    $productCardsRaw
);
```
[`RegionalPriceCalculator`](app/Modules/Shop/Application/Services/RegionalPriceCalculator.php:9) применяет региональный
коэффициент к `price`, `price_previous` и цене акции (пока `*1.4` для всех регионов кроме `39`).

### Шаг 8. Пагинатор для фронта
```php
$paginator = $this->paginatorBuilder->build(
    total: $idPaginator->total(),
    perPage: $perPage,
    currentPage: $page,
    options: [
        'path' => '/' . request()->path(),
        'query' => array_diff_key(request()->query(), ['page' => null]),
    ]
);
```
[`PaginatorBuilder`](app/Modules/Shop/Infrastructure/Persistence/Builders/PaginatorBuilder.php:15) строит
[`PaginatorData`](app/Modules/Shop/Application/DTOs/PageElements/PaginatorData.php:23): `total`, `perPage`, `currentPage`,
`lastPage`, `hasPages`, `onFirstPage`, `hasMorePages`, `elements`, `url` (карта page => url), `previousPageUrl`, `nextPageUrl`.

### Шаг 9. Фильтры (агрегаты) — кэш
```php
$filters = $this->getCachedFilters($mainInfo->id, $allProductIds);
```
[`getCachedFilters()`](app/Modules/Shop/Application/Queries/Category/CategoryPageQuery.php:255) кэширует агрегаты по ключу
`category_filters_{id}` через [`ProductFiltersResolver`](app/Modules/Shop/Application/Services/ProductFiltersResolver.php:29).
Затем Query добавляет активные параметры (`sortOrder`, `tagId`) и создаёт
[`FilterProductsData`](app/Modules/Shop/Application/DTOs/PageElements/FilterProductsData.php:22)
(поля: `price`, `width`, `height`, `depth` — `MinMaxData`; `attributes`; `brands`; `tags`; `sortOrder`; `tagId`).

### Шаг 10. Контент-блоки и FAQ
```php
$blocks = $this->blockRepository->getBlocksByContainer('category', $mainInfo->id);
```
Блоки рендерятся в секциях `content` и `bottom-content` страницы. Если среди блоков есть виджет `faq` —
его `items` вытаскиваются для `FAQSchema`.

### Шаг 11. Мета-теги
```php
$meta = $this->seoAdapter->getSeo('catalog.category', $mainInfo, $page);
$meta->ogSiteName = $web->web_name;
$meta->canonical = route('shop.category.view', $slug);
if (!is_null($mainInfo->image)) $meta->addImage(OgImage::fromData($mainInfo->image));
```
Подробнее — раздел 9.

### Шаг 12. Schema.org
```php
$schema = $this->schemaBuilder->buildForProductIndex($productCards, $mainInfo->slug, 'category', $faq, $meta);
```
Подробнее — раздел 10.

### Шаг 13. Возврат Page Data
```php
return new ProductIndexPageData(
    mainInfo: $mainInfo,
    secondInfo: $secondInfo,
    blocks: $blocks,
    products: $productCards,
    paginator: $paginator,
    filters: $filtersWithOrder,
    meta: $meta,
    schema: $schema,
);
```

> `executeNew()` ([строка 161](app/Modules/Shop/Application/Queries/Category/CategoryPageQuery.php:161)) — упрощённый вариант
> для страницы «Новинки»: нет категории из БД (синтетический `CategoryRoomMainData`), нет кэша фильтров,
> `meta`/`schema` строятся упрощённо (`createSchema()`).

---

## 8. Разбор ProductViewQuery (страница товара)

Файл: [`ProductViewQuery.php`](app/Modules/Shop/Application/Queries/Product/ProductViewQuery.php:34).

```php
public function execute(string $slug, ClientContext $clientContext, bool $published = true): ?ProductViewPageData
```

Алгоритм:

### Шаг 1. Товар одним комплексным запросом
```php
$product = $this->repository->getProductBySlug($slug, $clientContext, $published);
if (is_null($product)) return null;
```
[`ProductViewQueryRepository::getProductBySlug()`](app/Modules/Shop/Infrastructure/Persistence/Query/ProductViewQueryRepository.php:34) —
один `DB::table('products')`-запрос с join категории и бренда и **подзапросами в SELECT**:
- текущая цена (`product_prices` по типу цены клиента);
- предыдущая цена;
- количество опубликованных отзывов;
- данные активной акции (`promotions_products` + `promotions`);
- логотип бренда (`photos` подзапросы `id` и `file`);
- флаги `is_wish` / `in_cart` (LEFT JOIN по `wishes`/`cart_storage` или `cart_cookie` в зависимости от `id`/`uuid`).

Затем **отдельным** запросом загружается галерея (`photos` с `type = 'gallery'`, `orderBy('sort')`) —
для каждого фото через [`GetImageThumbByRowUseCase`](app/Modules/Shared/Application/Actions/GetImageThumbByRowUseCase.php:23)
строятся три URL: `card`, `mini`, `original` (см. раздел 11). Итог — [`ProductData`](app/Modules/Shop/Application/DTOs/Entities/ProductData.php:9).

### Шаг 2. Региональная цена
```php
$product = $this->regionalPriceCalculator->productData($product, $clientContext->region);
```

### Шаг 3. Характеристики и категории
```php
$attributes = $this->repository->getAttributes($product);   // группы => [name, value]
$categories = $this->repository->getCategories($product->id);
```
- [`getAttributes()`](app/Modules/Shop/Infrastructure/Persistence/Query/ProductViewQueryRepository.php:300) — атрибуты товара с
  типами (`bool`, `int/float`, `variant`) и вариантами, сгруппированные по `attribute_groups`.
- [`getCategories()`](app/Modules/Shop/Infrastructure/Persistence/Query/ProductViewQueryRepository.php:386) — основная категория
  + pivot-категории, с изображениями (используются в `ProductSchema` как breadcrumb-категории).

### Шаг 4. Мета-теги
```php
$meta = $this->seoAdapter->getSeo('catalog.product', $product);
$meta->canonical = route('shop.product.view', $product->slug);
$meta->ogSiteName = $web->web_name;
foreach ($product->images as $image) {
    $meta->addImage(OgImage::fromData($image));
}
$meta->productAvailability = $product->only_on_order ? 'preorder' : 'instock';
$meta->productRetailerId = $product->code;
$meta->productPrice = $product->price;
```

### Шаг 5. Schema.org (товар)
```php
$schema = $this->schemaBuilder->buildForProduct($product, $meta, $attributes, $categories);
```

### Шаг 6. Аналоги и модификации
```php
$equivalentIds = $this->equivalentRepository->getProductIds($product->id);
$equivalents = $this->indexQueryRepository->loadProductCards($equivalentIds, $clientContext);
// ... маппинг в ProductCardData + региональная цена

$modification = $this->modificationResolver->resolveForProduct($product->id, $clientContext);
```
Аналоги грузятся тем же массовым методом `loadProductCards()`. Модификации —
через [`ProductModificationResolver`](app/Modules/Shop/Application/Services/ProductModificationResolver.php:79).

### Шаг 7. Возврат Page Data
```php
return new ProductViewPageData(
    product: $product,
    meta: $meta->asProduct(),
    schema: $schema,
    attributes: $attributes,
    equivalents: $equivalentCards,
    modification: $modification,
);
```
`asProduct()` переводит `ogType` в `product`, чтобы в [`partials/seo-meta.blade.php`](resources/views/partials/seo-meta.blade.php:41)
вывелись товарные OG-теги (`product:price:amount`, `og:availability` и т.д.).

---

## 9. Мета-теги (SeoData)

Класс: [`SeoData`](app/Modules/Shop/Application/DTOs/PageElements/SeoData.php:5).

Формирование: [`SeoAdapter`](app/Modules/Shop/Infrastructure/Persistence/SeoAdapter.php:21) →
`MetaTemplateRepository::generateSeo($entityKey, $dto)` (шаблоны SEO по ключу сущности, например `catalog.category`, `catalog.product`).
Если `page > 1` — к `title` дописывается ` - Страница N` (антидубль).

Затем Query донаполняет:
- `ogSiteName` (из веб-настроек);
- `canonical` (канонический URL страницы);
- `ogImages` (через `addImage(OgImage::fromData(...))`);
- для товара — `productAvailability`, `productRetailerId`, `productPrice`.

Хелперы `SeoData`: `withCanonical()`, `asProduct()`, `asArticle()`, `withOgImage()`, `addImage()`.

Рендер: в [`layouts/main.blade.php`](resources/views/layouts/main.blade.php:12) —
```blade
@if(isset($pageData) && !is_null($pageData->meta))
    @include('partials.seo-meta', ['meta' => $pageData->meta])
@endif
```
Сам вывод — [`resources/views/partials/seo-meta.blade.php`](resources/views/partials/seo-meta.blade.php:6).

---

## 10. Schema.org (JSON-LD)

Класс-контейнер: [`SchemaData`](app/Modules/Shop/Domain/Schema/SchemaData.php:7) (`@context` + `@graph` из `SchemaElement[]`).

Билдер: [`SchemaBuilder`](app/Modules/Shop/Infrastructure/Persistence/Builders/SchemaBuilder.php:30). Основные методы:

| Метод | Для чего |
|---|---|
| `buildForProduct()` | страница товара: WebPage + Organization + Breadcrumb + Product (+Offer, категории, бренд, габариты, цвет) |
| `buildForProductIndex()` | список товаров: WebPage + Organization + Breadcrumb + ItemList (товары с Offer) + FAQ |
| `buildForCategoryIndex()` | индекс категорий/комнат: WebPage + Breadcrumb + ItemList |
| `buildForPage()` / `buildForPost()` / `buildForPosts()` | контентные страницы/статьи |
| `createSchema()` | минимальный граф (WebPage + Organization) |

Элементы схемы лежат в `app/Modules/Shop/Domain/Schema/` (`WebPageSchema`, `BreadcrumbSchema`, `ProductSchema`,
`ProductOfferSchema`, `OfferSchema`, `ItemListSchema`, `FAQSchema`, `OrganizationSchema`, `ArticleSchema`).

Хлебные крошки для схемы берутся через [`BreadcrumbService`](app/Modules/Shop/Infrastructure/Services/BreadcrumbService.php:16),
который вызывает `Diglactic\Breadcrumbs` по имени маршрута. Сами определения крошек — [`Presentation/Http/breadcrumbs.php`](app/Modules/Shop/Presentation/Http/breadcrumbs.php:13).

Рендер в Blade — во всех страницах одинаково:
```blade
<script type="application/ld+json" class="schemantra.com">
    {!! json_encode($pageData->schema, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) !!}
</script>
```
Пример — [`resources/views/shop/product/view.blade.php`](resources/views/shop/product/view.blade.php:235).

---

## 11. Изображения

Хранение: полиморфная таблица `photos` (`imageable_id`, `model_type`, `type`, `sort`, `file`, `alt`, `title`, `description`, `format`, `width`, `height`).

`model_type`:
- `catalog.product` — товар (галерея `type = 'gallery'`, главное `type = 'image'`);
- `catalog.category` — категория;
- `catalog.brand` — бренд.

Получение URL — [`GetImageThumbByRowUseCase`](app/Modules/Shared/Application/Actions/GetImageThumbByRowUseCase.php:23):
принимает `\stdClass` с полями `id`, `photo_id`, `photo_file`, `model_type` и `thumb`:
- `thumb === null` → оригинал `PhotoService::getUploadUrl()`;
- `thumb` задан (`catalog`, `card`, `mini`, `original`) → `PhotoService::getThumbUrl()`;
- нет `photo_file`/`photo_id` → `/images/no-image.jpg`.

DTO изображения: [`ImageInfoData`](app/Modules/Shop/Application/DTOs/Elements/ImageInfoData.php:5)
(`full`, `src`, `alt`, `title`, `description`, `mini`, `format`, `width`, `height`).

Где формируется:
- **Карточки товара (список)** — [`buildImageDataFromRow()`](app/Modules/Shop/Infrastructure/Persistence/Query/ProductIndexQueryRepository.php:365)
  (два фото `sort=0`/`sort=1` через подзапросы в SELECT).
- **Страница товара** — цикл по галерее в [`getProductBySlug()`](app/Modules/Shop/Infrastructure/Persistence/Query/ProductViewQueryRepository.php:174)
  (для каждого фото три варианта: `card`, `mini`, `original`).
- **Категория** — [`ImageInfoDataHelper::build()`](app/Modules/Shop/Application/Helpers/ImageInfoDataHelper.php:31)
  (строит `ImageInfoData` из строки выборки `photos`).
- **OG-изображение** — [`OgImage::fromData()`](app/Modules/Shop/Application/DTOs/PageElements/OgImage.php:22).

---

## 12. Пагинация

Кастомная (не `LengthAwarePaginator` для фронта): [`PaginatorBuilder`](app/Modules/Shop/Infrastructure/Persistence/Builders/PaginatorBuilder.php:15) →
[`PaginatorData`](app/Modules/Shop/Application/DTOs/PageElements/PaginatorData.php:23).

Поля `PaginatorData`: `total`, `perPage`, `currentPage`, `lastPage`, `hasPages`, `onFirstPage`, `hasMorePages`,
`elements` (формат как у `LengthAwarePaginator`: строка `...` или массив `[page => url]`),
`url` (карта `page => url`), `previousPageUrl`, `nextPageUrl`.

Рендер — [`resources/views/shop/widgets/paginator.blade.php`](resources/views/shop/widgets/paginator.blade.php).

---

## 13. Фильтрация и сортировка

### Фильтры (применение к Eloquent-запросу)
[`AttributeQueryRepository::applyFilters()`](app/Modules/Shop/Infrastructure/Persistence/Query/AttributeQueryRepository.php:349):

| Параметр | Тип | Логика |
|---|---|---|
| `price` | `[min, max]` | `whereHas('prices', type=RETAIL, amount >= min, <= max)` |
| `width` / `height` / `depth` | `[min, max]` | `where(колонка, >=/<=')` |
| `brands` | `int[]` | `whereIn('brand_id', ...)` |
| `tags` | `int[]` | `whereHas('tags', ...)` для каждого тега |
| `a_{attrId}` | — | атрибут товара: `bool` → наличие связи; `int/float` → CAST value в DECIMAL; `variant` → `JSON_CONTAINS`/`value = id` |

### Сортировка
[`AttributeQueryRepository::applySorting()`](app/Modules/Shop/Infrastructure/Persistence/Query/AttributeQueryRepository.php:449):
- `price-down` / `price-up` — по последней розничной цене (подзапрос в `product_prices`);
- `name` — по имени;
- `rating` — по `current_rating`;
- по умолчанию — `priority DESC, published_at DESC, id`.

### Агрегаты фильтров
[`ProductFiltersResolver`](app/Modules/Shop/Application/Services/ProductFiltersResolver.php:29) →
`AttributeQueryRepository::getFilterAggregatesByCategoryIdsAndProductIds()` — возвращает `min/max` цены и размеров,
списки брендов, тегов, атрибутов. Результат превращается в [`FilterProductsData`](app/Modules/Shop/Application/DTOs/PageElements/FilterProductsData.php:22).

---

## 14. Кэширование

Хелпер: [`cache_remember()`](app/Modules/Base/Helpers/function.php:182) — в `APP_ENV=local` кэш отключён.

Ключи и инвалидация: [`CacheInvalidationRegistry`](app/Modules/Shop/Infrastructure/Persistence/CacheInvalidationRegistry.php:5).
Примеры ключей:
- `category_products_{id}` — ID товаров категории;
- `category_filters_{id}` — агрегаты фильтров категории;
- `menus`, `contacts`, `category_tree`, `room_tree` и т.д.

Инвалидация — через Eloquent-observers в [`ShopServiceProvider::boot()`](app/Modules/Shop/Providers/ShopServiceProvider.php:126)
(например, [`ProductCacheObserver`](app/Modules/Shop/Infrastructure/Observers/ProductCacheObserver.php) сбрасывает кэши
категорий/комнат/брендов/акций при изменении товара). Также есть команды
[`WarmShopCacheCommand`](app/Modules/Shop/Console/Commands/WarmShopCacheCommand.php) и
[`ForgetShopCacheCommand`](app/Modules/Shop/Console/Commands/ForgetShopCacheCommand.php).

> **Правило:** кэшируем только «дорогие» и не зависящие от клиента данные (ID товаров, агрегаты фильтров, деревья, меню).
> Карточки товаров и цены — НЕ кэшируются, т.к. зависят от `ClientContext` (цена/регион, `is_wish`, `in_cart`).

---

## 15. View Composers (общие данные, передаваемые во все страницы)

Регистрируются в [`ShopServiceProvider::boot()`](app/Modules/Shop/Providers/ShopServiceProvider.php:116) для масок `shop.*`, `cart.*`, `cabinet.*`:

| Composer | Переменные в view |
|---|---|
| [`CategoryComposer`](app/Modules/Shop/Presentation/Http/ViewComposers/CategoryComposer.php:9) | `$categoryTree` |
| [`ClientComposer`](app/Modules/Shop/Presentation/Http/ViewComposers/ClientComposer.php:8) | `$client`, `$ip` |
| `RoomComposer` | `$roomTree` |
| [`WebComposer`](app/Modules/Shop/Presentation/Http/ViewComposers/WebComposer.php:8) | `$web` (настройки сайта), `$config` (`config('shop.frontend')`) |
| [`MenuComposer`](app/Modules/Shop/Presentation/Http/ViewComposers/MenuComposer.php:9) | `$menus`, `$contacts` |
| `IkeaComposer` | только `shop.ikea.*` |
| `AnalyticsComposer` | данные аналитики |

Эти данные подтягиваются через собственные Query (`GetMenusQuery`, `GetContactsQuery`, `GetCategoryTreeQuery`, `GetRoomTreeQuery`)
и **не дублируются** в Page Data.

---

## 16. Регистрация (ServiceProvider)

[`ShopServiceProvider`](app/Modules/Shop/Providers/ShopServiceProvider.php:58):

- `boot()`: команды, переводы, конфиг, маршруты (`middleware: storefront`), view, breadcrumbs, миграции, **View Composers**, **Observers** (инвалидация кэша).
- `register()`: биндинг [`BreadcrumbProviderInterface` → `BreadcrumbService`](app/Modules/Shop/Providers/ShopServiceProvider.php:148).

Группа middleware `storefront` объявлена в [`bootstrap/app.php`](bootstrap/app.php:98).

---

## 17. Чек-лист: как писать новый Query для фронта

1. **Определить Page Data** в `Application/DTOs/Pages/{Entity}PageData.php`:
   - обязательные поля `meta: SeoData` и `schema: SchemaData`;
   - специфичные данные страницы (сущность/список/фильтры/пагинатор/блоки).
2. **Создать Query** в `Application/Queries/{Entity}/{Entity}PageQuery.php` (`readonly`, DI в конструкторе, метод `execute()`).
   - возвращать `?PageData` (null → 404 в контроллере).
3. **Создать/дополнить Query-Repository** в `Infrastructure/Persistence/Query/{Entity}PageQueryRepository.php` (только чтение).
4. **Получить ID** списка одним лёгким запросом (при необходимости — закэшировать через `cache_remember` + ключ из `CacheInvalidationRegistry`).
5. **Отфильтровать/отсортировать/пагинировать по ID** через `getFilterSortPaginationProducts()` (колонка `id`).
6. **Загрузить карточки массово** через `loadProductCards($ids, $clientContext)` (основной `whereIn` + агрегаты по `IN`).
7. **Применить региональную цену** через `RegionalPriceCalculator`.
8. **Построить пагинатор** через `PaginatorBuilder` → `PaginatorData`.
9. **Собрать фильтры** через `ProductFiltersResolver` → `FilterProductsData`.
10. **Собрать meta** через `SeoAdapter` + донаполнить (`ogSiteName`, `canonical`, `ogImages`, для товара — product-поля).
11. **Собрать schema** через `SchemaBuilder` (подходящий метод).
12. **Вернуть Page Data** и в контроллере отрендерить `view(..., ['pageData' => $data])`.
13. **Добавить маршрут** в [`routes/web.php`](app/Modules/Shop/routes/web.php) (имя `shop.{entity}.{action}`),
    при необходимости — **breadcrumbs** в [`Presentation/Http/breadcrumbs.php`](app/Modules/Shop/Presentation/Http/breadcrumbs.php:13).
14. **Шаблон** — в `resources/views/shop/**`; meta/schema подключаются автоматически через layout,
    пагинация — `@include('shop.widgets.paginator', ['paginator' => $pageData->paginator])`.

---

## 18. Сводная карта файлов

| Слой | Путь |
|---|---|
| Маршруты | [`app/Modules/Shop/routes/web.php`](app/Modules/Shop/routes/web.php) |
| Middleware группы | [`bootstrap/app.php`](bootstrap/app.php:98) |
| Контроллеры | `app/Modules/Shop/Presentation/Http/Controllers/Web/` |
| Базовый контроллер | [`ShopAbstractController`](app/Modules/Shop/Presentation/Http/Controllers/Web/ShopAbstractController.php:8) |
| Query | `app/Modules/Shop/Application/Queries/{Entity}/` |
| Query-репозитории | `app/Modules/Shop/Infrastructure/Persistence/Query/` |
| Page Data | `app/Modules/Shop/Application/DTOs/Pages/` |
| DTO сущностей/элементов | `app/Modules/Shop/Application/DTOs/Entities/`, `.../Elements/`, `.../PageElements/` |
| SEO | [`SeoAdapter`](app/Modules/Shop/Infrastructure/Persistence/SeoAdapter.php:14), [`SeoData`](app/Modules/Shop/Application/DTOs/PageElements/SeoData.php:5) |
| Schema | [`SchemaBuilder`](app/Modules/Shop/Infrastructure/Persistence/Builders/SchemaBuilder.php:30), `Domain/Schema/` |
| Изображения | [`GetImageThumbByRowUseCase`](app/Modules/Shared/Application/Actions/GetImageThumbByRowUseCase.php:9) |
| Пагинация | [`PaginatorBuilder`](app/Modules/Shop/Infrastructure/Persistence/Builders/PaginatorBuilder.php:7) |
| Фильтры/сортировка | [`AttributeQueryRepository`](app/Modules/Shop/Infrastructure/Persistence/Query/AttributeQueryRepository.php:349) |
| Кэш | [`CacheInvalidationRegistry`](app/Modules/Shop/Infrastructure/Persistence/CacheInvalidationRegistry.php:5) |
| Breadcrumbs | [`Presentation/Http/breadcrumbs.php`](app/Modules/Shop/Presentation/Http/breadcrumbs.php:13) |
| View Composers | `app/Modules/Shop/Presentation/Http/ViewComposers/` |
| ServiceProvider | [`ShopServiceProvider`](app/Modules/Shop/Providers/ShopServiceProvider.php:58) |
| Шаблоны | `resources/views/shop/**` |
