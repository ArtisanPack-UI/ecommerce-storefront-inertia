<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Contracts\CurrencyResolver;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\Ecommerce\Models\ProductImage;
use ArtisanPackUI\Ecommerce\Models\ProductPrice;
use ArtisanPackUI\Ecommerce\Models\ProductTag;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\Catalog\CatalogListing;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\Catalog\ProductGridPresenter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

afterEach( function (): void {
    removeAllFilters( 'ap.ecommerceStorefrontInertia.catalog.sorts' );
    Model::preventLazyLoading( false );
} );

it( 'renders the catalog page with its header and listing', function (): void {
    config()->set( 'artisanpack.ecommerce-storefront-inertia.catalog.description', 'Everything we make.' );

    $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page
            ->component( 'EcommerceStorefront/Catalog/Index' )
            ->where( 'header.title', 'All products' )
            ->where( 'header.description', 'Everything we make.' )
            ->where( 'header.breadcrumbs', [
                [ 'label' => 'Shop', 'url' => route( 'artisanpack.ecommerce.storefront.catalog' ) ],
                [ 'label' => 'All products', 'url' => null ],
            ] )
            ->has( 'listing.products' )
            ->has( 'listing.pagination' ) );
} );

it( 'lists storefront-visible products only', function (): void {
    makeProduct( 1000, [ 'name' => 'Visible lamp' ] );
    Product::factory()->draft()->create( [ 'name' => 'Draft lamp' ] );
    Product::factory()->create( [ 'name' => 'Future lamp', 'published_at' => now()->addWeek() ] );

    $listing = catalogListing();

    expect( listedNames( $listing ) )->toBe( [ 'Visible lamp' ] )
        ->and( $listing['total'] )->toBe( 1 );
} );

it( 'sorts newest first by default and keeps the default out of the URLs', function (): void {
    $this->travel( -2 )->days();
    makeProduct( 1000, [ 'name' => 'Old kettle' ] );
    $this->travelBack();
    makeProduct( 1000, [ 'name' => 'New kettle' ] );

    $listing = catalogListing();

    expect( $listing['sort'] )->toBe( 'newest' )
        ->and( $listing['perPage'] )->toBe( 24 )
        ->and( $listing['state'] )->toBe( [] )
        ->and( $listing['urls']['clear'] )->toBe( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->and( listedNames( $listing ) )->toBe( [ 'New kettle', 'Old kettle' ] );
} );

it( 'sorts by each offered option', function ( string $sort, array $expected ): void {
    makeProduct( 3000, [ 'name' => 'Bravo', 'avg_rating' => 3.0 ] );
    makeProduct( 1000, [ 'name' => 'Charlie', 'avg_rating' => 5.0 ] );
    makeProduct( 2000, [ 'name' => 'Alpha', 'avg_rating' => 4.0 ] );

    expect( listedNames( catalogListing( [ 'sort' => $sort ] ) ) )->toBe( $expected );
} )->with( [
    'price low to high' => [ 'price', [ 'Charlie', 'Alpha', 'Bravo' ] ],
    'price high to low' => [ '-price', [ 'Bravo', 'Alpha', 'Charlie' ] ],
    'top rated'         => [ 'rating', [ 'Charlie', 'Alpha', 'Bravo' ] ],
    'name'              => [ 'name', [ 'Alpha', 'Bravo', 'Charlie' ] ],
] );

it( 'sorts and prices in the shopper\'s currency', function (): void {
    config()->set( 'artisanpack.ecommerce.currency.enabled', [ 'USD', 'EUR' ] );

    $cheapInUsd = makeProduct( 1000, [ 'name' => 'Cheap in dollars' ] );
    $cheapInEur = makeProduct( 2000, [ 'name' => 'Cheap in euros' ] );
    ProductPrice::factory()->forPriceable( $cheapInUsd )->create( [ 'currency' => 'EUR', 'price_amount' => 3000 ] );
    ProductPrice::factory()->forPriceable( $cheapInEur )->create( [ 'currency' => 'EUR', 'price_amount' => 500 ] );

    $this->app->instance( CurrencyResolver::class, new class implements CurrencyResolver {
        public function resolve( Request $request ): string
        {
            return 'EUR';
        }
    } );

    $listing = catalogListing( [ 'sort' => 'price' ] );

    expect( listedNames( $listing ) )->toBe( [ 'Cheap in euros', 'Cheap in dollars' ] )
        ->and( $listing['currency'] )->toBe( 'EUR' )
        ->and( array_column( array_column( $listing['products'], 'price' ), 'amount' ) )->toBe( [ '€5.00', '€30.00' ] );
} );

it( 'restores sort, page size, and page from the query string', function (): void {
    foreach ( range( 1, 15 ) as $i ) {
        makeProduct( 1000 + $i, [ 'name' => sprintf( 'Item %02d', $i ) ] );
    }

    $listing = catalogListing( [ 'sort' => 'name', 'per_page' => 12, 'page' => 2 ] );

    expect( $listing['sort'] )->toBe( 'name' )
        ->and( $listing['perPage'] )->toBe( 12 )
        ->and( listedNames( $listing ) )->toBe( [ 'Item 13', 'Item 14', 'Item 15' ] )
        ->and( $listing['pagination'] )->toMatchArray( [ 'currentPage' => 2, 'lastPage' => 2, 'perPage' => 12, 'total' => 15, 'from' => 13, 'to' => 15, 'nextUrl' => null ] )
        ->and( $listing['pagination']['prevUrl'] )->toContain( 'sort=name' )->toContain( 'per_page=12' )->toContain( 'page=1' );
} );

it( 'falls back to the defaults for an unknown sort or page size', function (): void {
    $listing = catalogListing( [ 'sort' => 'cheapest', 'per_page' => 1000 ] );

    expect( $listing['sort'] )->toBe( 'newest' )
        ->and( $listing['perPage'] )->toBe( 24 );
} );

it( 'refuses the search-only relevance sort on the catalog', function (): void {
    expect( catalogListing( [ 'sort' => 'relevance', 'per_page' => 7 ] ) )
        ->toMatchArray( [ 'sort' => 'newest', 'perPage' => 24 ] );
} );

it( 'normalises malformed query-string values instead of failing', function (): void {
    $listing = catalogListing( [
        'sort'      => [ 'x' ],
        'per_page'  => 'abc',
        'category'  => [ 'a' ],
        'tag'       => [ 'a' ],
        'price_min' => 'cheap',
        'price_max' => [ '1' ],
        'attr'      => 'red',
        'in_stock'  => [ '1' ],
        'on_sale'   => 'true',
        'rating'    => 'x',
        'f'         => 'x',
        'page'      => [ '2' ],
    ] );

    expect( $listing['sort'] )->toBe( 'newest' )
        ->and( $listing['perPage'] )->toBe( 24 )
        ->and( $listing['state'] )->toBe( [ 'on_sale' => '1' ] )
        ->and( $listing['pagination']['currentPage'] )->toBe( 1 );
} );

it( 'reads numeric query-string values given as strings', function (): void {
    makeProduct( 400 );
    makeProduct( 900 );

    expect( catalogListing( [ 'per_page' => '12', 'price_min' => '500', 'rating' => '3', 'in_stock' => '1' ] ) )
        ->toMatchArray( [ 'perPage' => 12 ] )
        ->and( catalogListing( [ 'per_page' => '12', 'rating' => '3', 'in_stock' => '1' ] )['state'] )
        ->toBe( [ 'per_page' => 12, 'in_stock' => '1', 'rating' => 3 ] );
} );

it( 'offers the configured page sizes', function (): void {
    config()->set( 'artisanpack.ecommerce-storefront-inertia.catalog.per_page_values', [ 48, 16, 'x', -1 ] );
    config()->set( 'artisanpack.ecommerce-storefront-inertia.catalog.per_page', 16 );
    makeProduct();

    expect( catalogListing() )->toMatchArray( [ 'perPage' => 16, 'perPageValues' => [ 16, 48 ] ] )
        ->and( catalogListing( [ 'per_page' => 48 ] )['perPage'] )->toBe( 48 )
        ->and( catalogListing( [ 'per_page' => 24 ] )['perPage'] )->toBe( 16 );
} );

it( 'uses the configured default sort', function (): void {
    config()->set( 'artisanpack.ecommerce-storefront-inertia.catalog.default_sort', 'name' );

    expect( catalogListing()['sort'] )->toBe( 'name' );
} );

it( 'lets a satellite change the sort options, keeping only engine sorts', function (): void {
    addFilter( 'ap.ecommerceStorefrontInertia.catalog.sorts', static function ( array $sorts ): array {
        unset( $sorts['popularity'] );

        return [ ...$sorts, 'position' => 'Featured order', 'relevance' => 'Best match', 'cheapest-first' => 'Nope' ];
    } );

    makeProduct();

    $labels = array_column( catalogListing()['sorts'], 'label' );

    expect( $labels )->toContain( 'Featured order' )
        ->not->toContain( 'Most popular' )
        ->not->toContain( 'Best match' )
        ->not->toContain( 'Nope' )
        ->and( catalogListing( [ 'sort' => 'position' ] )['sort'] )->toBe( 'position' )
        ->and( catalogListing( [ 'sort' => 'popularity' ] )['sort'] )->toBe( 'newest' );
} );

it( 'lists nothing in an empty store', function (): void {
    expect( catalogListing() )->toMatchArray( [ 'products' => [], 'total' => 0, 'filtered' => false ] );
} );

it( 'narrows the listing by category, tag, featured flag, or hand-picked ids', function ( Closure $scope, array $expected ): void {
    $parent = ProductCategory::factory()->create( [ 'slug' => 'kitchen' ] );
    $child  = ProductCategory::factory()->create( [ 'slug' => 'mugs', 'parent_id' => $parent->id ] );
    $tag    = ProductTag::factory()->create( [ 'slug' => 'gift' ] );
    $mug    = makeProduct( 1000, [ 'name' => 'Mug', 'is_featured' => true ] );
    $pan    = makeProduct( 1000, [ 'name' => 'Pan' ] );
    $scarf  = makeProduct( 1000, [ 'name' => 'Scarf' ] );

    $mug->categories()->attach( $child->id );
    $pan->categories()->attach( $parent->id );
    $scarf->tags()->attach( $tag->id );

    $names = listedNames( ( new CatalogListing( $scope( compact( 'parent', 'child', 'tag', 'mug', 'pan', 'scarf' ) ) ) )->props() );

    sort( $names );

    expect( $names )->toBe( $expected );
} )->with( [
    'category with sub-categories' => [ fn ( array $m ): array => [ 'category' => $m['parent']->id ], [ 'Mug', 'Pan' ] ],
    'category by slug'             => [ fn ( array $m ): array => [ 'category' => 'mugs' ], [ 'Mug' ] ],
    'tag'                          => [ fn ( array $m ): array => [ 'tag' => 'gift' ], [ 'Scarf' ] ],
    'featured'                     => [ fn ( array $m ): array => [ 'featured' => true ], [ 'Mug' ] ],
    'hand-picked ids'              => [ fn ( array $m ): array => [ 'ids' => [ $m['pan']->id, $m['scarf']->id, 0, -4 ] ], [ 'Pan', 'Scarf' ] ],
    'unknown category'             => [ fn ( array $m ): array => [ 'category' => 'nope' ], [] ],
] );

it( 'gives the cards a level-3 heading under a listing heading', function (): void {
    makeProduct();

    $listing = ( new CatalogListing( [ 'heading' => 'Best sellers' ] ) )->props();

    expect( $listing['heading'] )->toBe( 'Best sellers' )
        ->and( $listing['products'][0]['headingLevel'] )->toBe( 3 )
        ->and( catalogListing()['products'][0]['headingLevel'] )->toBe( 2 );
} );

it( 'offers quick add on the card only for a quick-addable product', function (): void {
    makeProduct( 1000, [ 'name' => 'Simple mug' ] );
    makeVariableProduct( [ 'red/m' => [ 'price' => 1500 ] ], [ 'name' => 'Variable shirt' ] );

    $ctas = array_column( catalogListing( [ 'sort' => 'name' ] )['products'], 'cta', 'name' );

    expect( $ctas['Simple mug'] )->toBe( 'add' )
        ->and( $ctas['Variable shirt'] )->not->toBe( 'add' );
} );

it( 'points quick add at the cart.add route', function (): void {
    expect( catalogListing()['addToCartUrl'] )->toBe( route( 'artisanpack.ecommerce.storefront.cart.add' ) );
} );

it( 'leaves quick add out when the cart.add route is not registered', function (): void {
    $routes = app( 'router' )->getRoutes();
    $kept   = new Illuminate\Routing\RouteCollection();

    foreach ( $routes->getRoutes() as $route ) {
        if ( 'artisanpack.ecommerce.storefront.cart.add' !== $route->getName() ) {
            $kept->add( $route );
        }
    }

    app( 'router' )->setRoutes( $kept );

    expect( catalogListing()['addToCartUrl'] )->toBeNull();
} );

it( 'eager-loads what the cards need, so listing more products adds no image queries', function (): void {
    Model::preventLazyLoading();

    $imageQueries = function ( int $products ): int {
        Product::query()->delete();

        foreach ( range( 1, $products ) as $i ) {
            $product = makeProduct( 1000 + $i );
            ProductImage::factory()->create( [ 'product_id' => $product->id, 'media_id' => null, 'image_url' => 'https://cdn.example.test/' . $i . '.jpg' ] );
        }

        $queries = [];
        DB::listen( static function ( $query ) use ( &$queries ): void {
            $queries[] = $query->sql;
        } );

        expect( array_column( array_column( catalogListing()['products'], 'image' ), 'url' ) )->toContain( 'https://cdn.example.test/' . $products . '.jpg' );

        return count( array_filter( $queries, static fn ( string $sql ): bool => str_contains( $sql, 'ecommerce_product_images' ) ) );
    };

    $few  = $imageQueries( 2 );
    $many = $imageQueries( 8 );

    expect( $few )->toBe( 1 )
        ->and( $many )->toBe( $few );
} );

it( 'leaves products whose type package is uninstalled out of listings', function (): void {
    makeProduct( 1000, [ 'name' => 'Kept kettle' ] );
    makeProduct( 1000, [ 'name' => 'Ghost kettle', 'type' => 'uninstalled-satellite-type' ] );

    $listing = catalogListing();

    expect( listedNames( $listing ) )->toBe( [ 'Kept kettle' ] )
        ->and( $listing['total'] )->toBe( 1 )
        ->and( array_column( ProductGridPresenter::present()['products'], 'name' ) )->toBe( [ 'Kept kettle' ] );
} );

it( 'moves a page past the end to the last page', function (): void {
    foreach ( range( 1, 14 ) as $i ) {
        makeProduct( 1000 + $i, [ 'name' => 'Pot ' . $i ] );
    }

    $listing = catalogListing( [ 'per_page' => 12, 'page' => 999 ] );

    expect( $listing['pagination']['currentPage'] )->toBe( 2 )
        ->and( $listing['products'] )->toHaveCount( 2 );
} );
