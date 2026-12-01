<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Checkout\CheckoutState;
use ArtisanPackUI\Ecommerce\Models\ShippingMethod;
use ArtisanPackUI\Ecommerce\Services\StorefrontCartService;

/**
 * Takes the checkout past the contact and address steps; the shipping
 * step's props.
 *
 * @param  array<string, string>  $address  Address overrides.
 *
 * @return array<string, mixed>
 */
function checkoutAtShipping( array $address = [] ): array
{
    checkoutPost( 'contact', [ 'email' => 'ada@example.test' ] );
    checkoutPost( 'address', [ 'shipping' => checkoutAddress( $address ) ] )->assertSessionHasNoErrors();

    return checkoutPage();
}

/**
 * The quoted rate with `$label`.
 *
 * @param  array<string, mixed>  $page   The shipping step's props.
 * @param  string                $label  The rate's label.
 *
 * @return string
 */
function quotedRate( array $page, string $label ): string
{
    return (string) collect( $page['shipping']['rates'] )->firstWhere( 'label', $label )['id'];
}

it( 'lists the rates with their price and delivery estimate', function (): void {
    checkoutShipping( [ 'Standard' => [ 500, '3–5 business days' ], 'Express' => 1500 ] );
    checkoutCart();

    $page = checkoutAtShipping();

    expect( $page['step'] )->toBe( 'shipping' )
        ->and( $page['shipping']['rates'] )->toHaveCount( 2 )
        ->and( $page['shipping']['rates'][0] )->toMatchArray( [ 'label' => 'Standard', 'estimate' => '3–5 business days' ] )
        ->and( $page['shipping']['rates'][0]['amount']['formatted'] )->toBe( '$5.00' )
        ->and( $page['shipping']['rates'][1]['amount']['formatted'] )->toBe( '$15.00' )
        ->and( $page['forms']['rate'] )->toBe( '' )
        ->and( $page['shipping']['chosen'] )->toBeNull();
} );

it( 'applies the chosen rate straight away and updates the totals', function (): void {
    checkoutShipping( [ 'Standard' => 500, 'Express' => 1500 ] );
    $cart = checkoutCart( [ makeProduct( 2000, [ 'name' => 'Mug' ] ) ] );

    $page = checkoutAtShipping();

    checkoutPost( 'shipping-rate', [ 'rate' => quotedRate( $page, 'Express' ) ] )
        ->assertSessionHasNoErrors()
        ->assertRedirect( checkoutStepUrl( 'shipping' ) );

    $page = checkoutPage( 'shipping' );

    expect( $page['status']['announcement'] )->toBe( 'Shipping updated. Total: $35.00.' )
        ->and( $page['step'] )->toBe( 'shipping' )
        ->and( $page['summary']['totals']['total']['formatted'] )->toBe( '$35.00' )
        ->and( $page['shipping']['chosen'] )->toBe( [ 'id' => quotedRate( $page, 'Express' ), 'label' => 'Express', 'amount' => 1500, 'currency' => 'USD' ] )
        ->and( $cart->refresh() )
        ->shipping_amount->toBe( 1500 )
        ->total_amount->toBe( 3500 )
        ->checkout_state->toBe( CheckoutState::PAYMENT_SELECTION );
} );

it( 'moves on to review with the chosen rate', function (): void {
    checkoutShipping( [ 'Standard' => 500, 'Express' => 1500 ] );
    checkoutCart();

    $page = checkoutAtShipping();

    checkoutPost( 'shipping', [ 'rate' => quotedRate( $page, 'Standard' ) ] )
        ->assertSessionHasNoErrors()
        ->assertRedirect( checkoutStepUrl( 'review' ) );

    $page = checkoutPage();

    expect( $page['status']['announcement'] )->toBe( 'Step 4 of 5: Review order' )
        ->and( $page['shipping']['chosen']['label'] ?? null )->toBe( 'Standard' );
} );

it( 'asks for a rate before moving on', function (): void {
    checkoutShipping();
    checkoutCart();
    checkoutAtShipping();

    checkoutPost( 'shipping' )->assertSessionHasErrors( [ 'rate' => 'Choose a shipping option.' ] );
} );

it( 'only applies a rate that was quoted', function (): void {
    checkoutShipping();
    $cart = checkoutCart();
    checkoutAtShipping();

    checkoutPost( 'shipping', [ 'rate' => '999:flat-rate' ] )
        ->assertRedirect( checkoutStepUrl( 'shipping' ) )
        ->assertSessionHasErrors( 'rate' );

    checkoutPost( 'shipping-rate', [ 'rate' => '999:flat-rate' ] );

    expect( $cart->refresh()->shipping_amount )->toBe( 0 );
} );

it( 'refuses a rate withdrawn since it was quoted, and quotes again', function (): void {
    checkoutShipping( [ 'Standard' => 500, 'Express' => 1500 ] );
    checkoutCart();

    $express = quotedRate( checkoutAtShipping(), 'Express' );

    ShippingMethod::query()->where( 'label', 'Express' )->delete();

    checkoutPost( 'shipping', [ 'rate' => $express ] )->assertSessionHasErrors( 'rate' );

    expect( array_column( checkoutPage()['shipping']['rates'], 'label' ) )->toBe( [ 'Standard' ] );
} );

it( 'says when no rates reach the address, and the shopper can go back to it', function (): void {
    checkoutShipping( [ 'Standard' => 500 ], [ 'CA' ] );
    checkoutCart();

    $page = checkoutAtShipping();

    expect( $page['step'] )->toBe( 'shipping' )
        ->and( $page['shipping']['rates'] )->toBe( [] )
        ->and( checkoutPage( 'address' )['step'] )->toBe( 'address' );
} );

it( 're-quotes when the address changes and clears a choice that no longer applies', function (): void {
    checkoutShipping( [ 'US standard' => 500 ], [ 'US' ] );
    checkoutShipping( [ 'Canada post' => 1200 ], [ 'CA' ] );
    $cart = checkoutCart();

    checkoutPost( 'shipping', [ 'rate' => quotedRate( checkoutAtShipping(), 'US standard' ) ] )->assertRedirect( checkoutStepUrl( 'review' ) );

    checkoutPost( 'address', [ 'shipping' => checkoutAddress( [ 'country_code' => 'CA', 'region_code' => 'ON', 'postal_code' => 'K1A 0B1' ] ) ] )
        ->assertRedirect( checkoutStepUrl( 'shipping' ) );

    $page = checkoutPage();

    expect( $page['step'] )->toBe( 'shipping' )
        ->and( $page['forms']['rate'] )->toBe( '' )
        ->and( $page['shipping']['notice'] )->toBe( 'Your shipping choice isn\'t available for this address. Choose a shipping option.' )
        ->and( array_column( $page['shipping']['rates'], 'label' ) )->toBe( [ 'Canada post' ] )
        ->and( $cart->refresh()->checkout_state )->toBe( CheckoutState::SHIPPING_SELECTION );
} );

it( 'keeps a rate that is still offered after the address changes', function (): void {
    checkoutShipping( [ 'Standard' => 500 ] );
    checkoutCart();

    $standard = quotedRate( checkoutAtShipping(), 'Standard' );
    checkoutPost( 'shipping', [ 'rate' => $standard ] );

    checkoutPost( 'address', [ 'shipping' => checkoutAddress( [ 'address1' => '2 Other Street' ] ) ] );

    $page = checkoutPage( 'shipping' );

    expect( $page['forms']['rate'] )->toBe( $standard )
        ->and( $page['shipping']['notice'] )->toBeNull();
} );

it( 're-quotes when the lines change in the cart', function (): void {
    checkoutShipping( [ 'Standard' => 500 ] );
    $cart = checkoutCart( [ makeProduct( 1000, [ 'name' => 'Mug' ] ) ] );

    checkoutPost( 'shipping-rate', [ 'rate' => quotedRate( checkoutAtShipping(), 'Standard' ) ] );

    app( StorefrontCartService::class )->addItem( $cart, makeProduct( 3000, [ 'name' => 'Vase' ] )->id, null, 1 );

    $page = checkoutPage( 'shipping' );

    expect( array_column( $page['summary']['lines'], 'name' ) )->toContain( 'Vase' )
        ->and( $page['step'] )->toBe( 'shipping' )
        ->and( array_column( $page['shipping']['rates'], 'label' ) )->toBe( [ 'Standard' ] );
} );

it( 'quotes shipping with the address in the single-page layout', function (): void {
    config()->set( 'artisanpack.ecommerce-storefront-inertia.checkout.layout', 'single_page' );
    checkoutShipping( [ 'Standard' => 500 ] );
    $cart = checkoutCart();

    checkoutPost( 'contact', [ 'email' => 'ada@example.test' ] );
    checkoutPost( 'address', [ 'shipping' => checkoutAddress() ] );

    $page = checkoutPage( 'address' );

    expect( $page['layout'] )->toBe( 'single_page' )
        ->and( $page['step'] )->toBe( 'address' )
        ->and( array_column( $page['shipping']['rates'], 'label' ) )->toBe( [ 'Standard' ] )
        ->and( $cart->refresh()->shipping_amount )->toBe( 0 );
} );
