<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductAttribute;
use ArtisanPackUI\Ecommerce\Models\ProductAttributeValue;
use ArtisanPackUI\Ecommerce\Models\ProductImage;
use ArtisanPackUI\Ecommerce\Models\ProductPrice;
use ArtisanPackUI\Ecommerce\Services\CustomerService;
use ArtisanPackUI\Ecommerce\Services\StorefrontCartService;
use ArtisanPackUI\EcommerceStorefrontInertia\Registries\ProductFormRegistry;
use Inertia\Testing\AssertableInertia as Assert;

function productUrl( Product $product, array $query = [] ): string
{
    return route( 'artisanpack.ecommerce.storefront.product', [ 'product' => $product->slug, ...$query ] );
}

afterEach( function (): void {
    removeAllActions( 'ap.ecommerce.product.viewed' );
    removeAllFilters( 'ap.ecommerceStorefrontInertia.product.sections' );
    removeAllFilters( 'ap.ecommerceStorefrontInertia.product.shippingReturns' );
    removeAllFilters( 'ap.ecommerceStorefrontInertia.product.highlights' );
    removeAllFilters( 'ap.ecommerceStorefrontInertia.product.soldOut' );
    removeAllFilters( 'ap.ecommerceStorefrontInertia.product.backInStockEnabled' );
} );

it( 'renders the gallery, summary, purchase form, and details', function (): void {
    $product = makeProduct( 2500, [
        'name'              => 'Linen shirt',
        'sku'               => 'LIN-1',
        'short_description' => '<p>Cool and <em>crisp</em>.</p>',
        'description'       => '<p>Woven in Portugal.</p>',
        'avg_rating'        => 4.0,
        'reviews_count'     => 3,
    ], 3000 );

    ProductImage::factory()->create( [ 'product_id' => $product->id, 'media_id' => null, 'image_url' => 'https://cdn.example.test/front.jpg', 'alt_text' => 'Front view', 'position' => 0 ] );
    ProductImage::factory()->create( [ 'product_id' => $product->id, 'media_id' => null, 'image_url' => 'https://cdn.example.test/back.jpg', 'alt_text' => 'Back view', 'position' => 1 ] );

    $attribute = ProductAttribute::factory()->create( [ 'product_id' => $product->id, 'key' => 'fabric', 'label' => 'Fabric', 'is_variation' => false ] );
    ProductAttributeValue::factory()->create( [ 'product_attribute_id' => $attribute->id, 'value' => 'linen', 'label' => 'Linen' ] );

    $this->get( productUrl( $product ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page
            ->component( 'EcommerceStorefront/Product/Show' )
            ->where( 'product.name', 'Linen shirt' )
            ->where( 'product.sku', 'LIN-1' )
            ->where( 'product.rating.count', 3 )
            ->where( 'price.kind', 'sale' )
            ->where( 'price.amount', '$25.00' )
            ->where( 'price.was', '$30.00' )
            ->where( 'stock.status', 'in_stock' )
            ->where( 'gallery.items.0.alt', 'Front view' )
            ->where( 'gallery.items.1.url', 'https://cdn.example.test/back.jpg' )
            ->where( 'shortDescription', '<p>Cool and <em>crisp</em>.</p>' )
            ->where( 'description', '<p>Woven in Portugal.</p>' )
            ->where( 'specifications', [ [ 'label' => 'Fabric', 'value' => 'Linen' ] ] )
            ->where( 'form.component', 'simple' )
            ->where( 'form.props.canAdd', true )
            ->where( 'form.props.unitPrice.formatted', '$25.00' )
            ->where( 'breadcrumbs.0.label', 'Shop' )
            ->where( 'breadcrumbs.1', [ 'label' => 'Linen shirt', 'url' => null ] )
            ->where( 'soldOut', null )
            ->where( 'sections.0.key', 'reviews' )
            ->where( 'sections.1.key', 'upsells' )
            ->where( 'sections.2.key', 'related' )
            ->missing( 'relatedProducts' ) );
} );

it( 'shows an out-of-stock product with a disabled button and the sold-out notice', function (): void {
    addFilter( 'ap.ecommerceStorefrontInertia.product.backInStockEnabled', static fn (): bool => false );

    $product = makeProduct( 2500, [ 'name' => 'Sold out mug' ] );
    setStock( $product, 0 );

    $this->get( productUrl( $product ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'stock.status', 'out_of_stock' )
            ->where( 'form.props.canAdd', false )
            ->where( 'form.props.blockedReason', 'This product is out of stock.' )
            ->where( 'form.props.backInStock', null )
            ->where( 'soldOut', [ 'component' => 'sold-out' ] ) );
} );

it( 'keeps the sold-out notice when the form can\'t offer the signup, as for a product with no price in the cart\'s currency', function (): void {
    if ( ! engineHasBackInStock() ) {
        $this->markTestSkipped( 'Needs engine 1.4 (BackInStockService).' );
    }

    $product = makeProduct( 2500, [], null, 'EUR' );
    setStock( $product, 0 );

    $this->get( productUrl( $product ) )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'form.props.backInStock', null )
            ->where( 'soldOut', [ 'component' => 'sold-out' ] ) );
} );

it( 'leaves its own sold-out notice out while the form offers the signup, unless a filter replaces it', function (): void {
    if ( ! engineHasBackInStock() ) {
        $this->markTestSkipped( 'Needs engine 1.4 (BackInStockService).' );
    }

    $product = makeProduct( 2500 );
    setStock( $product, 0 );

    $this->get( productUrl( $product ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'soldOut', null )->where( 'form.props.backInStock.title', 'This product is sold out' ) );

    addFilter( 'ap.ecommerceStorefrontInertia.product.soldOut', static fn (): string => 'preorder-notice' );

    $this->get( productUrl( $product ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'soldOut', [ 'component' => 'preorder-notice' ] ) );
} );

it( 'fires the product viewed hook once per visit with the signed-in customer, not on partial reloads', function (): void {
    $seen = [];

    addAction( 'ap.ecommerce.product.viewed', static function ( Product $product, $customer ) use ( &$seen ): void {
        $seen[] = [ $product->id, $customer?->id ];
    } );

    $product = makeProduct();

    $this->get( productUrl( $product ) )->assertOk();

    $this->withHeaders( [ 'X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'EcommerceStorefront/Product/Show', 'X-Inertia-Partial-Data' => 'relatedProducts' ] )
        ->get( productUrl( $product ) )
        ->assertOk();

    expect( $seen )->toBe( [ [ $product->id, null ] ] );
} );

it( 'leaves prefetches, same-page query visits and the load after a write uncounted', function (): void {
    $seen = 0;

    addAction( 'ap.ecommerce.product.viewed', static function () use ( &$seen ): void {
        $seen++;
    } );

    $product = makeProduct();
    $url     = productUrl( $product );

    $this->get( $url, [ 'Purpose' => 'prefetch' ] )->assertOk();
    $this->get( $url, [ 'Sec-Purpose' => 'prefetch;prerender' ] )->assertOk();

    expect( $seen )->toBe( 0 );

    $this->get( $url )->assertOk();

    expect( $seen )->toBe( 1 );

    $this->get( $url . '?reviews-page=2', [ 'X-Inertia' => 'true', 'Referer' => $url ] )->assertOk();

    expect( $seen )->toBe( 1 );

    $this->post( route( 'artisanpack.ecommerce.storefront.cart.add' ), [ 'product_id' => $product->id ], [ 'Referer' => $url ] )->assertRedirect( $url );
    $this->get( $url )->assertOk();

    expect( $seen )->toBe( 1 );

    $this->get( $url )->assertOk();

    expect( $seen )->toBe( 2 );
} );

it( 'counts an Inertia visit from another page', function (): void {
    $seen = 0;

    addAction( 'ap.ecommerce.product.viewed', static function () use ( &$seen ): void {
        $seen++;
    } );

    $product = makeProduct();

    $this->withHeaders( [ 'X-Inertia' => 'true', 'Referer' => route( 'artisanpack.ecommerce.storefront.catalog' ) ] )
        ->get( productUrl( $product ) )
        ->assertOk();

    expect( $seen )->toBe( 1 );
} );

it( 'keeps rendering when a viewed listener fails', function (): void {
    addAction( 'ap.ecommerce.product.viewed', static function (): void {
        throw new RuntimeException( 'Listener down.' );
    } );

    $this->get( productUrl( makeProduct() ) )->assertOk();
} );

it( 'is a 404 for a hidden product, one whose type is missing, or an unknown slug', function ( Closure $make ): void {
    $this->get( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => $make() ] ) )->assertNotFound();
} )->with( [
    'draft'        => fn (): string => Product::factory()->draft()->create()->slug,
    'missing type' => fn (): string => Product::factory()->create( [ 'type' => 'uninstalled-satellite-type' ] )->slug,
    'unknown'      => fn (): string => 'no-such-product',
] );

it( 'only routes slug-shaped product paths', function (): void {
    $this->get( '/shop/products/' . rawurlencode( 'bad slug!' ) )->assertNotFound();
} );

it( 'sends no form when the product type has none', function (): void {
    $this->app->instance( ProductFormRegistry::class, new ProductFormRegistry() );

    $this->get( productUrl( makeProduct() ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'form', null ) );
} );

it( 'follows the variant in the query string, ignoring another product\'s or a malformed one', function ( Closure $query, ?string $expected ): void {
    $made = makeVariableProduct( [
        'red/m'  => [ 'price' => 2000, 'stock' => 4 ],
        'blue/l' => [ 'price' => 2600, 'stock' => 0 ],
    ] );

    $this->get( productUrl( $made['product'], $query( $made ) ) )
        ->assertOk()
        ->assertInertia( function ( Assert $page ) use ( $made, $expected ): void {
            $variant = null === $expected ? null : $made['variants'][ $expected ];

            $page->where( 'variantId', $variant?->id )
                ->where( 'form.component', 'variable' )
                ->where( 'form.props.variantId', $variant?->id );

            if ( 'blue/l' === $expected ) {
                $page->where( 'price.amount', '$26.00' )->where( 'stock.status', 'out_of_stock' )->where( 'product.sku', 'SHIRT-BLUE-L' );
            }
        } );
} )->with( [
    'own variant'      => [ fn ( array $made ): array => [ 'variant' => $made['variants']['blue/l']->id ], 'blue/l' ],
    'numeric string'   => [ fn ( array $made ): array => [ 'variant' => (string) $made['variants']['red/m']->id ], 'red/m' ],
    'another product'  => [ fn ( array $made ): array => [ 'variant' => makeVariableProduct( [ 'red/m' => [ 'price' => 1 ] ], [], 'OTHER' )['variants']['red/m']->id ], null ],
    'malformed'        => [ fn (): array => [ 'variant' => 'abc' ], null ],
    'array'            => [ fn (): array => [ 'variant' => [ '1' ] ], null ],
    'negative'         => [ fn (): array => [ 'variant' => '-3' ], null ],
] );

it( 'shows prices in the currency of the shopper\'s open cart', function (): void {
    config()->set( 'artisanpack.ecommerce.currency.enabled', [ 'USD', 'EUR' ] );

    $user    = makeUser();
    $product = makeProduct( 2000, [ 'name' => 'Linen shirt' ] );
    ProductPrice::factory()->forPriceable( $product )->create( [ 'currency' => 'EUR', 'price_amount' => 1800, 'compare_at_amount' => null ] );

    $customer = app( CustomerService::class )->customerForUser( $user, true );
    app( StorefrontCartService::class )->create( 'EUR', $customer->email, $customer );

    $this->actingAs( $user )
        ->get( productUrl( $product ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'price.amount', '€18.00' ) );
} );

it( 'sends extra sections from the filter in position order, with plain params only', function (): void {
    addFilter( 'ap.ecommerceStorefrontInertia.product.sections', static fn ( array $sections, Product $product ): array => [
        ...$sections,
        'second' => [ 'component' => 'size-guide', 'position' => 25, 'params' => [ 'label' => 'B', 'model' => $product ] ],
        'first'  => [ 'component' => 'size-guide', 'position' => 5, 'params' => [ 'label' => 'A' ] ],
        'broken' => [ 'position' => 5 ],
    ] );

    $this->get( productUrl( makeProduct( 1000, [ 'name' => 'Mug' ] ) ) )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'sections.0', [ 'key' => 'first', 'component' => 'size-guide', 'props' => [ 'label' => 'A' ] ] )
            ->where( 'sections.1.key', 'reviews' )
            ->where( 'sections.2.key', 'upsells' )
            ->where( 'sections.3', [ 'key' => 'second', 'component' => 'size-guide', 'props' => [ 'label' => 'B' ] ] )
            ->where( 'sections.4.key', 'related' )
            ->has( 'sections', 5 ) );
} );

it( 'sends shipping and returns content from the filter, made safe', function (): void {
    addFilter( 'ap.ecommerceStorefrontInertia.product.shippingReturns', static fn (): string => '<p>Free returns for <a href="javascript:alert(1)" onclick="x()">30 days</a>.</p><script>alert(1)</script>' );

    $this->get( productUrl( makeProduct() ) )
        ->assertInertia( function ( Assert $page ): void {
            $page->where( 'shippingReturns', static fn ( string $html ): bool => str_contains( $html, 'Free returns for' )
                && ! str_contains( $html, 'href="javascript:' )
                && ! str_contains( $html, 'onclick' )
                && ! str_contains( $html, '<script' ) );
        } );
} );

it( 'cleans descriptions before sending them', function (): void {
    $product = makeProduct( 1000, [ 'description' => '<p style="color:red" onmouseover="x()">Hi <img src=x onerror=alert(1)></p><script>alert(1)</script>' ] );

    $this->get( productUrl( $product ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'description', static fn ( string $html ): bool => str_contains( $html, 'Hi' )
            && ! str_contains( $html, 'onmouseover' )
            && ! str_contains( $html, 'onerror' )
            && ! str_contains( $html, 'style=' )
            && ! str_contains( $html, '<script' ) ) );
} );

it( 'adds the free-shipping highlight and filtered ones, dropping bad entries', function (): void {
    config()->set( 'artisanpack.ecommerce-storefront-inertia.cart.free_shipping_threshold', 15000 );

    addFilter( 'ap.ecommerceStorefrontInertia.product.highlights', static fn ( array $highlights ): array => [
        ...$highlights,
        [ 'icon' => 'gift', 'title' => 'Gift wrapping', 'description' => 'At checkout' ],
        [ 'icon' => '<script>', 'title' => 'Odd icon', 'description' => '' ],
        [ 'title' => '' ],
        'junk',
    ] );

    $this->get( productUrl( makeProduct() ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'highlights', [
            [ 'icon' => 'truck', 'title' => 'Free shipping over $150.00', 'description' => null ],
            [ 'icon' => 'gift', 'title' => 'Gift wrapping', 'description' => 'At checkout' ],
            [ 'icon' => 'info', 'title' => 'Odd icon', 'description' => null ],
        ] ) );
} );

it( 'sends the page JSON to Inertia visits', function (): void {
    $product = makeProduct( 1000, [ 'name' => 'Mug', 'slug' => 'mug' ] );

    $response = $this->withHeaders( [ 'X-Inertia' => 'true', 'X-Inertia-Version' => '' ] )->get( '/shop/products/mug' )->assertOk();

    expect( $response->json( 'component' ) )->toBe( 'EcommerceStorefront/Product/Show' )
        ->and( $response->json( 'props.product.id' ) )->toBe( $product->id );
} );
