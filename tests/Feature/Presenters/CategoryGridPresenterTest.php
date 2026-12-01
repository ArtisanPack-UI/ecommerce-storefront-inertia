<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Catalog\CategoryTree;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\CategoryGridPresenter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

beforeEach( function (): void {
    $this->kitchen = ProductCategory::factory()->create( [ 'name' => 'Kitchen', 'slug' => 'kitchen', 'position' => 0 ] );
    $this->tea     = ProductCategory::factory()->create( [ 'name' => 'Tea', 'slug' => 'tea', 'parent_id' => $this->kitchen->id ] );
    $this->garden  = ProductCategory::factory()->create( [ 'name' => 'Garden', 'slug' => 'garden', 'position' => 1 ] );

    CategoryTree::flush();

    // The category page is ported later; a stand-in gives tiles their link.
    Route::get( 'shop/category/{path}', static fn (): string => 'category' )->where( 'path', '.*' )->name( 'artisanpack.ecommerce.storefront.category' );
    app( 'router' )->getRoutes()->refreshNameLookups();
} );

/**
 * Each tile's count, by category name.
 *
 * @return array<string, int>
 */
function tileCounts( array $grid ): array
{
    return array_column( $grid['tiles'], 'count', 'name' );
}

/**
 * Queries `$present` runs against the category pivot table.
 */
function pivotQueries( callable $present ): int
{
    app()->forgetScopedInstances();
    DB::flushQueryLog();
    DB::enableQueryLog();

    $present();

    $pivot = ( new ProductCategory() )->products()->getTable();
    $count = count( array_filter( array_column( DB::getQueryLog(), 'query' ), static fn ( string $sql ): bool => str_contains( $sql, $pivot ) ) );
    DB::disableQueryLog();

    return $count;
}

it( 'tiles the top-level categories with their page, image and count', function (): void {
    expect( CategoryGridPresenter::present() )->toBe( [
        'tiles'      => [
            [ 'id' => $this->kitchen->id, 'name' => 'Kitchen', 'url' => url( 'shop/category/kitchen' ), 'image' => null, 'count' => 0 ],
            [ 'id' => $this->garden->id, 'name' => 'Garden', 'url' => url( 'shop/category/garden' ), 'image' => null, 'count' => 0 ],
        ],
        'columns'    => 3,
        'showCounts' => true,
        'showImages' => true,
        'heading'    => null,
    ] );
} );

it( 'tiles a parent\'s sub-categories, by slug or id, and nothing for an unknown parent', function (): void {
    expect( array_column( CategoryGridPresenter::present( 'kitchen' )['tiles'], 'name' ) )->toBe( [ 'Tea' ] )
        ->and( array_column( CategoryGridPresenter::present( (string) $this->kitchen->id )['tiles'], 'name' ) )->toBe( [ 'Tea' ] )
        ->and( CategoryGridPresenter::present( 'nope' )['tiles'] )->toBe( [] );
} );

it( 'counts a product filed in a category and its sub-category once, and only visible products', function (): void {
    $teapot = makeProduct( 2000, [ 'name' => 'Teapot' ] );
    $teapot->categories()->attach( [ $this->kitchen->id, $this->tea->id ] );

    makeProduct( 1000, [ 'name' => 'Spade' ] )->categories()->attach( $this->garden->id );
    Product::factory()->draft()->create( [ 'name' => 'Draft cup' ] )->categories()->attach( $this->kitchen->id );

    expect( tileCounts( CategoryGridPresenter::present() ) )->toBe( [ 'Kitchen' => 1, 'Garden' => 1 ] );
} );

it( 'caches the counts and refreshes them when the catalog changes', function (): void {
    makeProduct( 1000, [ 'name' => 'Kettle' ] )->categories()->attach( $this->kitchen->id );

    $present = static fn (): array => CategoryGridPresenter::present();

    expect( pivotQueries( $present ) )->toBe( 1 )
        ->and( pivotQueries( $present ) )->toBe( 0 );

    makeProduct( 1000, [ 'name' => 'Teapot' ] )->categories()->attach( $this->tea->id );
    $this->garden->update( [ 'name' => 'Garden & patio' ] );

    expect( pivotQueries( $present ) )->toBe( 1 )
        ->and( tileCounts( $present() )['Kitchen'] )->toBe( 2 );
} );

it( 'counts every tile in one query, however many categories there are', function (): void {
    foreach ( range( 1, 10 ) as $i ) {
        $parent = ProductCategory::factory()->create( [ 'name' => 'Room ' . $i, 'slug' => 'room-' . $i ] );
        $child  = ProductCategory::factory()->create( [ 'name' => 'Corner ' . $i, 'slug' => 'corner-' . $i, 'parent_id' => $parent->id ] );

        makeProduct( 1000, [ 'name' => 'Lamp ' . $i ] )->categories()->attach( $child->id );
    }

    CategoryTree::flush();

    expect( pivotQueries( static fn (): array => CategoryGridPresenter::present( null, 24 ) ) )->toBe( 1 );
} );

it( 'skips the counts and images when asked', function (): void {
    expect( pivotQueries( static fn (): array => CategoryGridPresenter::present( null, 6, 3, false, false ) ) )->toBe( 0 )
        ->and( CategoryGridPresenter::present( null, 6, 3, false, false ) )->showCounts->toBeFalse()->showImages->toBeFalse();
} );

it( 'clamps the columns to 1–6 and the limit to 1–24, and trims the heading', function (): void {
    expect( CategoryGridPresenter::present( null, 1, 9, true, true, '  Shop by room ' ) )
        ->columns->toBe( 6 )
        ->heading->toBe( 'Shop by room' )
        ->tiles->toHaveCount( 1 )
        ->and( CategoryGridPresenter::present( null, 6, 0, true, true, '  ' ) )
        ->columns->toBe( 1 )
        ->heading->toBeNull();
} );
