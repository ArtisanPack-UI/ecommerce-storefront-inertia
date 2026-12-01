<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Exceptions\CustomerWriteException;
use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\CustomerAddress;
use ArtisanPackUI\Ecommerce\Services\CustomerAddressService;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A saved address for `$customer`.
 *
 * @param  array<string, mixed>  $attributes  Overrides.
 */
function bookAddress( Customer $customer, array $attributes = [] ): CustomerAddress
{
    return CustomerAddress::factory()->create( $attributes + [
        'customer_id'         => $customer->id,
        'first_name'          => 'Ada',
        'last_name'           => 'Lovelace',
        'address1'            => '1 Main Street',
        'city'                => 'Springfield',
        'region_code'         => 'IL',
        'postal_code'         => '62701',
        'country_code'        => 'US',
        'is_default_shipping' => false,
        'is_default_billing'  => false,
    ] );
}

/**
 * The toasts queued so far, as JSON.
 */
function queuedToasts(): string
{
    return (string) json_encode( session( Toasts::SESSION_KEY, [] ) );
}

it( 'lists the shopper\'s addresses with their defaults, form values, and write URLs', function (): void {
    [ , $customer ] = shopper();

    $home = bookAddress( $customer, [ 'label' => 'Home', 'address1' => '9 Ship Lane', 'is_default_shipping' => true ] );
    $work = bookAddress( $customer, [ 'label' => null, 'address1' => '4 Bill Road', 'is_default_billing' => true ] );
    bookAddress( Customer::factory()->create(), [ 'address1' => '7 Stranger Way' ] );

    $this->get( route( 'artisanpack.ecommerce.account.addresses' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ): Assert => $page
            ->component( 'EcommerceStorefront/Account/Addresses' )
            ->has( 'addresses', 2 )
            ->where( 'addresses.0.id', $home->id )
            ->where( 'addresses.0.label', 'Home' )
            ->where( 'addresses.0.summary', '9 Ship Lane, Springfield' )
            ->where( 'addresses.0.defaultShipping', true )
            ->where( 'addresses.0.form.address1', '9 Ship Lane' )
            ->where( 'addresses.0.form.label', 'Home' )
            ->where( 'addresses.0.form.is_default_shipping', true )
            ->where( 'addresses.0.updateUrl', route( 'artisanpack.ecommerce.account.addresses.update', [ 'address' => $home->id ] ) )
            ->where( 'addresses.1.id', $work->id )
            ->where( 'addresses.1.label', null )
            ->where( 'addresses.1.defaultBilling', true )
            ->where( 'blankForm.country_code', 'US' )
            ->where( 'labelMax', 120 )
            ->where( 'storeUrl', route( 'artisanpack.ecommerce.account.addresses.store' ) )
            ->where( 'shell.title', 'Saved addresses' )
            ->has( 'form.fields' )
            ->etc() );
} );

it( 'shows an empty list without a customer record', function (): void {
    $this->actingAs( makeUser() );

    expect( accountPage( 'addresses' ) )->toMatchArray( [ 'addresses' => [], 'failed' => false ] );
} );

it( 'adds the first address as the default for both, creating the customer record', function (): void {
    $user = makeUser();
    $this->actingAs( $user );

    $this->from( route( 'artisanpack.ecommerce.account.addresses' ) )
        ->post( route( 'artisanpack.ecommerce.account.addresses.store' ), checkoutAddress( [ 'address1' => '12 Work Street' ] ) + [ 'label' => ' Work ' ] )
        ->assertRedirect( route( 'artisanpack.ecommerce.account.addresses' ) )
        ->assertSessionHasNoErrors();

    $address = Customer::forUser( $user )?->addresses()->first();

    expect( $address )->not->toBeNull()
        ->and( $address->label )->toBe( 'Work' )
        ->and( $address->region )->toBe( 'Illinois' )
        ->and( $address->is_default_shipping )->toBeTrue()
        ->and( $address->is_default_billing )->toBeTrue()
        ->and( queuedToasts() )->toContain( 'Address saved' );
} );

it( 'makes a new address the default shipping address when asked', function (): void {
    [ , $customer ] = shopper();
    $home           = bookAddress( $customer, [ 'is_default_shipping' => true, 'is_default_billing' => true ] );

    $this->post( route( 'artisanpack.ecommerce.account.addresses.store' ), checkoutAddress( [ 'address1' => '12 Work Street' ] ) + [ 'is_default_shipping' => true, 'is_default_billing' => false ] )
        ->assertSessionHasNoErrors();

    $work = $customer->addresses()->where( 'address1', '12 Work Street' )->first();

    expect( $work->is_default_shipping )->toBeTrue()
        ->and( $work->is_default_billing )->toBeFalse()
        ->and( $home->refresh()->is_default_shipping )->toBeFalse()
        ->and( $home->is_default_billing )->toBeTrue();
} );

it( 'edits an address', function (): void {
    [ , $customer ] = shopper();
    $address        = bookAddress( $customer, [ 'label' => 'Home' ] );

    $this->patch( route( 'artisanpack.ecommerce.account.addresses.update', [ 'address' => $address->id ] ), checkoutAddress( [ 'city' => 'Shelbyville' ] ) + [ 'label' => 'Home' ] )
        ->assertSessionHasNoErrors();

    expect( $address->refresh()->city )->toBe( 'Shelbyville' );
} );

it( 'validates the address and label before saving', function (): void {
    [ , $customer ] = shopper();

    $this->from( route( 'artisanpack.ecommerce.account.addresses' ) )
        ->post( route( 'artisanpack.ecommerce.account.addresses.store' ), checkoutAddress( [ 'address1' => '', 'city' => '', 'postal_code' => 'nope', 'region_code' => '' ] ) + [ 'label' => str_repeat( 'x', 121 ) ] )
        ->assertRedirect( route( 'artisanpack.ecommerce.account.addresses' ) )
        ->assertSessionHasErrors( [
            'address1'    => 'Enter the street address.',
            'city'        => 'Enter the city.',
            'region_code' => 'Choose a state or region.',
            'postal_code',
            'label'       => 'Keep this under 120 characters.',
        ] );

    expect( $customer->addresses()->count() )->toBe( 0 );
} );

it( 'shows the engine\'s write errors against their fields, keeping the input', function (): void {
    [ , $customer ] = shopper();

    // The engine caps names at 120 characters; the form allows 255.
    $this->post( route( 'artisanpack.ecommerce.account.addresses.store' ), checkoutAddress( [ 'first_name' => str_repeat( 'A', 150 ) ] ) )
        ->assertSessionHasErrors( [ 'first_name' => 'This value can be at most 120 characters.' ] )
        ->assertSessionHasInput( 'address1', '1 Main Street' );

    expect( $customer->addresses()->count() )->toBe( 0 );
} );

it( 'shows an engine write error that names no field as a toast', function (): void {
    shopper();

    app()->instance( CustomerAddressService::class, new class( app( ArtisanPackUI\Ecommerce\Services\ActivityLogService::class ) ) extends CustomerAddressService {
        public function create( Customer $customer, array $attributes, ?int $actorUserId = null ): CustomerAddress
        {
            throw CustomerWriteException::field( null, 'blocked', 'Addresses are read-only right now.' );
        }
    } );

    $this->post( route( 'artisanpack.ecommerce.account.addresses.store' ), checkoutAddress() )->assertSessionHasNoErrors();

    expect( queuedToasts() )->toContain( 'Addresses are read-only right now.' );
} );

it( 'reports an unexpected engine failure without losing the input', function (): void {
    shopper();

    app()->instance( CustomerAddressService::class, new class( app( ArtisanPackUI\Ecommerce\Services\ActivityLogService::class ) ) extends CustomerAddressService {
        public function create( Customer $customer, array $attributes, ?int $actorUserId = null ): CustomerAddress
        {
            throw new RuntimeException( 'Database is down.' );
        }
    } );

    $this->post( route( 'artisanpack.ecommerce.account.addresses.store' ), checkoutAddress( [ 'address1' => '12 Work Street' ] ) )
        ->assertSessionHasInput( 'address1', '12 Work Street' );

    expect( queuedToasts() )->toContain( 'We couldn\'t save the address' );
} );

it( 'deletes an address', function (): void {
    [ , $customer ] = shopper();
    $address        = bookAddress( $customer );

    $this->delete( route( 'artisanpack.ecommerce.account.addresses.destroy', [ 'address' => $address->id ] ) )->assertRedirect();

    expect( CustomerAddress::query()->find( $address->id ) )->toBeNull()
        ->and( queuedToasts() )->toContain( 'Address deleted' );
} );

it( 'sets the default shipping and billing addresses, refusing any other type', function (): void {
    [ , $customer ] = shopper();
    $home           = bookAddress( $customer, [ 'is_default_shipping' => true, 'is_default_billing' => true ] );
    $work           = bookAddress( $customer, [ 'address1' => '12 Work Street' ] );
    $url            = route( 'artisanpack.ecommerce.account.addresses.default', [ 'address' => $work->id ] );

    $this->post( $url, [ 'type' => 'shipping' ] )->assertSessionHasNoErrors();
    $this->post( $url, [ 'type' => 'nonsense' ] )->assertSessionHasErrors( 'type' );

    expect( $work->refresh()->is_default_shipping )->toBeTrue()
        ->and( $work->is_default_billing )->toBeFalse()
        ->and( $home->refresh()->is_default_shipping )->toBeFalse()
        ->and( $home->is_default_billing )->toBeTrue();

    $this->post( $url, [ 'type' => 'billing' ] );

    expect( $work->refresh()->is_default_billing )->toBeTrue()
        ->and( $home->refresh()->is_default_billing )->toBeFalse();
} );

it( 'answers 404 for another customer\'s address', function ( string $method, string $route, array $data ): void {
    shopper();
    $stranger = bookAddress( Customer::factory()->create() );

    $this->{$method}( route( 'artisanpack.ecommerce.account.' . $route, [ 'address' => $stranger->id ] ), $data )->assertNotFound();

    expect( $stranger->refresh()->city )->toBe( 'Springfield' )
        ->and( $stranger->is_default_shipping )->toBeFalse();
} )->with( [
    'edit'        => [ 'patch', 'addresses.update', checkoutAddress( [ 'city' => 'Shelbyville' ] ) ],
    'delete'      => [ 'delete', 'addresses.destroy', [] ],
    'set default' => [ 'post', 'addresses.default', [ 'type' => 'shipping' ] ],
] );

it( 'rate limits saving addresses with the shopper write policy', function (): void {
    config()->set( 'artisanpack.ecommerce.rate_limits.cart.mutate.per_cart', 1 );

    [ , $customer ] = shopper();

    foreach ( [ '1 First Street', '2 Second Street' ] as $street ) {
        $this->post( route( 'artisanpack.ecommerce.account.addresses.store' ), checkoutAddress( [ 'address1' => $street ] ) );
    }

    expect( $customer->addresses()->pluck( 'address1' )->all() )->toBe( [ '1 First Street' ] )
        ->and( queuedToasts() )->toContain( 'Too many attempts' );
} );

it( 'rate limits deleting addresses and changing defaults', function ( string $action ): void {
    config()->set( 'artisanpack.ecommerce.rate_limits.cart.mutate.per_cart', 1 );

    [ , $customer ] = shopper();
    $first          = CustomerAddress::factory()->create( [ 'customer_id' => $customer->id ] );
    $second         = CustomerAddress::factory()->create( [ 'customer_id' => $customer->id ] );

    $run = fn ( CustomerAddress $address ) => 'delete' === $action
        ? $this->delete( route( 'artisanpack.ecommerce.account.addresses.destroy', [ 'address' => $address->id ] ) )
        : $this->post( route( 'artisanpack.ecommerce.account.addresses.default', [ 'address' => $address->id ] ), [ 'type' => 'billing' ] );

    $run( $first );
    $run( $second );

    expect( queuedToasts() )->toContain( 'Too many attempts' );

    if ( 'delete' === $action ) {
        expect( CustomerAddress::query()->find( $first->id ) )->toBeNull()
            ->and( CustomerAddress::query()->find( $second->id ) )->not->toBeNull();
    } else {
        expect( (bool) $first->refresh()->is_default_billing )->toBeTrue()
            ->and( (bool) $second->refresh()->is_default_billing )->toBeFalse();
    }
} )->with( [ 'delete', 'makeDefault' ] );

it( 'won\'t make a customer record for a user who hasn\'t verified their email', function (): void {
    $user = Tests\Fixtures\VerifiedUser::query()->findOrFail( makeUser( [ 'email' => 'squat@example.com' ] )->id );
    $this->actingAs( $user );

    $this->post( route( 'artisanpack.ecommerce.account.addresses.store' ), checkoutAddress() );

    expect( Customer::query()->count() )->toBe( 0 )
        ->and( queuedToasts() )->toContain( 'Verify your email address' );
} );
