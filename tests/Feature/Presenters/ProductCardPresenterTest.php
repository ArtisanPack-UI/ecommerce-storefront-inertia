<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Inventory\StockStatus;
use ArtisanPackUI\Ecommerce\Models\InventoryItem;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductImage;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\ProductCardPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ProductImages;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;

beforeEach( function (): void {
    // The product page is ported later; a stand-in gives cards their link.
    Route::get( 'shop/products/{product}', static fn (): string => 'product' )->name( 'artisanpack.ecommerce.storefront.product' );
    app( 'router' )->getRoutes()->refreshNameLookups();
} );

afterEach( function (): void {
    removeAllFilters( 'ap.ecommerceStorefrontInertia.catalog.productCard' );
    removeAllFilters( 'ap.ecommerce.pricing.priceDisplay' );
    ProductImages::fake( null );
} );

it( 'presents the name linked to the product page, the price, the stock state, and the image', function (): void {
    $product = makeProduct( 1900, [ 'name' => 'Ceramic mug', 'slug' => 'ceramic-mug', 'meta' => [ 'featured_image_url' => 'https://cdn.example.test/mug.jpg' ] ], 2500 );

    $card = ProductCardPresenter::present( $product );

    expect( $card )
        ->id->toBe( $product->id )
        ->name->toBe( 'Ceramic mug' )
        ->url->toBe( url( 'shop/products/ceramic-mug' ) )
        ->image->toBe( [ 'url' => 'https://cdn.example.test/mug.jpg', 'srcset' => null, 'alt' => 'Ceramic mug', 'width' => 600, 'height' => 600 ] )
        ->onSale->toBeTrue()
        ->soldOut->toBeFalse()
        ->headingLevel->toBe( 3 )
        ->badges->toBe( [] )
        ->and( $card['price'] )->kind->toBe( 'sale' )->amount->toBe( '$19.00' )->was->toBe( '$25.00' )->taxNote->toBeNull()
        ->and( $card['stock']['status'] )->toBe( StockStatus::IN_STOCK );
} );

it( 'offers quick add for a simple product that can be bought', function (): void {
    expect( ProductCardPresenter::present( makeProduct( 1900 ) )['cta'] )->toBe( 'add' );
} );

it( 'leaves quick add off for products that need choices, can\'t be bought, or when disabled', function ( Closure $make, bool $quickAdd, ?string $cta ): void {
    expect( ProductCardPresenter::present( $make(), quickAdd: $quickAdd )['cta'] )->toBe( $cta );
} )->with( [
    'variable'     => [ fn (): Product => makeProduct( 1900, [ 'type' => 'variable' ] ), true, 'options' ],
    'unpriced'     => [ fn (): Product => Product::factory()->create(), true, null ],
    'out of stock' => [ function (): Product {
        $product = makeProduct();
        InventoryItem::factory()->create( [ 'stockable_type' => $product->getMorphClass(), 'stockable_id' => $product->id, 'track_inventory' => true, 'allow_backorder' => false, 'quantity_on_hand' => 0 ] );

        return $product;
    }, true, 'sold_out' ],
    'switched off' => [ fn (): Product => makeProduct(), false, null ],
] );

it( 'says a product that can\'t be bought is sold out', function (): void {
    $card = ProductCardPresenter::present( makeProduct( 1900 ), stock: new StockStatus( StockStatus::OUT_OF_STOCK ) );

    expect( $card )->soldOut->toBeTrue()->cta->toBe( 'sold_out' )
        ->and( $card['stock']['label'] )->toBe( 'Out of stock' );
} );

it( 'falls back to the first gallery image and to no image', function (): void {
    $product = makeProduct( 1900, [ 'name' => 'Lamp' ] );
    ProductImage::factory()->create( [ 'product_id' => $product->id, 'media_id' => null, 'image_url' => 'https://cdn.example.test/lamp.jpg', 'alt_text' => 'A brass lamp', 'position' => 0 ] );

    expect( ProductCardPresenter::present( $product->fresh( 'images' ) )['image'] )
        ->url->toBe( 'https://cdn.example.test/lamp.jpg' )
        ->alt->toBe( 'A brass lamp' )
        ->and( ProductCardPresenter::present( makeProduct() )['image'] )->toBeNull();
} );

it( 'never presents an image URL that isn\'t http(s) or root-relative', function (): void {
    expect( ProductCardPresenter::present( makeProduct( 1900, [ 'meta' => [ 'featured_image_url' => 'javascript:alert(1)' ] ] ) )['image'] )->toBeNull();
} );

it( 'skips media-library lookups when the library is absent', function (): void {
    ProductImages::fake( false );

    $product = makeProduct( 1900, [ 'featured_image_media_id' => 42, 'meta' => [ 'featured_image_url' => 'https://cdn.example.test/a.jpg' ] ] );

    expect( ProductImages::card( $product ) )->toBe( [ 'url' => 'https://cdn.example.test/a.jpg', 'srcset' => null, 'alt' => $product->name ] );
} );

it( 'presents the rating with a link to the reviews', function (): void {
    $card = ProductCardPresenter::present( makeProduct( 1900, [ 'slug' => 'jug', 'avg_rating' => 4.5, 'reviews_count' => 8 ] ) );

    expect( $card['rating'] )
        ->spokenLabel->toBe( 'Rated 4.5 out of 5, 8 reviews' )
        ->count->toBe( 8 )
        ->href->toBe( url( 'shop/products/jug' ) . '#reviews' );
} );

it( 'lets a satellite add badges, actions and change the link through the productCard filter', function (): void {
    addFilter( 'ap.ecommerceStorefrontInertia.catalog.productCard', static function ( array $card, Product $product ): array {
        $card['badges'][]  = 'New';
        $card['actions'][] = 'wishlist';
        $card['url']       = '/custom/' . $product->slug;

        return $card;
    }, 10 );

    expect( ProductCardPresenter::present( makeProduct( 1900, [ 'slug' => 'teapot' ] ) ) )
        ->badges->toBe( [ 'New' ] )
        ->actions->toBe( [ 'wishlist' ] )
        ->url->toBe( '/custom/teapot' );
} );

it( 'ignores filtered values of the wrong type or that aren\'t safe', function (): void {
    addFilter( 'ap.ecommerceStorefrontInertia.catalog.productCard', static fn ( array $card ): array => [
        ...$card,
        'price'     => 'free!',
        'stock'     => 'lots',
        'quick_add' => 'yes',
        'badges'    => [ 'Hot', 42, '' ],
        'actions'   => [ 'ok', 'ecommerce-storefront::partials.x', '<b>', 7 ],
        'name'      => [ 'not', 'a', 'string' ],
        'url'       => 'javascript:alert(1)',
        'image'     => [ 'url' => 'data:image/png;base64,xx' ],
    ] );

    expect( ProductCardPresenter::present( makeProduct( 1900, [ 'name' => 'Teapot', 'slug' => 'teapot' ] ) ) )
        ->name->toBe( 'Teapot' )
        ->url->toBe( url( 'shop/products/teapot' ) )
        ->image->toBeNull()
        ->badges->toBe( [ 'Hot' ] )
        ->actions->toBe( [ 'ok' ] )
        ->cta->toBe( 'add' )
        ->and( ProductCardPresenter::present( makeProduct( 1900 ) )['price']['amount'] )->toBe( '$19.00' );
} );

it( 'uses the requested heading level, clamped to 2–6', function ( int $level, int $expected ): void {
    expect( ProductCardPresenter::present( makeProduct(), headingLevel: $level )['headingLevel'] )->toBe( $expected );
} )->with( [ [ 2, 2 ], [ 1, 2 ], [ 9, 6 ] ] );

it( 'presents a lone card without lazy loading its gallery', function (): void {
    Model::preventLazyLoading();

    $product = makeProduct( 1900 );
    ProductImage::factory()->create( [ 'product_id' => $product->id, 'media_id' => null, 'image_url' => 'https://cdn.example.test/solo.jpg' ] );

    try {
        expect( ProductCardPresenter::present( Product::query()->find( $product->id ) )['image']['url'] )->toBe( 'https://cdn.example.test/solo.jpg' );
    } finally {
        Model::preventLazyLoading( false );
    }
} );

it( 'prices the card for the signed-in customer, as the cart will', function (): void {
    // A customer-group pricing satellite: half price for any known customer.
    addFilter( 'ap.ecommerce.pricing.priceDisplay', static fn ( Money\Money $price, mixed $subject, ?ArtisanPackUI\Ecommerce\Models\Customer $customer ): Money\Money => null === $customer ? $price : $price->divide( 2 ) );

    $product = makeProduct( 2000, [ 'name' => 'Ceramic mug' ] );

    expect( ProductCardPresenter::present( $product )['price']['amount'] )->toBe( '$20.00' );

    shopper();
    app()->forgetScopedInstances();

    expect( ProductCardPresenter::present( $product )['price']['amount'] )->toBe( '$10.00' );
} );

it( 'presents the first category when the categories are loaded', function (): void {
    $product  = makeProduct( 1900 );
    $category = ArtisanPackUI\Ecommerce\Models\ProductCategory::factory()->create( [ 'name' => 'Kitchen' ] );
    $product->categories()->attach( $category->id );

    expect( ProductCardPresenter::present( $product )['category'] )->toBeNull()
        ->and( ProductCardPresenter::present( $product->fresh( 'categories' ) )['category'] )->toBe( 'Kitchen' );
} );

it( 'eager-loads the categories with the other display relations', function (): void {
    expect( ProductCardPresenter::relations() )->toContain( 'images', 'categories' );
} );
