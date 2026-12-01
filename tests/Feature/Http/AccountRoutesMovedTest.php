<?php

declare( strict_types=1 );

use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use Tests\Concerns\MovesAccountRoutes;

uses( MovesAccountRoutes::class );

it( 'moves the account routes and every account link with the prefixes', function (): void {
    [ , $customer ] = shopper();
    $order          = placedOrder( [], $customer );

    expect( StorefrontRoutes::url( 'orders.index', [], false, StorefrontRoutes::ACCOUNT ) )->toBe( '/my-account/orders' );

    $props = $this->get( '/my-account' )->assertOk()->viewData( 'page' )['props'];

    expect( $props['orders'][0]['url'] )->toBe( route( 'account.inertia.orders.show', [ 'order' => $order->id ] ) )
        ->and( $props['shell']['entries'][0]['url'] )->toBe( route( 'account.inertia.dashboard' ) )
        ->and( $props['ecommerceStorefront']['routes']['account'] )->toBe( [ 'namePrefix' => 'account.inertia.', 'base' => route( 'account.inertia.dashboard' ) ] );
} );
