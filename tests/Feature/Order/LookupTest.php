<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Services\CustomerService;
use ArtisanPackUI\Ecommerce\Services\GuestOrderLookupService;
use ArtisanPackUI\Ecommerce\Support\OrderViewToken;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\OrderLookupController;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    foreach ( [ 'ecommerce:lookup:ip:' . sha1( '127.0.0.1' ), 'ecommerce:lookup-request:ip:' . sha1( '127.0.0.1' ) ] as $key ) {
        RateLimiter::clear( $key );
    }
} );

/**
 * Submits the lookup form from the lookup page.
 *
 * @param  array<string, mixed>  $data  The form.
 */
function findOrder( array $data ): TestResponse
{
    return test()->from( route( 'artisanpack.ecommerce.storefront.lookup' ) )
        ->post( route( 'artisanpack.ecommerce.storefront.lookup.find' ), $data );
}

/**
 * The failure the lookup page shows after a submission.
 *
 * @return array{message: string, notFound: bool}|null
 */
function lookupFailure( array $data ): ?array
{
    findOrder( $data )->assertRedirect( route( 'artisanpack.ecommerce.storefront.lookup' ) );

    return storefrontPage( 'lookup' )['failure'];
}

/**
 * The token in a redirect to the signed order page.
 */
function lookupToken( TestResponse $response ): string
{
    $url = (string) $response->headers->get( 'Location' );

    return 1 === preg_match( '#/shop/order/([0-9]+-[0-9]+-[a-f0-9]{64})$#', $url, $matches ) ? $matches[1] : '';
}

it( 'renders the lookup form', function (): void {
    $this->get( route( 'artisanpack.ecommerce.storefront.lookup' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ): Assert => $page
            ->component( 'EcommerceStorefront/Order/Lookup' )
            ->where( 'findUrl', route( 'artisanpack.ecommerce.storefront.lookup.find' ) )
            ->where( 'failure', null )
            ->where( 'loginUrl', null ) );
} );

it( 'links a guest to sign in', function (): void {
    Route::get( 'login', static fn (): string => 'login' )->middleware( 'web' )->name( 'login' );
    app( 'router' )->getRoutes()->refreshNameLookups();

    expect( storefrontPage( 'lookup' )['loginUrl'] )->toBe( route( 'login' ) );

    $this->actingAs( makeUser() );

    expect( storefrontPage( 'lookup' )['loginUrl'] )->toBeNull();
} );

it( 'opens a short-lived signed page for the order when the email and number match', function (): void {
    Carbon::setTestNow( '2026-10-08 12:00:00' );

    $order = placedOrder( [ 'email' => 'ada@example.test', 'order_number' => 'ORD-1001' ] );

    $response = findOrder( [ 'email' => ' ADA@example.test ', 'order_number' => ' ORD-1001 ' ] )
        ->assertSessionHasNoErrors()
        ->assertHeader( 'Referrer-Policy', 'same-origin' );

    $token = lookupToken( $response );

    expect( $token )->not->toBe( '' )
        ->and( OrderViewToken::verify( $token )?->id )->toBe( $order->id );

    Carbon::setTestNow( '2026-10-08 13:01:00' );

    expect( OrderViewToken::verify( $token ) )->toBeNull();

    Carbon::setTestNow();
} );

it( 'requires a valid email and the order number', function (): void {
    findOrder( [] )->assertSessionHasErrors( [
        'email'        => 'Enter the email address you used for the order.',
        'order_number' => 'Enter the order number.',
    ] );

    findOrder( [ 'email' => 'not-an-email', 'order_number' => str_repeat( '1', 51 ) ] )
        ->assertSessionHasErrors( [
            'email'        => 'Enter a valid email address.',
            'order_number' => 'Keep this under 50 characters.',
        ] )
        ->assertRedirect( route( 'artisanpack.ecommerce.storefront.lookup' ) );
} );

it( 'gives one message for a wrong email, an unknown number, and an anonymized order', function (): void {
    placedOrder( [ 'email' => 'ada@example.test', 'order_number' => 'ORD-1001' ] );
    placedOrder( [ 'email' => CustomerService::ANONYMIZED_EMAIL, 'order_number' => 'ORD-1002' ] );

    $failures = collect( [ [ 'grace@example.test', 'ORD-1001' ], [ 'ada@example.test', 'ORD-9999' ], [ CustomerService::ANONYMIZED_EMAIL, 'ORD-1002' ] ] )
        ->map( fn ( array $attempt ): ?array => lookupFailure( [ 'email' => $attempt[0], 'order_number' => $attempt[1] ] ) )
        ->unique();

    expect( $failures )->toHaveCount( 1 )
        ->and( $failures->first() )->toBe( [ 'message' => 'We couldn\'t find an order with that email address and order number.', 'notFound' => true ] );
} );

it( 'shows the failure once', function (): void {
    lookupFailure( [ 'email' => 'grace@example.test', 'order_number' => 'ORD-1001' ] );

    expect( storefrontPage( 'lookup' )['failure'] )->toBeNull()
        ->and( session( OrderLookupController::FAILURE ) )->toBeNull();
} );

it( 'locks out repeated wrong guesses and says how long to wait', function (): void {
    config()->set( 'artisanpack.ecommerce.checkout.guest_lookup.max_failures_per_order', 2 );
    config()->set( 'artisanpack.ecommerce.checkout.guest_lookup.lockout_minutes', 15 );

    placedOrder( [ 'email' => 'ada@example.test', 'order_number' => 'ORD-1001' ] );

    foreach ( range( 1, 2 ) as $attempt ) {
        findOrder( [ 'email' => 'grace@example.test', 'order_number' => 'ORD-1001' ] );
    }

    expect( lookupFailure( [ 'email' => 'ada@example.test', 'order_number' => 'ORD-1001' ] ) )
        ->toBe( [ 'message' => 'Too many attempts. Try again in 15 minutes.', 'notFound' => false ] );

    RateLimiter::clear( 'ecommerce:lookup:order:' . sha1( 'ORD-1001' ) );
} );

it( 'is rate limited per IP', function (): void {
    config()->set( 'artisanpack.ecommerce.rate_limits.lookup.attempt.per_ip', 1 );

    placedOrder( [ 'email' => 'ada@example.test', 'order_number' => 'ORD-1001' ] );

    findOrder( [ 'email' => 'grace@example.test', 'order_number' => 'ORD-1001' ] );

    $failure = lookupFailure( [ 'email' => 'ada@example.test', 'order_number' => 'ORD-1001' ] );

    expect( $failure['message'] )->toStartWith( 'Too many attempts. Try again in' )
        ->and( $failure['notFound'] )->toBeFalse();

    RateLimiter::clear( 'ecommerce:lookup:order:' . sha1( 'ORD-1001' ) );
} );

it( 'reports an unexpected engine failure', function (): void {
    app()->instance( GuestOrderLookupService::class, Mockery::mock( GuestOrderLookupService::class, function ( $mock ): void {
        $mock->shouldReceive( 'find' )->andThrow( new RuntimeException( 'Database is down.' ) );
    } ) );

    expect( lookupFailure( [ 'email' => 'ada@example.test', 'order_number' => 'ORD-1001' ] ) )
        ->toBe( [ 'message' => 'We couldn\'t look up orders right now. Try again in a moment.', 'notFound' => false ] );
} );

it( 'serves the form privately and not indexed', function (): void {
    $this->get( route( 'artisanpack.ecommerce.storefront.lookup' ) )
        ->assertOk()
        ->assertHeader( 'X-Robots-Tag', 'noindex, nofollow' )
        ->assertHeader( 'Referrer-Policy', 'same-origin' );
} );
