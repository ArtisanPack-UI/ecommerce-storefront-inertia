<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductPrice;
use ArtisanPackUI\Ecommerce\Registries\FraudProviderRegistry;
use ArtisanPackUI\Ecommerce\Services\PaymentReconciler;
use ArtisanPackUI\Ecommerce\Support\OrderViewToken;
use ArtisanPackUI\Ecommerce\ValueObjects\PaymentSession;
use ArtisanPackUI\Ecommerce\ValueObjects\WebhookResult;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CheckoutMarketingConsent;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CheckoutPlacement;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CheckoutSession;
use Tests\Fixtures\Actions\FailingCreateCustomerAccount;
use Tests\Fixtures\Fraud\FakeFraudProvider;
use Tests\Fixtures\User;

/**
 * The confirmation page's URL for an order, without a token.
 *
 * @param  Order  $order  The order.
 *
 * @return string
 */
function confirmationUrl( Order $order ): string
{
    return url( '/shop/orders/' . $order->id . '/confirmation' );
}

/**
 * Places an order whose payment the bank asks to confirm again, so it
 * ends up placed but unpaid.
 *
 * @param  Tests\Fixtures\Gateways\FakeGateway  $gateway  The gateway.
 *
 * @return Illuminate\Testing\TestResponse
 */
function placeChallengedOrder( Tests\Fixtures\Gateways\FakeGateway $gateway ): Illuminate\Testing\TestResponse
{
    payAtCheckoutThen( $gateway, PaymentSession::STATUS_REQUIRES_ACTION );

    return payAtCheckout( checkoutAtPaymentStep(), $gateway );
}

/**
 * Takes the checkout to review with marketing consent given.
 *
 * @param  string  $email  The email.
 *
 * @return void
 */
function checkoutWithConsent( string $email = 'grace@example.test' ): void
{
    checkoutPost( 'contact', [ 'email' => $email, 'marketing_consent' => true ] );
    checkoutPost( 'address', [ 'shipping' => checkoutAddress() ] );
    checkoutPost( 'shipping', [ 'rate' => checkoutPage( 'shipping' )['shipping']['rates'][0]['id'] ] );
}

beforeEach( function (): void {
    checkoutShipping( [ 'Standard' => 500 ] );

    $this->gateway = checkoutGateway();
    $this->cart    = checkoutCart( [ makeProduct( 2000, [ 'name' => 'Mug' ] ) ] );

    $this->placing = 0;
    addAction( 'ap.ecommerceStorefrontInertia.checkout.beforePlaceOrder', function (): void {
        $this->placing++;
    } );
} );

afterEach( function (): void {
    removeAllActions( 'ap.ecommerceStorefrontInertia.checkout.beforePlaceOrder' );
    removeAllActions( 'ap.ecommerceStorefrontInertia.checkout.marketingConsentPending' );
} );

it( 'shows the review step with the lines, address, shipping and totals', function (): void {
    $page = checkoutAtReview();

    expect( $page['step'] )->toBe( 'review' )
        ->and( $page['summary']['lines'][0]['name'] )->toBe( 'Mug' )
        ->and( $page['forms']['shipping']['address1'] )->toBe( '1 Main Street' )
        ->and( $page['shipping']['chosen']['label'] )->toBe( 'Standard' )
        ->and( $page['review'] )->toMatchArray( [ 'termsUrl' => null, 'noteMaxLength' => 2000, 'summary' => null ] )
        ->and( Order::query()->count() )->toBe( 0 );
} );

it( 'places the order when the payment is confirmed, with the note, terms, and account entered before paying', function (): void {
    config()->set( 'artisanpack.ecommerce-storefront-inertia.checkout.terms_url', 'https://shop.test/terms' );
    config()->set( 'artisanpack.ecommerce.checkout.account_creation', true );

    checkoutAtReview( 'grace@example.test' );

    checkoutPost( 'review', [ 'note' => 'Ring twice', 'accept_terms' => true, 'create_account' => true, 'password' => 'correct-horse-battery' ] )
        ->assertSessionHasNoErrors()
        ->assertRedirect( checkoutStepUrl( 'payment' ) )
        ->assertSessionMissing( '_old_input.password' );

    $page = checkoutPage();

    expect( Order::query()->count() )->toBe( 0 )
        ->and( json_encode( session( CheckoutSession::REVIEW_KEY ) ) )->not->toContain( 'correct-horse-battery' )
        ->and( json_encode( $page ) )->not->toContain( 'correct-horse-battery' )
        ->and( $page['review']['summary'] )->toBe( [ 'terms' => true, 'account' => true, 'note' => true ] );

    payAtCheckout( $page, $this->gateway )->assertSessionHasNoErrors();

    $order = Order::query()->sole();
    $user  = User::query()->where( 'email', 'grace@example.test' )->sole();

    expect( $order )
        ->customer_note->toBe( 'Ring twice' )
        ->payment_status->toBe( 'paid' )
        ->and( password_verify( 'correct-horse-battery', $user->password ) )->toBeTrue()
        ->and( auth()->id() )->toBe( $user->id )
        ->and( $this->placing )->toBe( 1 )
        ->and( $this->gateway->captures )->toBe( 1 )
        ->and( session()->has( CheckoutSession::REVIEW_KEY ) )->toBeFalse();
} );

it( 'places the order, and sends a guest to the signed confirmation', function (): void {
    checkoutAtReview();
    checkoutPost( 'review', [ 'note' => '  <b>Leave it</b> by the door  ' ] );

    $response = payAtCheckout( checkoutPage(), $this->gateway )->assertSessionHasNoErrors();

    $order = Order::query()->sole();
    $url   = (string) $response->headers->get( 'Location' );

    parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query );

    expect( $order )
        ->email->toBe( 'ada@example.test' )
        ->payment_status->toBe( 'paid' )
        ->customer_note->toBe( 'Leave it by the door' )
        ->total_amount->toBe( 2500 )
        ->and( $this->cart->refresh()->completed_order_id )->toBe( $order->id )
        ->and( $url )->toStartWith( confirmationUrl( $order ) )
        ->and( OrderViewToken::verify( (string) ( $query['token'] ?? '' ) )?->id )->toBe( $order->id )
        ->and( $response->headers->get( 'X-Robots-Tag' ) )->toBe( 'noindex, nofollow' )
        ->and( $this->placing )->toBe( 1 )
        ->and( session()->has( CheckoutPlacement::SESSION_KEY ) )->toBeFalse();
} );

it( 'places a free order with "Place order" on the payment step', function (): void {
    $freebie = Product::factory()->digital()->create( [ 'name' => 'Free guide' ] );
    ProductPrice::factory()->forPriceable( $freebie )->create( [ 'currency' => 'USD', 'price_amount' => 0 ] );

    Cart::query()->delete();
    checkoutCart( [ $freebie ] );

    checkoutPost( 'contact', [ 'email' => 'ada@example.test' ] );
    checkoutPost( 'address', [ 'billing' => checkoutAddress() ] );
    checkoutPost( 'review', [ 'note' => 'Thanks' ] )->assertRedirect( checkoutStepUrl( 'payment' ) );

    $response = checkoutPost( 'place', [ 'token' => checkoutPage()['payment']['token'] ] )->assertSessionHasNoErrors();

    expect( Order::query()->sole() )->payment_status->toBe( 'paid' )->customer_note->toBe( 'Thanks' )
        ->and( (string) $response->headers->get( 'Location' ) )->toContain( 'token=' );
} );

it( 'won\'t place a paid order with "Place order" before the payment is confirmed', function (): void {
    $page = checkoutAtPaymentStep();

    checkoutPost( 'place', [ 'token' => $page['payment']['token'] ] )
        ->assertSessionHasErrors( [ 'payment' => 'Confirm your payment to place your order.' ] );

    expect( Order::query()->count() )->toBe( 0 );
} );

it( 'places one order when the payment is confirmed twice with the same token', function (): void {
    $page = checkoutAtPaymentStep();

    $first  = payAtCheckout( $page, $this->gateway );
    $second = checkoutPost( 'payment.confirmed', [ 'reference' => 'fake_ps_1', 'token' => $page['payment']['token'] ] );

    $order = Order::query()->sole();

    expect( $this->placing )->toBe( 1 )
        ->and( $this->gateway->captures )->toBe( 1 )
        ->and( (string) $first->headers->get( 'Location' ) )->toStartWith( confirmationUrl( $order ) )
        ->and( (string) $second->headers->get( 'Location' ) )->toStartWith( confirmationUrl( $order ) );

    // The cart is now an order: a fresh checkout goes back to the cart.
    keepCheckoutSession();
    $this->get( checkoutRoute() )->assertRedirect( checkoutRoute( 'cart' ) );
} );

it( 'refuses a token that wasn\'t minted for this checkout, then places the order with "Place order"', function (): void {
    $page = checkoutAtPaymentStep();

    payAtCheckout( $page, $this->gateway, 'not-a-token' );

    expect( Order::query()->count() )->toBe( 0 )
        ->and( $this->placing )->toBe( 0 )
        ->and( flashedToasts() )->toHaveKey( 'This page has expired.' );

    checkoutPost( 'place', [ 'token' => checkoutPage()['payment']['token'] ] )->assertSessionHasNoErrors();

    expect( Order::query()->count() )->toBe( 1 )->and( $this->gateway->captures )->toBe( 1 );
} );

it( 'checks the review form before moving on to payment', function ( array $review, Closure $arrange, string $field, string $message ): void {
    checkoutAtReview();

    $arrange();

    checkoutPost( 'review', $review )
        ->assertRedirect( checkoutStepUrl( 'review' ) )
        ->assertSessionHasErrors( [ $field => $message ] );

    expect( session()->has( CheckoutSession::REVIEW_KEY ) )->toBeFalse();
} )->with( [
    'note too long'    => [ [ 'note' => str_repeat( 'a', 2_001 ) ], static fn () => null, 'note', 'Keep your note to 2000 characters or fewer.' ],
    'terms unaccepted' => [ [], static fn () => config()->set( 'artisanpack.ecommerce-storefront-inertia.checkout.terms_url', '/terms' ), 'accept_terms', 'Accept the terms and conditions to place your order.' ],
] );

it( 'offers the terms page and moves on once they are accepted', function (): void {
    config()->set( 'artisanpack.ecommerce-storefront-inertia.checkout.terms_url', 'https://shop.test/terms' );

    expect( checkoutAtReview()['review']['termsUrl'] )->toBe( 'https://shop.test/terms' );

    checkoutPost( 'review', [ 'accept_terms' => true ] )->assertSessionHasNoErrors()->assertRedirect( checkoutStepUrl( 'payment' ) );
} );

it( 'ignores a terms link that isn\'t http(s) or on the site', function (): void {
    config()->set( 'artisanpack.ecommerce-storefront-inertia.checkout.terms_url', 'javascript:alert(1)' );

    expect( checkoutAtReview()['review']['termsUrl'] )->toBeNull();

    checkoutPost( 'review' )->assertSessionHasNoErrors();
} );

it( 'won\'t place an order the shopper didn\'t review', function (): void {
    $page = checkoutAtPaymentStep();

    session()->forget( CheckoutSession::REVIEW_KEY );

    payAtCheckout( $page, $this->gateway )
        ->assertRedirect( checkoutStepUrl( 'review' ) )
        ->assertSessionHasErrors( [ 'review' => 'Finish the steps above before placing your order.' ] );

    expect( Order::query()->count() )->toBe( 0 )->and( $this->placing )->toBe( 0 );
} );

it( 'creates an account for a guest who asks for one, and signs them in', function (): void {
    config()->set( 'artisanpack.ecommerce.checkout.account_creation', true );

    expect( checkoutAtReview( 'grace@example.test' )['review']['offersAccount'] )->toBeTrue();

    checkoutPost( 'review', [ 'create_account' => true, 'password' => 'correct-horse-battery' ] );

    $response = payAtCheckout( checkoutPage(), $this->gateway )->assertSessionHasNoErrors();

    $user     = User::query()->where( 'email', 'grace@example.test' )->sole();
    $customer = Customer::forUser( $user );
    $order    = Order::query()->sole();

    expect( auth()->id() )->toBe( $user->id )
        ->and( $user->name )->toBe( 'Ada Lovelace' )
        ->and( $order->customer_id )->toBe( $customer->id )
        ->and( $order->is_claimed )->toBeTrue()
        ->and( (string) $response->headers->get( 'Location' ) )->toBe( confirmationUrl( $order ) )
        ->and( flashedToasts() )->toHaveKey( 'Your account is ready' );
} );

it( 'keeps the reviewed password when the shopper reopens review without retyping it', function (): void {
    config()->set( 'artisanpack.ecommerce.checkout.account_creation', true );

    checkoutAtReview( 'grace@example.test' );
    checkoutPost( 'review', [ 'create_account' => true, 'password' => 'correct-horse-battery' ] );

    expect( checkoutPage( 'review' )['forms']['createAccount'] )->toBeTrue();

    checkoutPost( 'review', [ 'create_account' => true ] )->assertSessionHasNoErrors()->assertRedirect( checkoutStepUrl( 'payment' ) );

    payAtCheckout( checkoutPage(), $this->gateway );

    expect( password_verify( 'correct-horse-battery', User::query()->where( 'email', 'grace@example.test' )->sole()->password ) )->toBeTrue();
} );

it( 'refuses a weak password or an email that already has an account', function ( ?string $password, Closure $arrange, string $message ): void {
    config()->set( 'artisanpack.ecommerce.checkout.account_creation', true );

    checkoutAtReview( 'grace@example.test' );

    $arrange();

    checkoutPost( 'review', [ 'create_account' => true, 'password' => $password ] )
        ->assertRedirect( checkoutStepUrl( 'review' ) )
        ->assertSessionHasErrors( 'password' );

    expect( session( 'errors' )->first( 'password' ) )->toContain( $message )
        ->and( Order::query()->count() )->toBe( 0 );
} )->with( [
    'no password'    => [ '', static fn () => null, 'Choose a password for your account.' ],
    'short password' => [ 'short', static fn () => null, 'password' ],
    'email taken'    => [ 'correct-horse-battery', static fn () => makeUser( [ 'email' => 'Grace@Example.test' ] ), 'There\'s already an account for grace@example.test.' ],
] );

it( 'doesn\'t offer an account when the store doesn\'t, or to a signed-in shopper', function (): void {
    config()->set( 'artisanpack.ecommerce.checkout.account_creation', false );

    expect( checkoutAtReview()['review']['offersAccount'] )->toBeFalse();

    // Asking anyway creates nothing.
    checkoutPost( 'review', [ 'create_account' => true, 'password' => 'correct-horse-battery' ] )->assertSessionHasNoErrors();
    payAtCheckout( checkoutPage(), $this->gateway );

    expect( User::query()->where( 'email', 'ada@example.test' )->exists() )->toBeFalse();
} );

it( 'still places the order when the account can\'t be created', function (): void {
    config()->set( 'artisanpack.ecommerce.checkout.account_creation', true );
    config()->set( 'artisanpack.ecommerce-storefront-inertia.auth.create_account_action', FailingCreateCustomerAccount::class );

    checkoutAtReview( 'grace@example.test' );
    checkoutPost( 'review', [ 'create_account' => true, 'password' => 'correct-horse-battery' ] );

    $response = payAtCheckout( checkoutPage(), $this->gateway );

    expect( Order::query()->count() )->toBe( 1 )
        ->and( auth()->check() )->toBeFalse()
        ->and( (string) $response->headers->get( 'Location' ) )->toContain( 'token=' )
        ->and( flashedToasts() )->toHaveKey( 'We couldn\'t create your account' );
} );

it( 'creates the account with the password checked at review, not one sent later', function (): void {
    config()->set( 'artisanpack.ecommerce.checkout.account_creation', true );

    checkoutAtReview( 'grace@example.test' );
    checkoutPost( 'review', [ 'create_account' => true, 'password' => 'correct-horse-battery' ] );

    payAtCheckoutThen( $this->gateway, PaymentSession::STATUS_REQUIRES_ACTION );
    payAtCheckout( checkoutPage(), $this->gateway );

    expect( checkoutPage()['placement']['number'] )->toBe( (string) Order::query()->sole()->order_number );

    $this->gateway->setStatus( 'fake_ps_1', PaymentSession::STATUS_AUTHORIZED );

    checkoutPost( 'payment.confirmed', [ 'reference' => 'fake_ps_1', 'password' => 'a' ] );

    expect( password_verify( 'correct-horse-battery', User::query()->where( 'email', 'grace@example.test' )->sole()->password ) )->toBeTrue();
} );

it( 'holds the order for review when the payment no longer matches the cart\'s session', function (): void {
    $page = checkoutAtPaymentStep();

    addAction( 'ap.ecommerceStorefrontInertia.checkout.beforePlaceOrder', function (): void {
        Cart::query()->whereKey( $this->cart->id )->update( [ 'payment_reference' => 'fake_ps_other' ] );
        $this->gateway->sessions['fake_ps_other'] = $this->gateway->sessions['fake_ps_1'];
    } );

    $response = payAtCheckout( $page, $this->gateway );

    // Engine 1.4+ holds an order for a confirmed payment on a replaced
    // session; that order goes to its confirmation and is never asked to be
    // paid again.
    if ( class_exists( ArtisanPackUI\Ecommerce\Services\StrandedPaymentService::class ) ) {
        $order = Order::query()->sole();

        expect( $order->meta[ CheckoutPlacement::PAYMENT_MISMATCH_META_KEY ] ?? null )->toBeArray()
            ->and( (string) $response->headers->get( 'Location' ) )->toStartWith( confirmationUrl( $order ) )
            ->and( flashedToasts()['Thank you for your order'] ?? null )->toBe( 'We\'re reviewing your order and will email you shortly.' );

        return;
    }

    $response->assertSessionHasErrors();

    expect( Order::query()->count() )->toBe( 0 );
} );

it( 'treats an order the engine held for a stranded payment as held', function (): void {
    $order = Order::factory()->create( [
        'payment_status' => 'pending',
        'meta'           => [ CheckoutPlacement::PAYMENT_MISMATCH_META_KEY => [ 'reason' => 'superseded', 'reference' => 'fake_ps_1' ] ],
    ] );

    expect( CheckoutPlacement::isHeld( $order ) )->toBeTrue()
        ->and( CheckoutPlacement::isHeld( Order::factory()->create( [ 'payment_status' => 'pending' ] ) ) )->toBeFalse();
} );

it( 'shows a generic message when placing the order fails unexpectedly', function (): void {
    addAction( 'ap.ecommerceStorefrontInertia.checkout.beforePlaceOrder', static function (): void {
        throw new RuntimeException( 'A listener broke.' );
    } );

    payAtCheckout( checkoutAtPaymentStep(), $this->gateway )
        ->assertRedirect( checkoutStepUrl( 'payment' ) )
        ->assertSessionHasErrors( [ 'payment' => 'We couldn\'t place your order. Try again in a moment.' ] );

    expect( Order::query()->count() )->toBe( 0 );
} );

it( 'shows the payment again when the bank needs it confirmed, then finishes the order', function (): void {
    placeChallengedOrder( $this->gateway )->assertRedirect( checkoutStepUrl( 'payment' ) );

    $order = Order::query()->sole();
    $page  = checkoutPage();

    expect( $page['step'] )->toBe( 'payment' )
        ->and( $page['placement']['number'] )->toBe( (string) $order->order_number )
        ->and( $page['placement']['order']['number'] )->toBe( (string) $order->order_number )
        ->and( $page['payment']['problem'] )->toBe( 'Your bank needs you to confirm this payment. Confirm it below to finish your order.' )
        ->and( $page['payment']['setup'] )->toMatchArray( [ 'reference' => 'fake_ps_1', 'component' => 'fake-driver' ] )
        ->and( $page['summary'] )->toBeNull()
        ->and( $order->payment_status )->not->toBe( 'paid' )
        ->and( session( CheckoutPlacement::SESSION_KEY ) )->toBe( [ 'cart' => $this->cart->id, 'order' => $order->id ] );

    $this->gateway->setStatus( 'fake_ps_1', PaymentSession::STATUS_AUTHORIZED );

    $response = checkoutPost( 'payment.confirmed', [ 'reference' => 'fake_ps_1' ] );

    expect( $order->refresh()->payment_status )->toBe( 'paid' )
        ->and( (string) $response->headers->get( 'Location' ) )->toStartWith( confirmationUrl( $order ) )
        ->and( Order::query()->count() )->toBe( 1 )
        ->and( session()->has( CheckoutPlacement::SESSION_KEY ) )->toBeFalse();
} );

it( 'refuses a confirmation for another payment on a placed order', function (): void {
    placeChallengedOrder( $this->gateway );

    checkoutPost( 'payment.confirmed', [ 'reference' => 'someone_elses' ] )
        ->assertSessionHasErrors( [ 'gateway' => 'That payment doesn\'t belong to this checkout. Try again.' ] );
} );

it( 'reopens the payment with the gateway\'s message when the payment is declined', function (): void {
    $this->gateway->captureOutcome = 'declined';

    payAtCheckout( checkoutAtPaymentStep(), $this->gateway )->assertRedirect( checkoutStepUrl( 'payment' ) );

    expect( checkoutPage()['payment']['problem'] )->toBe( 'Your card was declined.' )
        ->and( Order::query()->sole()->payment_status )->not->toBe( 'paid' );
} );

it( 'picks the unpaid order up again after a reload', function (): void {
    placeChallengedOrder( $this->gateway );

    checkoutPage();

    $order = Order::query()->sole();
    $page  = checkoutPage();

    expect( $page['placement']['number'] )->toBe( (string) $order->order_number )
        ->and( $page['payment']['problem'] )->toContain( 'its payment isn\'t finished' );
} );

it( 'doesn\'t send an unpaid order without a payment session to the confirmation', function (): void {
    placeChallengedOrder( $this->gateway );

    $order = Order::query()->sole();
    $order->forceFill( [ 'payment_reference' => null ] )->save();

    $page = checkoutPage();

    expect( $page['placement']['number'] )->toBe( (string) $order->order_number )
        ->and( $page['payment']['setup'] )->toBeNull()
        ->and( $order->refresh()->payment_status )->not->toBe( 'paid' );
} );

it( 'finishes the order when the shopper returns from the bank', function (): void {
    placeChallengedOrder( $this->gateway );

    $order = Order::query()->sole();

    $this->gateway->setStatus( 'fake_ps_1', PaymentSession::STATUS_AUTHORIZED );

    keepCheckoutSession();
    $this->get( checkoutRoute( 'checkout.return' ) . '?payment_intent=fake_ps_1' )->assertRedirect( url( '/shop/checkout' ) );

    keepCheckoutSession();
    expect( (string) $this->get( checkoutRoute() )->headers->get( 'Location' ) )->toStartWith( confirmationUrl( $order ) )
        ->and( $order->refresh()->payment_status )->toBe( 'paid' );
} );

it( 'sends a returning shopper whose order is already paid to the confirmation', function (): void {
    placeChallengedOrder( $this->gateway );

    $order = Order::query()->sole();
    $order->forceFill( [ 'payment_status' => 'paid' ] )->save();

    keepCheckoutSession();
    $response = $this->get( checkoutRoute( 'checkout.return' ) );

    expect( (string) $response->headers->get( 'Location' ) )->toStartWith( confirmationUrl( $order ) )
        ->and( session()->has( CheckoutPlacement::SESSION_KEY ) )->toBeFalse();
} );

it( 'places the order when the shopper comes back from a redirect payment', function (): void {
    checkoutAtReview();
    checkoutPost( 'review', [ 'note' => 'Redirected' ] );

    expect( checkoutPage()['payment']['setup']['reference'] )->toBe( 'fake_ps_1' );

    $this->gateway->setStatus( 'fake_ps_1', PaymentSession::STATUS_SUCCEEDED );

    keepCheckoutSession();
    $this->get( checkoutRoute( 'checkout.return' ) . '?payment_intent=fake_ps_1' )->assertRedirect( checkoutStepUrl( 'payment' ) );

    keepCheckoutSession();
    $response = $this->get( checkoutRoute() . '?step=payment' );

    expect( (string) $response->headers->get( 'Location' ) )->toStartWith( confirmationUrl( Order::query()->sole() ) )
        ->and( Order::query()->sole() )->payment_status->toBe( 'paid' )->customer_note->toBe( 'Redirected' )
        ->and( $this->placing )->toBe( 1 );
} );

it( 'sends the shopper to the confirmation when the webhook placed the order first', function (): void {
    config()->set( 'artisanpack.ecommerce.checkout.account_creation', true );

    checkoutAtReview( 'grace@example.test' );
    checkoutPost( 'review', [ 'create_account' => true, 'password' => 'correct-horse-battery', 'note' => 'Leave it with the neighbour.' ] );

    $page = checkoutPage();

    $this->gateway->setStatus( 'fake_ps_1', PaymentSession::STATUS_SUCCEEDED );

    expect( app( PaymentReconciler::class )->reconcile( 'fake', 'fake_ps_1', WebhookResult::OUTCOME_SUCCEEDED ) )->toBe( PaymentReconciler::FINALIZED );

    $order = Order::query()->sole();

    expect( $order->customer_note )->toBeNull();

    $response = checkoutPost( 'payment.confirmed', [ 'reference' => 'fake_ps_1', 'token' => $page['payment']['token'] ] );

    expect( (string) $response->headers->get( 'Location' ) )->toBe( confirmationUrl( $order ) )
        ->and( $order->refresh()->payment_status )->toBe( 'paid' )
        ->and( Order::query()->count() )->toBe( 1 )
        ->and( $this->placing )->toBe( 0 )
        ->and( $order->customer_note )->toBe( 'Leave it with the neighbour.' )
        ->and( User::query()->where( 'email', 'grace@example.test' )->exists() )->toBeTrue();
} );

it( 'sends a shopper who reloads after the webhook placed the order to the confirmation', function (): void {
    checkoutAtPaymentStep();

    $this->gateway->setStatus( 'fake_ps_1', PaymentSession::STATUS_SUCCEEDED );
    app( PaymentReconciler::class )->reconcile( 'fake', 'fake_ps_1', WebhookResult::OUTCOME_SUCCEEDED );

    keepCheckoutSession();

    expect( (string) $this->get( checkoutRoute() )->headers->get( 'Location' ) )->toStartWith( confirmationUrl( Order::query()->sole() ) );
} );

it( 'sends a shopper whose payment is held for review to the confirmation', function (): void {
    app( FraudProviderRegistry::class )->register( 'fake-fraud', new FakeFraudProvider( 'challenge' ) );
    config()->set( 'artisanpack.ecommerce.fraud.provider', 'fake-fraud' );

    $response = payAtCheckout( checkoutAtPaymentStep(), $this->gateway );

    $order = Order::query()->sole();

    expect( (string) $response->headers->get( 'Location' ) )->toStartWith( confirmationUrl( $order ) )
        ->and( $order->payment_status )->toBe( 'pending' )
        ->and( session()->has( CheckoutPlacement::SESSION_KEY ) )->toBeFalse()
        ->and( flashedToasts()['Thank you for your order'] ?? null )->toBe( 'We\'re reviewing your order and will email you shortly.' );
} );

it( 'sends a shopper returning to a held order to the confirmation', function (): void {
    app( FraudProviderRegistry::class )->register( 'fake-fraud', new FakeFraudProvider( 'challenge' ) );
    config()->set( 'artisanpack.ecommerce.fraud.provider', 'fake-fraud' );

    payAtCheckout( checkoutAtPaymentStep(), $this->gateway );

    $order = Order::query()->sole();

    CheckoutPlacement::remember( $this->cart->refresh(), $order );
    keepCheckoutSession();

    expect( (string) $this->get( checkoutRoute() )->headers->get( 'Location' ) )->toStartWith( confirmationUrl( $order ) );

    CheckoutPlacement::remember( $this->cart->refresh(), $order );
    keepCheckoutSession();

    expect( (string) $this->get( checkoutRoute( 'checkout.return' ) )->headers->get( 'Location' ) )->toStartWith( confirmationUrl( $order ) );
} );

it( 'shows a generic message when fraud screening blocks the payment', function (): void {
    app( FraudProviderRegistry::class )->register( 'fake-fraud', new FakeFraudProvider( 'block' ) );
    config()->set( 'artisanpack.ecommerce.fraud.provider', 'fake-fraud' );

    $response = payAtCheckout( checkoutAtPaymentStep(), $this->gateway );

    // The order is gone, so the checkout sends the shopper to the cart with the message.
    expect( (string) $response->headers->get( 'Location' ) )->toBe( checkoutStepUrl( 'payment' ) )
        ->and( session()->has( CheckoutPlacement::SESSION_KEY ) )->toBeFalse()
        ->and( $this->gateway->captures )->toBe( 0 )
        ->and( json_encode( session()->all() ) )->not->toContain( 'card_testing' );
} );

it( 'says the order is placed when there is no confirmation page', function (): void {
    $page = checkoutAtPaymentStep();

    app( 'router' )->getRoutes()->getByName( 'artisanpack.ecommerce.storefront.confirmation' )->name( 'renamed-confirmation' );
    app( 'router' )->getRoutes()->refreshNameLookups();

    payAtCheckout( $page, $this->gateway )->assertRedirect( checkoutStepUrl( 'payment' ) );

    $order = Order::query()->sole();

    $placed = checkoutPage();

    expect( $placed['status']['placedOrder'] )->toBe( (string) $order->order_number )
        ->and( $placed['status']['announcement'] )->toBe( 'Your order ' . $order->order_number . ' is placed.' );
} );

it( 'checks out a new cart instead of an unpaid order the shopper left', function (): void {
    placeChallengedOrder( $this->gateway );

    expect( session()->has( CheckoutPlacement::SESSION_KEY ) )->toBeTrue();

    checkoutCart( [ makeProduct( 900, [ 'name' => 'Teapot' ] ) ] );

    $page = checkoutPage();

    expect( $page['placement'] )->toBeNull()
        ->and( $page['step'] )->toBe( 'contact' )
        ->and( array_column( $page['summary']['lines'], 'name' ) )->toBe( [ 'Teapot' ] );
} );

it( 'counts placing an order against the finalize limit', function (): void {
    $limits                                  = config( 'artisanpack.ecommerce.rate_limits' );
    $limits['checkout.finalize']['per_ip']   = 1;
    $limits['checkout.finalize']['per_cart'] = 1;
    config()->set( 'artisanpack.ecommerce.rate_limits', $limits );

    $page = checkoutAtPaymentStep();

    payAtCheckout( $page, $this->gateway, 'not-a-token' );
    checkoutPost( 'place', [ 'token' => $page['payment']['token'] ] );

    expect( Order::query()->count() )->toBe( 0 )
        ->and( flashedToasts() )->toHaveKey( 'Slow down' );
} );

it( 'records marketing consent with the order and on the customer', function (): void {
    checkoutWithConsent();
    checkoutPost( 'review' );

    payAtCheckout( checkoutPage(), $this->gateway );

    $order    = Order::query()->sole();
    $customer = Customer::query()->where( 'email', 'grace@example.test' )->sole();

    expect( $order->meta[ CheckoutMarketingConsent::ORDER_META_KEY ] )
        ->toMatchArray( [ 'given' => true, 'source' => 'storefront-checkout', 'customer_id' => $customer->id, 'customer_created' => true ] )
        ->and( $customer->accepts_marketing )->toBeTrue();
} );

it( 'records nothing when the shopper didn\'t opt in', function (): void {
    payAtCheckout( checkoutAtPaymentStep( 'grace@example.test' ), $this->gateway );

    expect( Order::query()->sole()->meta )->not->toHaveKey( CheckoutMarketingConsent::ORDER_META_KEY )
        ->and( Customer::query()->where( 'email', 'grace@example.test' )->exists() )->toBeFalse();
} );

it( 'records marketing consent for an order the webhook placed', function (): void {
    checkoutWithConsent();
    checkoutPost( 'review' );
    checkoutPage();

    $this->gateway->setStatus( 'fake_ps_1', PaymentSession::STATUS_SUCCEEDED );
    app( PaymentReconciler::class )->reconcile( 'fake', 'fake_ps_1', WebhookResult::OUTCOME_SUCCEEDED );

    expect( Order::query()->sole()->meta[ CheckoutMarketingConsent::ORDER_META_KEY ]['given'] ?? null )->toBeTrue();
} );

it( 'leaves an existing guest customer\'s marketing choice alone and asks the host to confirm it', function (): void {
    $existing = Customer::factory()->create( [ 'email' => 'grace@example.test', 'user_id' => null, 'accepts_marketing' => false ] );

    $pending = [];
    addAction( 'ap.ecommerceStorefrontInertia.checkout.marketingConsentPending', static function ( Order $order, Customer $customer ) use ( &$pending ): void {
        $pending[] = [ $order->id, $customer->id ];
    }, 10, 2 );

    checkoutWithConsent();
    checkoutPost( 'review' );
    payAtCheckout( checkoutPage(), $this->gateway );

    $order = Order::query()->sole();

    expect( $existing->refresh()->accepts_marketing )->toBeFalse()
        ->and( $order->meta[ CheckoutMarketingConsent::ORDER_META_KEY ] )->toMatchArray( [ 'customer_id' => $existing->id, 'customer_created' => false, 'applied' => false ] )
        ->and( $pending )->toBe( [ [ $order->id, $existing->id ] ] );
} );

it( 'attaches the order to the account when the guest also opted in to marketing', function (): void {
    config()->set( 'artisanpack.ecommerce.checkout.account_creation', true );

    checkoutWithConsent();
    checkoutPost( 'review', [ 'create_account' => true, 'password' => 'correct-horse-battery' ] );
    payAtCheckout( checkoutPage(), $this->gateway );

    $customer = Customer::forUser( User::query()->where( 'email', 'grace@example.test' )->sole() );

    expect( $customer )->not->toBeNull()
        ->and( $customer->accepts_marketing )->toBeTrue()
        ->and( Order::query()->sole()->customer_id )->toBe( $customer->id );
} );

it( 'finishes a placed order from the payment return even after the shopper started a new cart', function (): void {
    placeChallengedOrder( $this->gateway );

    $order = Order::query()->sole();

    checkoutCart( [ makeProduct( 900, [ 'name' => 'Teapot' ] ) ] );

    $this->gateway->setStatus( 'fake_ps_1', PaymentSession::STATUS_AUTHORIZED );

    keepCheckoutSession();
    $this->get( checkoutRoute( 'checkout.return' ) . '?payment_intent=fake_ps_1' )
        ->assertRedirect( url( '/shop/checkout' ) )
        ->assertSessionHas( CheckoutSession::RETURNED_KEY, [ 'reference' => 'fake_ps_1', 'total' => (int) $order->total_amount ] );
} );

it( 'throttles the review step\'s account check, so it can\'t test emails in bulk', function (): void {
    config()->set( 'artisanpack.ecommerce.checkout.account_creation', true );
    makeUser( [ 'email' => 'grace@example.test' ] );

    checkoutAtReview( 'grace@example.test' );

    config()->set( 'artisanpack.ecommerce.rate_limits.cart.mutate.per_cart', 3 );

    foreach ( range( 1, 6 ) as $attempt ) {
        $response = checkoutPost( 'review', [ 'create_account' => true, 'password' => 'correct-horse-battery' ] );
    }

    $response->assertSessionDoesntHaveErrors( 'password' )->assertRedirect( checkoutStepUrl( 'review' ) );

    expect( flashedToasts() )->toHaveKey( 'Slow down' );
} );

it( 'throttles saving the contact email', function (): void {
    config()->set( 'artisanpack.ecommerce.rate_limits.cart.mutate.per_cart', 2 );

    foreach ( range( 1, 4 ) as $attempt ) {
        checkoutPost( 'contact', [ 'email' => 'probe' . $attempt . '@example.test' ] );
    }

    expect( flashedToasts() )->toHaveKey( 'Slow down' )
        ->and( $this->cart->refresh()->email )->not->toBe( 'probe4@example.test' );
} );

it( 'checks the account again when the shopper changes their email after review', function (): void {
    config()->set( 'artisanpack.ecommerce.checkout.account_creation', true );
    makeUser( [ 'email' => 'taken@example.test' ] );

    checkoutAtReview( 'new@example.test' );
    checkoutPost( 'review', [ 'create_account' => true, 'password' => 'correct-horse-battery' ] )->assertRedirect( checkoutStepUrl( 'payment' ) );

    checkoutPost( 'contact', [ 'email' => 'taken@example.test' ] );

    expect( checkoutPage( 'payment' )['step'] )->toBe( 'review' );

    checkoutPost( 'review', [ 'create_account' => true ] )
        ->assertSessionHasErrors( [ 'password' => 'There\'s already an account for taken@example.test. Sign in to use it, or place the order without an account.' ] );

    expect( Order::query()->count() )->toBe( 0 );
} );

it( 'keeps the review when the email changes but no account was asked for', function (): void {
    checkoutAtPaymentStep( 'new@example.test' );

    checkoutPost( 'contact', [ 'email' => 'other@example.test' ] );

    expect( checkoutPage( 'payment' )['step'] )->toBe( 'payment' );
} );
