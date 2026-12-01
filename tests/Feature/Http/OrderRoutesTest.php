<?php

declare( strict_types=1 );

use ArtisanPackUI\EcommerceStorefrontInertia\Http\Middleware\HandleStorefrontInertiaRequests;
use Illuminate\Support\Facades\Route;

it( 'registers the Livewire storefront\'s order paths and names', function (): void {
    expect( route( 'artisanpack.ecommerce.storefront.confirmation', [ 'order' => '1001' ], false ) )->toBe( '/shop/orders/1001/confirmation' )
        ->and( route( 'artisanpack.ecommerce.storefront.lookup', absolute: false ) )->toBe( '/shop/order-lookup' )
        ->and( route( 'artisanpack.ecommerce.storefront.lookup.find', absolute: false ) )->toBe( '/shop/order-lookup' )
        ->and( route( 'artisanpack.ecommerce.storefront.order-view', [ 'token' => '1-2-' . str_repeat( 'a', 64 ) ], false ) )->toBe( '/shop/order/1-2-' . str_repeat( 'a', 64 ) );
} );

it( 'takes only well-formed order ids and tokens', function ( string $uri ): void {
    $this->get( $uri )->assertNotFound();
} )->with( [
    'order id with a dot' => [ '/shop/orders/1.2/confirmation' ],
    'short token'         => [ '/shop/order/1-2-abc' ],
    'uppercase hex'       => [ '/shop/order/1-2-' . str_repeat( 'A', 64 ) ],
] );

it( 'runs the storefront middleware on the order routes', function ( string $name ): void {
    expect( Route::getRoutes()->getByName( $name )->gatherMiddleware() )->toBe( [ 'web', HandleStorefrontInertiaRequests::class ] );
} )->with( [
    'artisanpack.ecommerce.storefront.confirmation',
    'artisanpack.ecommerce.storefront.lookup',
    'artisanpack.ecommerce.storefront.lookup.find',
    'artisanpack.ecommerce.storefront.order-view',
] );

it( 'serves the lookup to a guest and a signed-in customer', function (): void {
    $this->get( route( 'artisanpack.ecommerce.storefront.lookup' ) )->assertOk();
    $this->actingAs( makeUser() )->get( route( 'artisanpack.ecommerce.storefront.lookup' ) )->assertOk();
} );
