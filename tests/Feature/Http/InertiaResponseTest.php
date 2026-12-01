<?php

declare( strict_types=1 );

use ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Inertia\Testing\AssertableInertia as Assert;

it( 'renders the catalog page to guests', function (): void {
    $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page->component( 'EcommerceStorefront/Catalog/Index' ) );
} );

it( 'shares the storefront props with every page', function (): void {
    $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertInertia( fn ( Assert $page ) => $page
            ->component( 'EcommerceStorefront/Catalog/Index' )
            ->where( 'ecommerceStorefront.locale', 'en' )
            ->where( 'ecommerceStorefront.direction', 'ltr' )
            ->where( 'ecommerceStorefront.routes.storefront.namePrefix', 'artisanpack.ecommerce.storefront.' )
            ->where( 'ecommerceStorefront.routes.storefront.base', route( 'artisanpack.ecommerce.storefront.catalog' ) )
            ->where( 'ecommerceStorefront.routes.account.namePrefix', 'artisanpack.ecommerce.account.' )
            ->where( 'ecommerceStorefront.routes.account.base', route( 'artisanpack.ecommerce.account.dashboard' ) )
            ->where( 'ecommerceStorefront.toasts', [] ) );
} );

it( 'shares right-to-left direction for a locale in rtl_locales', function (): void {
    app()->setLocale( 'ar' );

    $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'ecommerceStorefront.locale', 'ar' )
            ->where( 'ecommerceStorefront.direction', 'rtl' ) );
} );

it( 'follows the rtl_locales config', function (): void {
    config()->set( 'artisanpack.ecommerce-storefront-inertia.storefront.rtl_locales', [ 'de' ] );
    app()->setLocale( 'ar' );

    $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceStorefront.direction', 'ltr' ) );
} );

it( 'hands queued toasts to the next page, once', function (): void {
    Route::middleware( 'web' )->get( 'queue-toast', static function () {
        Toasts::success( 'Added to cart', 'Linen shirt' );

        return redirect()->route( 'artisanpack.ecommerce.storefront.catalog' );
    } );

    $this->get( 'queue-toast' )->assertRedirect();

    $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceStorefront.toasts', [
            [ 'title' => 'Added to cart', 'description' => 'Linen shirt', 'color' => 'success' ],
        ] ) );

    $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceStorefront.toasts', [] ) );
} );

it( 'lets the sharedProps filter add props', function (): void {
    addFilter( 'ap.ecommerceStorefrontInertia.sharedProps', static fn ( array $props ): array => $props + [ 'loyalty' => [ 'enabled' => true ] ] );

    try {
        $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
            ->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceStorefront.loyalty.enabled', true ) );
    } finally {
        removeAllFilters( 'ap.ecommerceStorefrontInertia.sharedProps' );
    }
} );

it( 'renders the first visit into the storefront root view with the locale, direction and translations', function (): void {
    app()->setLocale( 'es' );

    $html = $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertOk()
        ->getContent();

    expect( $html )->toContain( '<html lang="es" dir="ltr">' )
        ->toContain( '<body class="ec-storefront">' )
        ->toContain( '<script type="application/json" id="ecommerce-storefront-translations">' )
        ->toContain( 'EcommerceStorefront\/Catalog\/Index' );

    preg_match( '#<script type="application/json" id="ecommerce-storefront-translations">(.*?)</script>#s', $html, $match );

    expect( json_decode( $match[1], true ) )->toHaveKey( 'Add to cart' )
        ->and( json_decode( $match[1], true )['Add to cart'] )->toBe( json_decode( (string) file_get_contents( dirname( __DIR__, 3 ) . '/lang/es.json' ), true )['Add to cart'] );
} );

it( 'renders an Arabic first visit right to left', function (): void {
    app()->setLocale( 'ar' );

    $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertOk()
        ->assertSee( '<html lang="ar" dir="rtl">', false );
} );

it( 'passes the configured Vite entry through the viteEntries filter', function (): void {
    config()->set( 'artisanpack.ecommerce-storefront-inertia.inertia.entry', 'resources/js/shop.ts' );

    $received = null;

    addFilter( 'ap.ecommerceStorefrontInertia.layout.viteEntries', static function ( array $entries ) use ( &$received ): array {
        $received = $entries;

        return [ ...$entries, 'resources/css/host.css' ];
    } );

    try {
        $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )->assertOk();
    } finally {
        removeAllFilters( 'ap.ecommerceStorefrontInertia.layout.viteEntries' );
    }

    expect( $received )->toBe( [ 'resources/js/shop.ts' ] );
} );

it( 'uses the configured root view', function (): void {
    View::addLocation( dirname( __DIR__, 2 ) . '/Fixtures/views' );
    config()->set( 'artisanpack.ecommerce-storefront-inertia.inertia.root_view', 'host-root' );

    $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertOk()
        ->assertSee( 'data-host-root', false );
} );

it( 'answers Inertia visits with page JSON, not the root view', function (): void {
    $response = $this->withHeaders( [ 'X-Inertia' => 'true', 'X-Inertia-Version' => '' ] )
        ->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertOk()
        ->assertHeader( 'X-Inertia', 'true' );

    expect( $response->json( 'component' ) )->toBe( 'EcommerceStorefront/Catalog/Index' )
        ->and( $response->getContent() )->not->toContain( 'ecommerce-storefront-translations' );
} );
