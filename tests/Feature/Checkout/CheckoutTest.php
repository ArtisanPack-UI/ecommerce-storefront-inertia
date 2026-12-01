<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Checkout\CheckoutState;
use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Services\CheckoutService;
use ArtisanPackUI\Ecommerce\Services\StorefrontCartService;
use ArtisanPackUI\Ecommerce\ValueObjects\Address;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CheckoutMarketingConsent;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CheckoutSession;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CheckoutSteps;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    Route::get( '/login', static fn (): string => 'login' )->name( 'login' );
    Route::get( '/register', static fn (): string => 'register' )->name( 'register' );
} );

afterEach( function (): void {
    removeAllFilters( 'ap.ecommerceStorefrontInertia.checkout.steps' );
    removeAllFilters( 'ap.ecommerce.checkout.canTransitionTo' );
} );

it( 'sends an empty cart back to the cart page', function (): void {
    $this->get( checkoutRoute() )->assertRedirect( checkoutRoute( 'cart' ) );

    expect( flashedToasts() )->toBe( [ 'Your cart is empty' => 'Add something to your cart to check out.' ] );
} );

it( 'sends a cart with lines that can\'t be bought back to the cart page', function (): void {
    $mug = makeProduct( 1000, [ 'name' => 'Mug' ] );
    checkoutCart( [ $mug ] );
    $mug->update( [ 'status' => 'draft' ] );

    $this->get( checkoutRoute() )->assertRedirect( checkoutRoute( 'cart' ) );

    expect( flashedToasts() )->toBe( [ 'Some items can\'t be bought' => 'Remove the item marked in your cart to check out.' ] );
} );

it( 'renders the checkout page privately, starting checkout on the contact step', function (): void {
    $mug = makeProduct( 1000, [ 'name' => 'Mug' ] );
    setStock( $mug, 5 );
    $cart = checkoutCart( [ $mug ], 2 );

    $this->get( checkoutRoute() )
        ->assertOk()
        ->assertHeader( 'X-Robots-Tag', 'noindex, nofollow' )
        ->assertInertia( fn ( Assert $page ) => $page
            ->component( 'EcommerceStorefront/Checkout/Index' )
            ->where( 'layout', 'multi_step' )
            ->where( 'step', 'contact' )
            ->where( 'progress', 1 )
            ->where( 'steps.0.key', 'contact' )
            ->where( 'steps.0.current', true )
            ->where( 'steps.1.reachable', false )
            ->where( 'status.adjustments', [] )
            ->where( 'summary.lines.0.name', 'Mug' )
            ->where( 'summary.totals.subtotal.formatted', '$20.00' )
            ->where( 'forms.email', '' )
            ->where( 'urls.contact', url( '/shop/checkout/contact' ) ) );

    expect( $cart->refresh() )
        ->checkout_state->toBe( CheckoutState::ADDRESSING )
        ->checkout_started_at->not->toBeNull()
        ->and( $mug->inventoryItems()->first()->quantity_reserved )->toBe( 2 );
} );

it( 'reports the lines it couldn\'t hold in full before the first step', function (): void {
    $mug  = makeProduct( 1000, [ 'name' => 'Mug' ] );
    $vase = makeProduct( 3000, [ 'name' => 'Vase' ] );
    setStock( $mug, 5 );
    setStock( $vase, 5 );
    $cart = checkoutCart( [ $mug, $vase ], 3 );

    $mug->inventoryItems()->update( [ 'quantity_on_hand' => 2 ] );

    expect( checkoutPage()['status']['adjustments'] )->toBe( [ 'Only 2 of Mug are in stock, so we\'ve changed the quantity in your cart.' ] )
        ->and( $cart->items()->orderBy( 'id' )->pluck( 'quantity' )->all() )->toBe( [ 2, 3 ] );
} );

it( 'sends the shopper back to the cart when nothing could be held', function (): void {
    $mug = makeProduct( 1000, [ 'name' => 'Mug' ] );
    setStock( $mug, 5 );
    checkoutCart( [ $mug ] );
    $mug->inventoryItems()->update( [ 'quantity_on_hand' => 0 ] );

    $this->get( checkoutRoute() )->assertRedirect( checkoutRoute( 'cart' ) );
} );

it( 'lets a guest check out, or sign in for faster checkout', function (): void {
    checkoutCart();

    $page = checkoutPage();

    expect( $page['status'] )->toMatchArray( [ 'isGuest' => true, 'signInRequired' => false, 'needsAccount' => false ] )
        ->and( $page['urls']['login'] )->toBe( url( '/login' ) )
        ->and( session( 'url.intended' ) )->toBe( url( '/shop/checkout' ) );
} );

it( 'tells a guest they need an account before paying when the store requires one', function (): void {
    config()->set( 'artisanpack.ecommerce.checkout.guest_checkout', CheckoutService::GUESTS_REQUIRE_ACCOUNT );
    checkoutCart();

    expect( checkoutPage()['status'] )->toMatchArray( [ 'signInRequired' => false, 'needsAccount' => true ] );
} );

it( 'asks a guest to sign in first when guest checkout is off', function (): void {
    config()->set( 'artisanpack.ecommerce.checkout.guest_checkout', CheckoutService::GUESTS_DISABLED );
    $cart = checkoutCart();

    $page = checkoutPage();

    expect( $page['status']['signInRequired'] )->toBeTrue()
        ->and( $page['steps'] )->toBe( [] )
        ->and( $page['urls']['register'] )->toBe( url( '/register' ) )
        ->and( $cart->refresh()->checkout_started_at )->toBeNull()
        ->and( session( 'url.intended' ) )->toBe( url( '/shop/checkout' ) );
} );

it( 'lets a signed-in shopper check out when guest checkout is off', function (): void {
    config()->set( 'artisanpack.ecommerce.checkout.guest_checkout', CheckoutService::GUESTS_DISABLED );
    $this->actingAs( makeUser( [ 'email' => 'ada@example.test' ] ) );
    checkoutCart();

    // The account's email is already on its cart, so contact is done.
    $page = checkoutPage();

    expect( $page['status']['signInRequired'] )->toBeFalse()
        ->and( $page['forms']['email'] )->toBe( 'ada@example.test' )
        ->and( $page['step'] )->toBe( 'address' );
} );

it( 'saves the email to the cart and moves on to the address', function (): void {
    $cart = checkoutCart();

    checkoutPost( 'contact', [ 'email' => '  Ada@Example.test ' ] )
        ->assertSessionHasNoErrors()
        ->assertRedirect( checkoutStepUrl( 'address' ) )
        ->assertHeader( 'Cache-Control', 'no-store, private' );

    expect( $cart->refresh() )
        ->email->toBe( 'ada@example.test' )
        ->meta->not->toHaveKey( CheckoutMarketingConsent::CART_META_KEY );

    $page = checkoutPage( 'address' );

    expect( $page['status']['announcement'] )->toBe( 'Step 2 of 5: Address' )
        ->and( $page['steps'][0] )->toMatchArray( [ 'key' => 'contact', 'complete' => true ] );
} );

it( 'keeps the shopper\'s marketing consent on the cart', function (): void {
    $cart = checkoutCart();

    checkoutPost( 'contact', [ 'email' => 'ada@example.test', 'marketing_consent' => true ] );

    expect( $cart->refresh()->meta[ CheckoutMarketingConsent::CART_META_KEY ] )->toBeTrue()
        ->and( checkoutPage( 'contact' )['forms'] )->toMatchArray( [ 'marketingConsent' => true, 'email' => 'ada@example.test' ] );
} );

it( 'validates the email', function ( mixed $email, string $message ): void {
    checkoutCart();

    checkoutPost( 'contact', [ 'email' => $email ] )
        ->assertRedirect()
        ->assertSessionHasErrors( [ 'email' => $message ] );
} )->with( [
    'missing'  => [ '', 'Enter your email address.' ],
    'invalid'  => [ 'not-an-email', 'Enter a valid email address.' ],
    'too long' => [ str_repeat( 'a', 250 ) . '@example.test', 'Enter a valid email address.' ],
    'an array' => [ [ 'ada@example.test' ], 'Enter a valid email address.' ],
] );

it( 'shows the engine\'s refusal of the email', function (): void {
    checkoutCart();

    checkoutPost( 'contact', [ 'email' => 'ada@exa mple.test' ] )
        ->assertRedirect( checkoutStepUrl( 'contact' ) )
        ->assertSessionHasErrors( 'email' );
} );

it( 'opens the furthest step the cart has reached', function (): void {
    checkoutShipping();
    $cart = checkoutCart();

    app( CheckoutService::class )->setEmail( $cart, 'ada@example.test' );
    app( CheckoutService::class )->setAddress( $cart, Address::fromArray( checkoutAddress() ) );

    $page = checkoutPage();

    expect( $page['step'] )->toBe( 'shipping' )
        ->and( $page['shipping']['rates'] )->toHaveCount( 1 );
} );

it( 'keeps a step from the query string only when the shopper can reach it', function (): void {
    $cart = checkoutCart();

    expect( checkoutPage( 'payment' )['step'] )->toBe( 'contact' );

    app( CheckoutService::class )->setEmail( $cart, 'ada@example.test' );

    expect( checkoutPage( 'contact' )['step'] )->toBe( 'contact' )
        ->and( checkoutPage( 'nonsense' )['step'] )->toBe( 'address' );

    $this->get( checkoutRoute() . '?step[]=x' )->assertOk()->assertInertia( fn ( Assert $page ) => $page->where( 'step', 'address' ) );
} );

it( 'shows a blocked transition with the engine\'s message', function (): void {
    checkoutShipping();
    checkoutCart();

    addFilter( 'ap.ecommerce.checkout.canTransitionTo', static fn ( bool $allowed, Cart $cart, string $to ): bool => CheckoutState::SHIPPING_SELECTION !== $to, 10, 3 );

    checkoutPost( 'contact', [ 'email' => 'ada@example.test' ] );

    checkoutPost( 'address', [ 'shipping' => checkoutAddress() ] )
        ->assertRedirect( checkoutStepUrl( 'address' ) )
        ->assertSessionHasErrors( [ 'address' => 'This checkout step isn\'t available for your cart.' ] );
} );

it( 'lets a satellite add a step before review, rendered by its client component', function (): void {
    addFilter( 'ap.ecommerceStorefrontInertia.checkout.steps', static function ( array $steps ): array {
        $steps['age-check'] = [ 'label' => 'Date of birth', 'component' => 'age-check' ];

        return $steps;
    } );

    checkoutCart();

    $steps = checkoutPage()['steps'];

    expect( array_column( $steps, 'key' ) )->toBe( [ 'contact', 'address', 'shipping', 'age-check', 'review', 'payment' ] )
        ->and( $steps[3] )->toMatchArray( [ 'label' => 'Date of birth', 'component' => 'age-check', 'completeUrl' => url( '/shop/checkout/steps/age-check' ) ] )
        ->and( $steps[0]['completeUrl'] )->toBeNull();
} );

it( 'ignores a satellite step reported done before the shopper can reach it', function (): void {
    addFilter( 'ap.ecommerceStorefrontInertia.checkout.steps', static function ( array $steps ): array {
        $steps['age-check'] = [ 'label' => 'Date of birth', 'component' => 'age-check' ];

        return $steps;
    } );

    $cart = checkoutCart();

    $this->from( checkoutRoute() )->post( checkoutRoute( 'checkout.step', [ 'step' => 'age-check' ] ) )->assertRedirect( checkoutStepUrl( 'contact' ) );

    expect( CheckoutSession::completedSteps( $cart ) )->toBe( [] );
} );

it( 'moves on when a satellite step reports done, and ignores an unknown one', function (): void {
    addFilter( 'ap.ecommerceStorefrontInertia.checkout.steps', static function ( array $steps ): array {
        $steps['age-check'] = [ 'label' => 'Date of birth', 'component' => 'age-check', 'before' => 'address' ];

        return $steps;
    } );

    $cart = checkoutCart();

    checkoutPost( 'contact', [ 'email' => 'ada@example.test' ] )->assertRedirect( checkoutStepUrl( 'age-check' ) );

    expect( checkoutPage( 'address' )['step'] )->toBe( 'age-check' );

    $this->post( checkoutRoute( 'checkout.step', [ 'step' => 'unknown' ] ) )->assertRedirect( checkoutStepUrl( 'age-check' ) );

    expect( CheckoutSession::completedSteps( $cart ) )->toBe( [] );

    $this->post( checkoutRoute( 'checkout.step', [ 'step' => 'age-check' ] ) )->assertRedirect( checkoutStepUrl( 'address' ) );

    expect( CheckoutSession::completedSteps( $cart ) )->toBe( [ 'age-check' ] )
        ->and( checkoutPage()['step'] )->toBe( 'address' );
} );

it( 'lets a satellite step decide on the server whether it is done', function (): void {
    checkoutShipping();
    $gateway = checkoutGateway();

    $this->passed = false;

    addFilter( 'ap.ecommerceStorefrontInertia.checkout.steps', function ( array $steps ): array {
        $steps['age-check'] = [ 'label' => 'Date of birth', 'component' => 'age-check', 'before' => 'payment', 'complete' => fn ( Cart $cart ): bool => $this->passed ];

        return $steps;
    } );

    checkoutCart();
    checkoutAtReview();

    checkoutPost( 'review' )->assertRedirect( checkoutStepUrl( 'age-check' ) );

    $this->post( checkoutRoute( 'checkout.step', [ 'step' => 'age-check' ] ) )->assertRedirect( checkoutStepUrl( 'age-check' ) );

    expect( checkoutPage( 'payment' )['step'] )->toBe( 'age-check' );

    $this->passed = true;

    $this->post( checkoutRoute( 'checkout.step', [ 'step' => 'age-check' ] ) )->assertRedirect( checkoutStepUrl( 'payment' ) );

    $page = checkoutPage( 'payment' );

    // Checked again just before the order is placed.
    $this->passed = false;

    payAtCheckout( $page, $gateway )->assertRedirect( checkoutStepUrl( 'age-check' ) );

    expect( Order::query()->count() )->toBe( 0 );
} );

it( 'ignores a satellite step whose "complete" isn\'t callable', function (): void {
    addFilter( 'ap.ecommerceStorefrontInertia.checkout.steps', static function ( array $steps ): array {
        $steps['age-check'] = [ 'label' => 'Date of birth', 'component' => 'age-check', 'complete' => 'not a function' ];

        return $steps;
    } );

    expect( CheckoutSteps::for( checkoutCart(), true ) )->not->toHaveKey( 'age-check' );
} );

it( 'follows cart changes made elsewhere on the next load', function (): void {
    $mug  = makeProduct( 1000, [ 'name' => 'Mug' ] );
    $cart = checkoutCart( [ $mug ] );

    expect( checkoutPage()['summary']['totals']['subtotal']['formatted'] )->toBe( '$10.00' );

    app( StorefrontCartService::class )->updateItem( $cart, $cart->items()->sole(), 3 );

    expect( checkoutPage()['summary']['totals']['subtotal']['formatted'] )->toBe( '$30.00' );

    app( StorefrontCartService::class )->removeItem( $cart, $cart->items()->sole() );

    $this->get( checkoutRoute() )->assertRedirect( checkoutRoute( 'cart' ) );
} );

it( 'treats the cart of a signed-in shopper as theirs', function (): void {
    $user = makeUser();
    $this->actingAs( $user );
    $cart = checkoutCart();

    expect( $cart->customer_id )->toBe( Customer::forUser( $user )?->id )
        ->and( checkoutPage()['status']['isGuest'] )->toBeFalse()
        ->and( session( 'url.intended' ) )->toBeNull();
} );

it( 'sends a submit for an expired cart back to the cart page', function (): void {
    checkoutCart();

    $this->withCookie( ArtisanPackUI\Ecommerce\Support\GuestCartCookie::name(), 'gone' );

    checkoutPost( 'contact', [ 'email' => 'ada@example.test' ] )->assertRedirect( checkoutRoute( 'cart' ) );
} );
