<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Registries\SettingsRegistry;
use ArtisanPackUI\Ecommerce\Settings\SettingsRepository;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CheckoutLayout;

it( 'takes the layout from config, then the store setting over it', function (): void {
    expect( CheckoutLayout::current() )->toBe( CheckoutLayout::MULTI_STEP );

    config()->set( 'artisanpack.ecommerce-storefront-inertia.checkout.layout', CheckoutLayout::SINGLE_PAGE );

    expect( CheckoutLayout::current() )->toBe( CheckoutLayout::SINGLE_PAGE );

    app( SettingsRepository::class )->update( 'checkout', [ CheckoutLayout::LAYOUT_SETTING => CheckoutLayout::MULTI_STEP ] );

    expect( CheckoutLayout::current() )->toBe( CheckoutLayout::MULTI_STEP )
        ->and( CheckoutLayout::resolve( CheckoutLayout::SINGLE_PAGE ) )->toBe( CheckoutLayout::SINGLE_PAGE )
        ->and( CheckoutLayout::resolve( 'nonsense' ) )->toBe( CheckoutLayout::MULTI_STEP );
} );

it( 'falls back to multi-step for an unknown layout', function (): void {
    config()->set( 'artisanpack.ecommerce-storefront-inertia.checkout.layout', 'carousel' );

    expect( CheckoutLayout::current() )->toBe( CheckoutLayout::MULTI_STEP );
} );

it( 'offers the layout and terms page on the admin\'s checkout settings', function (): void {
    $settings = app( SettingsRegistry::class );

    expect( $settings->definition( CheckoutLayout::LAYOUT_SETTING ) )
        ->group->toBe( 'checkout' )
        ->type->toBe( 'select' )
        ->and( $settings->definition( CheckoutLayout::LAYOUT_SETTING )->options() )->toHaveKeys( [ CheckoutLayout::MULTI_STEP, CheckoutLayout::SINGLE_PAGE ] )
        ->and( $settings->definition( CheckoutLayout::LAYOUT_SETTING )->configKey() )->toBe( 'artisanpack.ecommerce-storefront-inertia.checkout.layout' )
        ->and( $settings->definition( CheckoutLayout::TERMS_SETTING ) )->group->toBe( 'checkout' )
        ->and( $settings->definition( CheckoutLayout::TERMS_SETTING )->configKey() )->toBe( 'artisanpack.ecommerce-storefront-inertia.checkout.terms_url' );
} );

it( 'accepts the same terms pages in the admin setting as at checkout', function ( string $url, bool $allowed ): void {
    $rules = app( SettingsRegistry::class )->definition( CheckoutLayout::TERMS_SETTING )->rules();

    config()->set( 'artisanpack.ecommerce-storefront-inertia.checkout.terms_url', $url );

    expect( validator( [ 'value' => $url ], [ 'value' => $rules ] )->passes() )->toBe( $allowed )
        ->and( CheckoutLayout::termsUrl() )->toBe( $allowed ? $url : null );
} )->with( [
    'site path'          => [ '/terms', true ],
    'https URL'          => [ 'https://shop.test/terms', true ],
    'http URL'           => [ 'http://shop.test/terms', true ],
    'protocol-relative'  => [ '//evil.test/terms', false ],
    'backslash relative' => [ '/\\evil.test/terms', false ],
    'javascript'         => [ 'javascript:alert(1)', false ],
    'relative path'      => [ 'terms', false ],
] );
