<?php

declare( strict_types=1 );

use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontSsr;
use Inertia\Ssr\Gateway;
use Inertia\Ssr\Response as SsrResponse;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Binds an SSR gateway that renders while `inertia.ssr.enabled` is on, and
 * records the pages it was asked for.
 */
function fakeSsrGateway(): object
{
    $gateway = new class () implements Gateway {
        /** @var array<int, array<string, mixed>> */
        public array $pages = [];

        public function dispatch( array $page ): ?SsrResponse
        {
            if ( ! (bool) config( 'inertia.ssr.enabled', true ) ) {
                return null;
            }

            $this->pages[] = $page;

            return new SsrResponse( '<title inertia data-inertia>SSR title</title><meta name="description" content="SSR description" inertia data-inertia>', '<div id="app" data-server-rendered="true">SSR body</div>' );
        }
    };

    app()->instance( Gateway::class, $gateway );

    return $gateway;
}

it( 'prints the SSR server\'s head and body, and not its own tags, when SSR renders the page', function (): void {
    $gateway = fakeSsrGateway();

    $html = (string) $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )->assertOk()->getContent();

    expect( $html )->toContain( '<title inertia data-inertia>SSR title</title>' )
        ->toContain( 'SSR body' )
        ->and( substr_count( $html, '<title' ) )->toBe( 1 )
        ->and( substr_count( $html, 'name="description"' ) )->toBe( 1 )
        ->and( $html )->not->toContain( 'rel="canonical"' )
        ->and( $gateway->pages )->not->toBeEmpty()
        ->and( $gateway->pages[0]['component'] )->toBe( 'EcommerceStorefront/Catalog/Index' );
} );

it( 'prints its own tags when the SSR server renders nothing', function (): void {
    config()->set( 'inertia.ssr.enabled', false );
    fakeSsrGateway();

    $html = (string) $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )->getContent();

    expect( $html )->toContain( '<title inertia data-inertia>Shop · ' )
        ->toContain( 'rel="canonical"' )
        ->not->toContain( 'SSR body' );
} );

it( 'keeps storefront pages client-rendered when the storefront opts out of SSR', function (): void {
    config()->set( 'artisanpack.ecommerce-storefront-inertia.inertia.ssr', false );
    config()->set( 'inertia.ssr.enabled', true );
    $gateway = fakeSsrGateway();

    $html = (string) $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )->assertOk()->getContent();

    expect( $html )->not->toContain( 'SSR body' )
        ->toContain( '<title inertia data-inertia>Shop · ' )
        ->and( $gateway->pages )->toBe( [] )
        // Put back for the rest of the app once the storefront page is rendered.
        ->and( config( 'inertia.ssr.enabled' ) )->toBeTrue();
} );

it( 'sends the translations in the props of a full page load SSR may render', function (): void {
    config()->set( 'inertia.ssr.enabled', true );
    config()->set( 'inertia.ssr.ensure_bundle_exists', false );
    app()->setLocale( 'fr' );

    expect( StorefrontSsr::mayRender( request() ) )->toBeTrue();

    $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceStorefront.translations.Shop', __( 'Shop' ) ) );
} );

it( 'leaves the translations out of Inertia visits and pages SSR can\'t render', function ( array $config, array $headers ): void {
    config()->set( $config );
    app()->setLocale( 'fr' );

    $response = $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ), $headers )->assertOk();
    $props    = [] === $headers ? $response->viewData( 'page' )['props'] : $response->json( 'props' );

    expect( $props['ecommerceStorefront'] )->toHaveKey( 'seo' )->not->toHaveKey( 'translations' );
} )->with( [
    'an Inertia visit'     => [ [ 'inertia.ssr.enabled' => true, 'inertia.ssr.ensure_bundle_exists' => false ], [ 'X-Inertia' => 'true' ] ],
    'no SSR bundle'        => [ [ 'inertia.ssr.enabled' => true, 'inertia.ssr.ensure_bundle_exists' => true ], [] ],
    'SSR off'              => [ [ 'inertia.ssr.enabled' => false, 'inertia.ssr.ensure_bundle_exists' => false ], [] ],
    'storefront opted out' => [ [ 'inertia.ssr.enabled' => true, 'inertia.ssr.ensure_bundle_exists' => false, 'artisanpack.ecommerce-storefront-inertia.inertia.ssr' => false ], [] ],
] );
