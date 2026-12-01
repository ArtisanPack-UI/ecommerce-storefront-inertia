<?php

/**
 * The catalog listing.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\Catalog;

use ArtisanPackUI\Ecommerce\Catalog\CatalogQuery;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductAttribute;
use ArtisanPackUI\Ecommerce\Models\ProductAttributeValue;
use ArtisanPackUI\Ecommerce\Models\ProductTag;
use ArtisanPackUI\Ecommerce\Support\MoneyFormatter;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\OptionsPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\ProductCardPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CategoryPaths;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ProductImages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCache;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Money\Currencies\ISOCurrencies;
use Money\Currency;
use Throwable;

/**
 * The Inertia port of ecommerce-storefront-livewire's `Catalog\Index`.
 *
 * The product grid (spec §7.1): storefront-visible products from the
 * engine's `CatalogQuery`, sorted and paginated, with sort, page, and page
 * size in the query string so a listing can be shared and back/forward
 * restores it. The catalog, category and tag pages send its
 * {@see self::props()} as their `listing` prop.
 *
 * Pages narrow the listing with a scope:
 *
 * ```php
 * ( new CatalogListing( [ 'category' => $category->id ], $request->query() ) )->props();
 * ( new CatalogListing( [ 'tag' => 'summer' ], $request->query() ) )->props();
 * ( new CatalogListing( [ 'featured' => true ] ) )->props();
 * ( new CatalogListing( [ 'ids' => [ 4, 8, 15 ] ] ) )->props();
 * ```
 *
 * The sort options run through `ap.ecommerceStorefrontInertia.catalog.sorts`
 * (key => label; keys must be engine sorts).
 *
 * **Filters** (spec §7.1, sidebar on desktop, a drawer on mobile): category
 * tree, tag, price range, attribute values, in stock, on sale, and minimum
 * rating, each with facet counts from `CatalogQuery::facets()`. A group's
 * own counts ignore its own selection, so picking "Red" still shows how
 * many products are blue; options with no results are disabled, not hidden,
 * unless they are selected. Every filter lives in the query string.
 *
 * The filter groups run through `ap.ecommerceStorefrontInertia.catalog.filters`
 * (key => definition, plus a context array with the `category`, `tag`, and
 * `featured` scope). Unset a key to remove a group (`category`, `tag`,
 * `price`, `attributes`, `in_stock`, `on_sale`, `rating`); restrict the
 * attribute groups with `attributes.only` (attribute keys). Add a group with
 * a new key:
 *
 * ```php
 * addFilter( 'ap.ecommerceStorefrontInertia.catalog.filters', function ( array $filters ): array {
 *     $filters['material'] = [
 *         'type'    => 'options',                          // or 'toggle'
 *         'label'   => __( 'Material' ),
 *         'options' => [ 'wool' => __( 'Wool' ), 'linen' => __( 'Linen' ) ],
 *         'apply'   => fn ( CatalogQuery $query, array $values ) => $query->withAttribute( 'material', $values ),
 *     ];
 *
 *     return $filters;
 * } );
 * ```
 *
 * A custom group's value is in the query string under `f[{key}]`; `apply`
 * gets the chosen option values (or true for a toggle).
 *
 * The query-string properties are declared `mixed`, since a crawler or a
 * mangled link can send anything (`per_page=abc`, `sort[]=x`). They are
 * normalised to the types their `@var` tags give before anything reads them.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class CatalogListing
{
    /**
     * The most attribute keys a filter set can hold; extra keys are dropped.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_ATTRIBUTE_FILTERS = 20;

    /**
     * The most values one attribute filter can hold; extra values are dropped.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_ATTRIBUTE_VALUES = 50;

    /**
     * Only products in this category (id or slug) and its sub-categories.
     *
     * @since 1.0.0
     *
     * @var int|string|null
     */
    public int|string|null $category = null;

    /**
     * Only products with this tag (id or slug).
     *
     * @since 1.0.0
     *
     * @var int|string|null
     */
    public int|string|null $tag = null;

    /**
     * Only featured products.
     *
     * @since 1.0.0
     *
     * @var bool
     */
    public bool $featured = false;

    /**
     * Only these products.
     *
     * @since 1.0.0
     *
     * @var array<int, int>
     */
    public array $ids = [];

    /**
     * The heading above the grid; null shows none (the page has its own).
     *
     * @since 1.0.0
     *
     * @var string|null
     */
    public ?string $heading = null;

    /**
     * The sort key.
     *
     * Untyped because the query string can hold anything (`sort[]=x`);
     * {@see self::mount()} and the `updated*()` hooks turn it into a string.
     *
     * @since 1.0.0
     *
     * @var mixed
     */
    public mixed $sort = '';

    /**
     * Products per page.
     *
     * Untyped because the query string can hold anything (`per_page=abc`);
     * {@see self::mount()} and the `updated*()` hooks turn it into an int.
     *
     * @since 1.0.0
     *
     * @var mixed
     */
    public mixed $perPage = 0;

    /**
     * Show the filter sidebar and drawer.
     *
     * @since 1.0.0
     *
     * @var bool
     */
    public bool $filterable = true;

    /**
     * The chosen category's slug (with its sub-categories).
     *
     * @since 1.0.0
     *
     * @var string
     */
    public mixed $categoryFilter = '';

    /**
     * The chosen tag's slug.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public mixed $tagFilter = '';

    /**
     * The lowest price, in minor units of the shopper's currency.
     *
     * @since 1.0.0
     *
     * @var int|null
     */
    public mixed $priceMin = null;

    /**
     * The highest price, in minor units of the shopper's currency.
     *
     * @since 1.0.0
     *
     * @var int|null
     */
    public mixed $priceMax = null;

    /**
     * The currency the price bounds are in (ISO 4217), so a shared link or
     * a currency switch doesn't silently read them in another currency.
     * Empty when no bound is set.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public mixed $priceCurrency = '';

    /**
     * The chosen attribute values, attribute key => values.
     *
     * @since 1.0.0
     *
     * @var array<string, array<int, string>>
     */
    public mixed $attributeFilters = [];

    /**
     * Only products that can be bought now.
     *
     * @since 1.0.0
     *
     * @var bool
     */
    public mixed $inStock = false;

    /**
     * Only products on sale.
     *
     * @since 1.0.0
     *
     * @var bool
     */
    public mixed $onSale = false;

    /**
     * The minimum average rating (0 for any).
     *
     * @since 1.0.0
     *
     * @var int
     */
    public mixed $minRating = 0;

    /**
     * The values of filter groups added through the `catalog.filters` hook,
     * group key => option values (or '1' for a toggle).
     *
     * @since 1.0.0
     *
     * @var array<string, array<int, string>|string>
     */
    public mixed $extraFilters = [];

    /**
     * The filter group definitions after the hook, for this request.
     *
     * @since 1.0.0
     *
     * @var array<string, array<string, mixed>>|null
     */
    protected ?array $definitions = null;

    /**
     * Facets per excluded filter, for this request.
     *
     * @since 1.0.0
     *
     * @var array<string, array<string, mixed>>
     */
    protected array $facetCache = [];

    /**
     * The scoped base queries for this request, keyed by currency and the
     * resolved category and tag ids, so slugs are looked up once.
     *
     * @since 1.0.0
     *
     * @var array<string, CatalogQuery>
     */
    protected array $baseQueries = [];

    /**
     * Tag ids by slug (or by id for an id scope), for this request; 0 for
     * an unknown tag.
     *
     * @since 1.0.0
     *
     * @var array<string, int>
     */
    protected array $tagIds = [];

    /**
     * The current page number (`page` in the query string).
     *
     * @since 1.0.0
     *
     * @var int
     */
    protected int $page = 1;

    /**
     * Builds the listing from its scope and the request's query string.
     *
     * The query-string values are read as Livewire's `#[Url]` properties
     * were: anything a crawler or a mangled link sends (`per_page=abc`,
     * `sort[]=x`) is normalised to the defaults instead of failing.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $scope  `category`, `tag`, `featured`, `ids`, `heading`, `filterable`.
     * @param  array<string, mixed>  $query  The query string (`sort`, `per_page`, `page`, `category`, `tag`,
     *                                       `price_min`, `price_max`, `price_currency`, `attr`, `in_stock`,
     *                                       `on_sale`, `rating`, `f`).
     */
    public function __construct( array $scope = [], array $query = [] )
    {
        $this->category   = self::scopeValue( $scope['category'] ?? null );
        $this->tag        = self::scopeValue( $scope['tag'] ?? null );
        $this->featured   = true === ( $scope['featured'] ?? false );
        $this->ids        = is_array( $scope['ids'] ?? null ) ? $scope['ids'] : [];
        $this->heading    = is_string( $scope['heading'] ?? null ) && '' !== trim( $scope['heading'] ) ? trim( $scope['heading'] ) : null;
        $this->filterable = false !== ( $scope['filterable'] ?? true );

        $this->sort             = $query['sort'] ?? '';
        $this->perPage          = $query['per_page'] ?? 0;
        $this->categoryFilter   = $query['category'] ?? '';
        $this->tagFilter        = $query['tag'] ?? '';
        $this->priceMin         = $query['price_min'] ?? null;
        $this->priceMax         = $query['price_max'] ?? null;
        $this->priceCurrency    = $query['price_currency'] ?? '';
        $this->attributeFilters = $query['attr'] ?? [];
        $this->inStock          = $query['in_stock'] ?? false;
        $this->onSale           = $query['on_sale'] ?? false;
        $this->minRating        = $query['rating'] ?? 0;
        $this->extraFilters     = $query['f'] ?? [];
        $this->page             = max( 1, self::queryInt( $query['page'] ?? 1 ) ?? 1 );

        $this->ids     = array_values( array_unique( array_filter( array_map( 'intval', array_filter( $this->ids, 'is_scalar' ) ), static fn ( int $id ): bool => $id > 0 ) ) );
        $this->sort    = $this->validSort( is_string( $this->sort ) ? $this->sort : '' );
        $this->perPage = $this->validPerPage( self::queryInt( $this->perPage ) ?? 0 );

        $this->sanitizeFilters();
    }

    /**
     * The listing's props (`StorefrontCatalogListing` in
     * `@artisanpack-ui/ecommerce-storefront-core`).
     *
     * Every URL keeps the listing's other state and leaves defaults out, as
     * Livewire's query string did: `urls.clear` drops every filter, each
     * active filter's `removeUrl` drops that one, and changing the sort,
     * page size or a filter starts over at page 1.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function props(): array
    {
        $data     = $this->viewData();
        $products = $data['products'];
        $currency = $data['currency'];
        $level    = null !== $this->heading ? 3 : 2;

        return [
            'heading'       => $this->heading,
            'filterable'    => $this->filterable,
            'products'      => array_map(
                static fn ( Product $product ): array => ProductCardPresenter::present( $product, $currency, null, null, true, $level ),
                $products->items(),
            ),
            'total'         => $products->total(),
            'pagination'    => self::pagination( $products ),
            'sort'          => $this->sort,
            'sorts'         => self::options( $data['sorts'] ),
            'perPage'       => $this->perPage,
            'perPageValues' => $data['perPageValues'],
            'currency'      => $currency,
            'groups'        => array_map( fn ( array $group ): array => $this->withParam( $group ), $data['groups'] ),
            'activeFilters' => array_map( fn ( array $filter ): array => $filter + [ 'removeUrl' => $this->url( $this->without( $filter['group'], $filter['value'] ) ) ], $data['activeFilters'] ),
            'filtered'      => $data['filtered'],
            'state'         => $this->state(),
            'urls'          => [
                'base'  => $this->baseUrl(),
                'clear' => $this->url( $this->withoutFilters() ),
            ],
            'addToCartUrl'  => StorefrontRoutes::has( 'cart.add' ) ? StorefrontRoutes::url( 'cart.add' ) : null,
        ];
    }

    /**
     * The normalised query-string state, defaults left out.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function state(): array
    {
        $state = [
            'sort'           => $this->sort !== $this->defaultSort() ? $this->sort : null,
            'per_page'       => $this->perPage !== $this->defaultPerPage() ? $this->perPage : null,
            'category'       => '' !== $this->categoryFilter ? $this->categoryFilter : null,
            'tag'            => '' !== $this->tagFilter ? $this->tagFilter : null,
            'price_min'      => $this->priceMin,
            'price_max'      => $this->priceMax,
            'price_currency' => '' !== $this->priceCurrency ? $this->priceCurrency : null,
            'attr'           => [] !== $this->attributeFilters ? $this->attributeFilters : null,
            'in_stock'       => $this->inStock ? '1' : null,
            'on_sale'        => $this->onSale ? '1' : null,
            'rating'         => $this->minRating > 0 ? $this->minRating : null,
            'f'              => [] !== $this->extraFilters ? $this->extraFilters : null,
        ];

        return array_filter( $state, static fn ( mixed $value ): bool => null !== $value );
    }

    /**
     * Pagination meta for the front end's pagination component.
     *
     * @since 1.0.0
     *
     * @param  LengthAwarePaginator<int, mixed>  $paginator  The page.
     *
     * @return array{currentPage: int, lastPage: int, perPage: int, total: int, from: int|null, to: int|null, prevUrl: string|null, nextUrl: string|null}
     */
    public static function pagination( LengthAwarePaginator $paginator ): array
    {
        return [
            'currentPage' => $paginator->currentPage(),
            'lastPage'    => $paginator->lastPage(),
            'perPage'     => $paginator->perPage(),
            'total'       => $paginator->total(),
            'from'        => $paginator->firstItem(),
            'to'          => $paginator->lastItem(),
            'prevUrl'     => $paginator->previousPageUrl(),
            'nextUrl'     => $paginator->nextPageUrl(),
        ];
    }

    /**
     * The URL of the listing with the given query-string state.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  The state (see {@see self::state()}).
     *
     * @return string
     */
    protected function url( array $state ): string
    {
        $query = http_build_query( $state );

        return $this->baseUrl() . ( '' === $query ? '' : '?' . $query );
    }

    /**
     * The URL the listing's links are built on: the current path.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function baseUrl(): string
    {
        return request()->url();
    }

    /**
     * The state without one filter (Livewire's `removeFilter()`), on page 1.
     *
     * @since 1.0.0
     *
     * @param  string       $group  The group key (`category`, `price`, `attr.colour`, a custom key, …).
     * @param  string|null  $value  The value to drop from a multi-value group; null drops the group.
     *
     * @return array<string, mixed>
     */
    protected function without( string $group, ?string $value = null ): array
    {
        $state = $this->state();

        if ( str_starts_with( $group, 'attr.' ) ) {
            $key    = substr( $group, 5 );
            $values = null === $value ? [] : array_values( array_diff( (array) ( $state['attr'][ $key ] ?? [] ), [ $value ] ) );

            if ( [] === $values ) {
                unset( $state['attr'][ $key ] );
            } else {
                $state['attr'][ $key ] = $values;
            }

            if ( [] === ( $state['attr'] ?? [] ) ) {
                unset( $state['attr'] );
            }

            return $state;
        }

        match ( $group ) {
            'category' => $state = array_diff_key( $state, [ 'category' => true ] ),
            'tag'      => $state = array_diff_key( $state, [ 'tag' => true ] ),
            'price'    => $state = array_diff_key( $state, [ 'price_min' => true, 'price_max' => true, 'price_currency' => true ] ),
            'in_stock' => $state = array_diff_key( $state, [ 'in_stock' => true ] ),
            'on_sale'  => $state = array_diff_key( $state, [ 'on_sale' => true ] ),
            'rating'   => $state = array_diff_key( $state, [ 'rating' => true ] ),
            default    => $state = $this->withoutExtra( $state, $group, $value ),
        };

        return $state;
    }

    /**
     * The state without a custom filter group's value.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  The state.
     * @param  string                $group  The custom group key.
     * @param  string|null           $value  The value to drop; null drops the group.
     *
     * @return array<string, mixed>
     */
    protected function withoutExtra( array $state, string $group, ?string $value ): array
    {
        $current = $state['f'][ $group ] ?? null;

        if ( null === $value || ! is_array( $current ) ) {
            unset( $state['f'][ $group ] );
        } else {
            $state['f'][ $group ] = array_values( array_diff( $current, [ $value ] ) );

            if ( [] === $state['f'][ $group ] ) {
                unset( $state['f'][ $group ] );
            }
        }

        if ( [] === ( $state['f'] ?? [] ) ) {
            unset( $state['f'] );
        }

        return $state;
    }

    /**
     * The state without any filter (Livewire's `clearFilters()`): only the
     * sort and page size are kept.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    protected function withoutFilters(): array
    {
        return array_intersect_key( $this->state(), [ 'sort' => true, 'per_page' => true ] );
    }

    /**
     * Adds the query-string parameter a filter group sets, so the front end
     * can build its form.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $group  The group.
     *
     * @return array<string, mixed>
     */
    protected function withParam( array $group ): array
    {
        $param = match ( $group['type'] ) {
            'category'       => 'category',
            'tag'            => 'tag',
            'price'          => 'price_min',
            'attribute'      => 'attr[' . $group['attribute'] . '][]',
            'toggle'         => $group['key'],
            'rating'         => 'rating',
            'custom-toggle'  => 'f[' . $group['key'] . ']',
            'custom-options' => 'f[' . $group['key'] . '][]',
            default          => $group['key'],
        };

        unset( $group['model'] );

        return $group + [ 'param' => $param ];
    }

    /**
     * `key => label` as `{ value, label }` options.
     *
     * @since 1.0.0
     *
     * @param  array<string, string>  $options  The options.
     *
     * @return array<int, array{value: string, label: string}>
     */
    protected static function options( array $options ): array
    {
        $list = [];

        foreach ( $options as $value => $label ) {
            $list[] = [ 'value' => (string) $value, 'label' => $label ];
        }

        return $list;
    }

    /**
     * A scope value: an id, a slug, or null.
     *
     * @since 1.0.0
     *
     * @param  mixed  $value  The value.
     *
     * @return int|string|null
     */
    protected static function scopeValue( mixed $value ): int|string|null
    {
        return is_int( $value ) || ( is_string( $value ) && '' !== trim( $value ) ) ? $value : null;
    }

    /**
     * The configured default sort, when it is offered.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function defaultSort(): string
    {
        return $this->validSort( '' );
    }

    /**
     * The configured default page size, when it is offered.
     *
     * @since 1.0.0
     *
     * @return int
     */
    protected function defaultPerPage(): int
    {
        return $this->validPerPage( 0 );
    }

    /**
     * The grid's view data: the page of products, sorts, page sizes,
     * currency, filter groups, and active filters.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    protected function viewData(): array
    {
        $groups = $this->filterable ? $this->filterGroups() : [];

        return [
            'products'      => $this->products(),
            'sorts'         => $this->sorts(),
            'perPageValues' => $this->perPageValues(),
            'currency'      => $this->currency(),
            'groups'        => $groups,
            'activeFilters' => $this->filterable ? $this->activeFilters( $groups ) : [],
            'filtered'      => $this->filterable && $this->hasFilters(),
        ];
    }

    /**
     * The sort options, key => label.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    protected function sorts(): array
    {
        $defaults = [
            'newest'     => __( 'Newest' ),
            'price'      => __( 'Price: low to high' ),
            '-price'     => __( 'Price: high to low' ),
            'popularity' => __( 'Most popular' ),
            'rating'     => __( 'Top rated' ),
            'name'       => __( 'Name' ),
        ];

        $filtered = applyFilters( 'ap.ecommerceStorefrontInertia.catalog.sorts', $defaults );
        $sorts    = [];

        foreach ( is_array( $filtered ) ? $filtered : $defaults as $key => $label ) {
            // Relevance needs a search term; the search page offers it.
            if ( is_string( $key ) && 'relevance' !== $key && in_array( $key, CatalogQuery::SORTS, true ) && is_string( $label ) && '' !== $label ) {
                $sorts[ $key ] = $label;
            }
        }

        return [] === $sorts ? $defaults : $sorts;
    }

    /**
     * The offered page sizes.
     *
     * @since 1.0.0
     *
     * @return array<int, int>
     */
    protected function perPageValues(): array
    {
        $values = array_values( array_unique( array_filter(
            array_map( 'intval', (array) config( 'artisanpack.ecommerce-storefront-inertia.catalog.per_page_values', [ 12, 24, 48 ] ) ),
            static fn ( int $value ): bool => $value > 0 && $value <= 100,
        ) ) );

        sort( $values );

        return [] === $values ? [ 24 ] : $values;
    }

    /**
     * The current page of products; a page number past the last page
     * moves to the last page.
     *
     * @since 1.0.0
     *
     * @return LengthAwarePaginator<int, Product>
     */
    protected function products(): LengthAwarePaginator
    {
        $page     = fn (): LengthAwarePaginator => $this->catalogQuery()
            ->sort( $this->sort )
            ->builder()
            ->with( ProductCardPresenter::relations() )
            ->paginate( $this->perPage, [ '*' ], 'page', $this->page )
            ->withPath( $this->baseUrl() )
            ->appends( $this->state() );
        $products = $page();

        // A page past the end (a stale or made-up link) shows the last one.
        if ( $products->currentPage() > $products->lastPage() ) {
            $this->page = $products->lastPage();

            $products = $page();
        }

        ProductImages::preloadCards( $products->items() );

        return $products;
    }

    /**
     * The shopper's display currency.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function currency(): string
    {
        return app( StorefrontCart::class )->currency();
    }

    /**
     * `$sort` when it is offered, else the configured default (else the
     * first offered sort).
     *
     * @since 1.0.0
     *
     * @param  string  $sort  The requested sort.
     *
     * @return string
     */
    protected function validSort( string $sort ): string
    {
        $sorts = $this->sorts();

        if ( array_key_exists( $sort, $sorts ) ) {
            return $sort;
        }

        $default = (string) config( 'artisanpack.ecommerce-storefront-inertia.catalog.default_sort', 'newest' );

        return array_key_exists( $default, $sorts ) ? $default : (string) array_key_first( $sorts );
    }

    /**
     * `$perPage` when it is offered, else the configured default (else the
     * smallest offered size).
     *
     * @since 1.0.0
     *
     * @param  int  $perPage  The requested page size.
     *
     * @return int
     */
    protected function validPerPage( int $perPage ): int
    {
        $values = $this->perPageValues();

        if ( in_array( $perPage, $values, true ) ) {
            return $perPage;
        }

        $default = (int) config( 'artisanpack.ecommerce-storefront-inertia.catalog.per_page', 24 );

        return in_array( $default, $values, true ) ? $default : $values[0];
    }

    /**
     * The catalog query: the component's scope (category, tag, featured,
     * ids) and the shopper's filters, except the listed filter keys
     * (`category`, `tag`, `price`, `attr.{key}`, `in_stock`, `on_sale`,
     * `rating`, a custom key, or `*` for every filter).
     *
     * @since 1.0.0
     *
     * @param  array<int, string>  $except  Filters to leave out.
     *
     * @return CatalogQuery
     */
    protected function catalogQuery( array $except = [] ): CatalogQuery
    {
        $filtered    = $this->filterable && ! in_array( '*', $except, true );
        $definitions = $filtered ? $this->filterDefinitions() : [];
        $on          = static fn ( string $key ): bool => isset( $definitions[ $key ] ) && ! in_array( $key, $except, true );

        // The chosen category is always inside the scope (sanitizeFilters()),
        // so it narrows the scope rather than widening it.
        $categoryId = $on( 'category' ) && '' !== $this->categoryFilter ? $this->categoryFilterId() : null;
        $tagId      = $on( 'tag' ) && '' !== $this->tagFilter ? $this->tagId( $this->tagFilter, false ) : null;
        $query      = clone $this->baseQuery( $categoryId, $tagId );

        if ( ! $filtered ) {
            return $query;
        }

        if ( $on( 'price' ) && ( null !== $this->priceMin || null !== $this->priceMax ) ) {
            $query->priceBetween( $this->priceMin, $this->priceMax );
        }

        if ( isset( $definitions['attributes'] ) ) {
            foreach ( $this->attributeFilters as $key => $values ) {
                if ( ! in_array( 'attr.' . $key, $except, true ) && [] !== $values ) {
                    $query->withAttribute( (string) $key, $values );
                }
            }
        }

        if ( $on( 'in_stock' ) && $this->inStock ) {
            $query->inStock();
        }

        if ( $on( 'on_sale' ) && $this->onSale ) {
            $query->onSale();
        }

        if ( $on( 'rating' ) && $this->minRating > 0 ) {
            $query->minRating( (float) $this->minRating );
        }

        foreach ( $definitions as $key => $definition ) {
            if ( ! isset( $definition['apply'] ) || ! $on( $key ) || ! array_key_exists( $key, $this->extraFilters ) ) {
                continue;
            }

            ( $definition['apply'] )( $query, 'toggle' === $definition['type'] ? true : (array) $this->extraFilters[ $key ] );
        }

        return $query;
    }

    /**
     * The listing's scope (category, tag, featured, ids) plus the chosen
     * category and tag, memoised per request: the engine looks a category
     * or tag up each time it is applied, so each combination is built once
     * and cloned. Categories and tags go to the engine as ids, so an
     * all-digit slug (`2024`) isn't mistaken for an id.
     *
     * @since 1.0.0
     *
     * @param  int|null  $categoryId  The chosen category's id, or null for none.
     * @param  int|null  $tagId       The chosen tag's id, or null for none.
     *
     * @return CatalogQuery
     */
    protected function baseQuery( ?int $categoryId, ?int $tagId ): CatalogQuery
    {
        $currency = $this->currency();
        $key      = $currency . '|' . $categoryId . '|' . $tagId;

        if ( isset( $this->baseQueries[ $key ] ) ) {
            return $this->baseQueries[ $key ];
        }

        $query = app( CatalogQuery::class )->currency( $currency );
        $scope = $this->scopeCategoryId();

        // The chosen category narrows the scope (it is one of its descendants).
        if ( null !== $categoryId || null !== $scope ) {
            $query->inCategory( max( 0, $categoryId ?? $scope ) );
        }

        if ( null !== $this->tag && '' !== (string) $this->tag ) {
            $query->withTag( $this->tagId( $this->tag, true ) );
        }

        // A tag page never offers the tag filter, so the two don't clash.
        if ( null !== $tagId ) {
            $query->withTag( $tagId );
        }

        if ( $this->featured ) {
            $query->featured();
        }

        if ( [] !== $this->ids ) {
            $query->ids( $this->ids );
        }

        return $this->baseQueries[ $key ] = $query;
    }

    /**
     * The chosen category's id (0 when the slug is unknown).
     *
     * @since 1.0.0
     *
     * @return int
     */
    protected function categoryFilterId(): int
    {
        return (int) ( app( CategoryPaths::class )->bySlug( $this->categoryFilter )['id'] ?? 0 );
    }

    /**
     * A tag's id, memoised per request; 0 when there is no such tag.
     *
     * Looked up by slug first. Only a scope (`$allowId`, the component's
     * own `tag` prop) falls back to reading an all-digit value as an id;
     * the shopper's tag filter is always a slug.
     *
     * @since 1.0.0
     *
     * @param  int|string  $tag      Tag slug (or id, with `$allowId`).
     * @param  bool        $allowId  Read an unmatched all-digit value as an id.
     *
     * @return int
     */
    protected function tagId( int|string $tag, bool $allowId ): int
    {
        $memo = ( $allowId ? 'scope:' : 'slug:' ) . $tag;

        if ( isset( $this->tagIds[ $memo ] ) ) {
            return $this->tagIds[ $memo ];
        }

        $id = is_int( $tag ) ? null : ProductTag::query()->where( 'slug', $tag )->value( 'id' );

        if ( null === $id && $allowId && ( is_int( $tag ) || ctype_digit( $tag ) ) ) {
            $id = ProductTag::query()->whereKey( (int) $tag )->value( 'id' );
        }

        return $this->tagIds[ $memo ] = (int) ( $id ?? 0 );
    }

    /**
     * The filter group definitions, through `catalog.filters`.
     *
     * @since 1.0.0
     *
     * @return array<string, array<string, mixed>>
     */
    protected function filterDefinitions(): array
    {
        if ( null !== $this->definitions ) {
            return $this->definitions;
        }

        $only     = config( 'artisanpack.ecommerce-storefront-inertia.catalog.filter_attributes' );
        $defaults = [
            'category'   => [ 'type' => 'category', 'label' => __( 'Category' ) ],
            'tag'        => [ 'type' => 'tag', 'label' => __( 'Tag' ) ],
            'price'      => [ 'type' => 'price', 'label' => __( 'Price' ) ],
            'attributes' => [ 'type' => 'attributes', 'only' => is_array( $only ) ? array_values( array_map( 'strval', $only ) ) : null ],
            'in_stock'   => [ 'type' => 'toggle', 'label' => __( 'In stock only' ) ],
            'on_sale'    => [ 'type' => 'toggle', 'label' => __( 'On sale' ) ],
            'rating'     => [ 'type' => 'rating', 'label' => __( 'Customer rating' ) ],
        ];

        // A tag page lists one tag already.
        if ( null !== $this->tag && '' !== (string) $this->tag ) {
            unset( $defaults['tag'] );
        }

        $filtered = applyFilters( 'ap.ecommerceStorefrontInertia.catalog.filters', $defaults, $this->filterContext() );

        $definitions = [];

        foreach ( is_array( $filtered ) ? $filtered : $defaults as $key => $definition ) {
            if ( ! is_string( $key ) || ! is_array( $definition ) ) {
                continue;
            }

            if ( isset( $defaults[ $key ] ) ) {
                // Core groups keep their type; only the label and `only` change.
                $definitions[ $key ] = [
                    'type'  => $defaults[ $key ]['type'],
                    'label' => is_string( $definition['label'] ?? null ) && '' !== $definition['label'] ? $definition['label'] : ( $defaults[ $key ]['label'] ?? '' ),
                ] + ( 'attributes' === $key ? [ 'only' => is_array( $definition['only'] ?? null ) ? array_values( array_map( 'strval', $definition['only'] ) ) : null ] : [] );

                continue;
            }

            $custom = $this->customDefinition( $key, $definition );

            if ( null !== $custom ) {
                $definitions[ $key ] = $custom;
            }
        }

        return $this->definitions = $definitions;
    }

    /**
     * The context `catalog.filters` callbacks get: the listing's scope.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    protected function filterContext(): array
    {
        return [
            'category' => $this->category,
            'tag'      => $this->tag,
            'featured' => $this->featured,
        ];
    }

    /**
     * A custom filter group from the hook, or null when it is malformed.
     *
     * @since 1.0.0
     *
     * @param  string                $key         Group key.
     * @param  array<string, mixed>  $definition  Definition.
     *
     * @return array<string, mixed>|null
     */
    protected function customDefinition( string $key, array $definition ): ?array
    {
        $type = $definition['type'] ?? null;

        if ( 1 !== preg_match( '/^[A-Za-z0-9_-]{1,60}$/', $key ) || ! in_array( $type, [ 'options', 'toggle' ], true ) || ! is_callable( $definition['apply'] ?? null ) || ! is_string( $definition['label'] ?? null ) ) {
            return null;
        }

        $options = [];

        foreach ( (array) ( $definition['options'] ?? [] ) as $value => $option ) {
            $label = is_array( $option ) ? ( $option['label'] ?? null ) : $option;

            if ( ( is_string( $value ) || is_int( $value ) ) && is_string( $label ) && '' !== $label ) {
                $options[ (string) $value ] = [ 'label' => $label, 'count' => is_array( $option ) && is_int( $option['count'] ?? null ) ? $option['count'] : null ];
            }
        }

        if ( 'options' === $type && [] === $options ) {
            return null;
        }

        return [ 'type' => $type, 'label' => $definition['label'], 'options' => $options, 'apply' => $definition['apply'] ];
    }

    /**
     * Drops filter values that can't apply: a category outside the scope,
     * an unknown tag, a negative or reversed price range, malformed
     * attribute values, a rating outside 1–4, and custom values the group
     * doesn't offer.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function sanitizeFilters(): void
    {
        $this->normalizeFilterTypes();

        $definitions = $this->filterDefinitions();

        if ( '' !== $this->categoryFilter ) {
            $allowed = array_column( app( CategoryPaths::class )->descendants( $this->scopeCategoryId() ), 'slug' );

            if ( ! isset( $definitions['category'] ) || ! in_array( $this->categoryFilter, $allowed, true ) ) {
                $this->categoryFilter = '';
            }
        }

        if ( '' !== $this->tagFilter && ( ! isset( $definitions['tag'] ) || 0 === $this->tagId( $this->tagFilter, false ) ) ) {
            $this->tagFilter = '';
        }

        $this->priceMin = null === $this->priceMin || $this->priceMin < 0 ? null : $this->priceMin;
        $this->priceMax = null === $this->priceMax || $this->priceMax < 0 ? null : $this->priceMax;

        if ( null !== $this->priceMin && null !== $this->priceMax && $this->priceMin > $this->priceMax ) {
            [ $this->priceMin, $this->priceMax ] = [ $this->priceMax, $this->priceMin ];
        }

        // Bounds read in another currency than the one they were set in
        // would mean a different range (5000 = USD 50.00 = JPY 5,000).
        if ( null === $this->priceMin && null === $this->priceMax ) {
            $this->priceCurrency = '';
        } elseif ( '' === $this->priceCurrency ) {
            $this->priceCurrency = $this->currency();
        } elseif ( $this->priceCurrency !== $this->currency() || ! isset( $definitions['price'] ) ) {
            [ $this->priceMin, $this->priceMax, $this->priceCurrency ] = [ null, null, '' ];
        }

        $only       = $definitions['attributes']['only'] ?? null;
        $attributes = [];

        foreach ( isset( $definitions['attributes'] ) ? $this->attributeFilters : [] as $key => $values ) {
            if ( ! is_string( $key ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{1,100}$/', $key ) || ( is_array( $only ) && ! in_array( $key, $only, true ) ) ) {
                continue;
            }

            // Bounds the work a crafted link or update payload can ask for.
            if ( count( $attributes ) >= self::MAX_ATTRIBUTE_FILTERS ) {
                break;
            }

            $values = array_values( array_unique( array_filter(
                array_map( static fn ( mixed $value ): string => is_scalar( $value ) ? trim( (string) $value ) : '', (array) $values ),
                static fn ( string $value ): bool => '' !== $value && mb_strlen( $value ) <= 255,
            ) ) );

            if ( [] !== $values ) {
                $attributes[ $key ] = array_slice( $values, 0, self::MAX_ATTRIBUTE_VALUES );
            }
        }

        $this->attributeFilters = $attributes;
        $this->minRating        = $this->minRating >= 1 && $this->minRating <= 4 ? $this->minRating : 0;

        $this->constrainToScope();

        $extra = [];

        foreach ( $this->extraFilters as $key => $value ) {
            $definition = is_string( $key ) ? ( $definitions[ $key ] ?? null ) : null;

            if ( ! isset( $definition['apply'] ) ) {
                continue;
            }

            if ( 'toggle' === $definition['type'] ) {
                if ( in_array( $value, [ '1', 1, true ], true ) ) {
                    $extra[ $key ] = '1';
                }

                continue;
            }

            $values = array_values( array_intersect( array_map( 'strval', array_filter( (array) $value, 'is_scalar' ) ), array_map( 'strval', array_keys( $definition['options'] ) ) ) );

            if ( [] !== $values ) {
                $extra[ $key ] = array_values( array_unique( $values ) );
            }
        }

        $this->extraFilters = $extra;
    }

    /**
     * Narrows the filters to what the scope's own facets allow: attribute
     * values the scope's products have, and price bounds inside the scope's
     * price range, snapped to the slider's step. Made-up values then
     * neither filter nor create cache entries, which bounds the facet work
     * and cache keys a crafted link can cause.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function constrainToScope(): void
    {
        $this->attributeFilters = $this->knownAttributeValues( $this->attributeFilters );

        $this->snapPriceBounds();
    }

    /**
     * Snaps the price bounds to the slider's step (the lower bound down,
     * the upper bound up) and drops a bound at or past its own end of the
     * scope's price range, or past the other end (it would match nothing,
     * or everything), as well as every bound when the scope has no prices.
     * Leaves them alone when the scope's prices can't be read or aren't
     * faceted.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function snapPriceBounds(): void
    {
        if ( null === $this->priceMin && null === $this->priceMax ) {
            return;
        }

        try {
            $facets = $this->facets( [ '*' ] );
        } catch ( Throwable $exception ) {
            report( $exception );

            return;
        }

        // A provider that doesn't facet prices can't tell what's in range.
        if ( ! isset( $facets['price'] ) || ! is_array( $facets['price'] ) ) {
            return;
        }

        $price = $facets['price'];

        if ( ! is_numeric( $price['min'] ?? null ) || ! is_numeric( $price['max'] ?? null ) ) {
            [ $this->priceMin, $this->priceMax, $this->priceCurrency ] = [ null, null, '' ];

            return;
        }

        $step = self::priceStep( (string) ( $price['currency'] ?? $this->currency() ) );
        $low  = intdiv( (int) $price['min'], $step ) * $step;
        $high = (int) ( ceil( (int) $price['max'] / $step ) * $step );

        if ( null !== $this->priceMin ) {
            $min            = intdiv( $this->priceMin, $step ) * $step;
            $this->priceMin = $min <= $low || $min > $high ? null : $min;
        }

        if ( null !== $this->priceMax ) {
            $max            = (int) ( ceil( $this->priceMax / $step ) * $step );
            $this->priceMax = $max >= $high || $max < $low ? null : $max;
        }

        if ( null === $this->priceMin && null === $this->priceMax ) {
            $this->priceCurrency = '';
        }
    }

    /**
     * Keeps only the attribute values the scope's products have, so made-up
     * values (`attr[size][]=nope`) neither filter nor create cache entries.
     * Keeps them all when the scope's values can't be read.
     *
     * @since 1.0.0
     *
     * @param  array<string, array<int, string>>  $attributes  Chosen values per attribute key.
     *
     * @return array<string, array<int, string>>
     */
    protected function knownAttributeValues( array $attributes ): array
    {
        if ( [] === $attributes ) {
            return [];
        }

        try {
            $universe = $this->attributeUniverse();
        } catch ( Throwable $exception ) {
            report( $exception );

            return $attributes;
        }

        if ( null === $universe ) {
            return $attributes;
        }

        $known = [];

        foreach ( $attributes as $key => $values ) {
            $values = array_values( array_intersect( $values, array_map( static fn ( array $row ): string => (string) $row['value'], (array) ( $universe[ $key ] ?? [] ) ) ) );

            if ( [] !== $values ) {
                $known[ $key ] = $values;
            }
        }

        return $known;
    }

    /**
     * The attribute values the scope's products have (the scope's facet),
     * or null when they can't be known.
     *
     * @since 1.0.0
     *
     * @return array<string, array<int, array{value: string, label: string, count: int}>>|null
     */
    protected function attributeUniverse(): ?array
    {
        return (array) ( $this->facets( [ '*' ] )['attributes'] ?? [] );
    }

    /**
     * Gives each filter property the type its `@var` tag declares,
     * whatever the query string or the browser sent: a non-string slug
     * becomes empty, a non-numeric price null, a non-array filter map
     * empty, and an unknown toggle value off.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function normalizeFilterTypes(): void
    {
        $this->categoryFilter   = self::querySlug( $this->categoryFilter );
        $this->tagFilter        = self::querySlug( $this->tagFilter );
        $this->priceMin         = self::queryInt( $this->priceMin );
        $this->priceMax         = self::queryInt( $this->priceMax );
        $this->priceCurrency    = is_string( $this->priceCurrency ) && 1 === preg_match( '/^[A-Za-z]{3}$/', $this->priceCurrency ) ? strtoupper( $this->priceCurrency ) : '';
        $this->attributeFilters = is_array( $this->attributeFilters ) ? $this->attributeFilters : [];
        $this->inStock          = self::queryBool( $this->inStock );
        $this->onSale           = self::queryBool( $this->onSale );
        $this->minRating        = self::queryInt( $this->minRating ) ?? 0;
        $this->extraFilters     = is_array( $this->extraFilters ) ? $this->extraFilters : [];
    }

    /**
     * A query-string value as a slug: an all-digit slug (`?category=2024`)
     * can arrive as an int from a host that decodes the query string.
     *
     * @since 1.0.0
     *
     * @param  mixed  $value  The raw value.
     *
     * @return string
     */
    protected static function querySlug( mixed $value ): string
    {
        return is_string( $value ) ? $value : ( is_int( $value ) ? (string) $value : '' );
    }

    /**
     * A query-string value as an int, or null when it isn't a whole number.
     *
     * @since 1.0.0
     *
     * @param  mixed  $value  The raw value.
     *
     * @return int|null
     */
    protected static function queryInt( mixed $value ): ?int
    {
        $int = is_int( $value ) || is_string( $value ) ? filter_var( $value, FILTER_VALIDATE_INT ) : false;

        return false === $int ? null : $int;
    }

    /**
     * A query-string value as a toggle: on for `true`, `1`, `'1'`, `'true'`,
     * or `'on'`; off for anything else.
     *
     * @since 1.0.0
     *
     * @param  mixed  $value  The raw value.
     *
     * @return bool
     */
    protected static function queryBool( mixed $value ): bool
    {
        return in_array( $value, [ true, 1, '1', 'true', 'on' ], true );
    }

    /**
     * Removes a custom group's value (or one of its values).
     *
     * @since 1.0.0
     *
     * @param  string       $group  Group key.
     * @param  string|null  $value  Option value.
     *
     * @return void
     */
    protected function removeExtraFilter( string $group, ?string $value ): void
    {
        if ( null === $value || ! is_array( $this->extraFilters[ $group ] ?? null ) ) {
            unset( $this->extraFilters[ $group ] );

            return;
        }

        $this->extraFilters[ $group ] = array_values( array_diff( $this->extraFilters[ $group ], [ $value ] ) );
    }

    /**
     * Everything a listing's facet counts depend on: the currency, the
     * scope, and the shopper's filters.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    protected function facetScope(): array
    {
        return [
            'currency'   => $this->currency(),
            'category'   => $this->category,
            'tag'        => $this->tag,
            'featured'   => $this->featured,
            'ids'        => $this->ids,
            'filterable' => $this->filterable,
            'filters'    => [ $this->categoryFilter, $this->tagFilter, $this->priceMin, $this->priceMax, $this->attributeFilters, $this->inStock, $this->onSale, $this->minRating, $this->extraFilters ],
        ];
    }

    /**
     * Facets over the listing without some filters (memoised per request
     * and cached across requests, {@see StorefrontCache}).
     *
     * @since 1.0.0
     *
     * @param  array<int, string>  $except  Filters to leave out.
     *
     * @return array<string, mixed>
     */
    protected function facets( array $except = [] ): array
    {
        $key   = implode( '|', $except );
        $scope = $this->facetScope();

        // The scope's own facets don't depend on the shopper's filters, so
        // every filter set shares one entry.
        if ( in_array( '*', $except, true ) ) {
            unset( $scope['filters'] );
        }

        return $this->facetCache[ $key ] ??= StorefrontCache::remember(
            StorefrontCache::key( 'facets', [ $scope, $except ] ),
            fn (): array => $this->catalogQuery( $except )->facets(),
        );
    }

    /**
     * Whether any shopper filter is on.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    protected function hasFilters(): bool
    {
        return '' !== $this->categoryFilter
            || '' !== $this->tagFilter
            || null !== $this->priceMin
            || null !== $this->priceMax
            || [] !== $this->attributeFilters
            || $this->inStock
            || $this->onSale
            || $this->minRating > 0
            || [] !== $this->extraFilters;
    }

    /**
     * The id of the category the component is scoped to.
     *
     * @since 1.0.0
     *
     * @return int|null
     */
    protected function scopeCategoryId(): ?int
    {
        if ( null === $this->category || '' === (string) $this->category ) {
            return null;
        }

        // An int is an id; a string is a slug first (`2024` can be one),
        // then an id.
        $paths = app( CategoryPaths::class );
        $node  = is_int( $this->category )
            ? $paths->node( $this->category )
            : ( $paths->bySlug( $this->category ) ?? ( ctype_digit( $this->category ) ? $paths->node( (int) $this->category ) : null ) );

        // An unknown scope lists nothing, so it offers no sub-categories.
        return $node['id'] ?? -1;
    }

    /**
     * The filter groups to render, with their options and counts.
     *
     * Option universes come from the scope alone (no shopper filters), so
     * an option that the other filters rule out is shown disabled rather
     * than disappearing. Counts come from the listing with every filter
     * except the group's own.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function filterGroups(): array
    {
        // Filters are an aid: when the engine can't count, list without them.
        try {
            return $this->buildFilterGroups();
        } catch ( Throwable $exception ) {
            report( $exception );

            return [];
        }
    }

    /**
     * Builds the filter groups (see {@see self::filterGroups()}).
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function buildFilterGroups(): array
    {
        $groups = [];
        $scope  = $this->facets( [ '*' ] );

        $counts = fn ( string $own ): array => ( $this->hasFilters() ? $this->facets( [ $own ] ) : $scope );

        foreach ( $this->filterDefinitions() as $key => $definition ) {
            $group = match ( $definition['type'] ) {
                'category'   => $this->categoryGroup( $definition, $counts( 'category' )['categories'] ?? [] ),
                'tag'        => $this->tagGroup( $definition, array_keys( $scope['tags'] ?? [] ), $counts( 'tag' )['tags'] ?? [] ),
                'price'      => $this->priceGroup( $definition, $scope['price'] ?? [] ),
                'attributes' => $this->attributeGroups( $definition, $scope['attributes'] ?? [] ),
                'toggle'     => $this->toggleGroup( $key, $definition ),
                'rating'     => $this->ratingGroup( $definition ),
                default      => $this->customGroup( $key, $definition ),
            };

            if ( null === $group ) {
                continue;
            }

            // Attribute definitions expand into one group per attribute.
            foreach ( isset( $group['key'] ) ? [ $group ] : $group as $one ) {
                $groups[] = $one;
            }
        }

        return $groups;
    }

    /**
     * The category tree group.
     *
     * Each option counts its own products plus its sub-categories'; a
     * product filed under both a category and its child is counted twice,
     * which only affects the number shown.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $definition  Definition.
     * @param  array<int, int>       $counts      Products per category id.
     *
     * @return array<string, mixed>|null
     */
    protected function categoryGroup( array $definition, array $counts ): ?array
    {
        $paths = app( CategoryPaths::class );
        $nodes = $paths->descendants( $this->scopeCategoryId() );

        if ( [] === $nodes ) {
            return null;
        }

        $options = [];
        $totals  = $paths->subtreeTotals( $counts );

        foreach ( $nodes as $node ) {
            $count     = $totals[ $node['id'] ] ?? 0;
            $selected  = $node['slug'] === $this->categoryFilter;
            $options[] = [
                'value'    => $node['slug'],
                'label'    => $node['name'],
                'count'    => $count,
                'depth'    => $node['depth'],
                'selected' => $selected,
                'disabled' => 0 === $count && ! $selected,
            ];
        }

        return [ 'key' => 'category', 'type' => 'category', 'label' => $definition['label'], 'options' => $options ];
    }

    /**
     * The tag group: tags the scope's products carry.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $definition  Definition.
     * @param  array<int, int>       $tagIds      Tags in the scope.
     * @param  array<int, int>       $counts      Products per tag id.
     *
     * @return array<string, mixed>|null
     */
    protected function tagGroup( array $definition, array $tagIds, array $counts ): ?array
    {
        $tags = ProductTag::query()
            ->where( static fn ( $query ) => $query->whereKey( $tagIds ?: [ 0 ] ) )
            ->when( '' !== $this->tagFilter, fn ( $query ) => $query->orWhere( 'slug', $this->tagFilter ) )
            ->orderBy( 'name' )
            ->get( [ 'id', 'name', 'slug' ] );

        if ( $tags->isEmpty() ) {
            return null;
        }

        $options = $tags->map( function ( ProductTag $tag ) use ( $counts ): array {
            $count    = (int) ( $counts[ $tag->id ] ?? 0 );
            $selected = $tag->slug === $this->tagFilter;

            return [ 'value' => (string) $tag->slug, 'label' => (string) $tag->name, 'count' => $count, 'selected' => $selected, 'disabled' => 0 === $count && ! $selected ];
        } )->all();

        return [ 'key' => 'tag', 'type' => 'tag', 'label' => $definition['label'], 'options' => $options ];
    }

    /**
     * The price range group, bounded by the scope's cheapest and dearest
     * products.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $definition  Definition.
     * @param  array<string, mixed>  $price       The scope's price facet.
     *
     * @return array<string, mixed>|null
     */
    protected function priceGroup( array $definition, array $price ): ?array
    {
        $min = $price['min'] ?? null;
        $max = $price['max'] ?? null;

        if ( null === $min || null === $max || ( $min === $max && null === $this->priceMin && null === $this->priceMax ) ) {
            return null;
        }

        $currency = (string) ( $price['currency'] ?? $this->currency() );
        $step     = self::priceStep( $currency );

        return [
            'key'      => 'price',
            'type'     => 'price',
            'label'    => $definition['label'],
            'min'      => intdiv( (int) $min, $step ) * $step,
            'max'      => (int) ( ceil( (int) $max / $step ) * $step ),
            'step'     => $step,
            'currency' => $currency,
            'from'     => $this->priceMin,
            'to'       => $this->priceMax,
        ];
    }

    /**
     * The price slider's step: one whole unit of the currency, in minor
     * units (100 for USD, 1 for JPY, 1000 for KWD).
     *
     * @since 1.0.0
     *
     * @param  string  $currency  ISO 4217 code.
     *
     * @return int
     */
    protected static function priceStep( string $currency ): int
    {
        try {
            return 10 ** ( new ISOCurrencies() )->subunitFor( new Currency( strtoupper( $currency ) ) );
        } catch ( Throwable ) {
            return 100;
        }
    }

    /**
     * One group per attribute the scope's products have, with swatches
     * where the values have them.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>                                                    $definition  Definition.
     * @param  array<string, array<int, array{value: string, label: string, count: int}>>  $universe    The scope's attribute facet.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function attributeGroups( array $definition, array $universe ): array
    {
        $only = $definition['only'] ?? null;
        $keys = array_values( array_filter( array_map( 'strval', array_keys( $universe ) ), static fn ( string $key ): bool => ! is_array( $only ) || in_array( $key, $only, true ) ) );

        if ( [] === $keys ) {
            return [];
        }

        sort( $keys );

        [ $labels, $swatches ] = StorefrontCache::remember(
            StorefrontCache::key( 'attribute-labels', $keys ),
            static fn (): array => self::attributeLabels( $keys ),
        );

        $groups = [];

        foreach ( $keys as $key ) {
            $selected = $this->attributeFilters[ $key ] ?? [];
            $counts   = [];

            foreach ( ( $this->hasFilters() ? $this->facets( [ 'attr.' . $key ] ) : [ 'attributes' => $universe ] )['attributes'][ $key ] ?? [] as $row ) {
                $counts[ $row['value'] ] = (int) $row['count'];
            }

            $options = [];

            foreach ( $universe[ $key ] as $row ) {
                $count     = $counts[ $row['value'] ] ?? 0;
                $isChosen  = in_array( $row['value'], $selected, true );
                $swatch    = OptionsPresenter::swatch( $swatches[ $key ][ $row['value'] ] ?? null );
                $options[] = [
                    'value'    => $row['value'],
                    'label'    => '' !== $row['label'] ? $row['label'] : $row['value'],
                    'count'    => $count,
                    'color'    => $swatch['color'],
                    'image'    => $swatch['image'],
                    'selected' => $isChosen,
                    'disabled' => 0 === $count && ! $isChosen,
                ];
            }

            $groups[] = [
                'key'       => 'attr.' . $key,
                'type'      => 'attribute',
                'attribute' => $key,
                'label'     => $labels[ $key ] ?? $key,
                'options'   => $options,
            ];
        }

        return $groups;
    }

    /**
     * Each attribute's label and its values' swatches, for the attribute
     * keys given. Identifiers in the raw SQL go through the grammar, so a
     * table prefix applies.
     *
     * @since 1.0.0
     *
     * @param  array<int, string>  $keys  Attribute keys.
     *
     * @return array{0: array<string, string>, 1: array<string, array<string, string>>}
     */
    protected static function attributeLabels( array $keys ): array
    {
        $attribute  = new ProductAttribute();
        $attributes = $attribute->getTable();
        $values     = ( new ProductAttributeValue() )->getTable();
        $grammar    = $attribute->getConnection()->getQueryGrammar();
        $key        = $grammar->wrap( "{$attributes}.key" );
        $labels     = [];
        $swatches   = [];

        $rows = ProductAttribute::query()->toBase()
            ->whereIn( "{$attributes}.key", $keys )
            ->groupBy( "{$attributes}.key" )
            ->selectRaw( "{$key} as attribute_key, MIN({$grammar->wrap( "{$attributes}.label" )}) as label" )
            ->get();

        foreach ( $rows as $row ) {
            $labels[ (string) $row->attribute_key ] = (string) $row->label;
        }

        ProductAttribute::query()->toBase()
            ->join( $values, "{$attributes}.id", '=', "{$values}.product_attribute_id" )
            ->whereIn( "{$attributes}.key", $keys )
            ->whereNotNull( "{$values}.swatch" )
            ->groupBy( "{$attributes}.key", "{$values}.value" )
            ->selectRaw( "{$key} as attribute_key, {$grammar->wrap( "{$values}.value" )} as value, MIN({$grammar->wrap( "{$values}.swatch" )}) as swatch" )
            ->get()
            ->each( static function ( object $row ) use ( &$swatches ): void {
                $swatches[ (string) $row->attribute_key ][ (string) $row->value ] = (string) $row->swatch;
            } );

        return [ $labels, $swatches ];
    }

    /**
     * The in-stock or on-sale toggle, with how many products it leaves.
     *
     * @since 1.0.0
     *
     * @param  string                $key         `in_stock` or `on_sale`.
     * @param  array<string, mixed>  $definition  Definition.
     *
     * @return array<string, mixed>|null
     */
    protected function toggleGroup( string $key, array $definition ): ?array
    {
        if ( isset( $definition['apply'] ) ) {
            return $this->customGroup( $key, $definition );
        }

        $count = (int) StorefrontCache::remember(
            StorefrontCache::key( 'catalog-counts', [ $this->facetScope(), $key ] ),
            function () use ( $key ): int {
                $query = $this->catalogQuery( [ $key ] );
                'in_stock' === $key ? $query->inStock() : $query->onSale();

                return $query->builder( false )->count();
            },
        );

        $selected = 'in_stock' === $key ? $this->inStock : $this->onSale;

        return [
            'key'      => $key,
            'type'     => 'toggle',
            'label'    => $definition['label'],
            'model'    => 'in_stock' === $key ? 'inStock' : 'onSale',
            'count'    => $count,
            'selected' => $selected,
            'disabled' => 0 === $count && ! $selected,
        ];
    }

    /**
     * The minimum-rating group (4 stars and up … 1 star and up).
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $definition  Definition.
     *
     * @return array<string, mixed>
     */
    protected function ratingGroup( array $definition ): array
    {
        $counts = (array) StorefrontCache::remember(
            StorefrontCache::key( 'catalog-counts', [ $this->facetScope(), 'rating' ] ),
            function (): array {
                $query  = $this->catalogQuery( [ 'rating' ] )->builder( false )->toBase();
                $column = $query->getGrammar()->wrap( ( new Product() )->qualifyColumn( 'avg_rating' ) );
                $row    = $query
                    ->selectRaw( "SUM(CASE WHEN {$column} >= 4 THEN 1 ELSE 0 END) as r4, SUM(CASE WHEN {$column} >= 3 THEN 1 ELSE 0 END) as r3, SUM(CASE WHEN {$column} >= 2 THEN 1 ELSE 0 END) as r2, SUM(CASE WHEN {$column} >= 1 THEN 1 ELSE 0 END) as r1" )
                    ->first();

                return [ 4 => (int) ( $row->r4 ?? 0 ), 3 => (int) ( $row->r3 ?? 0 ), 2 => (int) ( $row->r2 ?? 0 ), 1 => (int) ( $row->r1 ?? 0 ) ];
            },
        );

        $options = [];

        foreach ( [ 4, 3, 2, 1 ] as $stars ) {
            $count     = (int) ( $counts[ $stars ] ?? 0 );
            $selected  = $stars === $this->minRating;
            $options[] = [
                'value'    => (string) $stars,
                'label'    => trans_choice( ':count star & up|:count stars & up', $stars, [ 'count' => $stars ] ),
                'count'    => $count,
                'selected' => $selected,
                'disabled' => 0 === $count && ! $selected,
            ];
        }

        return [ 'key' => 'rating', 'type' => 'rating', 'label' => $definition['label'], 'options' => $options ];
    }

    /**
     * A group added through the hook.
     *
     * @since 1.0.0
     *
     * @param  string                $key         Group key.
     * @param  array<string, mixed>  $definition  Definition.
     *
     * @return array<string, mixed>
     */
    protected function customGroup( string $key, array $definition ): array
    {
        $value = $this->extraFilters[ $key ] ?? null;

        if ( 'toggle' === $definition['type'] ) {
            return [ 'key' => $key, 'type' => 'custom-toggle', 'label' => $definition['label'], 'count' => null, 'selected' => '1' === $value, 'disabled' => false ];
        }

        $options = [];

        foreach ( $definition['options'] as $optionValue => $option ) {
            $selected  = in_array( (string) $optionValue, (array) $value, true );
            $options[] = [
                'value'    => (string) $optionValue,
                'label'    => $option['label'],
                'count'    => $option['count'],
                'color'    => null,
                'image'    => null,
                'selected' => $selected,
                'disabled' => 0 === $option['count'] && ! $selected,
            ];
        }

        return [ 'key' => $key, 'type' => 'custom-options', 'label' => $definition['label'], 'options' => $options ];
    }

    /**
     * The active filters as removable badges.
     *
     * @since 1.0.0
     *
     * @param  array<int, array<string, mixed>>  $groups  The rendered groups.
     *
     * @return array<int, array{group: string, value: string|null, label: string}>
     */
    protected function activeFilters( array $groups ): array
    {
        $active = [];

        foreach ( $groups as $group ) {
            switch ( $group['type'] ) {
                case 'price':
                    if ( null === $group['from'] && null === $group['to'] ) {
                        break;
                    }

                    $format = static fn ( int $amount ): string => MoneyFormatter::format( $amount, $group['currency'] );

                    $active[] = [ 'group' => 'price', 'value' => null, 'label' => match ( true ) {
                        null === $group['to']   => __( 'From :min', [ 'min' => $format( $group['from'] ) ] ),
                        null === $group['from'] => __( 'Up to :max', [ 'max' => $format( $group['to'] ) ] ),
                        default                 => __( ':min to :max', [ 'min' => $format( $group['from'] ), 'max' => $format( $group['to'] ) ] ),
                    } ];

                    break;

                case 'toggle':
                case 'custom-toggle':
                    if ( $group['selected'] ) {
                        $active[] = [ 'group' => $group['key'], 'value' => null, 'label' => $group['label'] ];
                    }

                    break;

                default:
                    $multiple = in_array( $group['type'], [ 'attribute', 'custom-options' ], true );

                    foreach ( $group['options'] as $option ) {
                        if ( $option['selected'] ) {
                            $active[] = [
                                'group' => $group['key'],
                                'value' => $multiple ? $option['value'] : null,
                                'label' => in_array( $group['type'], [ 'attribute', 'custom-options' ], true )
                                    ? __( ':group: :value', [ 'group' => $group['label'], 'value' => $option['label'] ] )
                                    : $option['label'],
                            ];
                        }
                    }
            }
        }

        return $active;
    }
}
