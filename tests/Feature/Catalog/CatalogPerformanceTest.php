<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Catalog\CategoryTree;
use ArtisanPackUI\Ecommerce\Contracts\CurrencyResolver;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\Ecommerce\Models\ProductImage;
use ArtisanPackUI\Ecommerce\Models\ProductPrice;
use ArtisanPackUI\Ecommerce\Models\ProductTag;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\Catalog\ProductGridPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\CategoryGridPresenter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

afterEach( function (): void {
    Model::preventLazyLoading( false );
} );

/**
 * Facet count queries a catalog visit runs.
 *
 * @param  array<string, mixed>  $query  The query string.
 */
function catalogFacetQueries( array $query = [] ): int
{
    app()->forgetScopedInstances();
    DB::flushQueryLog();
    DB::enableQueryLog();

    catalogListing( $query );

    $count = count( array_filter( array_column( DB::getQueryLog(), 'query' ), static fn ( string $sql ): bool => str_contains( $sql, 'COUNT(' ) ) );
    DB::disableQueryLog();

    return $count;
}

/**
 * Every query `$render` runs.
 */
function catalogQueriesFor( callable $render ): int
{
    app()->forgetScopedInstances();
    DB::flushQueryLog();
    DB::enableQueryLog();

    $render();

    $count = count( DB::getQueryLog() );
    DB::disableQueryLog();

    return $count;
}

/**
 * Products with stock and an image.
 */
function stockedCatalogProducts( int $count ): void
{
    foreach ( range( 1, $count ) as $i ) {
        $product = makeProduct( 1000 + $i, [ 'name' => 'Product ' . $i . ' ' . uniqid() ] );
        setStock( $product, 5 );
        ProductImage::factory()->create( [ 'product_id' => $product->id, 'image_url' => 'https://cdn.example.test/' . $product->id . '.jpg' ] );
    }
}

it( 'caches facet counts across requests', function (): void {
    makeProduct( 1000, [ 'name' => 'Kettle' ] );

    expect( catalogFacetQueries() )->toBeGreaterThan( 0 )
        ->and( catalogFacetQueries() )->toBe( 0 );
} );

it( 'keeps facet counts apart per filter set', function (): void {
    $red = makeProduct( 1000, [ 'name' => 'Red kettle' ] );
    makeProduct( 1000, [ 'name' => 'Blue kettle' ] );
    setStock( $red, 0 );

    expect( catalogListing()['total'] )->toBe( 2 )
        ->and( catalogListing( [ 'in_stock' => '1' ] )['total'] )->toBe( 1 );
} );

it( 'clears the cache when the catalog changes', function ( Closure $change ): void {
    $product = makeProduct( 1000, [ 'name' => 'Kettle' ] );

    catalogFacetQueries();
    $change( $product );

    expect( catalogFacetQueries() )->toBeGreaterThan( 0 );
} )->with( [
    'product saved'   => [ static fn ( Product $product ) => $product->update( [ 'name' => 'Steel kettle' ] ) ],
    'product deleted' => [ static fn ( Product $product ) => $product->delete() ],
    'category saved'  => [ static fn () => ProductCategory::factory()->create() ],
    'tag deleted'     => [ static fn () => ProductTag::factory()->create()->delete() ],
] );

it( 'snaps price bounds so made-up values share one set of facet cache entries', function (): void {
    makeProduct( 1000, [ 'name' => 'Cheap kettle' ] );
    makeProduct( 5000, [ 'name' => 'Dear kettle' ] );

    expect( catalogFacetQueries( [ 'price_min' => 2101 ] ) )->toBeGreaterThan( 0 )
        ->and( catalogListing( [ 'price_min' => 2102 ] )['state']['price_min'] )->toBe( 2100 )
        ->and( catalogFacetQueries( [ 'price_min' => 2102 ] ) )->toBe( 0 )
        ->and( catalogFacetQueries( [ 'price_min' => 2199 ] ) )->toBe( 0 );
} );

it( 'caches the in-stock, on-sale and rating counts', function (): void {
    makeProduct( 1000, [ 'name' => 'Kettle' ] );

    catalogFacetQueries( [ 'on_sale' => '1' ] );

    expect( catalogFacetQueries( [ 'on_sale' => '1' ] ) )->toBe( 0 );
} );

it( 'looks the scope and filter category and tag up a bounded number of times', function (): void {
    $kitchen = ProductCategory::factory()->create( [ 'name' => 'Kitchen', 'slug' => 'kitchen' ] );
    $summer  = ProductTag::factory()->create( [ 'name' => 'Summer', 'slug' => 'summer' ] );
    $kettle  = makeProduct( 1000, [ 'name' => 'Kettle' ] );
    $kettle->categories()->attach( $kitchen->id );
    $kettle->tags()->attach( $summer->id );
    CategoryTree::flush();

    $query = [ 'category' => 'kitchen', 'tag' => 'summer', 'in_stock' => '1' ];

    catalogListing( $query );
    app()->forgetScopedInstances();
    DB::flushQueryLog();
    DB::enableQueryLog();

    expect( listedNames( catalogListing( $query ) ) )->toBe( [ 'Kettle' ] );

    $sql = array_column( DB::getQueryLog(), 'query' );
    DB::disableQueryLog();

    $lookups = static fn ( string $table ): int => count( array_filter( $sql, static fn ( string $query ): bool => 1 === preg_match( '/^select [^()]* from "' . $table . '" where/', $query ) ) );

    expect( $lookups( 'ecommerce_product_tags' ) )->toBeLessThanOrEqual( 3 )
        ->and( $lookups( 'ecommerce_product_categories' ) )->toBeLessThanOrEqual( 1 );
} );

it( 'renders the catalog with the same number of queries for more products', function (): void {
    config( [ 'artisanpack.ecommerce-storefront-inertia.performance.cache_ttl' => 0 ] );
    Model::preventLazyLoading();

    stockedCatalogProducts( 2 );
    $few = catalogQueriesFor( static fn () => catalogListing() );

    stockedCatalogProducts( 8 );

    expect( catalogQueriesFor( static fn () => catalogListing() ) )->toBeLessThanOrEqual( $few );
} );

it( 'presents a product grid with the same number of queries for more products', function (): void {
    config( [ 'artisanpack.ecommerce-storefront-inertia.performance.cache_ttl' => 0 ] );
    Model::preventLazyLoading();

    stockedCatalogProducts( 2 );
    $few = catalogQueriesFor( static fn () => ProductGridPresenter::present( [ 'limit' => 12 ] ) );

    stockedCatalogProducts( 8 );

    expect( catalogQueriesFor( static fn () => ProductGridPresenter::present( [ 'limit' => 12 ] ) ) )->toBeLessThanOrEqual( $few );
} );

it( 'leaves products whose type package is uninstalled out of the category grid counts', function (): void {
    $kitchen = ProductCategory::factory()->create( [ 'name' => 'Kitchen', 'slug' => 'kitchen' ] );
    CategoryTree::flush();

    makeProduct( 1000, [ 'name' => 'Kettle' ] )->categories()->attach( $kitchen->id );
    makeProduct( 1000, [ 'name' => 'Ghost kettle', 'type' => 'uninstalled-satellite-type' ] )->categories()->attach( $kitchen->id );

    expect( array_column( CategoryGridPresenter::present()['tiles'], 'count', 'name' )['Kitchen'] )->toBe( 1 );
} );

it( 'prices the catalog in the currency the shopper switched to', function (): void {
    config()->set( 'artisanpack.ecommerce.currency.enabled', [ 'USD', 'EUR' ] );
    $this->app->singleton( CurrencyResolver::class, ArtisanPackUI\Ecommerce\Services\SessionCurrencyResolver::class );

    $mug = makeProduct( 1000, [ 'name' => 'Mug' ] );
    ProductPrice::factory()->forPriceable( $mug )->create( [ 'currency' => 'EUR', 'price_amount' => 900 ] );

    $this->from( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->post( route( 'artisanpack.ecommerce.storefront.currency' ), [ 'currency' => 'EUR' ] )
        ->assertRedirect();

    app()->forgetScopedInstances();

    $listing = $this->withCookie( 'ecommerce_currency', 'EUR' )
        ->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertOk()
        ->viewData( 'page' )['props']['listing'];

    expect( $listing['currency'] )->toBe( 'EUR' )
        ->and( $listing['products'][0]['price']['amount'] )->toBe( '€9.00' );
} );
