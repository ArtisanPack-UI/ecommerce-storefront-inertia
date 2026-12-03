<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Registries\SatelliteRegistry;
use ArtisanPackUI\EcommerceStorefrontInertia\EcommerceStorefrontInertiaServiceProvider;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Middleware\HandleStorefrontInertiaRequests;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

it( 'boots alongside the engine', function (): void {
    expect( $this->app->getProvider( EcommerceStorefrontInertiaServiceProvider::class ) )
        ->toBeInstanceOf( EcommerceStorefrontInertiaServiceProvider::class );
} );

it( 'merges the config under the artisanpack key, with the Livewire storefront\'s keys', function (): void {
    expect( config( 'artisanpack.ecommerce-storefront-inertia.storefront' ) )->toBe( [
        'routes_enabled'    => true,
        'route_prefix'      => 'shop',
        'route_name_prefix' => 'artisanpack.ecommerce.storefront.',
        'middleware'        => [ 'web' ],
        'rtl_locales'       => [ 'ar', 'he', 'fa', 'ur' ],
        'tagline'           => null,
        'nav_categories'    => 3,
    ] )
        ->and( config( 'artisanpack.ecommerce-storefront-inertia.account' ) )->toBe( [
            'route_prefix'                  => 'account',
            'route_name_prefix'             => 'artisanpack.ecommerce.account.',
            'middleware'                    => [ 'web', 'auth' ],
            'claim_requires_verified_email' => true,
        ] )
        ->and( config( 'artisanpack.ecommerce-storefront-inertia.inertia' ) )->toBe( [ 'stack' => 'react', 'root_view' => 'ecommerce-storefront-inertia::app', 'entry' => 'resources/js/ecommerce-storefront.tsx', 'ssr' => true ] )
        ->and( config( 'artisanpack.ecommerce-storefront-inertia.auth.login_route' ) )->toBe( 'login' )
        ->and( config( 'artisanpack.ecommerce-storefront-inertia.catalog' ) )->toBe( [
            'per_page'          => 24,
            'per_page_values'   => [ 12, 24, 48 ],
            'default_sort'      => 'newest',
            'show_stock_count'  => false,
            'filter_attributes' => null,
            'description'       => null,
        ] )
        ->and( config( 'artisanpack.ecommerce-storefront-inertia.search.keyboard_shortcut' ) )->toBeTrue()
        ->and( config( 'artisanpack.ecommerce-storefront-inertia.reviews.per_page' ) )->toBe( 5 )
        ->and( config( 'artisanpack.ecommerce-storefront-inertia.related.limit' ) )->toBe( 4 )
        ->and( config( 'artisanpack.ecommerce-storefront-inertia.cart' ) )->toBe( [ 'after_add' => 'drawer', 'free_shipping_threshold' => null ] )
        ->and( config( 'artisanpack.ecommerce-storefront-inertia.product.variation_select_after' ) )->toBe( 8 )
        ->and( config( 'artisanpack.ecommerce-storefront-inertia.checkout' ) )->toBe( [ 'layout' => 'multi_step', 'terms_url' => null ] )
        ->and( config( 'artisanpack.ecommerce-storefront-inertia.order_lookup.link_ttl_minutes' ) )->toBe( 60 )
        ->and( config( 'artisanpack.ecommerce-storefront-inertia.payments.drivers' ) )->toBe( [] )
        ->and( config( 'artisanpack.ecommerce-storefront-inertia.performance.cache_ttl' ) )->toBe( 600 )
        ->and( config( 'artisanpack.ecommerce-storefront-inertia.visual_editor' ) )->toBe( [ 'blocks' => true, 'templates' => false ] );
} );

it( 'registers itself with the satellite registry', function (): void {
    $registry = $this->app->make( SatelliteRegistry::class );

    expect( $registry->has( 'artisanpack-ui/ecommerce-storefront-inertia' ) )->toBeTrue()
        ->and( $registry->isActive( 'artisanpack-ui/ecommerce-storefront-inertia' ) )->toBeTrue();

    $descriptor = $registry->get( 'artisanpack-ui/ecommerce-storefront-inertia' );

    expect( $descriptor->version )->toBe( EcommerceStorefrontInertiaServiceProvider::VERSION )
        ->and( $descriptor->configKeys )->toBe( [ 'artisanpack.ecommerce-storefront-inertia' ] )
        ->and( $descriptor->tables )->toBe( [] )
        ->and( $descriptor->migrationPaths )->toBe( [] );
} );

it( 'reports version 1.0.1', function (): void {
    expect( EcommerceStorefrontInertiaServiceProvider::VERSION )->toBe( '1.0.1' );
} );

it( 'registers the view namespace', function (): void {
    expect( $this->app['view']->getFinder()->getHints() )->toHaveKey( 'ecommerce-storefront-inertia' )
        ->and( view()->exists( 'ecommerce-storefront-inertia::app' ) )->toBeTrue();
} );

it( 'registers the publish tags', function ( string $tag ): void {
    expect( ServiceProvider::pathsToPublish( EcommerceStorefrontInertiaServiceProvider::class, $tag ) )->not->toBeEmpty();
} )->with( [ 'ecommerce-storefront-inertia-config', 'ecommerce-storefront-inertia-views', 'ecommerce-storefront-inertia-lang' ] );

it( 'publishes translations to the folder the Livewire storefront uses', function (): void {
    expect( array_values( ServiceProvider::pathsToPublish( EcommerceStorefrontInertiaServiceProvider::class, 'ecommerce-storefront-inertia-lang' ) ) )
        ->toBe( [ $this->app->langPath( 'vendor/ecommerce-storefront' ) ] );
} );

it( 'registers the install command', function (): void {
    expect( Artisan::all() )->toHaveKey( 'ecommerce-storefront-inertia:install' );
} );

it( 'registers the storefront Inertia middleware alias', function (): void {
    expect( app( 'router' )->getMiddleware()[ HandleStorefrontInertiaRequests::ALIAS ] ?? null )->toBe( HandleStorefrontInertiaRequests::class )
        ->and( HandleStorefrontInertiaRequests::ALIAS )->toBe( 'ecommerce-storefront.inertia' );
} );

it( 'registers the catalog route with the storefront middleware stack', function (): void {
    $route = Route::getRoutes()->getByName( 'artisanpack.ecommerce.storefront.catalog' );

    expect( $route )->not->toBeNull()
        ->and( $route->uri() )->toBe( 'shop' )
        ->and( $route->gatherMiddleware() )->toBe( [ 'web', HandleStorefrontInertiaRequests::class ] );
} );

it( 'registers its catalogues before any provider boots, so an early __() cannot cache a locale without them', function (): void {
    $translator = new Illuminate\Translation\Translator(
        new Illuminate\Translation\FileLoader( new Illuminate\Filesystem\Filesystem(), $this->app->langPath() ),
        'es',
    );
    $this->app->instance( 'translator', $translator );

    ( new EcommerceStorefrontInertiaServiceProvider( $this->app ) )->register();

    expect( $translator->get( 'Add to cart' ) )->toBe( json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/lang/es.json' ), true )['Add to cart'] )
        ->not->toBe( 'Add to cart' );
} );

it( 'ships the same translation keys in every locale', function (): void {
    $english = array_keys( json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/lang/en.json' ), true ) );
    sort( $english );

    foreach ( glob( dirname( __DIR__, 2 ) . '/lang/*.json' ) as $file ) {
        $keys = array_keys( json_decode( (string) file_get_contents( $file ), true ) );
        sort( $keys );

        expect( $keys )->toBe( $english, basename( $file ) . ' has different keys from en.json' );
    }
} );
