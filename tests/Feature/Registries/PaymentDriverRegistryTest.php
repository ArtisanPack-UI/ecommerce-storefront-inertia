<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\ValueObjects\PaymentSession;
use ArtisanPackUI\EcommerceStorefrontInertia\EcommerceStorefrontInertiaServiceProvider;
use ArtisanPackUI\EcommerceStorefrontInertia\Registries\PaymentDriverRegistry;
use Money\Currency;
use Money\Money;

/**
 * A payment session for the props callables.
 *
 * @return PaymentSession
 */
function driverSession(): PaymentSession
{
    return new PaymentSession( 'fake', 'fake_ps_1', new Money( 2500, new Currency( 'USD' ) ), clientSecret: 'fake_ps_1_secret' );
}

/**
 * Runs the provider's driver registration again.
 *
 * @return void
 */
function registerDriversAgain(): void
{
    $provider = new EcommerceStorefrontInertiaServiceProvider( app() );
    ( fn () => $this->registerPaymentDrivers() )->call( $provider );
}

it( 'registers the core drivers under their client component keys', function (): void {
    expect( app( PaymentDriverRegistry::class )->all() )->toMatchArray( [
        'redirect'               => 'redirect',
        'stripe-payment-element' => 'stripe-payment-element',
    ] );
} );

it( 'turns a redirect gateway\'s config into a safe redirect URL', function ( mixed $url, ?string $expected ): void {
    expect( app( PaymentDriverRegistry::class )->props( 'redirect', [ 'redirect_url' => $url ], Cart::factory()->make(), driverSession() ) )
        ->toBe( [ 'redirectUrl' => $expected ] );
} )->with( [
    'https'      => [ 'https://pay.example.test/s/1', 'https://pay.example.test/s/1' ],
    'http'       => [ 'http://pay.example.test/s/1', 'http://pay.example.test/s/1' ],
    'javascript' => [ 'javascript:alert(1)', null ],
    'data'       => [ 'data:text/html,hi', null ],
    'missing'    => [ null, null ],
] );

it( 'gives the Stripe Payment Element what Stripe.js needs, and no more', function (): void {
    $props = app( PaymentDriverRegistry::class )->props( 'stripe-payment-element', [
        'driver'          => 'stripe-payment-element',
        'publishable_key' => ' pk_test_1 ',
        'client_secret'   => 'pi_1_secret',
        'secret_key'      => 'sk_live_never',
        'options'         => [ 'locale' => 'fr', 'appearance' => [ 'theme' => 'night' ] ],
    ], Cart::factory()->make(), driverSession() );

    expect( $props )->toBe( [
        'available'      => true,
        'publishableKey' => 'pk_test_1',
        'clientSecret'   => 'pi_1_secret',
        'locale'         => 'fr',
        'appearance'     => [ 'theme' => 'night' ],
        'returnUrl'      => url( '/shop/checkout/return' ),
    ] );

    expect( app( PaymentDriverRegistry::class )->props( 'stripe-payment-element', [], Cart::factory()->make(), driverSession() ) )
        ->toMatchArray( [ 'available' => false, 'locale' => 'auto' ] );
} );

it( 'lets a satellite register (or replace) a driver, with its own props', function (): void {
    $registry = app( PaymentDriverRegistry::class );

    $registry->register( 'paypal-buttons', 'paypal-buttons', static fn ( array $config, Cart $cart, PaymentSession $session ): array => [ 'clientId' => $config['client_id'] ?? null, 'reference' => $session->reference ] );
    $registry->register( 'redirect', 'my-redirect' );

    expect( $registry->has( 'paypal-buttons' ) )->toBeTrue()
        ->and( $registry->component( 'paypal-buttons' ) )->toBe( 'paypal-buttons' )
        ->and( $registry->props( 'paypal-buttons', [ 'client_id' => 'abc', 'secret' => 'x' ], Cart::factory()->make(), driverSession() ) )->toBe( [ 'clientId' => 'abc', 'reference' => 'fake_ps_1' ] )
        ->and( $registry->component( 'redirect' ) )->toBe( 'my-redirect' )
        ->and( $registry->props( 'redirect', [ 'redirect_url' => 'javascript:x' ], Cart::factory()->make(), driverSession() ) )->toBe( [ 'redirect_url' => 'javascript:x' ] )
        ->and( $registry->component( 'square-web-payments' ) )->toBeNull()
        ->and( $registry->has( 'square-web-payments' ) )->toBeFalse();
} );

it( 'refuses an empty driver or component', function ( string $driver, string $component ): void {
    app( PaymentDriverRegistry::class )->register( $driver, $component );
} )->with( [
    'driver'    => [ ' ', 'component' ],
    'component' => [ 'driver', '' ],
] )->throws( InvalidArgumentException::class );

it( 'registers the drivers listed in config, over the core ones', function (): void {
    config()->set( 'artisanpack.ecommerce-storefront-inertia.payments.drivers', [
        'square-web-payments' => 'square-card',
        'redirect'            => 'host-redirect',
        ''                    => 'ignored',
        'bad'                 => [ 'not-a-string' ],
    ] );

    registerDriversAgain();

    $registry = app( PaymentDriverRegistry::class );

    expect( $registry->component( 'square-web-payments' ) )->toBe( 'square-card' )
        ->and( $registry->component( 'redirect' ) )->toBe( 'host-redirect' )
        ->and( $registry->component( 'stripe-payment-element' ) )->toBe( 'stripe-payment-element' )
        ->and( $registry->has( 'bad' ) )->toBeFalse()
        ->and( $registry->has( '' ) )->toBeFalse();
} );

it( 'leaves a driver a satellite registered first in place', function (): void {
    $registry = app( PaymentDriverRegistry::class );
    $registry->register( 'stripe-payment-element', 'satellite-stripe' );

    registerDriversAgain();

    expect( $registry->component( 'stripe-payment-element' ) )->toBe( 'satellite-stripe' );
} );
