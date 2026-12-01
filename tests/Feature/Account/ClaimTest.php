<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\CustomerClaimAttempt;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Services\CustomerClaimService;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    RateLimiter::clear( 'ecommerce:claim:ip:' . sha1( '127.0.0.1' ) );
} );

/**
 * An unclaimed guest order placed with `$email`.
 */
function guestOrderFor( string $email, string $number = 'ORD-1001' ): Order
{
    return placedOrder( [ 'email' => $email, 'order_number' => $number, 'is_claimed' => false ] );
}

/**
 * Posts the claim form, then returns the claim page's props.
 *
 * @return array<string, mixed>
 */
function claimOrders( string $number, string $postcode ): array
{
    test()->from( route( 'artisanpack.ecommerce.account.claim' ) )
        ->post( route( 'artisanpack.ecommerce.account.claim.store' ), [ 'order_number' => $number, 'postal_code' => $postcode ] )
        ->assertRedirect( route( 'artisanpack.ecommerce.account.claim' ) );

    return accountPage( 'claim' );
}

it( 'renders the claim page', function (): void {
    shopper();

    $this->get( route( 'artisanpack.ecommerce.account.claim' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ): Assert => $page
            ->component( 'EcommerceStorefront/Account/Claim' )
            ->where( 'claimUrl', route( 'artisanpack.ecommerce.account.claim.store' ) )
            ->where( 'ordersUrl', route( 'artisanpack.ecommerce.account.orders.index' ) )
            ->where( 'claimed', null )
            ->where( 'failure', null )
            ->where( 'shell.title', 'Claim orders' ) );
} );

it( 'claims the shopper\'s guest orders and moves them into the order history', function (): void {
    [ , $customer ] = verifiedShopper();

    $first  = guestOrderFor( $customer->email, 'ORD-1001' );
    $second = guestOrderFor( $customer->email, 'ORD-1002' );
    $other  = guestOrderFor( 'someone@example.test', 'ORD-1003' );

    $props = claimOrders( ' ORD-1001 ', '62 701' );

    expect( $props['claimed'] )->toBe( [ 'count' => 2, 'number' => 'ORD-1001' ] )
        ->and( $props['failure'] )->toBeNull()
        ->and( $first->refresh()->customer_id )->toBe( $customer->id )
        ->and( $first->is_claimed )->toBeTrue()
        ->and( $second->refresh()->customer_id )->toBe( $customer->id )
        ->and( $other->refresh()->customer_id )->toBeNull();

    expect( accountPage( 'claim' )['claimed'] )->toBeNull();
} );

it( 'requires the order number and postcode', function (): void {
    shopper();

    $this->post( route( 'artisanpack.ecommerce.account.claim.store' ), [] )
        ->assertSessionHasErrors( [ 'order_number' => 'Enter the order number.', 'postal_code' => 'Enter the postcode the order was shipped to.' ] );

    $this->post( route( 'artisanpack.ecommerce.account.claim.store' ), [ 'order_number' => str_repeat( '1', 51 ), 'postal_code' => str_repeat( '1', 21 ) ] )
        ->assertSessionHasErrors( [ 'order_number' => 'Keep this under 50 characters.', 'postal_code' => 'Keep this under 20 characters.' ] );

    expect( CustomerClaimAttempt::query()->count() )->toBe( 0 );
} );

it( 'gives one message for a wrong postcode, a wrong number, and someone else\'s order', function (): void {
    [ , $customer ] = verifiedShopper();

    guestOrderFor( $customer->email, 'ORD-1001' );
    guestOrderFor( 'someone@example.test', 'ORD-2002' );

    $messages = collect( [ [ 'ORD-1001', '99999' ], [ 'ORD-9999', '62701' ], [ 'ORD-2002', '62701' ] ] )
        ->map( fn ( array $attempt ): ?string => claimOrders( $attempt[0], $attempt[1] )['failure'] )
        ->unique();

    expect( $messages )->toHaveCount( 1 )
        ->and( $messages->first() )->toBe( 'We couldn\'t find a guest order with that order number and postcode under your email address.' );
} );

it( 'stops the shopper after the engine\'s failed-attempt cap', function (): void {
    config()->set( 'artisanpack.ecommerce.customers.claim_rate_limit', 2 );

    [ , $customer ] = verifiedShopper();
    $order          = guestOrderFor( $customer->email );

    claimOrders( 'ORD-1001', '00000' );
    claimOrders( 'ORD-1001', '00000' );

    expect( claimOrders( 'ORD-1001', '62701' )['failure'] )->toStartWith( 'Too many attempts.' )
        ->and( $order->refresh()->customer_id )->toBeNull();
} );

it( 'is rate limited', function (): void {
    config()->set( 'artisanpack.ecommerce.rate_limits.claim.attempt.per_ip', 1 );

    [ , $customer ] = verifiedShopper();
    guestOrderFor( $customer->email );

    claimOrders( 'ORD-1001', '00000' );

    expect( claimOrders( 'ORD-1001', '62701' )['failure'] )->toStartWith( 'Too many attempts. Try again in' )
        ->and( CustomerClaimAttempt::query()->count() )->toBe( 1 );
} );

it( 'tells a shopper whose account can\'t have a customer record yet', function (): void {
    config()->set( 'artisanpack.ecommerce-storefront-inertia.account.claim_requires_verified_email', false );

    // An unverified user can't take over a customer record another account's email already has.
    Customer::factory()->create( [ 'email' => 'taken@example.test' ] );
    $this->actingAs( makeUser( [ 'email' => 'taken@example.test' ] ) );

    expect( claimOrders( 'ORD-1001', '62701' )['failure'] )->toBe( 'Your account can\'t claim orders yet. Verify your email address and try again.' );
} );

it( 'reports an unexpected engine failure', function (): void {
    verifiedShopper();

    app()->instance( CustomerClaimService::class, Mockery::mock( CustomerClaimService::class, function ( $mock ): void {
        $mock->shouldReceive( 'claim' )->andThrow( new RuntimeException( 'Database is down.' ) );
    } ) );

    expect( claimOrders( 'ORD-1001', '62701' )['failure'] )->toBe( 'We couldn\'t claim your orders right now. Try again in a moment.' );
} );

it( 'won\'t claim for an account whose email isn\'t verified, even with a customer record', function (): void {
    $user = Tests\Fixtures\VerifiedUser::query()->findOrFail( makeUser()->id );
    Customer::factory()->create( [ 'user_id' => $user->id, 'email' => $user->email ] );
    $order = guestOrderFor( $user->email );

    $this->actingAs( $user );

    expect( claimOrders( 'ORD-1001', '62701' )['failure'] )->toBe( 'Your account can\'t claim orders yet. Verify your email address and try again.' )
        ->and( $order->refresh()->customer_id )->toBeNull()
        ->and( CustomerClaimAttempt::query()->count() )->toBe( 0 );
} );

it( 'won\'t claim for a user model that can\'t verify email, unless the host opts out', function (): void {
    [ , $customer ] = shopper();
    $order          = guestOrderFor( $customer->email );

    expect( claimOrders( 'ORD-1001', '62701' )['failure'] )->toBe( 'Guest orders can\'t be added to your account. Contact us if you need help with an earlier order.' )
        ->and( $order->refresh()->customer_id )->toBeNull()
        ->and( CustomerClaimAttempt::query()->count() )->toBe( 0 );

    config()->set( 'artisanpack.ecommerce-storefront-inertia.account.claim_requires_verified_email', false );

    expect( claimOrders( 'ORD-1001', '62701' )['claimed'] )->toBe( [ 'count' => 1, 'number' => 'ORD-1001' ] )
        ->and( $order->refresh()->customer_id )->toBe( $customer->id );
} );

it( 'won\'t claim when the customer record is under an older email than the user\'s verified one', function (): void {
    [ $user, $customer ] = verifiedShopper( [ 'email' => 'old@example.com' ] );
    $user->forceFill( [ 'email' => 'new@example.com' ] )->save();

    $order = guestOrderFor( 'old@example.com' );

    app()->instance( CustomerClaimService::class, Mockery::mock( CustomerClaimService::class, function ( $mock ): void {
        $mock->shouldNotReceive( 'claim' );
    } ) );

    $props = claimOrders( 'ORD-1001', '62701' );

    expect( $props['claimed'] )->toBeNull()
        ->and( $props['failure'] )->toBe( 'Your account can\'t claim orders yet. Verify your email address and try again.' )
        ->and( $order->refresh()->customer_id )->toBeNull()
        ->and( $customer->refresh()->email )->toBe( 'old@example.com' );
} );
