<?php

/**
 * The search listing.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\Catalog;

use ArtisanPackUI\Ecommerce\Exceptions\RateLimitExceededException;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\RateLimiting\EcommerceRateLimiter;
use ArtisanPackUI\Ecommerce\Registries\SearchProviderRegistry;
use ArtisanPackUI\Ecommerce\Search\SearchQuery;
use ArtisanPackUI\Ecommerce\Search\SearchResult;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\ProductCardPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ProductImages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCache;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use Illuminate\Contracts\Pagination\LengthAwarePaginator as LengthAwarePaginatorContract;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Throwable;

/**
 * The Inertia port of ecommerce-storefront-livewire's `Search\Index`.
 *
 * The search page (spec §7.7): the term goes to the engine's active
 * `SearchProvider` (the database/Scout default, or a search satellite such
 * as Meilisearch), and the results fill the catalog grid with the
 * catalog's filter panel built from the provider's facets. Relevance is
 * the default sort; the catalog's sorts follow. When the provider returns
 * suggestions they show as "Did you mean …?" links.
 *
 * The term (`q`), filters, sort, and page live in the query string, so a
 * search can be shared. An empty term searches nothing (the page invites a
 * search instead); a term over 200 characters is a validation error. When
 * the provider fails, the page says search is unavailable rather than
 * erroring.
 *
 * Each search counts against the engine's `ecommerce.catalog.read` rate
 * limit (as the header search and the REST API do); over it, the page
 * asks the shopper to slow down. The filter counts are further searches
 * (one per filter group), cached ({@see StorefrontCache}) by term and
 * filters, and only run once the search itself was allowed.
 *
 * Filter groups added through `ap.ecommerceStorefrontInertia.catalog.filters`
 * with an `apply` callback are left out here: a provider only understands
 * `CatalogQuery`'s filter keys. Callbacks get `search` (the term) in their
 * context array.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class SearchListing extends CatalogListing
{
    /**
     * The longest search term, in characters (matches the REST API).
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_TERM_LENGTH = 200;

    /**
     * The deepest result a shopper can page to; deep pages make a search
     * engine scan the whole catalog (matches the REST API).
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_RESULTS = 10_000;

    /**
     * The search term.
     *
     * Untyped because the query string can hold anything (`q[]=x`); the
     * constructor turns it into a string.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public mixed $q = '';

    /**
     * The term's validation error ("Search for at most 200 characters."),
     * or null.
     *
     * @since 1.0.0
     *
     * @var string|null
     */
    protected ?string $termError = null;

    /**
     * The search for this request (memoised; null before it runs).
     *
     * @since 1.0.0
     *
     * @var SearchResult|null
     */
    protected ?SearchResult $result = null;

    /**
     * Whether the provider failed this request.
     *
     * @since 1.0.0
     *
     * @var bool
     */
    protected bool $failed = false;

    /**
     * Whether the rate limit stopped the search this request.
     *
     * @since 1.0.0
     *
     * @var bool
     */
    protected bool $throttled = false;

    /**
     * Whether the filters may be checked against the search's scope facets
     * this request: only once the rate-limited search was allowed, so
     * checking them never costs a provider call the limit didn't count.
     *
     * @since 1.0.0
     *
     * @var bool
     */
    protected bool $scopeAllowed = false;

    /**
     * Builds the search listing from the request's query string: the term
     * (`q`), plus the catalog's sort, page size, page and filters.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $scope  The catalog scope (see {@see CatalogListing::__construct()}).
     * @param  array<string, mixed>  $query  The query string.
     */
    public function __construct( array $scope = [], array $query = [] )
    {
        $this->q = self::normalizeTerm( self::queryTerm( $query['q'] ?? '' ) );

        parent::__construct( $scope, $query );

        $this->checkTerm();
    }

    /**
     * The search page's props (`StorefrontSearchListing` in
     * `@artisanpack-ui/ecommerce-storefront-core`): the catalog listing's,
     * plus the term, whether it was searched, the "Did you mean" links, the
     * results label, the empty state and the term's validation error.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function props(): array
    {
        $props    = parent::props();
        $searched = $this->searchable() && ! $this->failed && ! $this->throttled;
        $total    = $props['total'];

        return [
            ...$props,
            'term'         => $this->q,
            'searched'     => $searched,
            'suggestions'  => array_map(
                fn ( string $suggestion ): array => [ 'term' => $suggestion, 'url' => $this->url( [ ...$this->state(), 'q' => $suggestion ] ) ],
                $this->suggestions(),
            ),
            'resultsLabel' => $searched
                ? trans_choice( ':count result|:count results', $total, [ 'count' => $total ] )
                : '',
            'emptyState'   => $this->emptyState( $props['filtered'] ),
            'error'        => $this->termError,
            'browseUrl'    => StorefrontRoutes::has( 'catalog' ) ? StorefrontRoutes::url( 'catalog' ) : null,
        ];
    }

    /**
     * The normalised query-string state: the term, then the catalog's.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function state(): array
    {
        return [ ...( '' === $this->q ? [] : [ 'q' => $this->q ] ), ...parent::state() ];
    }

    /**
     * Trims a term and drops control characters.
     *
     * @since 1.0.0
     *
     * @param  string  $term  The term.
     *
     * @return string
     */
    public static function normalizeTerm( string $term ): string
    {
        return trim( (string) preg_replace( '/[\p{Cc}\s]+/u', ' ', $term ) );
    }

    /**
     * The state without any filter, keeping the term.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    protected function withoutFilters(): array
    {
        return array_intersect_key( $this->state(), [ 'q' => true, 'sort' => true, 'per_page' => true ] );
    }

    /**
     * A query-string term as a string: a host that decodes the query
     * string can hand a numeric term (`?q=2024`) over as a number.
     *
     * @since 1.0.0
     *
     * @param  mixed  $term  The raw value.
     *
     * @return string
     */
    protected static function queryTerm( mixed $term ): string
    {
        return is_string( $term ) || is_int( $term ) || is_float( $term ) ? (string) $term : '';
    }

    /**
     * Relevance first, then the catalog's sorts.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    protected function sorts(): array
    {
        return [ 'relevance' => __( 'Relevance' ) ] + parent::sorts();
    }

    /**
     * `$sort` when it is offered, else relevance.
     *
     * @since 1.0.0
     *
     * @param  string  $sort  The requested sort.
     *
     * @return string
     */
    protected function validSort( string $sort ): string
    {
        return array_key_exists( $sort, $this->sorts() ) ? $sort : 'relevance';
    }

    /**
     * The current page of results from the provider.
     *
     * @since 1.0.0
     *
     * @return LengthAwarePaginatorContract<int, Product>
     */
    protected function products(): LengthAwarePaginatorContract
    {
        $result = $this->result();

        // No page links past the deepest page a shopper can reach.
        $paginator = new LengthAwarePaginator(
            $result?->items ?? new Collection(),
            min( $result?->total ?? 0, self::MAX_RESULTS ),
            $this->perPage,
            $this->currentPage(),
            [ 'path' => $this->baseUrl(), 'pageName' => 'page' ],
        );

        return $paginator->appends( $this->state() );
    }

    /**
     * Facets from the provider: the current search's own, or a search
     * without some filters (memoised per request).
     *
     * @since 1.0.0
     *
     * @param  array<int, string>  $except  Filters to leave out.
     *
     * @return array<string, mixed>
     */
    protected function facets( array $except = [] ): array
    {
        $key = implode( '|', $except );

        if ( isset( $this->facetCache[ $key ] ) ) {
            return $this->facetCache[ $key ];
        }

        if ( [] === $except ) {
            return $this->facetCache[ $key ] = $this->result()?->facets ?? [];
        }

        $filters = $this->searchFilters( $except );

        return $this->facetCache[ $key ] = StorefrontCache::remember(
            StorefrontCache::key( 'search-facets', [ $this->q, $this->currency(), $filters ] ),
            fn (): array => $this->runSearch( $filters, 1, 1 )->facets,
        );
    }

    /**
     * How many results the search has with `$filters`, from the provider
     * (cached like the facets).
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $filters  `CatalogQuery::fromParameters()` filters.
     *
     * @return int
     */
    protected function searchTotal( array $filters ): int
    {
        return StorefrontCache::remember(
            StorefrontCache::key( 'search-total', [ $this->q, $this->currency(), $filters ] ),
            fn (): int => $this->runSearch( $filters, 1, 1 )->total,
        );
    }

    /**
     * Checks the filters against the search's scope facets (the term with
     * no filters), like the catalog does with its scope, but only once the
     * rate-limited search was allowed ({@see self::result()}): before that
     * no provider call is made for them.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function constrainToScope(): void
    {
        if ( $this->scopeAllowed ) {
            parent::constrainToScope();
        }
    }

    /**
     * No filters until there are results to filter.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function filterGroups(): array
    {
        if ( null === $this->result() ) {
            return [];
        }

        return parent::filterGroups();
    }

    /**
     * The in-stock toggle counts from the provider's stock facet; the other
     * toggles count through the catalog query.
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
            return parent::toggleGroup( $key, $definition );
        }

        $selected = 'in_stock' === $key ? $this->inStock : $this->onSale;
        $count    = 'in_stock' === $key
            ? (int) ( $this->facets( [ 'in_stock' ] )['stock']['in_stock'] ?? 0 )
            : $this->searchTotal( [ ...$this->searchFilters( [ $key ] ), $key => '1' ] );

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
     * The minimum-rating group, counted by the active provider, so a
     * search satellite's matches (typo tolerance, synonyms) are counted
     * the same way they are listed.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $definition  Definition.
     *
     * @return array<string, mixed>
     */
    protected function ratingGroup( array $definition ): array
    {
        $filters = $this->searchFilters( [ 'rating' ] );
        $options = [];

        foreach ( [ 4, 3, 2, 1 ] as $stars ) {
            $count     = $this->searchTotal( [ ...$filters, 'min_rating' => $stars ] );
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
     * The catalog's filter context plus the search term.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    protected function filterContext(): array
    {
        return [ ...parent::filterContext(), 'search' => $this->q ];
    }

    /**
     * Drops custom filter groups: providers only understand
     * `CatalogQuery`'s filter keys.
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
        return null;
    }

    /**
     * Whether there is a term to search for.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    protected function searchable(): bool
    {
        return '' !== $this->q && mb_strlen( $this->q ) <= self::MAX_TERM_LENGTH;
    }

    /**
     * Flags a term that is too long.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function checkTerm(): void
    {
        $this->termError = mb_strlen( $this->q ) > self::MAX_TERM_LENGTH
            ? __( 'Search for at most :max characters.', [ 'max' => self::MAX_TERM_LENGTH ] )
            : null;
    }

    /**
     * The search for this request, or null when there is no term or the
     * provider failed.
     *
     * @since 1.0.0
     *
     * @return SearchResult|null
     */
    protected function result(): ?SearchResult
    {
        if ( null !== $this->result || $this->failed || $this->throttled || ! $this->searchable() ) {
            return $this->result;
        }

        try {
            $result = app( EcommerceRateLimiter::class )->attempt(
                'ecommerce.catalog.read',
                app( StorefrontCart::class )->subject(),
                function (): SearchResult {
                    // Unknown attribute values and out-of-range prices are
                    // dropped before they reach the provider (and the
                    // per-group facet searches and cache keys after it).
                    $this->scopeAllowed = true;
                    $this->constrainToScope();

                    $result = $this->runSearch( $this->searchFilters(), $this->currentPage(), $this->perPage, ProductCardPresenter::relations() );

                    // A page past the end (a stale or shared link) shows the last one.
                    if ( $result->items->isEmpty() && $result->total > 0 && $this->currentPage() > 1 ) {
                        $this->page = max( 1, (int) ceil( min( $result->total, self::MAX_RESULTS ) / max( 1, $this->perPage ) ) );

                        $result = $this->runSearch( $this->searchFilters(), $this->currentPage(), $this->perPage, ProductCardPresenter::relations() );
                    }

                    return $result;
                },
            );

            // A provider's index may still hold products whose type package
            // is uninstalled; their pages 404.
            $this->result = new SearchResult(
                $result->items->reject( static fn ( mixed $product ): bool => ! $product instanceof Product || $product->typeIsMissing() )->values(),
                $result->total,
                $result->facets,
                $result->suggestions,
                $result->page,
                $result->perPage,
            );

            ProductImages::preloadCards( $this->result->items );

            return $this->result;
        } catch ( RateLimitExceededException ) {
            $this->throttled = true;

            return null;
        } catch ( Throwable $exception ) {
            report( $exception );

            $this->failed = true;

            return null;
        }
    }

    /**
     * Asks the active provider.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $filters  `CatalogQuery::fromParameters()` filters.
     * @param  int                   $page     Page.
     * @param  int                   $perPage  Page size.
     * @param  array<int, string>    $with     Relations to eager load.
     *
     * @return SearchResult
     */
    protected function runSearch( array $filters, int $page, int $perPage, array $with = [] ): SearchResult
    {
        return app( SearchProviderRegistry::class )->active()->search( new SearchQuery(
            $this->q,
            $filters,
            $this->sort,
            $page,
            $perPage,
            $this->currency(),
            $with,
        ) );
    }

    /**
     * The shopper's filters as `CatalogQuery::fromParameters()` filters,
     * except the listed ones (`*` for none).
     *
     * @since 1.0.0
     *
     * @param  array<int, string>  $except  Filters to leave out.
     *
     * @return array<string, mixed>
     */
    protected function searchFilters( array $except = [] ): array
    {
        if ( in_array( '*', $except, true ) ) {
            return [];
        }

        $definitions = $this->filterDefinitions();
        $on          = static fn ( string $key ): bool => isset( $definitions[ $key ] ) && ! in_array( $key, $except, true );
        $filters     = [];

        // Ids, not slugs: the engine reads an all-digit value as an id.
        if ( $on( 'category' ) && '' !== $this->categoryFilter ) {
            $filters['category'] = $this->categoryFilterId();
        }

        if ( $on( 'tag' ) && '' !== $this->tagFilter ) {
            $filters['tag'] = $this->tagId( $this->tagFilter, false );
        }

        if ( $on( 'price' ) ) {
            $filters += array_filter( [ 'price_min' => $this->priceMin, 'price_max' => $this->priceMax ], static fn ( ?int $amount ): bool => null !== $amount );
        }

        if ( isset( $definitions['attributes'] ) ) {
            foreach ( array_slice( $this->attributeFilters, 0, self::MAX_ATTRIBUTE_FILTERS, true ) as $key => $values ) {
                if ( ! in_array( 'attr.' . $key, $except, true ) && [] !== $values ) {
                    $filters['attributes'][ $key ] = array_slice( array_values( (array) $values ), 0, self::MAX_ATTRIBUTE_VALUES );
                }
            }
        }

        if ( $on( 'in_stock' ) && $this->inStock ) {
            $filters['in_stock'] = '1';
        }

        if ( $on( 'on_sale' ) && $this->onSale ) {
            $filters['on_sale'] = '1';
        }

        if ( $on( 'rating' ) && $this->minRating > 0 ) {
            $filters['min_rating'] = $this->minRating;
        }

        return $filters;
    }

    /**
     * The page to show, capped at {@see self::MAX_RESULTS} deep.
     *
     * @since 1.0.0
     *
     * @return int
     */
    protected function currentPage(): int
    {
        return max( 1, min( $this->page, (int) ceil( self::MAX_RESULTS / max( 1, $this->perPage ) ) ) );
    }

    /**
     * The provider's "did you mean" suggestions, without the term itself.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    protected function suggestions(): array
    {
        $suggestions = [];

        foreach ( $this->result()?->suggestions ?? [] as $suggestion ) {
            $suggestion = is_string( $suggestion ) ? self::normalizeTerm( $suggestion ) : '';

            if ( '' !== $suggestion && mb_strlen( $suggestion ) <= self::MAX_TERM_LENGTH && 0 !== strcasecmp( $suggestion, $this->q ) ) {
                $suggestions[] = $suggestion;
            }
        }

        return array_slice( array_values( array_unique( $suggestions ) ), 0, 3 );
    }

    /**
     * What the grid shows when it is empty: an invitation to search, an
     * outage notice, or "no results" with tips.
     *
     * @since 1.0.0
     *
     * @param  bool  $filtered  Whether a filter is on.
     *
     * @return array{key: string, icon: string, title: string, description: string|null, tips: array<int, string>}
     */
    protected function emptyState( bool $filtered ): array
    {
        if ( $this->failed ) {
            return [
                'key'         => 'unavailable',
                'icon'        => 'triangle-alert',
                'title'       => __( 'Search isn\'t available right now' ),
                'description' => __( 'Please try again in a moment, or browse the shop instead.' ),
                'tips'        => [],
            ];
        }

        if ( $this->throttled ) {
            return [
                'key'         => 'throttled',
                'icon'        => 'clock',
                'title'       => __( 'Slow down' ),
                'description' => __( 'You\'re searching faster than we can keep up. Try again in a moment.' ),
                'tips'        => [],
            ];
        }

        if ( ! $this->searchable() ) {
            return [
                'key'         => 'idle',
                'icon'        => 'search',
                'title'       => __( 'What are you looking for?' ),
                'description' => __( 'Search by product name, SKU, or description.' ),
                'tips'        => [],
            ];
        }

        return [
            'key'         => 'no-results',
            'icon'        => 'search',
            'title'       => __( 'No results for “:term”', [ 'term' => $this->q ] ),
            'description' => __( 'We couldn\'t find a product matching your search.' ),
            'tips'        => array_values( array_filter( [
                __( 'Check the spelling.' ),
                __( 'Use fewer or more general words.' ),
                $filtered ? __( 'Remove a filter or two.' ) : null,
            ] ) ),
        ];
    }
}
