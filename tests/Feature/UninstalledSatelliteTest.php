<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Registries\SatelliteRegistry;
use ArtisanPackUI\EcommerceStorefrontInertia\EcommerceStorefrontInertiaServiceProvider;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Cache;

beforeEach( function (): void {
    // Simulate `ecommerce:satellite:uninstall`, then boot a fresh provider.
    Cache::forever( 'artisanpack.ecommerce.satellites.uninstalled', [ EcommerceStorefrontInertiaServiceProvider::PACKAGE_NAME ] );

    $this->app->forgetInstance( SatelliteRegistry::class );
    $this->app->singleton( SatelliteRegistry::class, static fn ( $app ): SatelliteRegistry => new SatelliteRegistry( $app ) );

    $this->app['view']->getFinder()->replaceNamespace( 'ecommerce-storefront-inertia', [] );
    $this->app['router']->setRoutes( new RouteCollection() );
} );

it( 'wires nothing when the satellite has been uninstalled', function (): void {
    $provider = new EcommerceStorefrontInertiaServiceProvider( $this->app );
    $provider->boot();

    expect( $this->app->make( SatelliteRegistry::class )->isActive( EcommerceStorefrontInertiaServiceProvider::PACKAGE_NAME ) )->toBeFalse()
        ->and( $this->app['view']->getFinder()->getHints()['ecommerce-storefront-inertia'] )->toBe( [] )
        ->and( Route::has( 'artisanpack.ecommerce.storefront.catalog' ) )->toBeFalse();
} );
