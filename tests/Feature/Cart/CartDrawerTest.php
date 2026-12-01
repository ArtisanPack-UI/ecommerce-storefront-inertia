<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\ProductRelation;
use ArtisanPackUI\Ecommerce\Services\StorefrontCartService;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CartAdditions;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The cart drawer and header button (Livewire's `Cart\Drawer` and
 * `Cart\HeaderButton`, DrawerTest and HeaderButtonTest), and the cart
 * page's sections (cross-sells).
 */

/**
 * The drawer's contents, as the drawer's partial reload of `$url` gets them.
 *
 * @return array<string, mixed>
 */
function drawerProps( string $url = '/shop', string $component = Pages::CATALOG_INDEX ): array
{
    return test()->withHeaders( [
        'X-Inertia'                   => 'true',
        'X-Inertia-Version'           => '',
        'X-Inertia-Partial-Component' => $component,
        'X-Inertia-Partial-Data'      => 'ecommerceStorefront,ecommerceStorefrontCart',
    ] )->get( $url )
        ->assertOk()
        ->json( 'props' );
}

it( 'leaves the drawer\'s lines out of a page load', function (): void {
    shopperCartWith( [ makeProduct( 1000, [ 'name' => 'Mug' ] ) ], 2 );

    $this->get( '/shop' )->assertInertia( fn ( Assert $page ) => $page
        ->missing( 'ecommerceStorefrontCart' )
        ->where( 'ecommerceStorefront.cart.count', 2 )
        ->where( 'ecommerceStorefront.cart.open', false )
        ->where( 'ecommerceStorefront.cart.url', url( '/shop/cart' ) ) );
} );

it( 'lists the lines when the drawer asks for them, with the header count', function (): void {
    shopperCartWith( [ makeProduct( 1000, [ 'name' => 'Mug' ] ) ], 2 );

    $props = drawerProps();

    expect( $props['ecommerceStorefront']['cart']['count'] )->toBe( 2 )
        ->and( $props['ecommerceStorefrontCart']['count'] )->toBe( 2 )
        ->and( $props['ecommerceStorefrontCart']['lines'][0] )->toMatchArray( [ 'name' => 'Mug', 'quantity' => 2 ] )
        ->and( $props['ecommerceStorefrontCart']['totals']['subtotal']['formatted'] )->toBe( '$20.00' )
        ->and( $props['ecommerceStorefrontCart']['urls'] )->toBe( [ 'cart' => url( '/shop/cart' ), 'checkout' => url( '/shop/checkout' ), 'catalog' => url( '/shop' ) ] );
} );

it( 'says when the cart is empty', function (): void {
    expect( drawerProps()['ecommerceStorefrontCart'] )
        ->lines->toBe( [] )
        ->count->toBe( 0 )
        ->totals->toBeNull()
        ->freeShipping->toBeNull();
} );

it( 'comes with the page right after an add that opens the drawer', function (): void {
    $mug = makeProduct( 1000, [ 'name' => 'Mug' ] );

    $this->from( '/shop' )->post( '/shop/cart/add', [ 'product_id' => $mug->id ] );

    expect( session( CartAdditions::OPEN_DRAWER ) )->toBeTrue();

    $this->get( '/shop' )->assertInertia( fn ( Assert $page ) => $page
        ->where( 'ecommerceStorefront.cart.open', true )
        ->where( 'ecommerceStorefrontCart.lines.0.name', 'Mug' ) );
} );

it( 'changes a quantity and removes a line from the drawer, refreshing it on the way back', function (): void {
    $cart = shopperCartWith( [ makeProduct( 1000, [ 'name' => 'Mug' ] ) ] );
    $line = $cart->items()->sole();

    $this->from( '/shop' )->patch( '/shop/cart/lines/' . $line->id, [ 'quantity' => 3 ] )->assertRedirect( '/shop' );

    $props = drawerProps();

    expect( $props['ecommerceStorefrontCart']['lines'][0]['quantity'] )->toBe( 3 )
        ->and( $props['ecommerceStorefrontCart']['feedback']['announcement'] )->toBe( 'Cart updated. Total: $30.00.' )
        ->and( $props['ecommerceStorefront']['cart']['count'] )->toBe( 3 );

    $this->from( '/shop' )->delete( '/shop/cart/lines/' . $line->id );

    $props = drawerProps();

    expect( $props['ecommerceStorefrontCart']['lines'] )->toBe( [] )
        ->and( $props['ecommerceStorefrontCart']['feedback']['removedLine'] )->toBe( [ 'name' => 'Mug', 'undoable' => true ] );
} );

it( 'keeps a refused quantity on the line\'s field', function (): void {
    $mug = makeProduct( 1000 );
    setStock( $mug, 2 );
    $line = shopperCartWith( [ $mug ] )->items()->sole();

    $this->from( '/shop' )->patch( '/shop/cart/lines/' . $line->id, [ 'quantity' => 9 ] )
        ->assertRedirect( '/shop' )
        ->assertSessionHasErrors( 'quantities.' . $line->id );
} );

it( 'blocks checkout while a line can\'t be bought', function (): void {
    $lamp = makeProduct( 3000, [ 'name' => 'Lamp' ] );
    shopperCartWith( [ $lamp ] );
    $lamp->forceFill( [ 'status' => 'draft' ] )->save();

    expect( drawerProps()['ecommerceStorefrontCart']['checkoutBlocked'] )->toBe( 'unsellable' );
} );

it( 'shows how much more unlocks free shipping, from the configured threshold', function (): void {
    config()->set( 'artisanpack.ecommerce-storefront-inertia.cart.free_shipping_threshold', 5000 );

    shopperCartWith( [ makeProduct( 1500 ) ] );

    expect( drawerProps()['ecommerceStorefrontCart']['freeShipping'] )->toBe( [ 'unlocked' => false, 'remaining' => '$35.00', 'percent' => 30 ] );
} );

it( 'says free shipping is unlocked once the cart reaches the threshold', function (): void {
    config()->set( 'artisanpack.ecommerce-storefront-inertia.cart.free_shipping_threshold', [ 'USD' => 2000 ] );

    shopperCartWith( [ makeProduct( 2500 ) ] );

    expect( drawerProps()['ecommerceStorefrontCart']['freeShipping'] )->toBe( [ 'unlocked' => true, 'remaining' => null, 'percent' => 100 ] );
} );

it( 'shows no meter without a threshold, or when the threshold has no amount for the cart\'s currency', function ( mixed $threshold ): void {
    config()->set( 'artisanpack.ecommerce-storefront-inertia.cart.free_shipping_threshold', $threshold );

    shopperCartWith( [ makeProduct( 1500 ) ] );

    expect( drawerProps()['ecommerceStorefrontCart']['freeShipping'] )->toBeNull();
} )->with( [
    'no threshold'        => [ null ],
    'another currency\'s' => [ [ 'EUR' => 5000 ] ],
] );

it( 'counts every unit in the header button', function (): void {
    $cart = shopperCartWith( [ makeProduct() ], 3 );
    app( StorefrontCartService::class )->addItem( $cart, makeProduct()->id, null, 2 );

    $this->get( '/shop' )->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceStorefront.cart.count', 5 ) );
} );

it( 'lists the cart\'s cross-sells below the cart, deferred', function (): void {
    $mug    = makeProduct( 1000, [ 'name' => 'Mug' ] );
    $saucer = makeProduct( 500, [ 'name' => 'Saucer' ] );

    ProductRelation::query()->create( [ 'product_id' => $mug->id, 'related_product_id' => $saucer->id, 'type' => ProductRelation::CROSS_SELL, 'position' => 0 ] );

    shopperCartWith( [ $mug ] );

    $this->get( '/shop/cart' )->assertInertia( fn ( Assert $page ) => $page->missing( 'relatedProducts' ) );

    $related = $this->withHeaders( [
        'X-Inertia'                   => 'true',
        'X-Inertia-Version'           => '',
        'X-Inertia-Partial-Component' => Pages::CART_INDEX,
        'X-Inertia-Partial-Data'      => 'relatedProducts',
    ] )->get( '/shop/cart' )->json( 'props.relatedProducts' );

    expect( $related['cross-sells'] )
        ->type->toBe( 'cross_sell' )
        ->title->toBe( 'Complete your order' )
        ->and( array_column( $related['cross-sells']['products'], 'name' ) )->toBe( [ 'Saucer' ] );
} );

it( 'lets the sections below the cart be changed through the filter, keeping only plain params', function (): void {
    addFilter( 'ap.ecommerceStorefrontInertia.cart.sections', static function ( array $sections, $cart ): array {
        $sections['notes'] = [ 'component' => 'gift-notes', 'position' => 5, 'params' => [ 'max' => 3, 'model' => new stdClass(), 'hasCart' => null !== $cart ] ];
        $sections['bad']   = [ 'params' => [] ];

        return $sections;
    }, 10, 2 );

    shopperCartWith( [ makeProduct() ] );

    expect( cartPage()['sections'] )->toBe( [
        [ 'key' => 'notes', 'component' => 'gift-notes', 'props' => [ 'max' => 3, 'hasCart' => true ] ],
        [ 'key' => 'cross-sells', 'component' => 'related-products', 'props' => [ 'type' => 'cross_sell' ] ],
    ] );
} );
