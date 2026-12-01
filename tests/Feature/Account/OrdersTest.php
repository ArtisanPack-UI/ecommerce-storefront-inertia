<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\OrderNote;
use ArtisanPackUI\Ecommerce\Services\CustomerOrderHistory;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\Account\OrderController;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CartAdditions;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts;
use Inertia\Testing\AssertableInertia as Assert;

it( 'lists the shopper\'s orders with number, date, status, total, and item count', function (): void {
    [ , $customer ] = shopper();
    $order          = placedOrder( [ 'total_amount' => 4500 ], $customer );
    placedOrder( [ 'order_number' => 'SOMEONEELSE' ] );

    $this->get( route( 'artisanpack.ecommerce.account.orders.index' ) )
        ->assertOk()
        ->assertHeader( 'Cache-Control', 'no-store, private' )
        ->assertInertia( fn ( Assert $page ): Assert => $page
            ->component( 'EcommerceStorefront/Account/Orders' )
            ->has( 'orders', 1 )
            ->where( 'orders.0.number', $order->order_number )
            ->where( 'orders.0.url', route( 'artisanpack.ecommerce.account.orders.show', [ 'order' => $order->id ] ) )
            ->where( 'orders.0.status', 'Processing' )
            ->where( 'orders.0.total.formatted', '$45.00' )
            ->where( 'orders.0.items', 2 )
            ->where( 'status', '' )
            ->where( 'filters.1', [ 'value' => 'open', 'label' => 'Open' ] )
            ->where( 'pagination.total', 1 )
            ->etc() );
} );

it( 'filters by status group, and ignores an unknown one', function (): void {
    [ , $customer ] = shopper();
    placedOrder( [ 'order_number' => 'OPEN1' ], $customer );
    placedOrder( [ 'order_number' => 'DONE1', 'system_status' => 'complete' ], $customer );
    placedOrder( [ 'order_number' => 'GONE1', 'system_status' => 'cancelled' ], $customer );

    $numbers = static fn ( array $query ): array => array_column( accountPage( 'orders.index', $query )['orders'], 'number' );

    expect( $numbers( [ 'status' => 'completed' ] ) )->toBe( [ 'DONE1' ] )
        ->and( $numbers( [ 'status' => 'cancelled' ] ) )->toBe( [ 'GONE1' ] )
        ->and( $numbers( [ 'status' => 'pending\' OR 1=1' ] ) )->toHaveCount( 3 )
        ->and( accountPage( 'orders.index', [ 'status' => 'nope' ] )['status'] )->toBe( '' );
} );

it( 'paginates the history, keeping the filter in the links', function (): void {
    [ , $customer ] = shopper();

    foreach ( range( 1, OrderController::PER_PAGE + 2 ) as $day ) {
        placedOrder( [ 'order_number' => 'ORD' . str_pad( (string) $day, 3, '0', STR_PAD_LEFT ), 'placed_at' => now()->subDays( 100 - $day ) ], $customer );
    }

    $first  = accountPage( 'orders.index', [ 'status' => 'open' ] );
    $second = accountPage( 'orders.index', [ 'status' => 'open', 'page' => 2 ] );

    expect( array_column( $first['orders'], 'number' ) )->toContain( 'ORD012' )->not->toContain( 'ORD002' )
        ->and( $first['pagination']['lastPage'] )->toBe( 2 )
        ->and( $first['pagination']['nextUrl'] )->toContain( 'status=open' )
        ->and( array_column( $second['orders'], 'number' ) )->toBe( [ 'ORD002', 'ORD001' ] );
} );

it( 'shows an empty list to a user the store has no customer record for', function (): void {
    $this->actingAs( makeUser() );
    placedOrder();

    expect( accountPage( 'orders.index' ) )->toMatchArray( [ 'orders' => [], 'pagination' => null, 'failed' => false ] );
} );

it( 'says when the engine can\'t load the orders', function (): void {
    shopper();

    app()->instance( CustomerOrderHistory::class, new class extends CustomerOrderHistory {
        public function query( Customer $customer, ?string $status = null ): Illuminate\Database\Eloquent\Builder
        {
            throw new RuntimeException( 'Database is down.' );
        }
    } );

    expect( accountPage( 'orders.index' )['failed'] )->toBeTrue();
} );

it( 'shows one of the shopper\'s orders with "Buy again"', function (): void {
    [ , $customer ] = shopper();
    $order          = placedOrder( [], $customer );

    OrderNote::factory()->create( [ 'order_id' => $order->id, 'body' => 'Your parcel left our warehouse.', 'is_customer_visible' => true ] );
    OrderNote::factory()->create( [ 'order_id' => $order->id, 'body' => 'Internal note.', 'is_customer_visible' => false ] );

    $this->get( route( 'artisanpack.ecommerce.account.orders.show', [ 'order' => $order->id ] ) )
        ->assertOk()
        ->assertHeader( 'X-Robots-Tag', 'noindex, nofollow' )
        ->assertInertia( fn ( Assert $page ): Assert => $page
            ->component( 'EcommerceStorefront/Account/OrderShow' )
            ->where( 'readOnly', false )
            ->where( 'order.number', $order->order_number )
            ->where( 'canBuyAgain', true )
            ->where( 'buyAgainUrl', route( 'artisanpack.ecommerce.account.orders.buy-again', [ 'order' => $order->id ] ) )
            ->where( 'ordersUrl', route( 'artisanpack.ecommerce.account.orders.index' ) )
            ->where( 'downloadsUrl', route( 'artisanpack.ecommerce.account.downloads' ) )
            ->where( 'shell.title', 'Order ' . $order->order_number )
            ->has( 'order.notes', 1 )
            ->etc() );
} );

it( 'answers 404 for another customer\'s order, a guest order, or an unknown one', function ( Closure $reference ): void {
    shopper();

    $order = $reference();

    $this->get( route( 'artisanpack.ecommerce.account.orders.show', [ 'order' => $order ] ) )->assertNotFound();
    $this->post( route( 'artisanpack.ecommerce.account.orders.buy-again', [ 'order' => $order ] ) )->assertNotFound();
} )->with( [
    'another customer\'s' => [ fn (): int => placedOrder( [], Customer::factory()->create() )->id ],
    'a guest order'       => [ fn (): int => placedOrder()->id ],
    'unknown'             => [ fn (): string => '999999' ],
] );

it( 'adds the lines that can still be bought to the cart, reports the rest, and opens the drawer', function (): void {
    [ , $customer ] = shopper();

    $available = makeProduct( 2000, [ 'name' => 'Coffee' ] );
    $gone      = makeProduct( 1500, [ 'name' => 'Old blend' ] );
    $order     = placedOrder( [], $customer, [ $available, $gone ] );

    $gone->delete();

    $this->from( route( 'artisanpack.ecommerce.account.orders.show', [ 'order' => $order->id ] ) )
        ->post( route( 'artisanpack.ecommerce.account.orders.buy-again', [ 'order' => $order->id ] ) )
        ->assertRedirect( route( 'artisanpack.ecommerce.account.orders.show', [ 'order' => $order->id ] ) )
        ->assertSessionHas( CartAdditions::OPEN_DRAWER, true );

    $toast = session( Toasts::SESSION_KEY )[0];
    $cart  = app( StorefrontCart::class )->current();

    expect( $cart->items()->pluck( 'quantity', 'product_id' )->all() )->toBe( [ $available->id => 2 ] )
        ->and( $toast['title'] ?? null )->toBe( 'Added 1 item to your cart' )
        ->and( json_encode( $toast ) )->toContain( 'Old blend' );
} );

it( 'says nothing was added when no line can be bought', function (): void {
    [ , $customer ] = shopper();

    $gone  = makeProduct( 1500, [ 'name' => 'Old blend' ] );
    $order = placedOrder( [], $customer, [ $gone ] );

    $gone->delete();

    $this->post( route( 'artisanpack.ecommerce.account.orders.buy-again', [ 'order' => $order->id ] ) )
        ->assertSessionMissing( CartAdditions::OPEN_DRAWER );

    expect( json_encode( session( Toasts::SESSION_KEY ) ) )->toContain( 'Nothing was added to your cart' );
} );

it( 'rate limits "Buy again" with the cart write policy', function (): void {
    config()->set( 'artisanpack.ecommerce.rate_limits.cart.mutate.per_cart', 1 );
    config()->set( 'artisanpack.ecommerce.rate_limits.cart.mutate.per_ip', 1 );

    [ , $customer ] = shopper();
    $order          = placedOrder( [], $customer );

    $this->post( route( 'artisanpack.ecommerce.account.orders.buy-again', [ 'order' => $order->id ] ) );
    session()->forget( Toasts::SESSION_KEY );
    app( StorefrontCart::class )->refresh();

    $this->post( route( 'artisanpack.ecommerce.account.orders.buy-again', [ 'order' => $order->id ] ) );

    expect( json_encode( session( Toasts::SESSION_KEY ) ) )->toContain( 'Slow down' );
} );
