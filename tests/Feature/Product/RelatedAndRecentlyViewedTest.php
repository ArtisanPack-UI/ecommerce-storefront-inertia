<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Catalog\RelatedProducts;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\Ecommerce\Models\ProductRelation;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\RelatedProductsPresenter;

afterEach( function (): void {
    removeAllFilters( 'ap.ecommerceStorefrontInertia.recentlyViewed.productIds' );
    removeAllFilters( 'ap.ecommerceStorefrontInertia.product.sections' );
} );

function relate( Product $product, string $type, array $related ): void
{
    foreach ( $related as $position => $other ) {
        ProductRelation::query()->create( [ 'product_id' => $product->id, 'related_product_id' => $other->id, 'type' => $type, 'position' => $position ] );
    }
}

function deferredRelated( Product $product ): array
{
    return test()->withHeaders( [
        'X-Inertia'                   => 'true',
        'X-Inertia-Version'           => '',
        'X-Inertia-Partial-Component' => 'EcommerceStorefront/Product/Show',
        'X-Inertia-Partial-Data'      => 'relatedProducts',
    ] )->get( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => $product->slug ] ) )
        ->assertOk()
        ->json( 'props.relatedProducts' );
}

function recentlyViewedIds( array $ids, ?array &$asked = null ): void
{
    addFilter( 'ap.ecommerceStorefrontInertia.recentlyViewed.productIds', static function ( array $current, int $limit, $customer, ?Product $exclude ) use ( $ids, &$asked ): array {
        $asked = [ 'limit' => $limit, 'exclude' => $exclude?->id ];

        return $ids;
    }, 10, 4 );
}

describe( 'related products', function (): void {
    it( 'defers the suggestions, upsells before related products', function (): void {
        $product = makeProduct();

        $response = $this->withHeaders( [ 'X-Inertia' => 'true', 'X-Inertia-Version' => '' ] )
            ->get( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => $product->slug ] ) );

        expect( $response->json( 'props' ) )->not->toHaveKey( 'relatedProducts' )
            ->and( $response->json( 'deferredProps.related' ) )->toBe( [ 'relatedProducts' ] );
    } );

    it( 'shows a product\'s upsells as quick-addable cards, in order, without hidden products', function (): void {
        $phone = makeProduct( 50000, [ 'name' => 'Phone' ] );
        $pro   = makeProduct( 90000, [ 'name' => 'Phone Pro' ] );
        $max   = makeProduct( 99000, [ 'name' => 'Phone Max' ] );
        $draft = Product::factory()->draft()->create( [ 'name' => 'Hidden prototype' ] );

        relate( $phone, ProductRelation::UPSELL, [ $max, $draft, $pro ] );

        $upsells = deferredRelated( $phone )['upsells'];

        expect( $upsells['title'] )->toBe( 'You may also like' )
            ->and( $upsells['type'] )->toBe( 'upsell' )
            ->and( array_column( $upsells['products'], 'name' ) )->toBe( [ 'Phone Max', 'Phone Pro' ] )
            ->and( $upsells['products'][0]['cta'] )->toBe( 'add' );
    } );

    it( 'fills related products from shared categories', function (): void {
        $category = ProductCategory::factory()->create();
        $mug      = makeProduct( 1000, [ 'name' => 'Mug' ] );
        $cup      = makeProduct( 1000, [ 'name' => 'Cup' ] );
        makeProduct( 1000, [ 'name' => 'Unrelated lamp' ] );

        $mug->categories()->attach( $category );
        $cup->categories()->attach( $category );

        $related = deferredRelated( $mug )['related'];

        expect( $related['title'] )->toBe( 'Related products' )
            ->and( array_column( $related['products'], 'name' ) )->toBe( [ 'Cup' ] );
    } );

    it( 'limits the suggestions, falls back to related for an unknown type, and takes a heading', function (): void {
        config()->set( 'artisanpack.ecommerce-storefront-inertia.related.limit', 2 );

        $product = makeProduct();
        relate( $product, ProductRelation::UPSELL, [ makeProduct(), makeProduct(), makeProduct() ] );
        relate( $product, ProductRelation::RELATED, [ makeProduct( 1000, [ 'name' => 'Saucer' ] ) ] );

        expect( RelatedProductsPresenter::present( $product, 'upsell' )['products'] )->toHaveCount( 2 )
            ->and( RelatedProductsPresenter::present( $product, 'nonsense', heading: 'More mugs' ) )->toMatchArray( [ 'type' => 'related', 'title' => 'More mugs' ] )
            ->and( RelatedProductsPresenter::present( $product, 'upsell', columns: 99 )['columns'] )->toBeLessThanOrEqual( 6 );
    } );

    it( 'leaves the section empty when the engine fails', function (): void {
        $this->app->instance( RelatedProducts::class, Mockery::mock( RelatedProducts::class, static function ( $mock ): void {
            $mock->shouldReceive( 'for' )->andThrow( new RuntimeException( 'Down.' ) );
        } ) );

        expect( deferredRelated( makeProduct() )['upsells']['products'] )->toBe( [] );
    } );

    it( 'fills only related-products sections, under their key', function (): void {
        addFilter( 'ap.ecommerceStorefrontInertia.product.sections', static fn ( array $sections ): array => [
            'reviews'     => $sections['reviews'],
            'accessories' => [ 'component' => 'related-products', 'position' => 40, 'params' => [ 'type' => 'cross_sell', 'heading' => 'Accessories', 'limit' => 1 ] ],
        ] );

        $product = makeProduct();
        relate( $product, ProductRelation::CROSS_SELL, [ makeProduct( 1000, [ 'name' => 'Case' ] ), makeProduct( 1000, [ 'name' => 'Cable' ] ) ] );

        $related = deferredRelated( $product );

        expect( array_keys( $related ) )->toBe( [ 'accessories' ] )
            ->and( $related['accessories']['title'] )->toBe( 'Accessories' )
            ->and( array_column( $related['accessories']['products'], 'name' ) )->toBe( [ 'Case' ] );
    } );
} );

describe( 'recently viewed', function (): void {
    it( 'returns the products the satellite names, most recent first, as compact rows', function (): void {
        $kettle  = makeProduct( 1000, [ 'name' => 'Kettle' ] );
        $toaster = makeProduct( 2000, [ 'name' => 'Toaster', 'slug' => 'toaster' ] );

        recentlyViewedIds( [ $toaster->id, $kettle->id ] );

        $response = $this->getJson( '/shop/recently-viewed?heading=Seen+lately' )->assertOk();

        expect( $response->json( 'title' ) )->toBe( 'Seen lately' )
            ->and( array_column( $response->json( 'products' ), 'name' ) )->toBe( [ 'Toaster', 'Kettle' ] )
            ->and( array_keys( $response->json( 'products.0' ) ) )->toBe( [ 'id', 'name', 'url', 'image', 'price' ] )
            ->and( $response->json( 'products.0.url' ) )->toBe( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => 'toaster' ] ) );
    } );

    it( 'leaves out the product being viewed and passes it and the limit to the satellite', function (): void {
        $viewing = makeProduct( 1000, [ 'name' => 'Viewing' ] );
        $other   = makeProduct( 1000, [ 'name' => 'Other' ] );

        recentlyViewedIds( [ $viewing->id, $other->id ], $asked );

        $response = $this->getJson( '/shop/recently-viewed?product=' . $viewing->id . '&limit=3' )->assertOk();

        expect( $asked )->toBe( [ 'limit' => 3, 'exclude' => $viewing->id ] )
            ->and( array_column( $response->json( 'products' ), 'name' ) )->toBe( [ 'Other' ] );
    } );

    it( 'passes no product to the satellite for a hidden or missing-type product id', function ( Closure $make ): void {
        $product = $make();

        recentlyViewedIds( [], $asked );

        $this->getJson( '/shop/recently-viewed?product=' . $product->id )->assertOk();

        expect( $asked['exclude'] )->toBeNull();
    } )->with( [
        'draft'        => [ fn (): Product => Product::factory()->draft()->create() ],
        'missing type' => [ fn (): Product => Product::factory()->create( [ 'type' => 'uninstalled-satellite-type' ] ) ],
    ] );

    it( 'drops hidden and missing-type products before cutting the list to the limit', function (): void {
        $draft   = Product::factory()->draft()->create();
        $missing = Product::factory()->create( [ 'type' => 'uninstalled-satellite-type' ] );
        $a       = makeProduct( 1000, [ 'name' => 'A' ] );
        $b       = makeProduct( 1000, [ 'name' => 'B' ] );

        recentlyViewedIds( [ $draft->id, $missing->id, $a->id, $b->id ] );

        expect( array_column( $this->getJson( '/shop/recently-viewed?limit=2' )->json( 'products' ), 'name' ) )->toBe( [ 'A', 'B' ] );
    } );

    it( 'returns nothing without history, for ids that are not products, or when the satellite throws', function ( Closure $arrange ): void {
        $arrange();

        expect( $this->getJson( '/shop/recently-viewed' )->assertOk()->json( 'products' ) )->toBe( [] );
    } )->with( [
        'no history'   => [ fn () => null ],
        'not products' => [ fn () => recentlyViewedIds( [ 999999, 'abc', -1 ] ) ],
        'throws'       => [ fn () => addFilter( 'ap.ecommerceStorefrontInertia.recentlyViewed.productIds', static fn () => throw new RuntimeException( 'Down.' ) ) ],
    ] );
} );
