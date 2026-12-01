<?php

declare( strict_types=1 );

use ArtisanPackUI\EcommerceStorefrontInertia\Support\ToastPayload;

it( 'builds a toast from a color, title and description', function (): void {
    expect( ToastPayload::make( 'warning', 'Heads up', 'Something changed.' ) )
        ->toBe( [ 'title' => 'Heads up', 'description' => 'Something changed.', 'color' => 'warning' ] );
} );

it( 'falls back to info for an unknown color', function (): void {
    expect( ToastPayload::make( 'neon', 'Hi' )['color'] )->toBe( 'info' );
} );

it( 'adds the inverse variant, an icon and a url action from the options', function (): void {
    expect( ToastPayload::make( 'success', 'Added to your cart', 'Mug', [
        'variant' => 'inverse',
        'icon'    => 'trash',
        'action'  => [ 'label' => 'View cart', 'url' => '/shop/cart' ],
    ] ) )->toBe( [
        'title'       => 'Added to your cart',
        'description' => 'Mug',
        'color'       => 'success',
        'variant'     => 'inverse',
        'icon'        => 'trash',
        'action'      => [ 'label' => 'View cart', 'url' => '/shop/cart' ],
    ] );
} );

it( 'keeps a toast id so a later toast can replace it', function (): void {
    expect( ToastPayload::make( 'success', 'Removed', null, [ 'id' => 'ecommerce-cart-line-removed' ] )['id'] )
        ->toBe( 'ecommerce-cart-line-removed' );
} );

it( 'keeps a post action to a path on this site, for Undo', function (): void {
    expect( ToastPayload::make( 'success', 'Removed', null, [ 'action' => [ 'label' => 'Undo', 'url' => '/shop/cart/undo', 'method' => 'post' ] ] )['action'] )
        ->toBe( [ 'label' => 'Undo', 'url' => '/shop/cart/undo', 'method' => 'post' ] );
} );

it( 'drops options it does not know or trust', function ( array $options ): void {
    expect( ToastPayload::make( 'error', 'Oops', null, $options ) )
        ->toBe( [ 'title' => 'Oops', 'description' => null, 'color' => 'error' ] );
} )->with( [
    'id with a quote'      => [ [ 'id' => 'a"b' ] ],
    'id with a space'      => [ [ 'id' => 'a b' ] ],
    'default variant'      => [ [ 'variant' => 'default' ] ],
    'unknown variant'      => [ [ 'variant' => 'glass' ] ],
    'icon with markup'     => [ [ 'icon' => '<svg onload=x>' ] ],
    'javascript url'       => [ [ 'action' => [ 'label' => 'Go', 'url' => 'javascript:alert(1)' ] ] ],
    'protocol-relative'    => [ [ 'action' => [ 'label' => 'Go', 'url' => '//evil.test/cart' ] ] ],
    'backslash url'        => [ [ 'action' => [ 'label' => 'Go', 'url' => '/\\evil.test' ] ] ],
    'call action'          => [ [ 'action' => [ 'label' => 'Undo', 'call' => 'undoRemove' ] ] ],
    'empty label'          => [ [ 'action' => [ 'label' => ' ', 'url' => '/cart' ] ] ],
    'action without label' => [ [ 'action' => [ 'url' => '/cart' ] ] ],
    'post to another site' => [ [ 'action' => [ 'label' => 'Undo', 'url' => 'https://evil.test/undo', 'method' => 'post' ] ] ],
    'post protocol-rel'    => [ [ 'action' => [ 'label' => 'Undo', 'url' => '//evil.test/undo', 'method' => 'post' ] ] ],
] );

it( 'tells a toast from other values', function ( mixed $value, bool $valid ): void {
    expect( ToastPayload::isValid( $value ) )->toBe( $valid );
} )->with( [
    'toast'         => [ [ 'title' => 'Hi', 'description' => null, 'color' => 'success' ], true ],
    'unknown color' => [ [ 'title' => 'Hi', 'color' => 'neon' ], false ],
    'no title'      => [ [ 'color' => 'success' ], false ],
    'string'        => [ 'toast', false ],
] );
