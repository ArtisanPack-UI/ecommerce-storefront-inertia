<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Catalog\CategoryTree;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\Ecommerce\Models\ProductRelation;
use ArtisanPackUI\Ecommerce\Models\ProductReview;
use ArtisanPackUI\Ecommerce\Models\ProductTag;
use ArtisanPackUI\Ecommerce\Services\StorefrontCartService;
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\AddToCartBlock;
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\CartContentsBlock;
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\CategoryGridBlock;
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\CheckoutStepsBlock;
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\ProductCatalogBlock;
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\ProductGalleryBlock;
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\ProductGridBlock;
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\ProductPriceBlock;
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\ProductReviewsBlock;
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\RelatedProductsBlock;
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\SingleProductBlock;
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\StorefrontBlock;
use ArtisanPackUI\EcommerceStorefrontInertia\Registries\ProductFormRegistry;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CheckoutLayout;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontContext;
use Tests\Fixtures\Forms\NullQuantityForm;

require_once dirname( __DIR__, 2 ) . '/Fixtures/VisualEditor/helpers.php';

/**
 * A block's props for raw attributes, or null.
 *
 * @param  array<string, mixed>  $attrs  Raw attributes.
 *
 * @return array<string, mixed>|null
 */
function blockProps( StorefrontBlock $block, array $attrs = [] ): ?array
{
    return $block->present( $block->validateAttrs( $attrs ) )['props'] ?? null;
}

/**
 * The names of presented products, in order.
 *
 * @param  array<string, mixed>|null  $props  Props with `products`.
 *
 * @return array<int, string>
 */
function blockProductNames( ?array $props ): array
{
    return array_column( $props['products'] ?? [], 'name' );
}

beforeEach( function (): void {
    CategoryTree::flush();

    $this->travel( -3 )->days();
    $this->kettle = makeProduct( 3000, [ 'name' => 'Kettle', 'is_featured' => true ] );
    $this->travel( 1 )->days();
    $this->teapot = makeProduct( 2000, [ 'name' => 'Teapot' ], 2500 );
    $this->travel( 1 )->days();
    $this->mug    = makeProduct( 1000, [ 'name' => 'Mug', 'is_featured' => true ] );
    $this->travelBack();
    Product::factory()->draft()->create( [ 'name' => 'Draft cup', 'is_featured' => true ] );

    $this->kitchen = ProductCategory::factory()->create( [ 'name' => 'Kitchen', 'slug' => 'kitchen' ] );
    $this->tea     = ProductCategory::factory()->create( [ 'name' => 'Tea', 'slug' => 'tea', 'parent_id' => $this->kitchen->id ] );
    $this->gift    = ProductTag::factory()->create( [ 'name' => 'Gift', 'slug' => 'gift' ] );

    $this->kettle->categories()->attach( $this->kitchen->id );
    $this->teapot->categories()->attach( $this->tea->id );
    $this->mug->tags()->attach( $this->gift->id );
} );

it( 'presents a block with its name, clamped attributes, and island flag', function (): void {
    $block = new ProductGridBlock();

    expect( $block->present( $block->validateAttrs( [ 'limit' => 99 ] ) ) )
        ->toMatchArray( [ 'name' => 'artisanpack-commerce/product-grid', 'sample' => false, 'interactive' => true ] )
        ->and( $block->present( $block->validateAttrs( [ 'limit' => 99 ] ) )['attributes']['limit'] )->toBe( 24 );
} );

it( 'shows the newest products by default, without drafts', function (): void {
    expect( blockProductNames( blockProps( new ProductGridBlock() ) ) )->toBe( [ 'Mug', 'Teapot', 'Kettle' ] );
} );

it( 'lists products from each source', function ( string $source, array $attrs, array $expected ): void {
    expect( blockProductNames( blockProps( new ProductGridBlock(), [ 'source' => $source, 'sort' => 'name', ...$attrs ] ) ) )->toBe( $expected );
} )->with( [
    'featured'          => [ 'featured', [], [ 'Kettle', 'Mug' ] ],
    'on sale'           => [ 'on_sale', [], [ 'Teapot' ] ],
    'category + subs'   => [ 'category', [ 'category' => 'kitchen' ], [ 'Kettle', 'Teapot' ] ],
    'tag'               => [ 'tag', [ 'tag' => 'gift' ], [ 'Mug' ] ],
    'unknown category'  => [ 'category', [ 'category' => 'nope' ], [] ],
] );

it( 'keeps hand-picked products in the order picked, skipping junk ids', function (): void {
    $props = blockProps( new ProductGridBlock(), [ 'source' => 'hand_picked', 'ids' => "{$this->teapot->id}, x, {$this->kettle->id}" ] );

    expect( blockProductNames( $props ) )->toBe( [ 'Teapot', 'Kettle' ] );
} );

it( 'sorts, limits, and lays out the grid, hiding parts when asked', function (): void {
    $props = blockProps( new ProductGridBlock(), [ 'source' => 'featured', 'sort' => '-price', 'limit' => 1, 'columns' => 3, 'showPrice' => false, 'showRating' => false, 'showAddToCart' => false, 'heading' => 'Picks' ] );

    expect( blockProductNames( $props ) )->toBe( [ 'Kettle' ] )
        ->and( $props )->toMatchArray( [ 'columns' => 3, 'showPrice' => false, 'showRating' => false, 'showAddToCart' => false, 'heading' => 'Picks' ] );
} );

it( 'tiles the top-level categories, or a parent\'s sub-categories, and nothing for an unknown parent', function (): void {
    $top = blockProps( new CategoryGridBlock() );
    $sub = blockProps( new CategoryGridBlock(), [ 'parent' => 'kitchen', 'showCounts' => false ] );

    expect( array_column( $top['tiles'], 'name' ) )->toContain( 'Kitchen' )->not->toContain( 'Tea' )
        ->and( array_column( $sub['tiles'], 'name' ) )->toBe( [ 'Tea' ] )
        ->and( $sub['showCounts'] )->toBeFalse()
        ->and( blockProps( new CategoryGridBlock(), [ 'parent' => 'nope' ] ) )->toBeNull();
} );

it( 'shows the page product\'s related products, upsells, or cross-sells', function (): void {
    foreach ( [ [ $this->teapot, ProductRelation::UPSELL ], [ $this->mug, ProductRelation::CROSS_SELL ] ] as [ $other, $type ] ) {
        ProductRelation::query()->create( [ 'product_id' => $this->kettle->id, 'related_product_id' => $other->id, 'type' => $type, 'position' => 0 ] );
    }

    app( StorefrontContext::class )->setProduct( $this->kettle );

    $upsells = blockProps( new RelatedProductsBlock(), [ 'type' => 'upsell', 'heading' => 'Upgrade' ] );
    $cross   = blockProps( new RelatedProductsBlock(), [ 'type' => 'cross_sell', 'columns' => 2 ] );

    expect( blockProductNames( $upsells ) )->toBe( [ 'Teapot' ] )
        ->and( $upsells['title'] )->toBe( 'Upgrade' )
        ->and( blockProductNames( $cross ) )->toBe( [ 'Mug' ] )
        ->and( $cross['columns'] )->toBe( 2 );
} );

it( 'needs a product for related products but suggests cross-sells for the cart', function (): void {
    ProductRelation::query()->create( [ 'product_id' => $this->kettle->id, 'related_product_id' => $this->mug->id, 'type' => ProductRelation::CROSS_SELL, 'position' => 0 ] );
    app( StorefrontCartService::class )->addItem( app( StorefrontCart::class )->current( true ), $this->kettle->id, null, 1 );

    expect( blockProps( new RelatedProductsBlock() ) )->toBeNull()
        ->and( blockProductNames( blockProps( new RelatedProductsBlock(), [ 'type' => 'cross_sell' ] ) ) )->toBe( [ 'Mug' ] );
} );

it( 'presents the whole product page for the single product block, related products resolved', function (): void {
    app( StorefrontContext::class )->setProduct( $this->kettle );

    $props = blockProps( new SingleProductBlock() );

    expect( $props['product']['name'] )->toBe( 'Kettle' )
        ->and( $props['price']['amount'] )->toBe( '$30.00' )
        ->and( $props['form']['component'] )->toBe( 'simple' )
        ->and( $props['relatedProducts'] )->toBeArray();
} );

it( 'presents the gallery with its thumbnails and zoom settings', function (): void {
    $props = blockProps( new ProductGalleryBlock(), [ 'productId' => $this->mug->id, 'thumbnails' => 'start', 'zoom' => false ] );

    expect( $props )->toMatchArray( [ 'name' => 'Mug', 'thumbnails' => 'start', 'zoom' => false ] )
        ->and( blockProps( new ProductGalleryBlock(), [ 'productId' => $this->mug->id, 'thumbnails' => 'top' ] )['thumbnails'] )->toBe( 'bottom' );
} );

it( 'shows the display price with the sale', function (): void {
    $props = blockProps( new ProductPriceBlock(), [ 'productId' => $this->teapot->id ] );

    expect( $props['price'] )->toMatchArray( [ 'amount' => '$20.00', 'was' => '$25.00', 'onSale' => true ] )
        ->and( $props['size'] )->toBe( 'lg' );
} );

it( 'keeps a form\'s own "no stepper" when the block shows quantity', function (): void {
    $group = Product::factory()->grouped()->create( [ 'name' => 'Tea set' ] );
    $props = blockProps( new AddToCartBlock(), [ 'productId' => $group->id, 'showQuantity' => true ] );

    expect( $props['form']['component'] )->toBe( 'grouped' )
        ->and( $props['form']['props']['showQuantity'] )->toBeFalse()
        ->and( $props['showQuantity'] )->toBeTrue();
} );

it( 'treats a form\'s explicit null showQuantity as no stepper', function (): void {
    app( ProductFormRegistry::class )->register( 'simple', NullQuantityForm::class );

    $props = blockProps( new AddToCartBlock(), [ 'productId' => $this->mug->id, 'showQuantity' => true ] );

    expect( $props['form']['props']['showQuantity'] )->toBeFalse();
} );

it( 'presents the product\'s purchase form, without the stepper when asked', function (): void {
    $props = blockProps( new AddToCartBlock(), [ 'productId' => $this->mug->id, 'showQuantity' => false, 'buttonText' => 'Buy now' ] );

    expect( $props['product'] )->toMatchArray( [ 'id' => $this->mug->id, 'name' => 'Mug' ] )
        ->and( $props['form']['component'] )->toBe( 'simple' )
        ->and( $props['form']['props']['showQuantity'] )->toBeFalse()
        ->and( $props['form']['props']['addUrl'] )->toContain( '/products/' )
        ->and( $props['buttonText'] )->toBe( 'Buy now' )
        ->and( $props['unavailable'] )->toBeNull();
} );

it( 'says when a product can\'t be bought online', function (): void {
    $this->app->instance( ProductFormRegistry::class, new ProductFormRegistry() );

    $block = new AddToCartBlock();
    $html  = $block->render( $block->validateAttrs( [ 'productId' => $this->mug->id ] ) );

    expect( blockProps( $block, [ 'productId' => $this->mug->id ] ) )->toMatchArray( [ 'form' => null, 'unavailable' => 'This product can\'t be purchased online' ] )
        ->and( $html )->toContain( 'This product can&#039;t be purchased online' );
} );

it( 'pages reviews by the block\'s setting and can hide the form', function (): void {
    foreach ( range( 1, 3 ) as $index ) {
        ProductReview::factory()->approved()->create( [ 'product_id' => $this->mug->id, 'rating' => 5, 'title' => 'Review ' . $index ] );
    }

    $props = blockProps( new ProductReviewsBlock(), [ 'productId' => $this->mug->id, 'perPage' => 2, 'showForm' => false ] );

    expect( $props['reviews']['reviews'] )->toHaveCount( 2 )
        ->and( $props['reviews']['pagination'] )->toMatchArray( [ 'perPage' => 2, 'lastPage' => 2 ] )
        ->and( $props['showForm'] )->toBeFalse();
} );

it( 'reads a listing page\'s own props, and lists the whole catalog anywhere else', function (): void {
    $block   = new ProductCatalogBlock();
    $context = app( StorefrontContext::class );

    $anywhere = blockProps( $block );

    expect( $anywhere )->toMatchArray( [ 'page' => 'catalog', 'headingLevel' => 1 ] )
        ->and( blockProductNames( $anywhere['listing'] ) )->toContain( 'Kettle', 'Mug' );

    $context->setPage( 'category' )->setCategory( $this->kitchen );

    expect( blockProps( $block ) )->toBe( [ 'page' => 'category', 'headingLevel' => 1, 'header' => null, 'listing' => null ] );

    $context->setPage( 'search' )->setCategory( null );

    expect( blockProps( $block )['page'] )->toBe( 'search' );
} );

it( 'presents the shopper\'s cart without its title, with the coupon and cross-sell settings', function (): void {
    app( StorefrontCartService::class )->addItem( app( StorefrontCart::class )->current( true ), $this->kettle->id, null, 2 );

    $props = blockProps( new CartContentsBlock(), [ 'showCoupon' => false, 'showCrossSells' => 'false' ] );

    expect( array_column( $props['cart']['lines'], 'name' ) )->toBe( [ 'Kettle' ] )
        ->and( $props )->toMatchArray( [ 'showTitle' => false, 'showCoupon' => false, 'preview' => null ] )
        ->and( $props['relatedProducts'] )->toBeArray()
        ->and( collect( $props['sections'] )->pluck( 'key' )->all() )->not->toContain( 'related-products' );
} );

it( 'previews a sample cart of the newest products without creating a cart', function (): void {
    $block = new CartContentsBlock();

    fakePreviewRoute( $block );

    $html  = (string) $this->actingAs( makeUser() )->postJson( '_test/blocks/preview', [ 'attributes' => [] ] )->assertOk()->getContent();
    $props = islandProps( $html );

    expect( array_column( $props['preview']['lines'], 'name' ) )->toBe( [ 'Mug', 'Teapot' ] )
        ->and( $props['preview']['subtotal']['formatted'] )->toBe( '$30.00' )
        ->and( $props['cart'] )->toBeNull()
        ->and( $html )->toContain( '>Mug<' )
        ->and( ArtisanPackUI\Ecommerce\Models\Cart::query()->count() )->toBe( 0 );
} );

it( 'resolves the store\'s checkout layout or the block\'s override, with the core steps', function (): void {
    config( [ 'artisanpack.ecommerce-storefront-inertia.checkout.layout' => CheckoutLayout::SINGLE_PAGE ] );

    $store    = blockProps( new CheckoutStepsBlock() );
    $override = blockProps( new CheckoutStepsBlock(), [ 'layout' => CheckoutLayout::MULTI_STEP ] );

    expect( $store )->toMatchArray( [ 'layout' => CheckoutLayout::SINGLE_PAGE, 'layoutOverride' => null ] )
        ->and( array_column( $store['steps'], 'key' ) )->toBe( [ 'contact', 'address', 'shipping', 'review', 'payment' ] )
        ->and( $override )->toMatchArray( [ 'layout' => CheckoutLayout::MULTI_STEP, 'layoutOverride' => CheckoutLayout::MULTI_STEP ] )
        ->and( ( new CheckoutStepsBlock() )->render( [ 'layout' => 'store' ] ) )->toContain( '>Review order<' );
} );
