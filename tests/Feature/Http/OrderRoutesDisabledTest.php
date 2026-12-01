<?php

declare( strict_types=1 );

use Tests\Concerns\DisablesStorefrontRoutes;

uses( DisablesStorefrontRoutes::class );

it( 'leaves the engine\'s guest order links alone when the storefront registers no routes', function (): void {
    expect( config( 'artisanpack.ecommerce.checkout.order_view_url' ) )->not->toBe( url( 'shop/order/{token}' ) );
} );
