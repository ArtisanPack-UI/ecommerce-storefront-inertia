<?php

declare( strict_types=1 );

use Tests\Concerns\SetsOrderViewUrl;

uses( SetsOrderViewUrl::class );

it( 'keeps the host\'s own guest order link', function (): void {
    expect( config( 'artisanpack.ecommerce.checkout.order_view_url' ) )->toBe( 'https://orders.example.test/{token}' );
} );
