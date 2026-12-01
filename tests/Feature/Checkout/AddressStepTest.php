<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Checkout\CheckoutState;
use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\CustomerAddress;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductPrice;
use ArtisanPackUI\Ecommerce\Services\CheckoutService;
use ArtisanPackUI\Ecommerce\ValueObjects\Address;

/**
 * Takes the checkout past the contact step.
 *
 * @return void
 */
function checkoutAtAddress(): void
{
    checkoutPost( 'contact', [ 'email' => 'ada@example.test' ] )->assertRedirect( checkoutStepUrl( 'address' ) );
}

/**
 * A signed-in shopper with saved addresses (the first is their default).
 *
 * @return array{customer: Customer, home: CustomerAddress, work: CustomerAddress, cart: Cart}
 */
function shopperWithAddressBook(): array
{
    $user = makeUser( [ 'email' => 'ada@example.test' ] );
    test()->actingAs( $user );
    $cart = checkoutCart();

    $customer = Customer::forUser( $user );
    $home     = CustomerAddress::factory()->defaultShipping()->defaultBilling()->create( [ 'customer_id' => $customer->id, 'label' => 'Home' ] + checkoutAddress( [ 'address1' => '1 Home Road' ] ) );
    $work     = CustomerAddress::factory()->create( [ 'customer_id' => $customer->id, 'label' => 'Work' ] + checkoutAddress( [ 'address1' => '9 Office Park', 'city' => 'Chicago', 'postal_code' => '60601' ] ) );

    return [ 'customer' => $customer, 'home' => $home, 'work' => $work, 'cart' => $cart ];
}

beforeEach( function (): void {
    checkoutShipping();
} );

afterEach( function (): void {
    removeAllFilters( 'ap.ecommerce.checkout.canTransitionTo' );
} );

it( 'sends the shipping address form with country and region lists and postcode hints', function (): void {
    checkoutCart();
    checkoutAtAddress();

    $page = checkoutPage();

    expect( $page['address']['ships'] )->toBeTrue()
        ->and( $page['forms']['billingSameAsShipping'] )->toBeTrue()
        ->and( $page['forms']['shipping']['country_code'] )->toBe( 'US' )
        ->and( array_column( $page['address']['shippingForm']['countries'], 'label', 'value' )['US'] )->toBe( 'United States' )
        ->and( array_column( $page['address']['shippingForm']['format']['regions'], 'label', 'value' )['IL'] ?? null )->toBe( 'Illinois' )
        ->and( $page['address']['shippingForm']['format']['postcodeLabel'] )->toBe( 'ZIP code' )
        ->and( $page['address']['savedAddresses'] )->toBe( [] )
        ->and( $page['address']['canSave'] )->toBeFalse();
} );

it( 'saves the shipping address, billing the same, and moves on to shipping', function (): void {
    $cart = checkoutCart();
    checkoutAtAddress();

    checkoutPost( 'address', [ 'shipping' => checkoutAddress(), 'billing_same_as_shipping' => true ] )
        ->assertSessionHasNoErrors()
        ->assertRedirect( checkoutStepUrl( 'shipping' ) );

    expect( checkoutPage()['status']['announcement'] )->toBe( 'Step 3 of 5: Shipping' )
        ->and( $cart->refresh() )
        ->checkout_state->toBe( CheckoutState::SHIPPING_SELECTION )
        ->billing_address->toBeNull()
        ->shipping_address->toMatchArray( [
            'first_name'   => 'Ada',
            'address1'     => '1 Main Street',
            'city'         => 'Springfield',
            'region'       => 'Illinois',
            'region_code'  => 'IL',
            'postal_code'  => '62701',
            'country_code' => 'US',
            'company'      => null,
        ] );
} );

it( 'keys every invalid field under its address', function (): void {
    checkoutCart();
    checkoutAtAddress();

    checkoutPost( 'address', [ 'shipping' => checkoutAddress( [ 'first_name' => '', 'address1' => ' ', 'city' => '', 'region_code' => '', 'postal_code' => '' ] ) ] )
        ->assertRedirect( checkoutStepUrl( 'address' ) )
        ->assertSessionHasErrors( [
            'shipping.first_name'  => 'Enter the first name.',
            'shipping.address1'    => 'Enter the street address.',
            'shipping.city'        => 'Enter the city.',
            'shipping.region_code' => 'Choose a state or region.',
            'shipping.postal_code' => 'Enter the ZIP code.',
        ] );

    expect( checkoutPage()['errorLabels']['shipping.address1'] )->toBe( 'Shipping address: Address' );
} );

it( 'takes a Canadian address with a province', function (): void {
    $cart = checkoutCart();
    checkoutAtAddress();

    checkoutPost( 'address', [ 'shipping' => checkoutAddress( [ 'country_code' => 'CA', 'region_code' => 'ON', 'city' => 'Ottawa', 'postal_code' => 'K1A 0B1' ] ) ] )
        ->assertSessionHasNoErrors()
        ->assertRedirect( checkoutStepUrl( 'shipping' ) );

    expect( $cart->refresh()->shipping_address )->toMatchArray( [ 'country_code' => 'CA', 'region_code' => 'ON', 'region' => 'Ontario', 'postal_code' => 'K1A 0B1' ] )
        ->and( checkoutPage( 'address' )['address']['shippingForm']['format']['postcodeLabel'] )->toBe( 'Postal code' );
} );

it( 'saves a separate billing address', function (): void {
    $cart = checkoutCart();
    checkoutAtAddress();

    checkoutPost( 'address', [
        'shipping'                 => checkoutAddress(),
        'billing_same_as_shipping' => false,
        'billing'                  => checkoutAddress( [ 'first_name' => 'Charles', 'last_name' => 'Babbage', 'address1' => '5 Bill Street' ] ),
    ] )->assertSessionHasNoErrors();

    expect( $cart->refresh()->billing_address )->toMatchArray( [ 'first_name' => 'Charles', 'address1' => '5 Bill Street' ] )
        ->and( checkoutPage( 'address' )['forms'] )->toMatchArray( [ 'billingSameAsShipping' => false ] );
} );

it( 'checks the postcode format for the country', function ( string $country, string $region, string $postcode, ?string $message ): void {
    checkoutCart();
    checkoutAtAddress();

    $response = checkoutPost( 'address', [ 'shipping' => checkoutAddress( [ 'country_code' => $country, 'region_code' => $region, 'postal_code' => $postcode ] ) ] );

    null === $message
        ? $response->assertSessionHasNoErrors()
        : $response->assertSessionHasErrors( [ 'shipping.postal_code' => $message ] );
} )->with( [
    'US ZIP'       => [ 'US', 'IL', '62701-1234', null ],
    'US too short' => [ 'US', 'IL', '6270', 'For example: 12345' ],
    'Canada'       => [ 'CA', 'ON', 'k1a0b1', null ],
    'Canada wrong' => [ 'CA', 'ON', '12345', 'For example: K1A 0B1' ],
] );

it( 'requires a valid country', function (): void {
    checkoutCart();
    checkoutAtAddress();

    checkoutPost( 'address', [ 'shipping' => checkoutAddress( [ 'country_code' => 'XX', 'region_code' => '' ] ) ] )
        ->assertSessionHasErrors( [ 'shipping.country_code' => 'Choose a country.' ] );
} );

it( 'validates the billing address when it differs', function (): void {
    checkoutCart();
    checkoutAtAddress();

    checkoutPost( 'address', [ 'shipping' => checkoutAddress(), 'billing_same_as_shipping' => false, 'billing' => checkoutAddress( [ 'city' => '' ] ) ] )
        ->assertSessionHasErrors( 'billing.city' )
        ->assertSessionDoesntHaveErrors( 'shipping.city' );
} );

it( 'shows the engine\'s refusal of the address', function (): void {
    checkoutCart();
    checkoutAtAddress();

    addFilter( 'ap.ecommerce.checkout.canTransitionTo', static fn ( bool $allowed, Cart $cart, string $to ): bool => CheckoutState::SHIPPING_SELECTION !== $to, 10, 3 );

    checkoutPost( 'address', [ 'shipping' => checkoutAddress() ] )
        ->assertRedirect( checkoutStepUrl( 'address' ) )
        ->assertSessionHasErrors( 'address' );
} );

it( 'sends the shopper back to the cart when it expired mid-checkout', function (): void {
    $cart = checkoutCart();
    checkoutAtAddress();

    $cart->forceFill( [ 'expires_at' => now()->subMinute() ] )->save();

    checkoutPost( 'address', [ 'shipping' => checkoutAddress() ] )->assertRedirect( checkoutRoute( 'cart' ) );
} );

it( 'asks only for a billing address when nothing ships', function (): void {
    $ebook = Product::factory()->digital()->create( [ 'name' => 'E-book' ] );
    ProductPrice::factory()->forPriceable( $ebook )->create( [ 'currency' => 'USD', 'price_amount' => 900 ] );
    $cart = checkoutCart( [ $ebook ] );
    checkoutAtAddress();

    expect( checkoutPage()['address']['ships'] )->toBeFalse();

    checkoutPost( 'address', [ 'billing' => checkoutAddress() ] )
        ->assertSessionHasNoErrors()
        ->assertRedirect( checkoutStepUrl( 'review' ) );

    expect( checkoutPage()['status']['announcement'] )->toBe( 'Step 3 of 4: Review order' )
        ->and( $cart->refresh() )
        ->shipping_address->toBeNull()
        ->billing_address->toMatchArray( [ 'address1' => '1 Main Street' ] )
        ->checkout_state->toBe( CheckoutState::PAYMENT_SELECTION );
} );

it( 'offers a signed-in shopper their saved addresses, starting with the default', function (): void {
    [ 'home' => $home, 'work' => $work ] = shopperWithAddressBook();

    $page = checkoutPage();

    expect( $page['step'] )->toBe( 'address' )
        ->and( array_column( $page['address']['savedAddresses'], 'name' ) )->toBe( [ 'Home', 'Work', 'Use a new address' ] )
        ->and( $page['address']['savedAddresses'][1]['address']['address1'] )->toBe( '9 Office Park' )
        ->and( $page['address']['canSave'] )->toBeTrue()
        ->and( $page['forms']['savedShipping'] )->toBe( (string) $home->id )
        ->and( $page['forms']['shipping']['address1'] )->toBe( '1 Home Road' );
} );

it( 'ships to the saved address the shopper picks, read from their address book', function (): void {
    [ 'work' => $work, 'cart' => $cart ] = shopperWithAddressBook();

    // The fields the browser sent don't count for a saved address.
    checkoutPost( 'address', [ 'saved_shipping' => (string) $work->id, 'shipping' => checkoutAddress( [ 'address1' => 'Forged Road' ] ) ] )
        ->assertSessionHasNoErrors()
        ->assertRedirect( checkoutStepUrl( 'shipping' ) );

    expect( $cart->refresh()->shipping_address )->toMatchArray( [ 'address1' => '9 Office Park', 'city' => 'Chicago' ] );
} );

it( 'ignores an address that isn\'t the shopper\'s', function (): void {
    [ 'cart' => $cart ] = shopperWithAddressBook();
    $stranger           = CustomerAddress::factory()->create( checkoutAddress( [ 'address1' => '13 Stranger Lane' ] ) );

    checkoutPost( 'address', [ 'saved_shipping' => (string) $stranger->id, 'shipping' => checkoutAddress( [ 'address1' => '2 Typed Street' ] ) ] )
        ->assertSessionHasNoErrors();

    expect( $cart->refresh()->shipping_address['address1'] )->toBe( '2 Typed Street' );
} );

it( 'saves a new address to the address book when asked', function (): void {
    [ 'customer' => $customer ] = shopperWithAddressBook();

    checkoutPost( 'address', [ 'saved_shipping' => 'new', 'shipping' => checkoutAddress( [ 'address1' => '42 New Street' ] ), 'save_to_address_book' => true ] )
        ->assertSessionHasNoErrors();

    expect( $customer->addresses()->where( 'address1', '42 New Street' )->exists() )->toBeTrue()
        ->and( $customer->addresses()->count() )->toBe( 3 );
} );

it( 'doesn\'t save to the address book unless asked, or for a guest', function (): void {
    [ 'customer' => $customer ] = shopperWithAddressBook();

    checkoutPost( 'address', [ 'saved_shipping' => 'new', 'shipping' => checkoutAddress( [ 'address1' => '42 New Street' ] ) ] );

    expect( $customer->addresses()->count() )->toBe( 2 );
} );

it( 'resumes with the address already on the cart', function (): void {
    $cart = checkoutCart();

    app( CheckoutService::class )->setEmail( $cart, 'ada@example.test' );
    app( CheckoutService::class )->setAddress( $cart, Address::fromArray( checkoutAddress( [ 'address1' => '7 Saved Street' ] ) ) );

    $page = checkoutPage( 'address' );

    expect( $page['step'] )->toBe( 'address' )
        ->and( $page['forms']['shipping']['address1'] )->toBe( '7 Saved Street' )
        ->and( $page['forms']['billingSameAsShipping'] )->toBeTrue();
} );

it( 'refuses a field sent as an array instead of failing', function ( string $field ): void {
    checkoutCart();
    checkoutAtAddress();

    checkoutPost( 'address', [ 'shipping' => checkoutAddress( [ $field => [ 'x' ] ] ) ] )
        ->assertRedirect( checkoutStepUrl( 'address' ) )
        ->assertSessionHasErrors( 'shipping.' . $field );
} )->with( [ 'city', 'country_code' ] );

it( 'refuses an address that isn\'t an array', function (): void {
    checkoutCart();
    checkoutAtAddress();

    checkoutPost( 'address', [ 'shipping' => 'nope' ] )->assertSessionHasErrors( 'shipping' );
} );
