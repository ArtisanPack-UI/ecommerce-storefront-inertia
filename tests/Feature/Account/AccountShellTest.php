<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Registries\AccountMenuRegistry;
use Illuminate\Support\Facades\Route;

it( 'gives every account page the shell with the title and the shopper', function (): void {
    shopper();
    auth()->user()->forceFill( [ 'name' => 'Dana Reyes', 'email' => 'dana@example.test' ] )->save();

    $shell = accountPage( 'orders.index' )['shell'];

    expect( $shell['title'] )->toBe( 'Orders' )
        ->and( $shell['shopper'] )->toBe( [ 'name' => 'Dana Reyes', 'email' => 'dana@example.test', 'initials' => 'DR' ] )
        ->and( $shell['signOutUrl'] )->toBeNull();
} );

it( 'lists the core account pages and satellite entries by position, marking the current page', function (): void {
    app( AccountMenuRegistry::class )->register( 'subscriptions', [ 'label' => 'Subscriptions', 'route' => '/account/subscriptions', 'icon' => 'o-arrow-path', 'position' => 25 ] );
    app( AccountMenuRegistry::class )->register( 'hidden', [ 'label' => 'Hidden thing', 'route' => '/account/hidden', 'visible' => false ] );
    app( AccountMenuRegistry::class )->register( 'wishlist', [ 'label' => 'Wishlist', 'route' => '/account/wishlist' ] );

    verifiedShopper();

    $entries = accountPage( 'orders.index' )['shell']['entries'];

    expect( array_column( $entries, 'key' ) )->toBe( [ 'dashboard', 'orders.index', 'satellite-subscriptions', 'addresses', 'downloads', 'profile', 'claim', 'satellite-wishlist' ] )
        ->and( array_column( $entries, 'active', 'key' ) )->toMatchArray( [ 'orders.index' => true, 'dashboard' => false ] )
        ->and( $entries[0] )->toMatchArray( [ 'label' => 'Dashboard', 'icon' => 'layout-grid', 'url' => route( 'artisanpack.ecommerce.account.dashboard' ) ] );
} );

it( 'leaves out the engine\'s own account entries when the host defines their routes', function (): void {
    foreach ( [ 'profile', 'orders', 'addresses', 'downloads', 'license-keys', 'notifications' ] as $key ) {
        Route::get( '/legacy-account/' . $key, fn (): string => $key )->name( 'ecommerce.account.' . $key );
    }

    Route::getRoutes()->refreshNameLookups();

    verifiedShopper();

    expect( array_column( accountPage( 'dashboard' )['shell']['entries'], 'key' ) )->toBe( [ 'dashboard', 'orders.index', 'addresses', 'downloads', 'profile', 'claim' ] );
} );

it( 'hides "Claim an order" from a shopper who can\'t claim', function (): void {
    shopper();

    expect( array_column( accountPage( 'dashboard' )['shell']['entries'], 'key' ) )->not->toContain( 'claim' );
} );

it( 'keeps "Orders" active on an order\'s page', function (): void {
    [ , $customer ] = shopper();
    $order          = placedOrder( [], $customer );

    $entries = accountPage( 'orders.show', [], [ 'order' => $order->id ] )['shell']['entries'];

    expect( array_column( $entries, 'active', 'key' )['orders.index'] )->toBeTrue();
} );

it( 'follows the host\'s logout route name', function (): void {
    config()->set( 'artisanpack.ecommerce-storefront-inertia.auth.logout_route', 'auth.sign-out' );
    Route::post( 'sign-out', static fn (): string => 'bye' )->name( 'auth.sign-out' );
    app( 'router' )->getRoutes()->refreshNameLookups();

    shopper();

    expect( accountPage( 'dashboard' )['shell']['signOutUrl'] )->toBe( route( 'auth.sign-out' ) );
} );

it( 'uses the email for the name when the user has none', function (): void {
    shopper();
    auth()->user()->forceFill( [ 'name' => '', 'email' => 'ada.lovelace@example.test' ] )->save();

    expect( accountPage( 'dashboard' )['shell']['shopper'] )->toMatchArray( [ 'name' => 'ada.lovelace@example.test', 'initials' => 'AL' ] );
} );
