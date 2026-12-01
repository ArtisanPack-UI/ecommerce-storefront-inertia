<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\EcommerceStorefrontInertia\Forms\SimpleForm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function addUrl( Product $product ): string
{
    return route( 'artisanpack.ecommerce.storefront.product.add', [ 'product' => $product->slug ] );
}

afterEach( function (): void {
    Model::preventLazyLoading( false );
    removeAllFilters( 'ap.ecommerceStorefrontInertia.product.addToCartActions' );
    removeAllFilters( 'ap.ecommerceStorefrontInertia.product.backInStockEnabled' );
} );

it( 'sends the quantity, the button state and the unit price', function (): void {
    $product = makeProduct( 2800 );

    $this->get( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => $product->slug ] ) )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'form.component', 'simple' )
            ->where( 'form.props.productId', $product->id )
            ->where( 'form.props.addUrl', '/shop/products/' . $product->slug . '/cart' )
            ->where( 'form.props.optionsUrl', '/shop/products/' . $product->slug . '/options' )
            ->where( 'form.props.showQuantity', true )
            ->where( 'form.props.quantity', 1 )
            ->where( 'form.props.maxQuantity', 10000 )
            ->where( 'form.props.canAdd', true )
            ->where( 'form.props.blockedReason', null )
            ->where( 'form.props.unitPrice.amount', 2800 )
            ->where( 'form.props.unitPrice.currency', 'USD' )
            ->where( 'form.props.unitPrice.formatted', '$28.00' )
            ->where( 'form.props.actions', [] )
            ->where( 'form.props.backInStock', null ) );
} );

it( 'adds the chosen quantity and asks the next page to open the cart drawer', function (): void {
    $mug = makeProduct( 1200, [ 'name' => 'Mug' ] );

    $this->from( '/shop/products/' . $mug->slug )
        ->post( addUrl( $mug ), [ 'quantity' => 2 ] )
        ->assertRedirect( '/shop/products/' . $mug->slug )
        ->assertSessionHasNoErrors();

    expect( Cart::query()->sole()->items()->sole()->quantity )->toBe( 2 );

    $this->get( '/shop/products/' . $mug->slug )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'feedback.openCart', true )
            ->where( 'feedback.announcement', 'Added to your cart.' )
            ->where( 'ecommerceStorefront.cart.open', true )
            ->where( 'ecommerceStorefront.cart.count', 2 )
            ->where( 'ecommerceStorefront.toasts', [] ) );

    $this->get( '/shop/products/' . $mug->slug )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'feedback.openCart', false )->where( 'ecommerceStorefront.cart.open', false ) );
} );

it( 'toasts instead of opening the drawer when configured', function ( string $mode, bool $toast ): void {
    config()->set( 'artisanpack.ecommerce-storefront-inertia.cart.after_add', $mode );

    $mug = makeProduct( 1200, [ 'name' => 'Mug' ] );

    $this->post( addUrl( $mug ), [ 'quantity' => 1 ] );

    $this->get( '/shop/products/' . $mug->slug )
        ->assertInertia( function ( Assert $page ) use ( $toast ): void {
            $page->where( 'feedback.openCart', false );
            $toast
                ? $page->where( 'ecommerceStorefront.toasts.0.title', 'Added to your cart' )->where( 'ecommerceStorefront.toasts.0.description', 'Mug' )
                : $page->where( 'ecommerceStorefront.toasts', [] );
        } );
} )->with( [
    'toast' => [ 'toast', true ],
    'none'  => [ 'none', false ],
] );

it( 'rejects a bad quantity with the Livewire form\'s messages', function ( mixed $quantity, string $message ): void {
    $product = makeProduct();

    $this->post( addUrl( $product ), [ 'quantity' => $quantity ] )
        ->assertSessionHasErrors( [ 'quantity' => $message ] );

    expect( Cart::query()->count() )->toBe( 0 );
} )->with( [
    'empty'    => [ '', 'Enter a quantity.' ],
    'zero'     => [ 0, 'Add at least 1.' ],
    'fraction' => [ '1.5', 'Enter a whole number.' ],
    'too many' => [ 10001, 'You can add at most 10000 at once.' ],
] );

it( 'shows the engine\'s reason on the quantity field', function (): void {
    $product = makeProduct();
    setStock( $product, 2 );

    $this->post( addUrl( $product ), [ 'quantity' => 5 ] )->assertSessionHasErrors( 'quantity' );

    expect( Cart::query()->first()?->items()->count() ?? 0 )->toBe( 0 );
} );

it( 'blocks an out-of-stock or unpriced product', function ( Closure $make, string $reason ): void {
    addFilter( 'ap.ecommerceStorefrontInertia.product.backInStockEnabled', static fn (): bool => false );

    $product = $make();

    $this->get( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => $product->slug ] ) )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'form.props.canAdd', false )
            ->where( 'form.props.blockedReason', $reason )
            ->where( 'form.props.unitPrice', null ) );
} )->with( [
    'out of stock' => [ function (): Product {
        $product = makeProduct();
        setStock( $product, 0 );

        return $product;
    }, 'This product is out of stock.' ],
    'unpriced'     => [ fn (): Product => Product::factory()->create(), 'This product isn\'t available to buy right now.' ],
] );

it( 'throttles adds per cart', function (): void {
    config()->set( 'artisanpack.ecommerce.rate_limits.cart.mutate.per_cart', 1 );

    $product = makeProduct();

    $this->post( addUrl( $product ), [ 'quantity' => 1 ] );
    $this->post( addUrl( $product ), [ 'quantity' => 1 ] );
    $this->post( addUrl( $product ), [ 'quantity' => 1 ] )->assertSessionHasNoErrors();

    $this->get( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => $product->slug ] ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceStorefront.toasts.0.title', 'Slow down' ) );
} );

it( 'adds to the cart in hosts that prevent lazy loading', function (): void {
    $product = makeProduct();

    Model::preventLazyLoading();

    $this->post( addUrl( $product ), [ 'quantity' => 1 ] )->assertSessionHasNoErrors();

    expect( Cart::query()->sole()->items()->count() )->toBe( 1 );
} );

it( 'is a 404 for a hidden product or one without a form', function (): void {
    $this->post( '/shop/products/' . Product::factory()->draft()->create()->slug . '/cart', [ 'quantity' => 1 ] )->assertNotFound();
    $this->post( '/shop/products/no-such-product/cart', [ 'quantity' => 1 ] )->assertNotFound();
} );

it( 'sends extra row actions from the filter and drops anything that is not a component key', function (): void {
    addFilter( 'ap.ecommerceStorefrontInertia.product.addToCartActions', static fn ( array $actions ): array => [
        ...$actions,
        'wishlist',
        new Illuminate\Support\HtmlString( '<b>x</b>' ),
        'bad key!',
        42,
    ] );

    $product = makeProduct();

    $this->get( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => $product->slug ] ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'form.props.actions', [ 'wishlist' ] ) );
} );

it( 'loads the product\'s display relations once per form', function (): void {
    $form = new SimpleForm( makeProduct(), 'simple' );
    $load = new ReflectionMethod( SimpleForm::class, 'displayProduct' );

    DB::enableQueryLog();

    $first   = $load->invoke( $form );
    $queries = count( DB::getQueryLog() );
    $second  = $load->invoke( $form );

    expect( $second )->toBe( $first )
        ->and( count( DB::getQueryLog() ) )->toBe( $queries );
} );
