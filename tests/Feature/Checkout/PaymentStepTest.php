<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Checkout\CheckoutState;
use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductPrice;
use ArtisanPackUI\Ecommerce\Registries\PaymentGatewayRegistry;
use ArtisanPackUI\Ecommerce\Services\CheckoutService;
use ArtisanPackUI\Ecommerce\Services\StorefrontCartService;
use ArtisanPackUI\Ecommerce\ValueObjects\PaymentSession;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CheckoutSession;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StrandedPayments;
use Tests\Fixtures\Gateways\FakeGateway;

beforeEach( function (): void {
    checkoutShipping( [ 'Standard' => 500 ] );
} );

afterEach( function (): void {
    removeAllFilters( 'ap.ecommerce.checkout.canTransitionTo' );
    removeAllActions( 'ap.ecommerceStorefrontInertia.checkout.beforePlaceOrder' );
    removeAllActions( 'ap.ecommerceStorefrontInertia.checkout.paymentMismatch' );
    removeAllFilters( 'ap.ecommerceStorefrontInertia.checkout.paymentMethod' );
} );

it( 'chooses the only gateway, sets up its payment, and names its driver', function (): void {
    $gateway = checkoutGateway();
    $cart    = checkoutCart( [ makeProduct( 2000 ) ] );

    $page = checkoutAtPaymentStep();

    expect( $page['forms']['gateway'] )->toBe( 'fake' )
        ->and( $page['payment']['methods'] )->toBe( [ [ 'key' => 'fake', 'label' => 'Fake card', 'description' => null, 'icon' => null ] ] )
        ->and( $page['payment']['setup'] )->toMatchArray( [ 'gateway' => 'fake', 'label' => 'Fake card', 'reference' => 'fake_ps_1', 'driver' => 'fake-driver', 'component' => 'fake-driver' ] )
        ->and( $page['payment']['setup']['props'] )->toMatchArray( [ 'driver' => 'fake-driver', 'client_secret' => 'fake_ps_1_secret' ] )
        ->and( $page['payment']['token'] )->toBeString()
        ->and( $page['payment']['required'] )->toBeTrue()
        ->and( $page['status']['announcement'] )->toBe( 'Step 5 of 5: Payment' )
        ->and( $gateway->contexts[0]['return_url'] )->toBe( url( '/shop/checkout/return' ) )
        ->and( $cart->refresh() )
        ->payment_gateway_key->toBe( 'fake' )
        ->payment_reference->toBe( 'fake_ps_1' )
        ->checkout_state->toBe( CheckoutState::PAYMENT_PENDING );
} );

it( 'reuses the payment session when the shopper comes back', function (): void {
    $gateway = checkoutGateway();
    checkoutCart();

    checkoutAtPaymentStep();

    $page = checkoutPage();

    expect( $page['step'] )->toBe( 'payment' )
        ->and( $page['payment']['setup']['reference'] )->toBe( 'fake_ps_1' )
        ->and( $gateway->sessions )->toHaveCount( 1 );
} );

it( 'lets the shopper choose between gateways', function (): void {
    checkoutGateway( 'fake', 'Fake card' );
    checkoutGateway( 'other', 'Other wallet' );
    $cart = checkoutCart();

    $page = checkoutAtPaymentStep();

    expect( $page['forms']['gateway'] )->toBe( '' )
        ->and( $page['payment']['setup'] )->toBeNull()
        ->and( array_column( $page['payment']['methods'], 'label' ) )->toBe( [ 'Fake card', 'Other wallet' ] );

    checkoutPost( 'gateway', [ 'gateway' => 'other' ] )->assertSessionHasNoErrors()->assertRedirect( checkoutStepUrl( 'payment' ) );

    expect( checkoutPage()['payment']['setup']['reference'] )->toBe( 'other_ps_1' );

    checkoutPost( 'gateway', [ 'gateway' => 'fake' ] );

    expect( checkoutPage()['payment']['setup']['reference'] )->toBe( 'fake_ps_1' )
        ->and( $cart->refresh() )->payment_gateway_key->toBe( 'fake' )->payment_reference->toBe( 'fake_ps_1' );
} );

it( 'describes the payment methods through the filter', function (): void {
    checkoutGateway();
    checkoutCart();

    addFilter( 'ap.ecommerceStorefrontInertia.checkout.paymentMethod', static fn ( array $details, string $key ): array => 'fake' === $key ? [ 'description' => ' Visa, Mastercard ', 'icon' => 'credit-card' ] : $details, 10, 2 );

    expect( checkoutAtPaymentStep()['payment']['methods'][0] )->toMatchArray( [ 'description' => 'Visa, Mastercard', 'icon' => 'credit-card' ] );
} );

it( 'refuses a gateway that isn\'t on offer', function (): void {
    checkoutGateway( 'fake' );
    checkoutGateway( 'other' );
    checkoutCart();

    checkoutAtPaymentStep();

    checkoutPost( 'gateway', [ 'gateway' => 'nope' ] )->assertSessionHasErrors( [ 'gateway' => 'Choose a payment method.' ] );

    expect( checkoutPage()['payment']['setup'] )->toBeNull();
} );

it( 'hides a gateway whose payment UI can\'t be shown', function (): void {
    checkoutGateway( 'fake', 'Fake card' );
    checkoutGateway( 'mystery', 'Mystery pay', 'unknown-driver' );
    $cart = checkoutCart();

    checkoutAtPaymentStep();

    checkoutPost( 'gateway', [ 'gateway' => 'mystery' ] )->assertSessionHasErrors( [ 'gateway' => 'This payment method isn\'t available.' ] );

    $page = checkoutPage();

    expect( CheckoutSession::hiddenGateways( $cart ) )->toBe( [ 'mystery' ] )
        ->and( array_column( $page['payment']['methods'], 'label' ) )->toBe( [ 'Fake card' ] )
        ->and( $page['payment']['setup']['label'] )->toBe( 'Fake card' );
} );

it( 'says so when no gateway can take the payment', function (): void {
    checkoutGateway( 'mystery', 'Mystery pay', 'unknown-driver' );
    $cart = checkoutCart();

    $page = checkoutAtPaymentStep();

    expect( $page['problems'] )->toBe( [ 'gateway' => 'This payment method isn\'t available.' ] )
        ->and( CheckoutSession::hiddenGateways( $cart ) )->toBe( [ 'mystery' ] );
} );

it( 'offers no payment methods when the store has none', function (): void {
    checkoutCart();

    $page = checkoutAtPaymentStep();

    expect( $page['payment']['methods'] )->toBe( [] )
        ->and( $page['payment']['setup'] )->toBeNull();
} );

it( 'sets a redirect gateway up with the redirect driver and a safe URL', function ( ?string $url, ?string $expected ): void {
    app( PaymentGatewayRegistry::class )->register( 'hosted', new FakeGateway( 'hosted', 'Hosted pay', $url ) );
    checkoutCart();

    $setup = checkoutAtPaymentStep()['payment']['setup'];

    expect( $setup )->toMatchArray( [ 'driver' => 'redirect', 'component' => 'redirect', 'label' => 'Hosted pay' ] )
        ->and( $setup['props'] )->toBe( [ 'redirectUrl' => $expected ] );
} )->with( [
    'https'      => [ 'https://pay.example.test/session/1', 'https://pay.example.test/session/1' ],
    'javascript' => [ 'javascript:alert(1)', null ],
] );

it( 'places the order once the driver confirms the payment', function (): void {
    $gateway = checkoutGateway();
    $cart    = checkoutCart( [ makeProduct( 2000 ) ] );

    $page = checkoutAtPaymentStep();

    payAtCheckout( $page, $gateway )->assertSessionHasNoErrors();

    $order = Order::query()->sole();

    expect( $cart->refresh()->completed_order_id )->toBe( $order->id )
        ->and( $gateway->captures )->toBe( 1 );
} );

it( 'refuses a confirmation the gateway doesn\'t back up', function ( bool $providerDown ): void {
    $gateway = checkoutGateway();
    $cart    = checkoutCart();

    $page                   = checkoutAtPaymentStep();
    $gateway->failRetrieval = $providerDown;

    checkoutPost( 'payment.confirmed', [ 'reference' => 'fake_ps_1', 'token' => $page['payment']['token'] ] )
        ->assertRedirect( checkoutStepUrl( 'payment' ) )
        ->assertSessionHasErrors( [ 'gateway' => 'Your payment couldn\'t be confirmed. Try again.' ] );

    expect( CheckoutSession::confirmed( $cart ) )->toBeNull()
        ->and( Order::query()->count() )->toBe( 0 );
} )->with( [ 'not paid' => [ false ], 'provider down' => [ true ] ] );

it( 'strands a payment confirmed for an older total instead of asking the shopper to pay again', function (): void {
    $gateway = checkoutGateway();
    $cart    = checkoutCart( [ makeProduct( 2000 ) ] );

    $mismatches = [];
    addAction( 'ap.ecommerceStorefrontInertia.checkout.paymentMismatch', static function ( $cart, string $gatewayKey, string $reference, PaymentSession $session ) use ( &$mismatches ): void {
        $mismatches[] = [ $gatewayKey, $reference, (int) $session->amount->getAmount() ];
    }, 10, 4 );

    $page = checkoutAtPaymentStep();

    // Another tab adds to the cart; this tab's form still pays $25.
    app( StorefrontCartService::class )->updateItem( $cart, $cart->items()->sole(), 2 );
    $gateway->setStatus( 'fake_ps_1', PaymentSession::STATUS_SUCCEEDED );

    checkoutPost( 'payment.confirmed', [ 'reference' => 'fake_ps_1', 'token' => $page['payment']['token'] ] )
        ->assertSessionHasErrors( [ 'payment' => StrandedPayments::message() ] )
        ->assertSessionDoesntHaveErrors( 'gateway' );

    expect( $mismatches )->toBe( [ [ 'fake', 'fake_ps_1', 2500 ] ] )
        ->and( session( StrandedPayments::SESSION_KEY ) )->toBe( [ 'cart' => (int) $cart->id, 'reference' => 'fake_ps_1' ] );

    // Nothing sets up another payment: not the gateway, a step, or a reload.
    checkoutPost( 'gateway', [ 'gateway' => 'fake' ] )->assertSessionHasErrors( [ 'payment' => StrandedPayments::message() ] );
    checkoutPost( 'shipping', [ 'rate' => 'x' ] )->assertRedirect( checkoutStepUrl( 'payment' ) );

    $reloaded = checkoutPage( 'shipping' );

    expect( $reloaded['step'] )->toBe( 'payment' )
        ->and( $reloaded['payment']['setup'] )->toBeNull()
        ->and( $reloaded['payment']['stranded'] )->toBe( [ 'title' => StrandedPayments::title(), 'message' => StrandedPayments::message() ] )
        ->and( $gateway->sessions )->toHaveCount( 1 )
        ->and( $cart->refresh()->payment_reference )->toBe( 'fake_ps_1' )
        ->and( Order::query()->count() )->toBe( 0 )
        ->and( $mismatches )->toHaveCount( 1 );
} );

it( 'strands a payment the shopper made before a reload instead of replacing it', function (): void {
    $gateway = checkoutGateway();
    $cart    = checkoutCart( [ makeProduct( 2000 ) ] );

    checkoutAtPaymentStep();

    app( StorefrontCartService::class )->updateItem( $cart, $cart->items()->sole(), 2 );
    $gateway->setStatus( 'fake_ps_1', PaymentSession::STATUS_SUCCEEDED );

    $page = checkoutPage();

    expect( $page['step'] )->toBe( 'payment' )
        ->and( $page['payment']['setup'] )->toBeNull()
        ->and( $page['payment']['stranded']['title'] )->toBe( StrandedPayments::title() )
        ->and( $gateway->sessions )->toHaveCount( 1 )
        ->and( $cart->refresh()->payment_reference )->toBe( 'fake_ps_1' );
} );

it( 'strands a confirmed payment for a session the cart has since replaced', function (): void {
    $gateway = checkoutGateway();
    $cart    = checkoutCart( [ makeProduct( 2000 ) ] );

    $page = checkoutAtPaymentStep();

    // Another tab changed the cart and set up a new session.
    app( StorefrontCartService::class )->updateItem( $cart, $cart->items()->sole(), 2 );
    app( CheckoutService::class )->createPaymentSession( $cart->refresh() );
    $gateway->setStatus( 'fake_ps_1', PaymentSession::STATUS_SUCCEEDED );

    expect( $cart->refresh()->payment_reference )->toBe( 'fake_ps_2' );

    checkoutPost( 'payment.confirmed', [ 'reference' => 'fake_ps_1', 'token' => $page['payment']['token'] ] )
        ->assertSessionHasErrors( [ 'payment' => StrandedPayments::message() ] );

    expect( StrandedPayments::for( $cart ) )->toBe( 'fake_ps_1' );
} );

it( 'keeps a payment the gateway confirmed when placing the order fails, and locks the earlier steps', function (): void {
    $gateway = checkoutGateway();
    $cart    = checkoutCart( [ makeProduct( 2000 ) ] );

    $page = checkoutAtPaymentStep();

    addAction( 'ap.ecommerceStorefrontInertia.checkout.beforePlaceOrder', static function (): void {
        throw new RuntimeException( 'A listener broke.' );
    } );

    payAtCheckout( $page, $gateway )->assertSessionHasErrors( [ 'payment' => 'We couldn\'t place your order. Try again in a moment.' ] );

    expect( CheckoutSession::confirmed( $cart ) )->toBe( [ 'reference' => 'fake_ps_1', 'total' => 2500 ] );

    // The browser reporting a failure doesn't drop it: the gateway says it's paid.
    checkoutPost( 'payment.failed' );

    expect( CheckoutSession::confirmed( $cart ) )->toBe( [ 'reference' => 'fake_ps_1', 'total' => 2500 ] );

    checkoutPost( 'shipping', [ 'rate' => 'x' ] )->assertSessionHasErrors( [ 'payment' => 'Your payment is confirmed. Contact us to change this order.' ] );
    checkoutPost( 'gateway', [ 'gateway' => 'other' ] )->assertSessionHasErrors( 'payment' );

    $reloaded = checkoutPage( 'shipping' );

    expect( $reloaded['step'] )->toBe( 'payment' )
        ->and( $reloaded['payment']['confirmed'] )->toBeTrue()
        ->and( $reloaded['payment']['setup']['reference'] )->toBe( 'fake_ps_1' )
        ->and( $gateway->sessions )->toHaveCount( 1 );
} );

it( 'throttles payment confirmations', function (): void {
    $gateway = checkoutGateway();
    checkoutCart();

    $page = checkoutAtPaymentStep();

    config()->set( 'artisanpack.ecommerce.rate_limits.cart.mutate.per_cart', 3 );

    $before = $gateway->retrievals;

    foreach ( range( 1, 5 ) as $attempt ) {
        checkoutPost( 'payment.confirmed', [ 'reference' => 'fake_ps_1', 'token' => $page['payment']['token'] ] );
    }

    expect( $gateway->retrievals - $before )->toBeLessThan( 5 )
        ->and( flashedToasts() )->toHaveKey( 'Slow down' );
} );

it( 'offers "Place order" for a payment confirmed before a reload', function (): void {
    $gateway = checkoutGateway();
    checkoutCart( [ makeProduct( 2000 ) ] );

    checkoutAtPaymentStep();
    $gateway->setStatus( 'fake_ps_1', PaymentSession::STATUS_SUCCEEDED );

    $page = checkoutPage();

    expect( $page['step'] )->toBe( 'payment' )
        ->and( $page['payment']['confirmed'] )->toBeTrue();

    checkoutPost( 'place', [ 'token' => $page['payment']['token'] ] )->assertSessionHasNoErrors();

    expect( Order::query()->count() )->toBe( 1 )
        ->and( $gateway->sessions )->toHaveCount( 1 );
} );

it( 'sets the payment up again when the cart changes on the payment step', function (): void {
    $gateway = checkoutGateway();
    $cart    = checkoutCart( [ makeProduct( 2000 ) ] );

    checkoutAtPaymentStep();

    app( StorefrontCartService::class )->updateItem( $cart, $cart->items()->sole(), 2 );

    $reference = (string) checkoutPage( 'payment' )['payment']['setup']['reference'];

    expect( $reference )->not->toBe( 'fake_ps_1' )
        ->and( (int) $gateway->sessions[ $reference ]->amount->getAmount() )->toBe( 4500 )
        ->and( $cart->refresh()->payment_reference )->toBe( $reference );
} );

it( 'ignores a confirmation for another payment', function (): void {
    checkoutGateway();
    $cart = checkoutCart();

    $page = checkoutAtPaymentStep();

    checkoutPost( 'payment.confirmed', [ 'reference' => 'someone_elses', 'token' => $page['payment']['token'] ] )
        ->assertRedirect( checkoutStepUrl( 'payment' ) )
        ->assertSessionHasErrors( [ 'gateway' => 'That payment doesn\'t belong to this checkout. Try again.' ] );

    expect( CheckoutSession::confirmed( $cart ) )->toBeNull();
} );

it( 'keeps the shopper on payment when the driver reports a failure', function (): void {
    checkoutGateway();
    checkoutCart();

    checkoutAtPaymentStep();

    checkoutPost( 'payment.failed' )->assertSessionHasNoErrors()->assertRedirect( checkoutStepUrl( 'payment' ) );

    expect( Order::query()->count() )->toBe( 0 );
} );

it( 'asks a guest to sign in before paying when the store requires an account', function (): void {
    checkoutGateway();
    config()->set( 'artisanpack.ecommerce.checkout.guest_checkout', CheckoutService::GUESTS_REQUIRE_ACCOUNT );
    $cart = checkoutCart();

    $page = checkoutAtPaymentStep();

    expect( $page['payment']['setup'] )->toBeNull()
        ->and( $page['status']['needsAccount'] )->toBeTrue()
        ->and( $cart->refresh()->payment_reference )->toBeNull();
} );

it( 'needs no payment for a free order', function (): void {
    checkoutGateway();
    $freebie = Product::factory()->digital()->create( [ 'name' => 'Free guide' ] );
    ProductPrice::factory()->forPriceable( $freebie )->create( [ 'currency' => 'USD', 'price_amount' => 0 ] );
    checkoutCart( [ $freebie ] );

    checkoutPost( 'contact', [ 'email' => 'ada@example.test' ] );
    checkoutPost( 'address', [ 'billing' => checkoutAddress() ] )->assertRedirect( checkoutStepUrl( 'review' ) );
    checkoutPost( 'review' )->assertRedirect( checkoutStepUrl( 'payment' ) );

    $page = checkoutPage();

    expect( $page['payment']['required'] )->toBeFalse()
        ->and( $page['payment']['setup'] )->toBeNull()
        ->and( $page['payment']['token'] )->toBeString();
} );

it( 'shows the engine\'s refusal to set up the payment', function (): void {
    checkoutGateway();
    checkoutCart();

    addFilter( 'ap.ecommerce.checkout.canTransitionTo', static fn ( bool $allowed, Cart $cart, string $to ): bool => CheckoutState::PAYMENT_PENDING !== $to, 10, 3 );

    $page = checkoutAtPaymentStep();

    expect( $page['problems'] )->toBe( [ 'gateway' => 'This checkout step isn\'t available for your cart.' ] )
        ->and( $page['payment']['setup'] )->toBeNull();
} );

it( 'says so when the provider can\'t set up the payment', function (): void {
    $gateway               = checkoutGateway();
    $gateway->failCreation = true;
    checkoutCart();

    $page = checkoutAtPaymentStep();

    expect( $page['problems'] )->toBe( [ 'gateway' => 'Something went wrong. Try again in a moment.' ] )
        ->and( $page['payment']['setup'] )->toBeNull();
} );

it( 'tells a driver whether its session still pays for the order', function (): void {
    $gateway = checkoutGateway();
    $cart    = checkoutCart( [ makeProduct( 2000 ) ] );

    checkoutAtPaymentStep();

    checkoutPost( 'payment.payable', [ 'reference' => 'fake_ps_1' ] )->assertOk()->assertExactJson( [ 'payable' => true ] );
    checkoutPost( 'payment.payable', [ 'reference' => 'someone_elses' ] )->assertOk()->assertExactJson( [ 'payable' => false ] );

    // Another tab changed the total: the session no longer pays for it.
    app( StorefrontCartService::class )->updateItem( $cart, $cart->items()->sole(), 2 );

    checkoutPost( 'payment.payable', [ 'reference' => 'fake_ps_1' ] )->assertOk()->assertExactJson( [ 'payable' => false ] );

    config()->set( 'artisanpack.ecommerce.rate_limits.cart.mutate.per_cart', 1 );

    checkoutPost( 'payment.payable', [ 'reference' => 'fake_ps_1' ] );
    checkoutPost( 'payment.payable', [ 'reference' => 'fake_ps_1' ] )->assertStatus( 429 )->assertJsonPath( 'toasts.0.title', 'Slow down' );
} );
