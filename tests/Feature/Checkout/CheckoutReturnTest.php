<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Services\CheckoutService;
use ArtisanPackUI\Ecommerce\ValueObjects\Address;
use ArtisanPackUI\Ecommerce\ValueObjects\PaymentSession;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CheckoutSession;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StrandedPayments;
use Money\Currency;
use Money\Money;
use Tests\Fixtures\Gateways\FakeClientGateway;

/**
 * A signed-in shopper's cart with a payment session (`fake_ps_1`) waiting
 * to be confirmed.
 *
 * @return array{cart: Cart, gateway: FakeClientGateway}
 */
function cartAwaitingPayment(): array
{
    test()->actingAs( makeUser( [ 'email' => 'ada@example.test' ] ) );

    checkoutShipping();
    $gateway  = checkoutGateway();
    $cart     = checkoutCart( [ makeProduct( 2000 ) ] );
    $checkout = app( CheckoutService::class );

    $checkout->setAddress( $cart, Address::fromArray( checkoutAddress() ) );
    $checkout->setShippingMethod( $cart, $checkout->shippingRates( $cart )->first()->id() );
    $checkout->setPaymentGateway( $cart, 'fake' );
    $checkout->createPaymentSession( $cart );

    return [ 'cart' => $cart->refresh(), 'gateway' => $gateway ];
}

/**
 * Visits the payment return route.
 *
 * @param  array<string, string>  $query  The provider's query string.
 *
 * @return Illuminate\Testing\TestResponse
 */
function paymentReturn( array $query = [] ): Illuminate\Testing\TestResponse
{
    keepCheckoutSession();

    return test()->get( checkoutRoute( 'checkout.return' ) . ( [] === $query ? '' : '?' . http_build_query( $query ) ) );
}

afterEach( function (): void {
    removeAllActions( 'ap.ecommerceStorefrontInertia.checkout.paymentMismatch' );
} );

it( 'sends a guest with an empty cart from the checkout page to the cart', function (): void {
    $this->get( checkoutRoute() )->assertRedirect( checkoutRoute( 'cart' ) )->assertHeader( 'X-Robots-Tag', 'noindex, nofollow' );
} );

it( 'sends a return with no payment to resume back to the checkout, privately', function (): void {
    $response = paymentReturn()
        ->assertRedirect( url( '/shop/checkout' ) )
        ->assertHeader( 'X-Robots-Tag', 'noindex, nofollow' );

    expect( $response->headers->get( 'Cache-Control' ) )->toContain( 'no-store' );
} );

it( 'places the order when the provider confirmed the payment of a reviewed checkout', function (): void {
    [ 'cart' => $cart, 'gateway' => $gateway ] = cartAwaitingPayment();
    $gateway->setStatus( 'fake_ps_1', PaymentSession::STATUS_SUCCEEDED );

    CheckoutSession::rememberReview( $cart, 'From the bank', false, null );

    paymentReturn( [ 'payment_intent' => 'fake_ps_1', 'redirect_status' => 'succeeded' ] )
        ->assertRedirect( checkoutStepUrl( 'payment' ) )
        ->assertSessionHas( CheckoutSession::RETURNED_KEY, [ 'reference' => 'fake_ps_1', 'total' => 2500 ] );

    keepCheckoutSession();
    $response = $this->get( checkoutRoute() . '?step=payment' );
    $order    = Order::query()->sole();

    expect( (string) $response->headers->get( 'Location' ) )->toBe( url( '/shop/orders/' . $order->id . '/confirmation' ) )
        ->and( $order )->payment_status->toBe( 'paid' )->customer_note->toBe( 'From the bank' )
        ->and( session()->has( CheckoutSession::RETURNED_KEY ) )->toBeFalse();
} );

it( 'keeps a confirmed payment for a checkout that still needs reviewing', function (): void {
    [ 'cart' => $cart, 'gateway' => $gateway ] = cartAwaitingPayment();
    $gateway->setStatus( 'fake_ps_1', PaymentSession::STATUS_SUCCEEDED );

    paymentReturn( [ 'payment_intent' => 'fake_ps_1' ] )->assertRedirect( checkoutStepUrl( 'payment' ) );

    expect( checkoutPage( 'payment' )['step'] )->toBe( 'review' )
        ->and( CheckoutSession::confirmed( $cart ) )->toBe( [ 'reference' => 'fake_ps_1', 'total' => 2500 ] );

    checkoutPost( 'review' )->assertSessionHasNoErrors()->assertRedirect( checkoutStepUrl( 'payment' ) );

    expect( checkoutPage()['payment']['confirmed'] )->toBeTrue()
        ->and( Order::query()->count() )->toBe( 0 );
} );

it( 'limits how often the return route asks the provider', function (): void {
    [ 'gateway' => $gateway ] = cartAwaitingPayment();
    config()->set( 'artisanpack.ecommerce.rate_limits.cart.mutate.per_cart', 1 );
    config()->set( 'artisanpack.ecommerce.rate_limits.cart.mutate.per_ip', 1 );

    paymentReturn();
    $before = $gateway->retrievals;

    paymentReturn()->assertRedirect( checkoutStepUrl( 'payment' ) );

    expect( $gateway->retrievals )->toBe( $before )
        ->and( flashedToasts()['Slow down'] ?? null )->toBe( 'Too many attempts. Try again in a moment.' );
} );

it( 'sends the shopper back to payment when the payment didn\'t go through', function ( string $status, string $description ): void {
    [ 'gateway' => $gateway ] = cartAwaitingPayment();
    $gateway->setStatus( 'fake_ps_1', $status );

    paymentReturn( [ 'reference' => 'fake_ps_1' ] )
        ->assertRedirect( checkoutStepUrl( 'payment' ) )
        ->assertSessionMissing( CheckoutSession::RETURNED_KEY );

    expect( flashedToasts() )->toBe( [ 'Your payment wasn\'t completed.' => $description ] );
} )->with( [
    'needs 3-D Secure' => [ PaymentSession::STATUS_REQUIRES_ACTION, 'Your bank needs you to confirm this payment. Try again.' ],
    'declined'         => [ PaymentSession::STATUS_REQUIRES_PAYMENT_METHOD, 'Try again or use another payment method.' ],
    'cancelled'        => [ PaymentSession::STATUS_CANCELED, 'Try again or use another payment method.' ],
] );

it( 'tells the shopper not to pay again when the confirmed payment was for an older total, and locks the checkout', function (): void {
    [ 'cart' => $cart, 'gateway' => $gateway ] = cartAwaitingPayment();

    $mismatches = [];
    addAction( 'ap.ecommerceStorefrontInertia.checkout.paymentMismatch', static function ( $cart, string $gatewayKey, string $reference ) use ( &$mismatches ): void {
        $mismatches[] = [ $gatewayKey, $reference ];
    }, 10, 3 );

    $gateway->sessions['fake_ps_1'] = new PaymentSession( 'fake', 'fake_ps_1', new Money( 100, new Currency( 'USD' ) ), status: PaymentSession::STATUS_SUCCEEDED );

    paymentReturn( [ 'payment_intent' => 'fake_ps_1' ] )
        ->assertRedirect( checkoutStepUrl( 'payment' ) )
        ->assertSessionMissing( CheckoutSession::RETURNED_KEY )
        ->assertSessionHas( StrandedPayments::SESSION_KEY, [ 'cart' => (int) $cart->id, 'reference' => 'fake_ps_1' ] );

    expect( flashedToasts() )->toBe( [ StrandedPayments::title() => StrandedPayments::message() ] )
        ->and( $mismatches )->toBe( [ [ 'fake', 'fake_ps_1' ] ] );

    $sessions = count( $gateway->sessions );

    $page = checkoutPage( 'payment' );

    expect( $page['payment']['setup'] )->toBeNull()
        ->and( $page['payment']['stranded'] )->not->toBeNull();

    checkoutPost( 'gateway', [ 'gateway' => 'fake' ] )->assertSessionHasErrors( 'payment' );

    expect( $gateway->sessions )->toHaveCount( $sessions )
        ->and( $cart->refresh()->payment_reference )->toBe( 'fake_ps_1' );
} );

it( 'tells the shopper not to pay again when they return from a payment the checkout replaced', function (): void {
    [ 'cart' => $cart, 'gateway' => $gateway ] = cartAwaitingPayment();

    StrandedPayments::remember( $cart, 'fake', 'fake_ps_0' );
    $gateway->sessions['fake_ps_0'] = new PaymentSession( 'fake', 'fake_ps_0', new Money( 100, new Currency( 'USD' ) ), status: PaymentSession::STATUS_SUCCEEDED );

    paymentReturn( [ 'payment_intent' => 'fake_ps_0' ] )
        ->assertRedirect( checkoutStepUrl( 'payment' ) )
        ->assertSessionHas( StrandedPayments::SESSION_KEY, [ 'cart' => (int) $cart->id, 'reference' => 'fake_ps_0' ] );

    expect( flashedToasts() )->toHaveKey( StrandedPayments::title() );
} );

it( 'refuses a return for another payment', function (): void {
    [ 'gateway' => $gateway ] = cartAwaitingPayment();
    $gateway->setStatus( 'fake_ps_1', PaymentSession::STATUS_SUCCEEDED );

    paymentReturn( [ 'payment_intent' => 'pi_someone_else' ] )
        ->assertRedirect( checkoutStepUrl( 'payment' ) )
        ->assertSessionMissing( CheckoutSession::RETURNED_KEY );

    expect( flashedToasts() )->toHaveKey( 'That payment doesn\'t belong to this checkout.' );
} );

it( 'says so when the provider can\'t be reached', function (): void {
    [ 'gateway' => $gateway ] = cartAwaitingPayment();
    $gateway->failRetrieval   = true;

    paymentReturn()->assertRedirect( checkoutStepUrl( 'payment' ) );

    expect( flashedToasts() )->toHaveKey( 'We couldn\'t check your payment.' );
} );

it( 'ignores a returned payment the cart has since replaced', function (): void {
    [ 'cart' => $cart ] = cartAwaitingPayment();

    CheckoutSession::returnConfirmed( 'fake_ps_0', (int) $cart->total_amount );

    expect( checkoutPage( 'payment' )['step'] )->toBe( 'review' )
        ->and( CheckoutSession::confirmed( $cart ) )->toBeNull();
} );
