<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Catalog\CategoryTree;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\Ecommerce\Models\ProductTag;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\Catalog\ProductGridPresenter;

/**
 * The names a grid shows, in order.
 *
 * @param  array<string, mixed>  $options  The grid options.
 *
 * @return array<int, string>
 */
function gridNames( array $options = [] ): array
{
    return array_column( ProductGridPresenter::present( $options )['products'], 'name' );
}

beforeEach( function (): void {
    $this->kitchen = ProductCategory::factory()->create( [ 'name' => 'Kitchen', 'slug' => 'kitchen' ] );
    $this->summer  = ProductTag::factory()->create( [ 'name' => 'Summer', 'slug' => 'summer' ] );

    $this->travel( -3 )->days();
    $this->kettle = makeProduct( 3000, [ 'name' => 'Kettle', 'is_featured' => true ] );
    $this->travelBack();
    $this->travel( -2 )->days();
    $this->hat = makeProduct( 2000, [ 'name' => 'Hat' ], 2500 );
    $this->travelBack();
    $this->mug = makeProduct( 1000, [ 'name' => 'Mug' ] );

    $this->kettle->categories()->attach( $this->kitchen->id );
    $this->mug->categories()->attach( $this->kitchen->id );
    $this->hat->tags()->attach( $this->summer->id );

    CategoryTree::flush();
} );

it( 'lists the newest products by default', function (): void {
    expect( gridNames() )->toBe( [ 'Mug', 'Hat', 'Kettle' ] );
} );

it( 'lists each source', function ( array $options, array $expected ): void {
    expect( gridNames( $options ) )->toBe( $expected );
} )->with( [
    'featured'          => [ [ 'source' => 'featured' ], [ 'Kettle' ] ],
    'on sale'           => [ [ 'source' => 'on_sale' ], [ 'Hat' ] ],
    'category by slug'  => [ [ 'source' => 'category', 'category' => 'kitchen', 'sort' => 'name' ], [ 'Kettle', 'Mug' ] ],
    'tag'               => [ [ 'source' => 'tag', 'tag' => 'summer' ], [ 'Hat' ] ],
    'sorted by price'   => [ [ 'source' => 'category', 'category' => 'kitchen', 'sort' => '-price' ], [ 'Kettle', 'Mug' ] ],
    'unknown category'  => [ [ 'source' => 'category', 'category' => 'nope' ], [] ],
    'no category given' => [ [ 'source' => 'category' ], [] ],
    'no picks'          => [ [ 'source' => 'hand_picked' ], [] ],
] );

it( 'keeps hand-picked products in the order they were picked', function (): void {
    expect( gridNames( [ 'source' => 'hand_picked', 'ids' => [ $this->kettle->id, $this->mug->id, 'x', -1 ] ] ) )->toBe( [ 'Kettle', 'Mug' ] );
} );

it( 'clamps the limit and columns and falls back for an unknown source or sort', function (): void {
    $grid = ProductGridPresenter::present( [ 'source' => 'bogus', 'sort' => 'cheapest', 'limit' => 1, 'columns' => 99 ] );

    expect( array_column( $grid['products'], 'name' ) )->toBe( [ 'Mug' ] )
        ->and( $grid['columns'] )->toBeLessThanOrEqual( 6 )
        ->and( count( gridNames( [ 'limit' => 500 ] ) ) )->toBe( 3 );
} );

it( 'passes the display options and heading through, and turns quick add off with showAddToCart', function (): void {
    $grid = ProductGridPresenter::present( [ 'heading' => ' Best sellers ', 'showPrice' => false, 'showRating' => false, 'showAddToCart' => false ] );

    expect( $grid )->toMatchArray( [ 'heading' => 'Best sellers', 'showPrice' => false, 'showRating' => false, 'showAddToCart' => false, 'currency' => 'USD', 'addToCartUrl' => null ] )
        ->and( array_unique( array_column( $grid['products'], 'cta' ) ) )->toBe( [ null ] )
        ->and( $grid['products'][0]['headingLevel'] )->toBe( 3 );
} );

it( 'points the grid\'s quick add at the cart.add route', function (): void {
    expect( ProductGridPresenter::present( [] )['addToCartUrl'] )->toBe( route( 'artisanpack.ecommerce.storefront.cart.add' ) );
} );
