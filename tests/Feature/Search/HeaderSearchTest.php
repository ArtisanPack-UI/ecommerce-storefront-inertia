<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Catalog\CategoryTree;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\Ecommerce\Registries\SearchProviderRegistry;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\Catalog\HeaderSearchPresenter;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Fixtures\Search\FakeSearchProvider;

/**
 * The header search suggestions for a term, as the JSON route answers.
 *
 * @return array<string, mixed>
 */
function headerSuggestions( mixed $term ): array
{
    app()->forgetScopedInstances();

    return test()->getJson( route( 'artisanpack.ecommerce.storefront.search.suggest', [ 'q' => $term ] ) )
        ->assertOk()
        ->assertHeader( 'X-Robots-Tag', 'noindex' )
        ->json();
}

beforeEach( function (): void {
    CategoryTree::flush();

    foreach ( [ 'Mug', 'Mugs & cups', 'Muggle', 'Mug rack', 'Mug tree', 'Mug cosy' ] as $index => $name ) {
        makeProduct( 1000 + $index * 100, [ 'name' => $name . ' item' ] );
    }

    $this->cups = ProductCategory::factory()->create( [ 'name' => 'Mugs and cups', 'slug' => 'mugs-and-cups' ] );
    ProductCategory::factory()->create( [ 'name' => 'Plates', 'slug' => 'plates' ] );
} );

afterEach( function (): void {
    RateLimiter::clear( 'ecommerce.catalog.read' );
    removeAllFilters( 'ap.ecommerce.pricing.priceDisplay' );
} );

it( 'suggests the top five products with image, name, price, and matching categories', function (): void {
    $results = headerSuggestions( 'mug' );

    expect( $results['state'] )->toBe( 'results' )
        ->and( $results['products'] )->toHaveCount( 5 )
        ->and( $results['total'] )->toBe( 6 )
        ->and( $results['products'][0] )->toHaveKeys( [ 'id', 'name', 'parts', 'category', 'url', 'image', 'price' ] )
        ->and( array_column( array_column( $results['products'], 'price' ), 'amount' ) )->toContain( '$10.00' )
        ->and( $results['categories'] )->toBe( [ [
            'id'    => $this->cups->id,
            'name'  => 'Mugs and cups',
            'parts' => [ [ 'text' => 'Mug', 'match' => true ], [ 'text' => 's and cups', 'match' => false ] ],
            'url'   => route( 'artisanpack.ecommerce.storefront.category', [ 'path' => 'mugs-and-cups' ] ),
        ] ] )
        ->and( $results['searchUrl'] )->toBe( route( 'artisanpack.ecommerce.storefront.search' ) )
        ->and( $results['allUrl'] )->toBe( route( 'artisanpack.ecommerce.storefront.search', [ 'q' => 'mug' ] ) );
} );

it( 'looks nothing up until there are two characters', function (): void {
    expect( headerSuggestions( 'm' ) )->toMatchArray( [ 'state' => 'idle', 'products' => [], 'allUrl' => null ] );
} );

it( 'says when nothing matches', function (): void {
    expect( headerSuggestions( 'zeppelin' ) )->toMatchArray( [ 'state' => 'results', 'products' => [], 'categories' => [], 'total' => 0, 'allUrl' => null ] );
} );

it( 'rejects a term over 200 characters without looking it up', function (): void {
    $results = headerSuggestions( str_repeat( 'm', 201 ) );

    expect( $results['state'] )->toBe( 'idle' )
        ->and( $results['error'] )->toBe( 'Search for at most 200 characters.' )
        ->and( $results['products'] )->toBe( [] );
} );

it( 'reports a provider that fails', function (): void {
    $provider = new FakeSearchProvider( fails: true );
    app( SearchProviderRegistry::class )->register( $provider->key(), $provider );
    config( [ 'artisanpack.ecommerce.search.provider' => $provider->key() ] );

    expect( headerSuggestions( 'mug' ) )->toMatchArray( [ 'state' => 'failed', 'allUrl' => null ] );
} );

it( 'counts lookups against the catalog read limit', function (): void {
    config( [ 'artisanpack.ecommerce.rate_limits.catalog.read.per_ip' => 2 ] );

    expect( headerSuggestions( 'mug' )['state'] )->toBe( 'results' )
        ->and( headerSuggestions( 'mugs' )['state'] )->toBe( 'results' )
        ->and( headerSuggestions( 'mug r' ) )->toMatchArray( [ 'state' => 'throttled', 'products' => [] ] );
} );

it( 'leaves out products whose type package is uninstalled', function (): void {
    makeProduct( 1000, [ 'name' => 'Mug ghost', 'type' => 'uninstalled-satellite-type' ] );

    expect( array_column( headerSuggestions( 'mug' )['products'], 'name' ) )->not->toContain( 'Mug ghost' );
} );

it( 'prices suggestions for the signed-in customer', function (): void {
    addFilter( 'ap.ecommerce.pricing.priceDisplay', static fn ( Money\Money $price, mixed $subject, ?ArtisanPackUI\Ecommerce\Models\Customer $customer ): Money\Money => null === $customer ? $price : $price->divide( 2 ) );

    expect( headerSuggestions( 'mug cosy' )['products'][0]['price']['amount'] )->toBe( '$15.00' );

    [ $user ] = shopper();
    $this->actingAs( $user );

    expect( headerSuggestions( 'mug cosy' )['products'][0]['price']['amount'] )->toBe( '$7.50' );
} );

it( 'sends names as text, with the match marked in separate parts', function (): void {
    makeProduct( 1500, [ 'name' => 'Big <b>SAUCER</b> & plate' ] );

    expect( headerSuggestions( 'saucer' )['products'][0]['parts'] )->toBe( [
        [ 'text' => 'Big <b>', 'match' => false ],
        [ 'text' => 'SAUCER', 'match' => true ],
        [ 'text' => '</b> & plate', 'match' => false ],
    ] );
} );

it( 'splits text around every word of the term, longest first', function (): void {
    expect( HeaderSearchPresenter::highlight( 'Oxbow stoneware mug', 'mug' ) )->toBe( [
        [ 'text' => 'Oxbow stoneware ', 'match' => false ],
        [ 'text' => 'mug', 'match' => true ],
    ] )
        ->and( HeaderSearchPresenter::highlight( 'Mug cosy, mugs', 'cosy mug' ) )->toBe( [
            [ 'text' => 'Mug', 'match' => true ],
            [ 'text' => ' ', 'match' => false ],
            [ 'text' => 'cosy', 'match' => true ],
            [ 'text' => ', ', 'match' => false ],
            [ 'text' => 'mug', 'match' => true ],
            [ 'text' => 's', 'match' => false ],
        ] )
        ->and( HeaderSearchPresenter::highlight( 'Teapot', 'mug' ) )->toBe( [ [ 'text' => 'Teapot', 'match' => false ] ] )
        ->and( HeaderSearchPresenter::highlight( 'a/b (c)', '/b (' ) )->toBe( [
            [ 'text' => 'a', 'match' => false ],
            [ 'text' => '/b', 'match' => true ],
            [ 'text' => ' ', 'match' => false ],
            [ 'text' => '(', 'match' => true ],
            [ 'text' => 'c)', 'match' => false ],
        ] )
        ->and( HeaderSearchPresenter::highlight( 'Mug', '   ' ) )->toBe( [ [ 'text' => 'Mug', 'match' => false ] ] );
} );

it( 'sends each product\'s category', function (): void {
    $product = makeProduct( 2000, [ 'name' => 'Mug deluxe' ] );
    $product->categories()->attach( $this->cups->id );

    $results = headerSuggestions( 'deluxe' );

    expect( $results['products'][0]['category'] )->toBe( 'Mugs and cups' )
        ->and( $results['total'] )->toBe( 1 );
} );

it( 'keeps the suggestions out of caches and search engines', function (): void {
    $this->getJson( route( 'artisanpack.ecommerce.storefront.search.suggest', [ 'q' => 'mug' ] ) )
        ->assertHeader( 'X-Robots-Tag', 'noindex' )
        ->assertHeader( 'Cache-Control', 'no-store, private' );
} );
