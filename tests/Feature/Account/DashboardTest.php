<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\CustomerAddress;
use ArtisanPackUI\Ecommerce\Models\DigitalDownload;
use ArtisanPackUI\Ecommerce\Models\DigitalFile;
use ArtisanPackUI\Ecommerce\Services\CustomerOrderHistory;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

it( 'greets the shopper and lists their three latest orders', function (): void {
    [ , $customer ] = shopper( [ 'first_name' => 'Ada' ] );

    $orders = collect( range( 1, 4 ) )->map( fn ( int $day ) => placedOrder( [ 'placed_at' => now()->subDays( 5 - $day ) ], $customer ) );
    placedOrder();

    $this->get( route( 'artisanpack.ecommerce.account.dashboard' ) )
        ->assertOk()
        ->assertHeader( 'X-Robots-Tag', 'noindex, nofollow' )
        ->assertInertia( fn ( Assert $page ): Assert => $page
            ->component( 'EcommerceStorefront/Account/Dashboard' )
            ->where( 'name', 'Ada' )
            ->where( 'shell.title', 'Welcome back, Ada.' )
            ->has( 'orders', 3 )
            ->where( 'orders.0.id', $orders[3]->id )
            ->where( 'orders.2.id', $orders[1]->id )
            ->where( 'orders.0.status', 'Processing' )
            ->where( 'orders.0.items', 2 )
            ->where( 'orders.0.url', route( 'artisanpack.ecommerce.account.orders.show', [ 'order' => $orders[3]->id ] ) )
            ->where( 'ordersUrl', route( 'artisanpack.ecommerce.account.orders.index' ) )
            ->where( 'failed', false )
            ->etc() );
} );

it( 'shows the default addresses and how many downloads are still usable', function (): void {
    [ , $customer ] = shopper();

    CustomerAddress::factory()->create( [ 'customer_id' => $customer->id, 'address1' => '9 Ship Lane', 'is_default_shipping' => true, 'is_default_billing' => false ] );
    CustomerAddress::factory()->create( [ 'customer_id' => $customer->id, 'address1' => '4 Bill Road', 'is_default_shipping' => false, 'is_default_billing' => true ] );
    CustomerAddress::factory()->create( [ 'customer_id' => $customer->id, 'address1' => '7 Other Way', 'is_default_shipping' => false, 'is_default_billing' => false ] );

    $order = placedOrder( [], $customer );
    $file  = DigitalFile::factory()->create( [ 'product_id' => $order->items->first()->product_id ] );
    $base  = [ 'order_item_id' => $order->items->first()->id, 'digital_file_id' => $file->id ];

    DigitalDownload::factory()->create( $base + [ 'expires_at' => now()->addDay(), 'downloads_remaining' => 3 ] );
    DigitalDownload::factory()->create( $base + [ 'expires_at' => null, 'downloads_remaining' => null ] );
    DigitalDownload::factory()->create( $base + [ 'expires_at' => now()->subDay(), 'downloads_remaining' => 3 ] );
    DigitalDownload::factory()->create( $base + [ 'expires_at' => null, 'downloads_remaining' => 0 ] );

    $props = accountPage( 'dashboard' );

    expect( $props['shippingAddress']['lines'] )->toContain( '9 Ship Lane' )
        ->and( $props['billingAddress']['lines'] )->toContain( '4 Bill Road' )
        ->and( $props['billingSame'] )->toBeFalse()
        ->and( $props['downloads'] )->toBe( 2 );
} );

it( 'works for a signed-in user the store has no customer record for', function (): void {
    $this->actingAs( makeUser( [ 'name' => 'Grace' ] ) );

    $props = accountPage( 'dashboard' );

    expect( $props['name'] )->toBe( 'Grace' )
        ->and( $props['orders'] )->toBe( [] )
        ->and( $props['shippingAddress'] )->toBeNull()
        ->and( $props['downloads'] )->toBe( 0 )
        ->and( $props['failed'] )->toBeFalse();
} );

it( 'links to the host\'s profile and password screens when they exist', function (): void {
    Route::get( 'settings/profile', static fn (): string => 'profile' )->middleware( 'web' )->name( 'settings.profile' );
    app( 'router' )->getRoutes()->refreshNameLookups();

    shopper();

    $props = accountPage( 'dashboard' );

    expect( $props['profileUrl'] )->toBe( route( 'settings.profile' ) )
        ->and( $props['passwordUrl'] )->toBeNull();
} );

it( 'still renders when the engine can\'t load the orders', function (): void {
    shopper( [ 'first_name' => 'Ada' ] );

    app()->instance( CustomerOrderHistory::class, new class extends CustomerOrderHistory {
        public function query( ArtisanPackUI\Ecommerce\Models\Customer $customer, ?string $status = null ): Illuminate\Database\Eloquent\Builder
        {
            throw new RuntimeException( 'Database is down.' );
        }
    } );

    expect( accountPage( 'dashboard' ) )->toMatchArray( [ 'failed' => true, 'name' => 'Ada' ] );
} );

it( 'counts the guest orders a verified shopper can claim', function (): void {
    [ , $customer ] = verifiedShopper();

    placedOrder( [ 'email' => $customer->email, 'is_claimed' => false ] );
    placedOrder( [ 'email' => $customer->email, 'is_claimed' => false ] );
    placedOrder( [ 'email' => 'someone@example.test', 'is_claimed' => false ] );
    placedOrder( [], $customer );

    expect( accountPage( 'dashboard' ) )->toMatchArray( [ 'claimable' => 2, 'claimUrl' => route( 'artisanpack.ecommerce.account.claim' ) ] );
} );

it( 'doesn\'t count claimable orders for a user model that can\'t verify email, by default', function (): void {
    [ , $customer ] = shopper();

    placedOrder( [ 'email' => $customer->email, 'is_claimed' => false ] );

    expect( accountPage( 'dashboard' )['claimable'] )->toBe( 0 );

    config()->set( 'artisanpack.ecommerce-storefront-inertia.account.claim_requires_verified_email', false );

    expect( accountPage( 'dashboard' )['claimable'] )->toBe( 1 );
} );

it( 'doesn\'t count orders under an older email than the user\'s verified one', function (): void {
    [ $user ] = verifiedShopper( [ 'email' => 'old@example.com' ] );
    $user->forceFill( [ 'email' => 'new@example.com' ] )->save();

    placedOrder( [ 'email' => 'old@example.com', 'is_claimed' => false ] );
    placedOrder( [ 'email' => 'new@example.com', 'is_claimed' => false ] );

    expect( accountPage( 'dashboard' )['claimable'] )->toBe( 0 );
} );

it( 'sends a guest to sign in', function (): void {
    Route::get( 'login', static fn (): string => 'login' )->middleware( 'web' )->name( 'login' );
    app( 'router' )->getRoutes()->refreshNameLookups();

    $this->get( route( 'artisanpack.ecommerce.account.dashboard' ) )->assertRedirect( route( 'login' ) );
} );
