<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderItem;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\OrderPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\LineSummaries;
use Illuminate\Support\Facades\Route;

afterEach( function (): void {
    removeAllFilters( 'ap.ecommerceStorefrontInertia.order.statusLabel' );
} );

/**
 * A placed order whose one line has `$snapshot` merged in.
 *
 * @param  array<string, mixed>  $snapshot  Snapshot keys.
 * @param  int|null              $productId  The line's product; the original when omitted.
 */
function orderWithLine( array $snapshot, int|false|null $productId = false ): Order
{
    $order = placedOrder();
    $item  = $order->items->first();

    OrderItem::query()->whereKey( $item->id )->delete();
    OrderItem::factory()->create( [
        'order_id'          => $order->id,
        'product_id'        => false === $productId ? $item->product_id : $productId,
        'product_snapshot'  => [ ...$item->product_snapshot, ...$snapshot ],
        'quantity'          => 1,
        'unit_price_amount' => 0,
    ] );

    return $order->refresh();
}

it( 'labels, colors and marks each status', function ( string $status, string $label, string $color, string $icon ): void {
    expect( OrderPresenter::status( placedOrder( [ 'system_status' => $status ] ) ) )
        ->toBe( [ 'key' => $status, 'label' => $label, 'color' => $color, 'icon' => $icon ] );
} )->with( [
    'processing' => [ 'processing', 'Processing', 'info', 'clock' ],
    'complete'   => [ 'complete', 'Completed', 'success', 'circle-check' ],
    'pending'    => [ 'pending', 'Awaiting payment', 'warning', 'clock' ],
    'refunded'   => [ 'refunded', 'Refunded', 'warning', 'rotate-ccw' ],
    'cancelled'  => [ 'cancelled', 'Cancelled', 'neutral', 'circle-x' ],
    'failed'     => [ 'failed', 'Payment failed', 'error', 'circle-alert' ],
    'unknown'    => [ 'on_hold', 'On Hold', 'neutral', 'clock' ],
] );

it( 'order.statusLabel: renames a status for shoppers', function (): void {
    $order = placedOrder( [ 'system_status' => 'processing' ] );

    addFilter( 'ap.ecommerceStorefrontInertia.order.statusLabel', static fn ( string $label, Order $order ): string => 'Being packed', 10, 2 );

    expect( OrderPresenter::statusLabel( $order ) )->toBe( 'Being packed' )
        ->and( OrderPresenter::row( $order )['status'] )->toBe( 'Being packed' );
} );

it( 'keeps the default label when the filter returns nothing usable', function (): void {
    addFilter( 'ap.ecommerceStorefrontInertia.order.statusLabel', static fn (): string => '  ' );

    expect( OrderPresenter::statusLabel( placedOrder() ) )->toBe( 'Processing' );
} );

it( 'lists the variant, marks a free gift and keeps a line whose product is gone', function (): void {
    $order = orderWithLine( [ 'name' => 'Candle', 'variant_name' => 'Travel size', 'sku' => 'CDL-TRV', 'free_item' => true ], null );
    $line  = OrderPresenter::lines( $order )[0];

    expect( $line )->toMatchArray( [ 'name' => 'Candle', 'variant' => 'Travel size', 'sku' => 'CDL-TRV', 'quantity' => 1, 'free' => true, 'productId' => null, 'image' => null ] )
        ->and( $line['options'] )->toBe( LineSummaries::engineDescribes() ? $line['options'] : [ 'Travel size' ] )
        ->and( OrderPresenter::itemCount( $order ) )->toBe( 1 );
} );

it( 'names a line without a recorded name "Item"', function (): void {
    expect( OrderPresenter::lines( orderWithLine( [ 'name' => '  ' ] ) )[0]['name'] )->toBe( 'Item' );
} );

it( 'sends the image of a line whose product has one', function (): void {
    $mug   = makeProduct( 2000, [ 'name' => 'Mug', 'meta' => [ 'featured_image_url' => 'https://cdn.example.test/mug.jpg' ] ] );
    $order = placedOrder( [], null, [ $mug ] );

    expect( OrderPresenter::lines( $order )[0]['image'] )->toMatchArray( [ 'url' => 'https://cdn.example.test/mug.jpg', 'alt' => 'Mug' ] );
} );

it( 'shows the rows recorded when the order was placed', function (): void {
    if ( ! LineSummaries::engineDescribes() ) {
        $this->markTestSkipped( 'Needs engine 1.4 (LineOptionDescriber).' );
    }

    $order = orderWithLine( [ 'variant_name' => 'Ignored', 'option_lines' => [ [ 'label' => 'Size', 'value' => '16 × 20 in' ], [ 'label' => 'Frame', 'value' => 'Black oak' ] ] ] );

    expect( OrderPresenter::lines( $order )[0]['options'] )->toBe( [ 'Size: 16 × 20 in', 'Frame: Black oak' ] );
} );

it( 'falls back to the variant name for an order placed before the rows were recorded', function (): void {
    $order = orderWithLine( [ 'variant_name' => 'Blue / Large' ] );

    expect( LineSummaries::forOrderItem( $order->items->first() ) )->toBe( [ 'Blue / Large' ] );
} );

it( 'reads a row without a label as its value and drops rows without a value', function (): void {
    if ( ! LineSummaries::engineDescribes() ) {
        $this->markTestSkipped( 'Needs engine 1.4 (LineOptionDescriber).' );
    }

    $item = new OrderItem( [ 'product_snapshot' => [ 'option_lines' => [ [ 'label' => '', 'value' => 'Red' ], [ 'label' => 'Note', 'value' => '' ], [ 'label' => 'Size', 'value' => 'M' ] ] ] ] );

    expect( LineSummaries::forOrderItem( $item ) )->toBe( [ 'Red', 'Size: M' ] );
} );

it( 'totals an order with a coupon, chosen shipping and inclusive tax', function (): void {
    $order  = placedOrder( [ 'discount_amount' => 400, 'tax_amount' => 300, 'total_amount' => 4100, 'meta' => [ 'shipping_rate' => [ 'label' => 'Express' ], 'coupon_code' => 'WELCOME10', 'prices_include_tax' => true ] ] );
    $totals = OrderPresenter::totals( $order );

    expect( $totals['currency'] )->toBe( 'USD' )
        ->and( $totals['subtotal']['formatted'] )->toBe( '$40.00' )
        ->and( $totals['discounts'] )->toHaveCount( 1 )
        ->and( $totals['discounts'][0]['label'] )->toBe( 'Discount (WELCOME10)' )
        ->and( $totals['discounts'][0]['amount']['formatted'] )->toBe( '$4.00' )
        ->and( $totals['discounts'][0]['freeShipping'] )->toBeFalse()
        ->and( $totals['shipping'] )->toMatchArray( [ 'state' => 'chosen', 'label' => 'Express' ] )
        ->and( $totals['shipping']['amount']['formatted'] )->toBe( '$5.00' )
        ->and( $totals['tax']['amount']['formatted'] )->toBe( '$3.00' )
        ->and( $totals['tax']['inclusive'] )->toBeTrue()
        ->and( $totals['tax']['estimated'] )->toBeFalse()
        ->and( $totals['total']['formatted'] )->toBe( '$41.00' )
        ->and( $totals['refunded'] )->toBeNull();
} );

it( 'says shipping was free, or that nothing shipped', function (): void {
    expect( OrderPresenter::totals( placedOrder( [ 'shipping_amount' => 0 ] ) )['shipping']['state'] )->toBe( 'free' )
        ->and( OrderPresenter::totals( placedOrder( [ 'shipping_amount' => 0, 'shipping_address' => null ] ) )['shipping']['state'] )->toBe( 'none' )
        ->and( OrderPresenter::totals( placedOrder( [ 'discount_amount' => 100 ] ) )['discounts'][0]['label'] )->toBe( 'Discount' );
} );

it( 'sends both addresses when billing differs, and no payment method when none was taken', function (): void {
    $order   = placedOrder( [
        'billing_address'     => [ 'first_name' => 'Pat', 'last_name' => 'Lee', 'address1' => '9 Billing Road', 'city' => 'Austin', 'region_code' => 'TX', 'postal_code' => '73301', 'country_code' => 'US' ],
        'payment_gateway_key' => null,
    ] );
    $details = OrderPresenter::details( $order );

    expect( $details['billingSameAsShipping'] )->toBeFalse()
        ->and( $details['billingAddress']['lines'] )->toContain( '9 Billing Road' )
        ->and( $details['paymentMethod'] )->toBeNull()
        ->and( $details['customerNote'] )->toBeNull();
} );

it( 'names an unknown gateway after its key', function (): void {
    expect( OrderPresenter::paymentMethod( placedOrder( [ 'payment_gateway_key' => 'bank_transfer' ] ) ) )->toBe( 'Bank Transfer' );
} );

it( 'turns an order into a list row linking to the account', function (): void {
    $order = placedOrder();

    expect( OrderPresenter::row( $order )['url'] )->toBeNull();

    Route::get( 'account/orders/{order}', static fn (): string => 'order' )->middleware( 'web' )->name( 'artisanpack.ecommerce.account.orders.show' );
    app( 'router' )->getRoutes()->refreshNameLookups();

    $row = OrderPresenter::row( $order );

    expect( $row )->toMatchArray( [ 'id' => $order->id, 'number' => $order->order_number, 'status' => 'Processing', 'color' => 'info', 'items' => 2 ] )
        ->and( $row['total']['formatted'] )->toBe( '$45.00' )
        ->and( $row['url'] )->toBe( route( 'artisanpack.ecommerce.account.orders.show', [ 'order' => $order->id ] ) );
} );
