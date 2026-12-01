<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Catalog\CatalogQuery;
use ArtisanPackUI\Ecommerce\Catalog\CategoryTree;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductAttribute;
use ArtisanPackUI\Ecommerce\Models\ProductAttributeValue;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\Ecommerce\Models\ProductTag;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\Catalog\CatalogListing;
use Illuminate\Support\Facades\DB;

/**
 * Gives a product an attribute value (with an optional swatch).
 */
function giveCatalogAttribute( Product $product, string $key, string $label, string $value, string $valueLabel, ?string $swatch = null ): void
{
    $attribute = ProductAttribute::query()->firstOrCreate(
        [ 'product_id' => $product->id, 'key' => $key ],
        [ 'label' => $label, 'is_variation' => false ],
    );

    ProductAttributeValue::factory()->create( [ 'product_attribute_id' => $attribute->id, 'value' => $value, 'label' => $valueLabel, 'swatch' => $swatch ] );
}

/**
 * Makes the engine's facets fail.
 */
function failCatalogFacets(): void
{
    app()->bind( CatalogQuery::class, function ( $app ) {
        return new class( $app->make( CategoryTree::class ), $app->make( ArtisanPackUI\Ecommerce\Services\StoreCurrencies::class ), $app->make( ArtisanPackUI\Ecommerce\Registries\CurrencyRateProviderRegistry::class ) ) extends CatalogQuery {
            public function facets(): array
            {
                throw new RuntimeException( 'Facets are down.' );
            }
        };
    } );
}

beforeEach( function (): void {
    CategoryTree::flush();

    $this->shoes  = ProductCategory::factory()->create( [ 'name' => 'Shoes', 'slug' => 'shoes' ] );
    $this->boots  = ProductCategory::factory()->create( [ 'name' => 'Boots', 'slug' => 'boots', 'parent_id' => $this->shoes->id ] );
    $this->hats   = ProductCategory::factory()->create( [ 'name' => 'Hats', 'slug' => 'hats' ] );
    $this->summer = ProductTag::factory()->create( [ 'name' => 'Summer', 'slug' => 'summer' ] );

    $this->runner = makeProduct( 6000, [ 'name' => 'Red runner', 'avg_rating' => 4.5 ] );
    $this->hiker  = makeProduct( 9000, [ 'name' => 'Blue hiker', 'avg_rating' => 3.2 ] );
    $this->sandal = makeProduct( 3000, [ 'name' => 'Red sandal', 'avg_rating' => 0 ], 4000 );
    $this->panama = makeProduct( 5000, [ 'name' => 'Panama hat', 'avg_rating' => 2.0 ] );

    $this->runner->categories()->attach( $this->shoes->id );
    $this->hiker->categories()->attach( $this->boots->id );
    $this->sandal->categories()->attach( $this->shoes->id );
    $this->panama->categories()->attach( $this->hats->id );
    $this->sandal->tags()->attach( $this->summer->id );
    $this->panama->tags()->attach( $this->summer->id );

    giveCatalogAttribute( $this->runner, 'colour', 'Colour', 'red', 'Red', '#ff0000' );
    giveCatalogAttribute( $this->sandal, 'colour', 'Colour', 'red', 'Red', '#ff0000' );
    giveCatalogAttribute( $this->hiker, 'colour', 'Colour', 'blue', 'Blue', '#0000ff' );
    giveCatalogAttribute( $this->runner, 'size', 'Size', '42', '42' );
    giveCatalogAttribute( $this->hiker, 'size', 'Size', '42', '42' );
    giveCatalogAttribute( $this->sandal, 'size', 'Size', '40', '40' );

    setStock( $this->hiker, 0 );
} );

afterEach( function (): void {
    removeAllFilters( 'ap.ecommerceStorefrontInertia.catalog.filters' );
} );

it( 'sends every filter group with facet counts and its query parameter', function (): void {
    $listing = catalogListing();

    expect( array_column( $listing['groups'], 'param', 'key' ) )->toBe( [
        'category'    => 'category',
        'tag'         => 'tag',
        'price'       => 'price_min',
        'attr.colour' => 'attr[colour][]',
        'attr.size'   => 'attr[size][]',
        'in_stock'    => 'in_stock',
        'on_sale'     => 'on_sale',
        'rating'      => 'rating',
    ] )
        ->and( filterGroup( $listing, 'in_stock' )['count'] )->toBe( 3 )
        ->and( filterGroup( $listing, 'on_sale' )['count'] )->toBe( 1 )
        ->and( array_column( filterGroup( $listing, 'attr.colour' )['options'], 'color', 'value' ) )->toMatchArray( [ 'red' => '#ff0000' ] )
        ->and( array_column( filterGroup( $listing, 'tag' )['options'], 'label' ) )->toContain( 'Summer' )
        ->and( filterGroup( $listing, 'price' ) )->toMatchArray( [ 'min' => 3000, 'max' => 9000, 'step' => 100, 'currency' => 'USD', 'from' => null, 'to' => null ] );
} );

it( 'sends attribute swatches only as a hex colour or a safe image URL', function (): void {
    $pattern = makeProduct( 4500, [ 'name' => 'Pattern scarf' ] );
    $sneaky  = makeProduct( 4500, [ 'name' => 'Sneaky scarf' ] );
    $script  = makeProduct( 4500, [ 'name' => 'Script scarf' ] );

    giveCatalogAttribute( $pattern, 'finish', 'Finish', 'tartan', 'Tartan', 'https://cdn.example.test/tartan.png' );
    giveCatalogAttribute( $sneaky, 'finish', 'Finish', 'css', 'CSS', 'red;background-image:url(https://tracker.test/x)' );
    giveCatalogAttribute( $script, 'finish', 'Finish', 'js', 'JS', 'javascript:alert(1)' );

    $options = collect( filterGroup( catalogListing(), 'attr.finish' )['options'] )->keyBy( 'value' );

    expect( $options['tartan'] )->toMatchArray( [ 'color' => null, 'image' => 'https://cdn.example.test/tartan.png' ] )
        ->and( $options['css'] )->toMatchArray( [ 'color' => null, 'image' => null ] )
        ->and( $options['js'] )->toMatchArray( [ 'color' => null, 'image' => null ] )
        ->and( $options['tartan'] )->not->toHaveKey( 'swatch' );
} );

it( 'filters the shopper\'s example: size 42, under $80, in stock', function (): void {
    $listing = catalogListing( [ 'attr' => [ 'size' => [ '42' ] ], 'price_max' => 8000, 'in_stock' => '1' ] );

    expect( listedNames( $listing ) )->toBe( [ 'Red runner' ] )
        ->and( $listing['total'] )->toBe( 1 )
        ->and( $listing['filtered'] )->toBeTrue();
} );

it( 'filters by a category with its sub-categories', function (): void {
    $names = listedNames( catalogListing( [ 'category' => 'shoes' ] ) );

    expect( $names )->toContain( 'Red runner' )->toContain( 'Blue hiker' )->not->toContain( 'Panama hat' );
} );

it( 'filters by tag, sale, minimum rating and price', function ( array $query, array $expected ): void {
    $names = listedNames( catalogListing( $query ) );

    sort( $names );

    expect( $names )->toBe( $expected );
} )->with( [
    'tag'      => [ [ 'tag' => 'summer' ], [ 'Panama hat', 'Red sandal' ] ],
    'on sale'  => [ [ 'on_sale' => '1' ], [ 'Red sandal' ] ],
    'rating 4' => [ [ 'rating' => 4 ], [ 'Red runner' ] ],
    'price'    => [ [ 'price_min' => 5500 ], [ 'Blue hiker', 'Red runner' ] ],
] );

it( 'counts a group\'s options without its own selection, so other values stay selectable', function (): void {
    $listing = catalogListing( [ 'attr' => [ 'colour' => [ 'red' ] ] ] );
    $colours = array_column( filterGroup( $listing, 'attr.colour' )['options'], null, 'value' );

    expect( listedNames( $listing ) )->not->toContain( 'Blue hiker' )
        ->and( $colours['blue'] )->toMatchArray( [ 'count' => 1, 'disabled' => false, 'selected' => false ] )
        ->and( $colours['red'] )->toMatchArray( [ 'selected' => true ] );
} );

it( 'disables, but still sends, options the other filters rule out', function (): void {
    $listing = catalogListing( [ 'category' => 'hats' ] );
    $colours = array_column( filterGroup( $listing, 'attr.colour' )['options'], null, 'value' );

    expect( $colours['red']['disabled'] )->toBeTrue()
        ->and( array_column( filterGroup( $listing, 'category' )['options'], 'label' ) )->toContain( 'Boots' );
} );

it( 'keeps a selected option enabled even when it matches nothing', function (): void {
    $listing = catalogListing( [ 'category' => 'hats', 'attr' => [ 'colour' => [ 'red' ] ] ] );
    $colours = array_column( filterGroup( $listing, 'attr.colour' )['options'], null, 'value' );

    expect( $listing['products'] )->toBe( [] )
        ->and( $listing['filtered'] )->toBeTrue()
        ->and( $colours['red']['disabled'] )->toBeFalse();
} );

it( 'sends active filters with remove links, and a clear link', function (): void {
    $listing = catalogListing( [ 'sort' => 'name', 'attr' => [ 'colour' => [ 'red' ] ], 'on_sale' => '1', 'price_max' => 8000 ] );
    $active  = array_column( $listing['activeFilters'], null, 'label' );
    $base    = route( 'artisanpack.ecommerce.storefront.catalog' );

    expect( array_keys( $active ) )->toBe( [ 'Up to $80.00', 'Colour: Red', 'On sale' ] )
        ->and( $active['Colour: Red'] )->toMatchArray( [ 'group' => 'attr.colour', 'value' => 'red' ] )
        ->and( $active['Colour: Red']['removeUrl'] )->toBe( $base . '?' . http_build_query( [ 'sort' => 'name', 'price_max' => 8000, 'price_currency' => 'USD', 'on_sale' => '1' ] ) )
        ->and( $active['Up to $80.00']['removeUrl'] )->toBe( $base . '?' . http_build_query( [ 'sort' => 'name', 'attr' => [ 'colour' => [ 'red' ] ], 'on_sale' => '1' ] ) )
        ->and( $listing['urls']['clear'] )->toBe( $base . '?sort=name' );
} );

it( 'restores every filter from the query string', function (): void {
    $listing = catalogListing( [ 'category' => 'shoes', 'attr' => [ 'colour' => [ 'red' ] ], 'price_max' => 8000, 'in_stock' => 1, 'rating' => 4 ] );

    expect( $listing['state'] )->toBe( [
        'category'       => 'shoes',
        'price_max'      => 8000,
        'price_currency' => 'USD',
        'attr'           => [ 'colour' => [ 'red' ] ],
        'in_stock'       => '1',
        'rating'         => 4,
    ] )
        ->and( listedNames( $listing ) )->toBe( [ 'Red runner' ] );
} );

it( 'drops filter values that can\'t apply', function ( array $query, array $state ): void {
    expect( catalogListing( $query )['state'] )->toBe( $state );
} )->with( [
    'unknown category' => [ [ 'category' => 'nope' ], [] ],
    'unknown tag'      => [ [ 'tag' => 'winter' ], [] ],
    'negative price'   => [ [ 'price_min' => -50 ], [] ],
    'rating too high'  => [ [ 'rating' => 9 ], [] ],
    'malformed key'    => [ [ 'attr' => [ 'bad key!' => [ 'x' ], 'colour' => [ '', 'red', 'red' ] ] ], [ 'attr' => [ 'colour' => [ 'red' ] ] ] ],
    'unknown extra'    => [ [ 'f' => [ 'nope' => [ 'x' ] ] ], [] ],
] );

it( 'swaps a reversed price range', function (): void {
    expect( catalogListing( [ 'price_min' => 7000, 'price_max' => 4000 ] )['state'] )
        ->toMatchArray( [ 'price_min' => 4000, 'price_max' => 7000 ] );
} );

it( 'snaps price bounds to the slider step and clamps them to the scope\'s range', function (): void {
    expect( catalogListing( [ 'price_min' => 4050, 'price_max' => 6020 ] )['state'] )
        ->toBe( [ 'price_min' => 4000, 'price_max' => 6100, 'price_currency' => 'USD' ] );

    $outOfRange = catalogListing( [ 'price_min' => 999999999 ] );

    expect( $outOfRange['state'] )->toBe( [] )
        ->and( $outOfRange['total'] )->toBe( 4 )
        ->and( $outOfRange['activeFilters'] )->toBe( [] )
        ->and( catalogListing( [ 'price_min' => 100, 'price_max' => 999999999 ] )['state'] )->toBe( [] )
        ->and( catalogListing( [ 'price_max' => 100 ] )['state'] )->toBe( [] );
} );

it( 'drops price bounds that were set in another currency', function (): void {
    expect( catalogListing( [ 'price_min' => 5000, 'price_currency' => 'EUR' ] )['state'] )->toBe( [] )
        ->and( catalogListing( [ 'price_min' => 5000, 'price_currency' => 'usd' ] )['state'] )->toBe( [ 'price_min' => 5000, 'price_currency' => 'USD' ] );
} );

it( 'caps the number of attribute filter keys', function (): void {
    $attributes = [];

    foreach ( range( 1, 60 ) as $i ) {
        $attributes[ 'k' . $i ] = [ 'x' ];
    }

    expect( catalogListing( [ 'attr' => [ 'colour' => [ 'red' ] ] + $attributes ] )['state']['attr'] )->toBe( [ 'colour' => [ 'red' ] ] );
} );

it( 'filters by an all-digit category or tag slug, not by an id', function (): void {
    $year  = ProductCategory::factory()->create( [ 'name' => '2024', 'slug' => (string) ( $this->hats->id ) ] );
    $tag   = ProductTag::factory()->create( [ 'name' => 'Year', 'slug' => (string) $this->summer->id . '0' ] );
    $promo = makeProduct( 7000, [ 'name' => 'Year shoe' ] );
    $promo->categories()->attach( $year->id );
    $promo->tags()->attach( $tag->id );
    CategoryTree::flush();

    expect( listedNames( catalogListing( [ 'category' => (string) $this->hats->id ] ) ) )->toBe( [ 'Year shoe' ] )
        ->and( listedNames( catalogListing( [ 'tag' => $tag->slug ] ) ) )->toBe( [ 'Year shoe' ] );
} );

it( 'starts again from page one: no page in the filter, sort or clear links', function (): void {
    foreach ( range( 1, 14 ) as $i ) {
        makeProduct( 1000 + $i );
    }

    $listing = catalogListing( [ 'per_page' => 12, 'page' => 2, 'on_sale' => '1' ] );

    expect( $listing['state'] )->not->toHaveKey( 'page' )
        ->and( $listing['urls']['clear'] )->not->toMatch( '/[?&]page=/' )
        ->and( $listing['activeFilters'][0]['removeUrl'] )->not->toMatch( '/[?&]page=/' );
} );

it( 'offers only sub-categories of the scope on a category listing', function (): void {
    $scope = [ 'category' => $this->shoes->id ];

    expect( array_column( filterGroup( ( new CatalogListing( $scope ) )->props(), 'category' )['options'], 'value' ) )->toBe( [ 'boots' ] );

    $hats  = ( new CatalogListing( $scope, [ 'category' => 'hats' ] ) )->props();
    $boots = ( new CatalogListing( $scope, [ 'category' => 'boots' ] ) )->props();

    expect( $hats['state'] )->toBe( [] )
        ->and( listedNames( $boots ) )->toBe( [ 'Blue hiker' ] );
} );

it( 'leaves the tag filter off a tag listing', function (): void {
    $listing = ( new CatalogListing( [ 'tag' => 'summer' ], [ 'tag' => 'summer' ] ) )->props();

    expect( filterGroup( $listing, 'tag' ) )->toBeNull()
        ->and( $listing['state'] )->toBe( [] );
} );

it( 'offers only the configured attributes', function (): void {
    config()->set( 'artisanpack.ecommerce-storefront-inertia.catalog.filter_attributes', [ 'size' ] );

    $listing = catalogListing( [ 'attr' => [ 'colour' => [ 'red' ] ] ] );

    expect( filterGroup( $listing, 'attr.size' ) )->not->toBeNull()
        ->and( filterGroup( $listing, 'attr.colour' ) )->toBeNull()
        ->and( $listing['state'] )->toBe( [] );
} );

it( 'lets a satellite remove a group or add its own', function (): void {
    addFilter( 'ap.ecommerceStorefrontInertia.catalog.filters', static function ( array $filters ): array {
        unset( $filters['rating'] );

        $filters['hats-only'] = [
            'type'  => 'toggle',
            'label' => 'Only hats',
            'apply' => static fn ( CatalogQuery $query ) => $query->inCategory( 'hats' ),
        ];

        $filters['broken'] = [ 'type' => 'toggle', 'label' => 'No apply' ];

        return $filters;
    } );

    $listing = catalogListing( [ 'f' => [ 'hats-only' => '1' ], 'rating' => 4 ] );

    expect( filterGroup( $listing, 'rating' ) )->toBeNull()
        ->and( filterGroup( $listing, 'broken' ) )->toBeNull()
        ->and( filterGroup( $listing, 'hats-only' ) )->toMatchArray( [ 'type' => 'custom-toggle', 'param' => 'f[hats-only]', 'selected' => true ] )
        // The rating stays in the query string, but with its group gone it doesn't apply.
        ->and( $listing['state'] )->toBe( [ 'rating' => 4, 'f' => [ 'hats-only' => '1' ] ] )
        ->and( listedNames( $listing ) )->toBe( [ 'Panama hat' ] )
        ->and( array_column( $listing['activeFilters'], 'label' ) )->toBe( [ 'Only hats' ] );
} );

it( 'sends no filters when the listing is not filterable', function (): void {
    $listing = ( new CatalogListing( [ 'filterable' => false ], [ 'on_sale' => '1' ] ) )->props();

    expect( $listing['groups'] )->toBe( [] )
        ->and( $listing['activeFilters'] )->toBe( [] )
        ->and( $listing['filtered'] )->toBeFalse()
        ->and( $listing['total'] )->toBe( 4 );
} );

it( 'lists without filters when the engine\'s facets fail', function (): void {
    failCatalogFacets();

    $listing = catalogListing();

    expect( $listing['groups'] )->toBe( [] )
        ->and( listedNames( $listing ) )->toContain( 'Red runner' );
} );

it( 'still sends a clear link when the filter panel can\'t be built', function (): void {
    failCatalogFacets();

    $listing = catalogListing( [ 'attr' => [ 'colour' => [ 'purple' ] ] ] );

    expect( $listing['products'] )->toBe( [] )
        ->and( $listing['filtered'] )->toBeTrue()
        ->and( $listing['urls']['clear'] )->toBe( route( 'artisanpack.ecommerce.storefront.catalog' ) );
} );

it( 'keeps the number of filter queries independent of the catalog size', function (): void {
    $queries = static function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();

        catalogListing( [ 'per_page' => 12, 'attr' => [ 'colour' => [ 'red' ] ] ] );

        $count = count( DB::getQueryLog() );
        DB::disableQueryLog();

        return $count;
    };

    foreach ( range( 1, 12 ) as $i ) {
        giveCatalogAttribute( makeProduct( 1000 + $i ), 'colour', 'Colour', 'red', 'Red', '#ff0000' );
    }

    $few = $queries();

    foreach ( range( 1, 12 ) as $i ) {
        giveCatalogAttribute( makeProduct( 2000 + $i ), 'colour', 'Colour', 'red', 'Red', '#ff0000' );
    }

    expect( $queries() )->toBeLessThanOrEqual( $few + 2 );
} );

it( 'drops attribute values the scope\'s products don\'t have', function (): void {
    expect( catalogListing( [ 'attr' => [ 'size' => [ 'nope' ], 'colour' => [ 'red', 'mauve' ], 'made-up' => [ 'x' ] ] ] )['state'] )
        ->toBe( [ 'attr' => [ 'colour' => [ 'red' ] ] ] );
} );

it( 'counts each category option with its sub-categories', function (): void {
    $group = filterGroup( catalogListing(), 'category' );

    expect( array_column( $group['options'], 'count', 'value' ) )->toEqual( [ 'shoes' => 3, 'boots' => 1, 'hats' => 1 ] );
} );
