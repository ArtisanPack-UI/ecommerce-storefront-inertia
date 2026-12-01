<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\Models\Product;
use Inertia\Testing\AssertableInertia as Assert;

it( 'adds one of a product from its card', function (): void {
    $mug = makeProduct( 1200, [ 'name' => 'Mug' ] );

    $this->from( '/shop' )->post( '/shop/cart/add', [ 'product_id' => $mug->id ] )->assertRedirect( '/shop' );

    expect( Cart::query()->sole()->items()->sole() )->product_id->toBe( $mug->id )->quantity->toBe( 1 );

    $this->get( '/shop' )->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceStorefront.cart.open', true ) );
} );

it( 'is the route product cards name', function (): void {
    expect( route( 'artisanpack.ecommerce.storefront.cart.add', absolute: false ) )->toBe( '/shop/cart/add' );
} );

it( 'sends a product with options to its page instead', function (): void {
    $made = makeVariableProduct( [ 'red/m' => [ 'price' => 2000, 'stock' => 4 ] ] );

    $this->post( '/shop/cart/add', [ 'product_id' => $made['product']->id ] );

    expect( Cart::query()->count() )->toBe( 0 );

    $this->get( '/shop' )->assertInertia( fn ( Assert $page ) => $page
        ->where( 'ecommerceStorefront.toasts.0.title', 'Not added to your cart' )
        ->where( 'ecommerceStorefront.toasts.0.description', 'Choose this product\'s options on its page.' ) );
} );

it( 'toasts the engine\'s reason for a product it won\'t add', function (): void {
    $hidden = Product::factory()->draft()->create();

    $this->post( '/shop/cart/add', [ 'product_id' => $hidden->id ] );

    $this->get( '/shop' )->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceStorefront.toasts.0.title', 'Not added to your cart' ) );

    expect( Cart::query()->first()?->items()->count() ?? 0 )->toBe( 0 );
} );

it( 'validates the product and quantity', function ( array $data, string $field ): void {
    $this->post( '/shop/cart/add', $data )->assertSessionHasErrors( $field );
} )->with( [
    'no product'    => [ [], 'product_id' ],
    'bad product'   => [ [ 'product_id' => 'abc' ], 'product_id' ],
    'zero quantity' => [ [ 'product_id' => 1, 'quantity' => 0 ], 'quantity' ],
] );

it( 'throttles quick adds per cart', function (): void {
    config()->set( 'artisanpack.ecommerce.rate_limits.cart.mutate.per_cart', 1 );

    $mug = makeProduct();

    foreach ( [ 1, 2, 3 ] as $attempt ) {
        $this->post( '/shop/cart/add', [ 'product_id' => $mug->id ] );
    }

    $this->get( '/shop' )->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceStorefront.toasts.0.title', 'Slow down' ) );
} );
