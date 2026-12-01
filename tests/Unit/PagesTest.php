<?php

declare( strict_types=1 );

use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Pages;

it( 'names pages EcommerceStorefront/ followed by the Livewire component path', function (): void {
    expect( Pages::CATALOG_INDEX )->toBe( 'EcommerceStorefront/Catalog/Index' )
        ->and( Pages::CART_INDEX )->toBe( 'EcommerceStorefront/Cart/Index' );
} );

it( 'names the order pages after the Livewire components they port', function (): void {
    expect( Pages::ORDER_CONFIRMATION )->toBe( 'EcommerceStorefront/Order/Confirmation' )
        ->and( Pages::ORDER_LOOKUP )->toBe( 'EcommerceStorefront/Order/Lookup' )
        ->and( Pages::ACCOUNT_ORDER_SHOW )->toBe( 'EcommerceStorefront/Account/OrderShow' );
} );

it( 'tells storefront pages from the host\'s', function ( string $name, bool $isStorefront ): void {
    expect( Pages::isStorefrontPage( $name ) )->toBe( $isStorefront );
} )->with( [
    'catalog'          => [ 'EcommerceStorefront/Catalog/Index', true ],
    'nested'           => [ 'EcommerceStorefront/Product/Show', true ],
    'host page'        => [ 'Catalog/Index', false ],
    'bare prefix'      => [ 'EcommerceStorefront/', false ],
    'prefix lookalike' => [ 'EcommerceStorefrontX/Catalog/Index', false ],
] );
