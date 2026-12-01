<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Contracts\PaymentGateway;
use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\OrderNote;
use ArtisanPackUI\Ecommerce\Models\Refund;
use ArtisanPackUI\Ecommerce\Models\Shipment;
use ArtisanPackUI\Ecommerce\Registries\PaymentGatewayRegistry;
use ArtisanPackUI\Ecommerce\Support\OrderViewToken;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * The order view's props for a token.
 *
 * @return array<string, mixed>
 */
function orderViewProps( string $token ): array
{
    return storefrontPage( 'order-view', [], [ 'token' => $token ] );
}

it( 'shows the order read-only on its signed page, not indexed', function (): void {
    $order = placedOrder( [ 'email' => 'ada@example.test', 'order_number' => 'ORD-1001' ] );

    $this->get( route( 'artisanpack.ecommerce.storefront.order-view', [ 'token' => OrderViewToken::for( $order ) ] ) )
        ->assertOk()
        ->assertHeader( 'X-Robots-Tag', 'noindex, nofollow' )
        ->assertHeader( 'Referrer-Policy', 'same-origin' )
        ->assertInertia( fn ( Assert $page ): Assert => $page
            ->component( 'EcommerceStorefront/Account/OrderShow' )
            ->where( 'readOnly', true )
            ->where( 'order.number', 'ORD-1001' )
            ->where( 'order.lines.0.name', 'Mug' )
            ->where( 'canBuyAgain', false )
            ->where( 'buyAgainUrl', null )
            ->where( 'ordersUrl', null )
            ->where( 'downloadsUrl', null )
            ->where( 'lookupUrl', route( 'artisanpack.ecommerce.storefront.lookup' ) )
            ->etc() );
} );

it( 'answers 404 for a tampered or expired order link', function (): void {
    $order = placedOrder();
    $token = OrderViewToken::for( $order );

    $this->get( route( 'artisanpack.ecommerce.storefront.order-view', [ 'token' => substr( $token, 0, -1 ) . ( str_ends_with( $token, 'a' ) ? 'b' : 'a' ) ] ) )->assertNotFound();
    $this->get( route( 'artisanpack.ecommerce.storefront.order-view', [ 'token' => OrderViewToken::for( $order, now()->subMinute() ) ] ) )->assertNotFound();
    $this->get( '/shop/order/not-a-token' )->assertNotFound();
} );

it( 'points the engine\'s guest order links at the signed page', function (): void {
    $order = placedOrder();

    expect( config( 'artisanpack.ecommerce.checkout.order_view_url' ) )->toBe( url( 'shop/order/{token}' ) )
        ->and( OrderViewToken::url( $order ) )->toStartWith( url( 'shop/order/' ) );

    $this->get( OrderViewToken::url( $order ) )->assertOk();
} );

it( 'shows the signed-in owner their order as in their account', function (): void {
    Route::post( 'account/orders/{order}/buy-again', static fn (): string => 'ok' )->middleware( 'web' )->name( 'artisanpack.ecommerce.account.orders.buy-again' );
    Route::get( 'account/orders', static fn (): string => 'orders' )->middleware( 'web' )->name( 'artisanpack.ecommerce.account.orders.index' );
    app( 'router' )->getRoutes()->refreshNameLookups();

    [ , $customer ] = shopper();
    $order          = placedOrder( [], $customer );

    $props = orderViewProps( OrderViewToken::for( $order ) );

    expect( $props['readOnly'] )->toBeFalse()
        ->and( $props['canBuyAgain'] )->toBeTrue()
        ->and( $props['buyAgainUrl'] )->toBe( route( 'artisanpack.ecommerce.account.orders.buy-again', [ 'order' => $order->id ] ) )
        ->and( $props['ordersUrl'] )->toBe( route( 'artisanpack.ecommerce.account.orders.index' ) )
        ->and( $props['lookupUrl'] )->toBeNull();
} );

it( 'keeps another customer\'s order read-only', function (): void {
    $order = placedOrder( [], Customer::factory()->create() );

    shopper();

    expect( orderViewProps( OrderViewToken::for( $order ) )['readOnly'] )->toBeTrue();
} );

it( 'shows the lines, totals, addresses, and payment method', function (): void {
    $gateway = Mockery::mock( PaymentGateway::class );
    $gateway->shouldReceive( 'label' )->andReturn( 'Fake card' );

    app()->instance( PaymentGatewayRegistry::class, Mockery::mock( PaymentGatewayRegistry::class, function ( $mock ) use ( $gateway ): void {
        $mock->shouldReceive( 'find' )->with( 'fake' )->andReturn( $gateway );
    } ) );

    $order = placedOrder( [ 'payment_gateway_key' => 'fake' ] );
    $props = orderViewProps( OrderViewToken::for( $order ) )['order'];

    expect( $props['status']['label'] )->toBe( 'Processing' )
        ->and( $props['lines'][0]['sku'] )->toBe( 'SKU-' . $order->items->first()->product_id )
        ->and( $props['lines'][0]['quantity'] )->toBe( 2 )
        ->and( $props['lines'][0]['unit']['formatted'] )->toBe( '$20.00' )
        ->and( $props['lines'][0]['total']['formatted'] )->toBe( '$40.00' )
        ->and( $props['itemCount'] )->toBe( 2 )
        ->and( $props['shippingAddress']['lines'] )->toContain( '1 Main Street' )
        ->and( $props['paymentMethod'] )->toBe( 'Fake card' )
        ->and( $props['totals']['total']['formatted'] )->toBe( '$45.00' );
} );

it( 'shows shipments with safe tracking links, refunds, and the store\'s notes for the shopper', function (): void {
    $order = placedOrder( [ 'total_refunded_amount' => 1000 ] );

    Shipment::factory()->create( [ 'order_id' => $order->id, 'carrier' => 'UPS', 'tracking_number' => '1Z999', 'tracking_url' => 'https://ups.test/track/1Z999', 'status' => Shipment::STATUS_IN_TRANSIT, 'shipped_at' => now() ] );
    Shipment::factory()->create( [ 'order_id' => $order->id, 'carrier' => 'Sketchy', 'tracking_number' => 'XX1', 'tracking_url' => 'javascript:alert(1)', 'status' => Shipment::STATUS_PENDING ] );
    Refund::factory()->create( [ 'order_id' => $order->id, 'amount' => 1000, 'currency' => 'USD', 'status' => Refund::STATUS_SUCCEEDED ] );
    OrderNote::factory()->create( [ 'order_id' => $order->id, 'body' => 'Your parcel left our warehouse.', 'is_customer_visible' => true ] );
    OrderNote::factory()->create( [ 'order_id' => $order->id, 'body' => 'Internal: customer was rude.', 'is_customer_visible' => false ] );

    $props = orderViewProps( OrderViewToken::for( $order ) )['order'];

    expect( $props['shipments'] )->toHaveCount( 2 )
        ->and( $props['shipments'][0] )->toMatchArray( [ 'carrier' => 'UPS', 'status' => 'In transit', 'tracking' => '1Z999', 'url' => 'https://ups.test/track/1Z999' ] )
        ->and( array_column( $props['shipments'][0]['steps'], 'state' ) )->toBe( [ 'complete', 'complete', 'current', 'upcoming' ] )
        ->and( $props['shipments'][1] )->toMatchArray( [ 'carrier' => 'Sketchy', 'status' => 'Preparing', 'tracking' => 'XX1', 'url' => null ] )
        ->and( $props['refunds'] )->toHaveCount( 1 )
        ->and( $props['refunds'][0]['amount']['formatted'] )->toBe( '$10.00' )
        ->and( $props['refunds'][0]['pending'] )->toBeFalse()
        ->and( $props['totals']['refunded']['formatted'] )->toBe( '$10.00' )
        ->and( array_column( $props['notes'], 'body' ) )->toBe( [ 'Your parcel left our warehouse.' ] );
} );
