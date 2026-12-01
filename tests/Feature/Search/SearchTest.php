<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Catalog\CategoryTree;
use ArtisanPackUI\Ecommerce\Contracts\SearchProvider;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductAttribute;
use ArtisanPackUI\Ecommerce\Models\ProductAttributeValue;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\Ecommerce\Registries\SearchProviderRegistry;
use ArtisanPackUI\Ecommerce\Search\SearchQuery;
use ArtisanPackUI\Ecommerce\Search\SearchResult;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\Catalog\CatalogListing;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\Search\FakeSearchProvider;

/**
 * Makes `$provider` the active search provider.
 */
function useSearchProvider( FakeSearchProvider $provider ): FakeSearchProvider
{
    app( SearchProviderRegistry::class )->register( $provider->key(), $provider );
    config( [ 'artisanpack.ecommerce.search.provider' => $provider->key() ] );

    return $provider;
}

/**
 * Makes a provider that answers with `$search` the active one, and
 * returns the queries it gets.
 *
 * @param  Closure(SearchQuery): SearchResult  $search  Answers a query.
 */
function scriptedSearchProvider( Closure $search ): ArrayObject
{
    $queries  = new ArrayObject();
    $provider = new class( $search, $queries ) implements SearchProvider {
        public function __construct( private Closure $search, private ArrayObject $queries )
        {
        }

        public function key(): string
        {
            return 'scripted-search';
        }

        public function label(): string
        {
            return 'Scripted search';
        }

        public function search( SearchQuery $query ): SearchResult
        {
            $this->queries[] = $query;

            return ( $this->search )( $query );
        }
    };

    app( SearchProviderRegistry::class )->register( $provider->key(), $provider );
    config( [ 'artisanpack.ecommerce.search.provider' => $provider->key() ] );

    return $queries;
}

/**
 * The search page's `listing` prop for a query string.
 *
 * @param  array<string, mixed>  $query  The query string.
 *
 * @return array<string, mixed>
 */
function searchListing( array $query = [] ): array
{
    app()->forgetScopedInstances();

    return storefrontPage( 'search', $query )['listing'];
}

beforeEach( function (): void {
    CategoryTree::flush();

    $this->shirts  = ProductCategory::factory()->create( [ 'name' => 'Shirts', 'slug' => 'shirts' ] );
    $this->linen   = makeProduct( 4500, [ 'name' => 'Linen shirt' ] );
    $this->trouser = makeProduct( 6000, [ 'name' => 'Linen trousers' ] );
    $this->mug     = makeProduct( 1200, [ 'name' => 'Stoneware mug' ] );

    $this->linen->categories()->attach( $this->shirts->id );

    foreach ( [ [ $this->linen, 'm' ], [ $this->trouser, 'l' ] ] as [ $product, $size ] ) {
        $attribute = ProductAttribute::factory()->create( [ 'product_id' => $product->id, 'key' => 'size', 'label' => 'Size', 'is_variation' => false ] );
        ProductAttributeValue::factory()->create( [ 'product_attribute_id' => $attribute->id, 'value' => $size, 'label' => strtoupper( $size ) ] );
    }
} );

afterEach( function (): void {
    removeAllFilters( 'ap.ecommerceStorefrontInertia.catalog.filters' );
    RateLimiter::clear( 'ecommerce.catalog.read' );
} );

it( 'invites a search when there is no term', function (): void {
    $listing = searchListing();

    expect( $listing )->toMatchArray( [ 'term' => '', 'searched' => false, 'products' => [], 'groups' => [], 'resultsLabel' => '', 'error' => null ] )
        ->and( $listing['emptyState'] )->toMatchArray( [ 'key' => 'idle', 'title' => 'What are you looking for?' ] )
        ->and( $listing['browseUrl'] )->toBe( route( 'artisanpack.ecommerce.storefront.catalog' ) );
} );

it( 'lists matching products in the catalog grid, by relevance', function (): void {
    $listing = searchListing( [ 'q' => 'linen' ] );
    $names   = listedNames( $listing );

    sort( $names );

    expect( $listing )->toMatchArray( [ 'term' => 'linen', 'sort' => 'relevance', 'searched' => true, 'resultsLabel' => '2 results' ] )
        ->and( $names )->toBe( [ 'Linen shirt', 'Linen trousers' ] )
        ->and( $listing['state'] )->toBe( [ 'q' => 'linen' ] );
} );

it( 'treats a malformed term or page size in the query string as missing', function (): void {
    expect( searchListing( [ 'q' => [ 'x' ] ] ) )->toMatchArray( [ 'term' => '', 'searched' => false ] )
        ->and( searchListing( [ 'q' => 'linen', 'per_page' => 'abc' ] ) )->toMatchArray( [ 'perPage' => 24, 'total' => 2 ] );
} );

it( 'offers relevance and the catalog sorts', function (): void {
    expect( array_column( searchListing( [ 'q' => 'linen' ] )['sorts'], 'value' ) )->toBe( [ 'relevance', 'newest', 'price', '-price', 'popularity', 'rating', 'name' ] )
        ->and( listedNames( searchListing( [ 'q' => 'linen', 'sort' => '-price' ] ) ) )->toBe( [ 'Linen trousers', 'Linen shirt' ] )
        ->and( searchListing( [ 'q' => 'linen', 'sort' => 'bogus' ] )['sort'] )->toBe( 'relevance' );
} );

it( 'trims the term and keeps it out of the URL when it is empty', function (): void {
    expect( searchListing( [ 'q' => "  mug \n" ] ) )->toMatchArray( [ 'term' => 'mug', 'state' => [ 'q' => 'mug' ] ] )
        ->and( listedNames( searchListing( [ 'q' => 'mug' ] ) ) )->toBe( [ 'Stoneware mug' ] );
} );

it( 'builds the filter panel from the provider\'s facets and narrows by them', function (): void {
    $listing = searchListing( [ 'q' => 'linen' ] );

    expect( filterGroup( $listing, 'attr.size' ) )->not->toBeNull()
        ->and( filterGroup( $listing, 'category' ) )->not->toBeNull();

    $sized = searchListing( [ 'q' => 'linen', 'attr' => [ 'size' => [ 'm' ] ] ] );

    expect( listedNames( $sized ) )->toBe( [ 'Linen shirt' ] )
        ->and( $sized['resultsLabel'] )->toBe( '1 result' )
        ->and( $sized['activeFilters'][0] )->toMatchArray( [ 'group' => 'attr.size', 'value' => 'm' ] )
        ->and( $sized['activeFilters'][0]['removeUrl'] )->toBe( route( 'artisanpack.ecommerce.storefront.search' ) . '?q=linen' )
        ->and( $sized['urls']['clear'] )->toBe( route( 'artisanpack.ecommerce.storefront.search' ) . '?q=linen' )
        ->and( listedNames( searchListing( [ 'q' => 'linen', 'category' => 'shirts' ] ) ) )->toBe( [ 'Linen shirt' ] );
} );

it( 'passes the term, filters, sort, page, and currency to the active provider', function (): void {
    $provider = useSearchProvider( new FakeSearchProvider() );

    searchListing( [ 'q' => 'linen', 'in_stock' => '1', 'sort' => 'price' ] );

    $query = $provider->queries[0];

    expect( $query->term )->toBe( 'linen' )
        ->and( $query->filters )->toBe( [ 'in_stock' => '1' ] )
        ->and( $query->sort )->toBe( 'price' )
        ->and( $query->page )->toBe( 1 )
        ->and( $query->perPage )->toBe( 24 )
        ->and( $query->currency )->toBe( 'USD' )
        ->and( $query->with )->toContain( 'images', 'prices', 'inventoryItems' )->toHaveKey( 'variants' );
} );

it( 'sends "did you mean" suggestions with links that search for them', function (): void {
    useSearchProvider( new FakeSearchProvider( [ 'linen', 'LNEN', '' ] ) );

    $listing = searchListing( [ 'q' => 'lnen', 'sort' => 'name' ] );

    expect( $listing['emptyState'] )->toMatchArray( [ 'key' => 'no-results', 'title' => 'No results for “lnen”' ] )
        ->and( $listing['suggestions'] )->toBe( [
            [ 'term' => 'linen', 'url' => route( 'artisanpack.ecommerce.storefront.search' ) . '?q=linen&sort=name' ],
        ] );
} );

it( 'finds a typo through a typo-tolerant provider', function (): void {
    useSearchProvider( new FakeSearchProvider( aliases: [ 'lnen' => 'linen' ] ) );

    expect( listedNames( searchListing( [ 'q' => 'lnen' ] ) ) )->toContain( 'Linen shirt' );
} );

it( 'sends tips when nothing matches', function (): void {
    $listing = searchListing( [ 'q' => 'zeppelin' ] );

    expect( $listing['emptyState'] )->toMatchArray( [ 'key' => 'no-results', 'tips' => [ 'Check the spelling.', 'Use fewer or more general words.' ] ] )
        ->and( $listing['suggestions'] )->toBe( [] )
        ->and( searchListing( [ 'q' => 'zeppelin', 'in_stock' => '1' ] )['emptyState']['tips'] )->toContain( 'Remove a filter or two.' );
} );

it( 'rejects a term over 200 characters without searching', function (): void {
    $provider = useSearchProvider( new FakeSearchProvider() );

    $listing = searchListing( [ 'q' => str_repeat( 'a', 201 ) ] );

    expect( $listing['error'] )->toBe( 'Search for at most 200 characters.' )
        ->and( $listing['emptyState']['key'] )->toBe( 'idle' )
        ->and( searchListing( [ 'q' => 'linen' ] )['error'] )->toBeNull()
        ->and( collect( $provider->queries )->pluck( 'term' )->unique()->all() )->toBe( [ 'linen' ] );
} );

it( 'says search is unavailable when the provider fails', function (): void {
    useSearchProvider( new FakeSearchProvider( fails: true ) );

    $listing = searchListing( [ 'q' => 'linen' ] );

    expect( $listing['emptyState'] )->toMatchArray( [ 'key' => 'unavailable', 'title' => 'Search isn\'t available right now' ] )
        ->and( $listing['groups'] )->toBe( [] )
        ->and( $listing['searched'] )->toBeFalse();
} );

it( 'leaves custom filter groups out and tells callbacks the term', function (): void {
    $context = null;

    addFilter( 'ap.ecommerceStorefrontInertia.catalog.filters', function ( array $filters, array $given ) use ( &$context ): array {
        $context = $given;

        $filters['material'] = [ 'type' => 'toggle', 'label' => 'Organic', 'apply' => fn ( $query ) => $query ];

        return $filters;
    }, 10, 2 );

    expect( filterGroup( searchListing( [ 'q' => 'linen' ] ), 'material' ) )->toBeNull()
        ->and( $context['search'] )->toBe( 'linen' );
} );

it( 'only lists storefront-visible products', function (): void {
    Product::factory()->draft()->create( [ 'name' => 'Linen draft' ] );

    expect( listedNames( searchListing( [ 'q' => 'linen' ] ) ) )->not->toContain( 'Linen draft' );
} );

it( 'serves the search page, not indexed', function (): void {
    $this->get( route( 'artisanpack.ecommerce.storefront.search', [ 'q' => 'linen' ] ) )
        ->assertOk()
        ->assertHeader( 'X-Robots-Tag', 'noindex, follow' )
        ->assertInertia( fn ( Assert $page ) => $page
            ->component( 'EcommerceStorefront/Search/Index' )
            ->where( 'listing.term', 'linen' ) );
} );

it( 'leaves products whose type package is uninstalled out of the results', function (): void {
    makeProduct( 1000, [ 'name' => 'Linen ghost', 'type' => 'uninstalled-satellite-type' ] );

    expect( listedNames( searchListing( [ 'q' => 'linen' ] ) ) )->toContain( 'Linen shirt' )->not->toContain( 'Linen ghost' );

    $ghost = Product::query()->where( 'name', 'Linen ghost' )->firstOrFail();
    scriptedSearchProvider( fn ( SearchQuery $query ): SearchResult => new SearchResult( new Collection( [ $ghost, $this->linen ] ), 2 ) );

    expect( listedNames( searchListing( [ 'q' => 'linen' ] ) ) )->toBe( [ 'Linen shirt' ] );
} );

it( 'stops at the deepest page a shopper can reach', function (): void {
    scriptedSearchProvider( fn ( SearchQuery $query ): SearchResult => new SearchResult( new Collection( [ $this->linen ] ), 50_000 ) );

    expect( searchListing( [ 'q' => 'linen', 'per_page' => 24 ] )['pagination']['lastPage'] )->toBe( 417 );
} );

it( 'counts searches against the catalog read limit and asks the shopper to slow down', function (): void {
    config( [ 'artisanpack.ecommerce.rate_limits.catalog.read.per_ip' => 2 ] );
    $queries  = scriptedSearchProvider( fn ( SearchQuery $query ): SearchResult => new SearchResult( new Collection( [ $this->linen ] ), 1 ) );
    $searches = static fn (): int => count( array_filter( $queries->getArrayCopy(), static fn ( SearchQuery $query ): bool => $query->perPage > 1 ) );

    expect( listedNames( searchListing( [ 'q' => 'linen' ] ) ) )->toBe( [ 'Linen shirt' ] )
        ->and( listedNames( searchListing( [ 'q' => 'linen shirt' ] ) ) )->toBe( [ 'Linen shirt' ] );

    $throttled = searchListing( [ 'q' => 'linen shirts' ] );

    expect( $throttled['emptyState'] )->toMatchArray( [ 'key' => 'throttled', 'title' => 'Slow down' ] )
        ->and( $throttled['products'] )->toBe( [] )
        ->and( $searches() )->toBe( 2 );
} );

it( 'caches the filter counts, so a repeat visit only runs the search', function (): void {
    $queries = scriptedSearchProvider( fn ( SearchQuery $query ): SearchResult => ( new FakeSearchProvider() )->search( $query ) );

    searchListing( [ 'q' => 'linen', 'attr' => [ 'size' => [ 'm' ] ] ] );
    $first = count( $queries );

    searchListing( [ 'q' => 'linen', 'attr' => [ 'size' => [ 'm' ] ] ] );

    expect( $first )->toBeLessThanOrEqual( 12 )
        ->and( count( $queries ) - $first )->toBe( 1 );
} );

it( 'caps attribute filter keys and drops unknown attribute values before they reach the provider', function (): void {
    $queries    = scriptedSearchProvider( fn ( SearchQuery $query ): SearchResult => ( new FakeSearchProvider() )->search( $query ) );
    $attributes = [];

    foreach ( range( 1, 60 ) as $i ) {
        $attributes[ 'k' . $i ] = [ 'x' ];
    }

    $listing = searchListing( [ 'q' => 'linen', 'attr' => $attributes ] );

    expect( $listing['state'] )->toBe( [ 'q' => 'linen' ] )
        ->and( listedNames( $listing ) )->toContain( 'Linen shirt' );

    foreach ( $queries as $query ) {
        expect( count( $query->filters['attributes'] ?? [] ) )->toBeLessThanOrEqual( CatalogListing::MAX_ATTRIBUTE_FILTERS );
    }

    $queries->exchangeArray( [] );

    $listing = searchListing( [ 'q' => 'linen', 'attr' => [ 'nope' => [ 'x' ], 'size' => [ 'm', 'zz' ] ] ] );

    expect( $listing['state']['attr'] )->toBe( [ 'size' => [ 'm' ] ] )
        ->and( listedNames( $listing ) )->toBe( [ 'Linen shirt' ] );

    foreach ( $queries as $query ) {
        expect( array_keys( $query->filters['attributes'] ?? [] ) )->not->toContain( 'nope' );
    }
} );

it( 'checks filters against the search scope only after the rate-limited search is allowed', function (): void {
    config( [ 'artisanpack.ecommerce.rate_limits.catalog.read.per_ip' => 1 ] );
    $queries = scriptedSearchProvider( fn ( SearchQuery $query ): SearchResult => ( new FakeSearchProvider() )->search( $query ) );

    expect( listedNames( searchListing( [ 'q' => 'linen' ] ) ) )->toContain( 'Linen shirt' );

    $queries->exchangeArray( [] );

    expect( searchListing( [ 'q' => 'linen shirt', 'attr' => [ 'size' => [ 'm' ] ], 'price_min' => 101 ] )['emptyState']['key'] )->toBe( 'throttled' )
        ->and( $queries )->toHaveCount( 0 );
} );

it( 'snaps search price bounds to the scope\'s range', function (): void {
    $queries = scriptedSearchProvider( fn ( SearchQuery $query ): SearchResult => ( new FakeSearchProvider() )->search( $query ) );

    $listing = searchListing( [ 'q' => 'linen', 'price_min' => 5050, 'price_max' => 999999999 ] );

    expect( $listing['state'] )->toMatchArray( [ 'price_min' => 5000 ] )->not->toHaveKey( 'price_max' );

    foreach ( $queries as $query ) {
        expect( $query->filters['price_min'] ?? 5000 )->toBe( 5000 )
            ->and( $query->filters )->not->toHaveKey( 'price_max' );
    }
} );

it( 'moves a page past the last page back to the last page', function (): void {
    scriptedSearchProvider( fn ( SearchQuery $query ): SearchResult => new SearchResult(
        new Collection( $query->page > 2 ? [] : [ $this->linen ] ),
        30,
        page: $query->page,
        perPage: $query->perPage,
    ) );

    $listing = searchListing( [ 'q' => 'linen', 'page' => 9, 'per_page' => 24 ] );

    expect( $listing['pagination']['currentPage'] )->toBe( 2 )
        ->and( listedNames( $listing ) )->toBe( [ 'Linen shirt' ] );
} );

it( 'searches for a numeric term', function (): void {
    $queries = scriptedSearchProvider( fn ( SearchQuery $query ): SearchResult => new SearchResult( new Collection( [ $this->linen ] ), 1 ) );

    expect( searchListing( [ 'q' => '2024' ] )['term'] )->toBe( '2024' )
        ->and( $queries[0]->term )->toBe( '2024' );
} );

it( 'filters by an all-digit category slug', function (): void {
    $queries = scriptedSearchProvider( fn ( SearchQuery $query ): SearchResult => ( new FakeSearchProvider() )->search( $query ) );
    $year    = ProductCategory::factory()->create( [ 'name' => '2024', 'slug' => (string) ( $this->shirts->id + 100 ) ] );
    CategoryTree::flush();

    expect( searchListing( [ 'q' => 'linen', 'category' => $year->slug ] )['state']['category'] )->toBe( $year->slug )
        ->and( $queries[0]->filters['category'] ?? null )->toBe( $year->id );
} );
