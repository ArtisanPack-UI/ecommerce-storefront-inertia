<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\DigitalDownload;
use ArtisanPackUI\Ecommerce\Models\DigitalFile;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Support\OrderViewToken;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    Route::get( 'register', static fn (): string => 'register' )->middleware( 'web' )->name( 'register' );
    app( 'router' )->getRoutes()->refreshNameLookups();
} );

/**
 * The confirmation page's props.
 *
 * @param  array<string, mixed>  $query  The query string.
 *
 * @return array<string, mixed>
 */
function confirmationProps( int|string $order, array $query = [] ): array
{
    return storefrontPage( 'confirmation', $query, [ 'order' => $order ] );
}

it( 'shows a guest their order with a signed token', function (): void {
    $order = placedOrder( [ 'customer_note' => 'Ring the bell' ] );

    $this->get( route( 'artisanpack.ecommerce.storefront.confirmation', [ 'order' => $order->id, 'token' => OrderViewToken::for( $order ) ] ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ): Assert => $page
            ->component( 'EcommerceStorefront/Order/Confirmation' )
            ->where( 'owner', false )
            ->where( 'order.number', $order->order_number )
            ->where( 'order.status.label', 'Processing' )
            ->where( 'order.status.color', 'info' )
            ->where( 'order.lines.0.name', 'Mug' )
            ->where( 'order.customerNote', 'Ring the bell' )
            ->where( 'order.totals.total.formatted', '$45.00' )
            ->where( 'order.totals.shipping.state', 'chosen' )
            ->where( 'order.totals.shipping.label', 'Standard' )
            ->where( 'order.email', 'guest@example.test' )
            ->where( 'registerUrl', route( 'register' ) )
            ->where( 'lookupUrl', route( 'artisanpack.ecommerce.storefront.lookup' ) )
            ->where( 'accountUrl', null )
            ->where( 'downloadsUrl', null )
            ->where( 'catalogUrl', route( 'artisanpack.ecommerce.storefront.catalog' ) )
            ->etc() );

    $props = confirmationProps( $order->id, [ 'token' => OrderViewToken::for( $order ) ] );

    expect( $props['order']['shippingAddress']['lines'] )->toContain( '1 Main Street' )
        ->and( $props['order']['billingAddress'] )->toBeNull()
        ->and( $props['order']['billingSameAsShipping'] )->toBeTrue();
} );

it( 'shows the owner their order without a token, with a link to their account', function (): void {
    Route::get( 'account/orders/{order}', static fn (): string => 'order' )->middleware( 'web' )->name( 'artisanpack.ecommerce.account.orders.show' );
    app( 'router' )->getRoutes()->refreshNameLookups();

    [ , $customer ] = shopper();
    $order          = placedOrder( [], $customer );

    $props = confirmationProps( $order->id );

    expect( $props['owner'] )->toBeTrue()
        ->and( $props['order']['number'] )->toBe( $order->order_number )
        ->and( $props['accountUrl'] )->toBe( route( 'artisanpack.ecommerce.account.orders.show', [ 'order' => $order->id ] ) )
        ->and( $props['registerUrl'] )->toBeNull()
        ->and( $props['lookupUrl'] )->toBeNull();
} );

it( 'tells the engine which order the page shows', function (): void {
    $order = placedOrder();

    confirmationProps( $order->id, [ 'token' => OrderViewToken::for( $order ) ] );

    expect( app( StorefrontContext::class )->order()?->id )->toBe( $order->id );
} );

it( 'answers 404 without a valid token or ownership', function ( Closure $arrange ): void {
    $order = placedOrder();

    [ $reference, $token ] = $arrange( $order );

    $this->get( route( 'artisanpack.ecommerce.storefront.confirmation', array_filter( [ 'order' => $reference, 'token' => $token ] ) ) )->assertNotFound();
} )->with( [
    'no token'        => [ fn ( Order $order ): array => [ $order->id, null ] ],
    'tampered token'  => [ fn ( Order $order ): array => [ $order->id, substr( OrderViewToken::for( $order ), 0, -1 ) . 'x' ] ],
    'expired token'   => [ fn ( Order $order ): array => [ $order->id, OrderViewToken::for( $order, Carbon::now()->subDay() ) ] ],
    'another order'   => [ fn ( Order $order ): array => [ $order->id, OrderViewToken::for( placedOrder() ) ] ],
    'not a number'    => [ fn ( Order $order ): array => [ 'abc', OrderViewToken::for( $order ) ] ],
    'someone else\'s' => [ function ( Order $order ): array {
        shopper();

        return [ placedOrder( [], Customer::factory()->create() )->id, null ];
    } ],
] );

it( 'lists the downloads digital lines unlocked', function (): void {
    $order = placedOrder();
    $file  = DigitalFile::factory()->create( [ 'label' => 'Field guide (PDF)', 'product_id' => $order->items->first()->product_id ] );

    DigitalDownload::factory()->create( [
        'order_item_id'       => $order->items->first()->id,
        'digital_file_id'     => $file->id,
        'downloads_remaining' => 3,
    ] );

    $downloads = confirmationProps( $order->id, [ 'token' => OrderViewToken::for( $order ) ] )['order']['downloads'];

    expect( $downloads )->toHaveCount( 1 )
        ->and( $downloads[0]['name'] )->toBe( 'Field guide (PDF)' )
        ->and( $downloads[0]['remaining'] )->toBe( 3 );
} );

it( 'changes nothing when the page is visited again', function (): void {
    $order = placedOrder();
    $token = OrderViewToken::for( $order );
    $fired = 0;

    addAction( 'ap.ecommerce.order.placed', function () use ( &$fired ): void {
        $fired++;
    } );

    $before = $order->refresh()->toArray();

    confirmationProps( $order->id, [ 'token' => $token ] );
    confirmationProps( $order->id, [ 'token' => $token ] );

    expect( $order->refresh()->toArray() )->toBe( $before )
        ->and( $fired )->toBe( 0 )
        ->and( Order::query()->count() )->toBe( 1 );
} );

it( 'serves the page privately and not indexed', function (): void {
    $order = placedOrder();

    $response = $this->get( route( 'artisanpack.ecommerce.storefront.confirmation', [ 'order' => $order->id, 'token' => OrderViewToken::for( $order ) ] ) )
        ->assertOk()
        ->assertHeader( 'X-Robots-Tag', 'noindex, nofollow' )
        ->assertHeader( 'Referrer-Policy', 'same-origin' );

    expect( $response->headers->get( 'Cache-Control' ) )->toContain( 'no-store' );

    $this->withHeaders( [ 'X-Inertia' => 'true', 'X-Inertia-Version' => '' ] )
        ->get( route( 'artisanpack.ecommerce.storefront.confirmation', [ 'order' => $order->id, 'token' => OrderViewToken::for( $order ) ] ) )
        ->assertOk()
        ->assertHeader( 'X-Robots-Tag', 'noindex, nofollow' );
} );
