<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Support\OrderViewToken;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use Tests\Concerns\MovesStorefrontRoutes;

uses( MovesStorefrontRoutes::class );

it( 'moves the order routes and the engine\'s guest order links with the prefixes', function (): void {
    $order = placedOrder();

    expect( StorefrontRoutes::url( 'lookup', [], false ) )->toBe( '/shop-inertia/order-lookup' )
        ->and( config( 'artisanpack.ecommerce.checkout.order_view_url' ) )->toBe( url( 'shop-inertia/order/{token}' ) );

    $this->get( OrderViewToken::url( $order ) )->assertOk();
} );
