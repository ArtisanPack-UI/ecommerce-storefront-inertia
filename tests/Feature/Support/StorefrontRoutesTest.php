<?php

declare( strict_types=1 );

use ArtisanPackUI\EcommerceStorefrontInertia\Http\Middleware\HandleStorefrontInertiaRequests;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;

it( 'uses the Livewire storefront\'s route names and paths by default', function (): void {
    expect( StorefrontRoutes::prefix() )->toBe( 'artisanpack.ecommerce.storefront.' )
        ->and( StorefrontRoutes::prefix( StorefrontRoutes::ACCOUNT ) )->toBe( 'artisanpack.ecommerce.account.' )
        ->and( StorefrontRoutes::name( 'product' ) )->toBe( 'artisanpack.ecommerce.storefront.product' )
        ->and( StorefrontRoutes::name( 'orders.index', StorefrontRoutes::ACCOUNT ) )->toBe( 'artisanpack.ecommerce.account.orders.index' )
        ->and( StorefrontRoutes::pathPrefix() )->toBe( 'shop' )
        ->and( StorefrontRoutes::pathPrefix( StorefrontRoutes::ACCOUNT ) )->toBe( 'account' )
        ->and( StorefrontRoutes::has( 'catalog' ) )->toBeTrue()
        ->and( StorefrontRoutes::has( 'nope' ) )->toBeFalse()
        ->and( StorefrontRoutes::url( 'catalog', [], false ) )->toBe( '/shop' );
} );

it( 'adds the trailing dot to a configured name prefix', function (): void {
    config()->set( 'artisanpack.ecommerce-storefront-inertia.storefront.route_name_prefix', 'shop.inertia' );
    config()->set( 'artisanpack.ecommerce-storefront-inertia.account.route_name_prefix', 'my.account...' );

    expect( StorefrontRoutes::prefix() )->toBe( 'shop.inertia.' )
        ->and( StorefrontRoutes::name( 'catalog' ) )->toBe( 'shop.inertia.catalog' )
        ->and( StorefrontRoutes::prefix( StorefrontRoutes::ACCOUNT ) )->toBe( 'my.account.' );
} );

it( 'falls back to the default name prefix when the configured one is blank or not a string', function ( mixed $prefix ): void {
    config()->set( 'artisanpack.ecommerce-storefront-inertia.storefront.route_name_prefix', $prefix );
    config()->set( 'artisanpack.ecommerce-storefront-inertia.account.route_name_prefix', $prefix );

    expect( StorefrontRoutes::prefix() )->toBe( StorefrontRoutes::DEFAULT_NAME_PREFIXES['storefront'] )
        ->and( StorefrontRoutes::prefix( StorefrontRoutes::ACCOUNT ) )->toBe( StorefrontRoutes::DEFAULT_NAME_PREFIXES['account'] );
} )->with( [ 'blank' => '  ', 'null' => null, 'array' => [ [ 'x' ] ] ] );

it( 'trims slashes from the configured path prefixes', function (): void {
    config()->set( 'artisanpack.ecommerce-storefront-inertia.storefront.route_prefix', '/store/' );
    config()->set( 'artisanpack.ecommerce-storefront-inertia.account.route_prefix', '/me/' );

    expect( StorefrontRoutes::pathPrefix() )->toBe( 'store' )
        ->and( StorefrontRoutes::pathPrefix( StorefrontRoutes::ACCOUNT ) )->toBe( 'me' );
} );

it( 'runs each group\'s configured middleware, then the storefront\'s Inertia middleware', function (): void {
    expect( StorefrontRoutes::middleware() )->toBe( [ 'web', HandleStorefrontInertiaRequests::class ] )
        ->and( StorefrontRoutes::middleware( StorefrontRoutes::ACCOUNT ) )->toBe( [ 'web', 'auth', HandleStorefrontInertiaRequests::class ] );

    config()->set( 'artisanpack.ecommerce-storefront-inertia.account.middleware', [ 'web', 'auth', 'verified' ] );

    expect( StorefrontRoutes::middleware( StorefrontRoutes::ACCOUNT ) )->toBe( [ 'web', 'auth', 'verified', HandleStorefrontInertiaRequests::class ] );
} );
