<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Catalog\CategoryTree;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\Ecommerce\Models\ProductTag;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Middleware\HandleStorefrontInertiaRequests;
use Illuminate\Support\Facades\Route;

beforeEach( function (): void {
    $this->category = ProductCategory::factory()->create( [ 'name' => 'Clothing', 'slug' => 'clothing' ] );
    $this->child    = ProductCategory::factory()->create( [ 'name' => 'Shirts', 'slug' => 'shirts', 'parent_id' => $this->category->id ] );
    $this->tag      = ProductTag::factory()->create( [ 'name' => 'Summer', 'slug' => 'summer' ] );
    $this->product  = makeProduct( 2500, [ 'name' => 'Linen shirt', 'slug' => 'linen-shirt' ] );

    $this->product->categories()->attach( $this->child->id );
    CategoryTree::flush();
} );

it( 'registers the Livewire storefront\'s catalog paths and names', function (): void {
    expect( route( 'artisanpack.ecommerce.storefront.catalog', absolute: false ) )->toBe( '/shop' )
        ->and( route( 'artisanpack.ecommerce.storefront.category', [ 'path' => 'clothing/shirts' ], false ) )->toBe( '/shop/category/clothing/shirts' )
        ->and( route( 'artisanpack.ecommerce.storefront.tag', [ 'tag' => 'summer' ], false ) )->toBe( '/shop/tag/summer' )
        ->and( route( 'artisanpack.ecommerce.storefront.search', absolute: false ) )->toBe( '/shop/search' )
        ->and( route( 'artisanpack.ecommerce.storefront.search.suggest', absolute: false ) )->toBe( '/shop/search/suggest' );
} );

it( 'serves the catalog, category, tag and search pages to a guest', function ( string $name, array $parameters, string $component ): void {
    $this->get( route( $name, $parameters ) )
        ->assertOk()
        ->assertInertia( fn ( $page ) => $page->component( $component ) );
} )->with( [
    'catalog'        => [ 'artisanpack.ecommerce.storefront.catalog', [], 'EcommerceStorefront/Catalog/Index' ],
    'category'       => [ 'artisanpack.ecommerce.storefront.category', [ 'path' => 'clothing' ], 'EcommerceStorefront/Catalog/CategoryShow' ],
    'child category' => [ 'artisanpack.ecommerce.storefront.category', [ 'path' => 'clothing/shirts' ], 'EcommerceStorefront/Catalog/CategoryShow' ],
    'tag'            => [ 'artisanpack.ecommerce.storefront.tag', [ 'tag' => 'summer' ], 'EcommerceStorefront/Catalog/TagShow' ],
    'search'         => [ 'artisanpack.ecommerce.storefront.search', [], 'EcommerceStorefront/Search/Index' ],
] );

it( 'serves them to a signed-in customer too', function (): void {
    [ $user ] = shopper();

    $this->actingAs( $user )->get( route( 'artisanpack.ecommerce.storefront.category', [ 'path' => 'clothing' ] ) )->assertOk();
} );

it( 'shows only the category\'s products (with its sub-categories) on a category page', function (): void {
    makeProduct( 2500, [ 'name' => 'Wool hat' ] );

    expect( listedNames( storefrontPage( 'category', [], [ 'path' => 'clothing' ] )['listing'] ) )->toBe( [ 'Linen shirt' ] );
} );

it( 'answers 404 for an unknown category or tag', function ( string $name, array $parameters ): void {
    $this->get( route( $name, $parameters ) )->assertNotFound();
} )->with( [
    'unknown category'      => [ 'artisanpack.ecommerce.storefront.category', [ 'path' => 'nope' ] ],
    'unknown leaf in chain' => [ 'artisanpack.ecommerce.storefront.category', [ 'path' => 'clothing/nope' ] ],
    'unknown tag'           => [ 'artisanpack.ecommerce.storefront.tag', [ 'tag' => 'winter' ] ],
] );

it( 'keeps the canonical path when the query string has its own path', function ( string $query ): void {
    $this->get( '/shop/category/shirts?' . $query )
        ->assertStatus( 301 )
        ->assertRedirect( route( 'artisanpack.ecommerce.storefront.category', [ 'path' => 'clothing/shirts' ] ) );
} )->with( [
    'string' => 'path=hats',
    'array'  => 'path[]=x',
] );

it( 'redirects a wrong category chain to the canonical path of its last slug, keeping the query string', function ( string $path, string $canonical ): void {
    $this->get( route( 'artisanpack.ecommerce.storefront.category', [ 'path' => $path, 'sort' => 'name' ] ) )
        ->assertStatus( 301 )
        ->assertRedirect( route( 'artisanpack.ecommerce.storefront.category', [ 'path' => $canonical, 'sort' => 'name' ] ) );
} )->with( [
    'child without root' => [ 'shirts', 'clothing/shirts' ],
    'unknown parent'     => [ 'nope/shirts', 'clothing/shirts' ],
    'root under a child' => [ 'shirts/clothing', 'clothing' ],
] );

it( 'runs the storefront middleware on the catalog routes', function ( string $name ): void {
    expect( Route::getRoutes()->getByName( $name )->gatherMiddleware() )->toBe( [ 'web', HandleStorefrontInertiaRequests::class ] );
} )->with( [ 'artisanpack.ecommerce.storefront.category', 'artisanpack.ecommerce.storefront.tag', 'artisanpack.ecommerce.storefront.search', 'artisanpack.ecommerce.storefront.search.suggest' ] );

it( 'routes every page through a controller action so routes can be cached', function (): void {
    foreach ( Route::getRoutes()->getRoutes() as $route ) {
        if ( str_starts_with( (string) $route->getName(), 'artisanpack.ecommerce.storefront.' ) ) {
            expect( $route->getActionName() )->not->toBe( 'Closure' );
        }
    }
} );

/**
 * Malformed listing query strings (spec §12): a crawler or a mangled link
 * must get the page, not a server error.
 *
 * @return array<int, string>
 */
function malformedCatalogProbes(): array
{
    return [
        'per_page=abc', 'per_page[]=1', 'sort[]=x', 'sort=nope', 'attr=red', 'attr[size]=m', 'attr[size][x][]=m', 'f=x',
        'min_price=abc', 'price_min=cheap', 'price_min[]=1', 'price_max=99999999999999999999999', 'page=abc', 'page[]=2',
        'rating=x', 'rating[]=4', 'category[]=a', 'tag[]=a', 'in_stock[]=1', 'in_stock=maybe', 'on_sale[]=1',
        'price_currency[]=USD', 'f[x][y][]=1',
    ];
}

/**
 * Every listing page crossed with every probe.
 *
 * @return array<string, array{0: string, 1: array<string, string>, 2: string}>
 */
function malformedCatalogCases(): array
{
    $pages = [
        'catalog'  => [ 'artisanpack.ecommerce.storefront.catalog', [], [] ],
        'category' => [ 'artisanpack.ecommerce.storefront.category', [ 'path' => 'clothing' ], [] ],
        'tag'      => [ 'artisanpack.ecommerce.storefront.tag', [ 'tag' => 'summer' ], [] ],
        'search'   => [ 'artisanpack.ecommerce.storefront.search', [], [ 'q[]=x', 'q[a][b]=x', 'q=x&per_page=abc', 'q=shirt&sort[]=x', 'q=shirt&attr=red', 'q=shirt&rating=x' ] ],
    ];

    $cases = [];

    foreach ( $pages as $page => [ $route, $parameters, $extra ] ) {
        foreach ( [ ...malformedCatalogProbes(), ...$extra ] as $probe ) {
            $cases[ $page . ' ?' . $probe ] = [ $route, $parameters, $probe ];
        }
    }

    return $cases;
}

it( 'answers a malformed query string with the page, not a server error', function ( string $route, array $parameters, string $query ): void {
    $this->get( route( $route, $parameters ) . '?' . $query )->assertOk();
} )->with( malformedCatalogCases() );

it( 'answers malformed header search terms with idle suggestions', function ( string $query ): void {
    $this->getJson( route( 'artisanpack.ecommerce.storefront.search.suggest' ) . '?' . $query )
        ->assertOk()
        ->assertJsonPath( 'state', 'idle' );
} )->with( [ 'q[]=x', 'q[a][b]=x', '', 'q=a' ] );
