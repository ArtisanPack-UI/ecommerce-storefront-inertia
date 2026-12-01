<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\Models\InventoryReservation;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductPrice;
use ArtisanPackUI\Ecommerce\Models\ShippingMethod;
use ArtisanPackUI\Ecommerce\Services\StorefrontCartService;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CartFeedback;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The cart page and its changes (Livewire's `Cart\Index`, CartTest).
 */

/**
 * The cart line of `$product`.
 */
function cartLineOf( Cart $cart, Product $product ): ArtisanPackUI\Ecommerce\Models\CartItem
{
    return $cart->items()->where( 'product_id', $product->id )->sole();
}

/**
 * A cart of one $20 product with a chosen $5 rate, whose method then costs
 * `$newAmount`, so the next change makes the engine drop or keep the rate.
 */
function cartWithChosenRateThatMoves( int $newAmount = 900 ): Cart
{
    usShipping( [ 'Standard' => 500 ] );
    $cart = shopperCartWith( [ makeProduct( 2000 ) ] );

    $rate = test()->postJson( '/shop/cart/shipping-rates', [ 'country' => 'US' ] )->json( 'rates.0.id' );
    test()->post( '/shop/cart/shipping', [ 'country' => 'US', 'rate' => $rate ] )->assertSessionHasNoErrors();

    ShippingMethod::query()->sole()->update( [ 'config' => [ 'amount' => $newAmount ] ] );

    return $cart->refresh();
}

it( 'renders the cart page, private and never indexed', function (): void {
    $this->get( '/shop/cart' )
        ->assertOk()
        ->assertHeader( 'X-Robots-Tag', 'noindex, nofollow' )
        ->assertHeader( 'Referrer-Policy', 'same-origin' )
        ->assertInertia( fn ( Assert $page ) => $page->component( Pages::CART_INDEX ) );

    expect( $this->get( '/shop/cart' )->headers->get( 'Cache-Control' ) )->toContain( 'no-store' );
} );

it( 'shows an empty cart with a way back to the catalog', function (): void {
    $props = cartPage();

    expect( $props['cart']['lines'] )->toBe( [] )
        ->and( $props['cart']['count'] )->toBe( 0 )
        ->and( $props['cart']['totals'] )->toBeNull()
        ->and( $props['estimate'] )->toBeNull()
        ->and( $props['urls']['catalog'] )->toEndWith( '/shop' )
        ->and( $props['showTitle'] )->toBeTrue();
} );

it( 'lists the lines and the totals', function (): void {
    $made = makeVariableProduct( [ 'red/m' => [ 'price' => 2000 ] ] );
    $mug  = makeProduct( 1250, [ 'name' => 'Mug' ] );

    $cart = shopperCartWith( [ $mug ], 2 );
    app( StorefrontCartService::class )->addItem( $cart, $made['product']->id, $made['variants']['red/m']->id, 1 );

    $props = cartPage();
    $lines = collect( $props['cart']['lines'] )->keyBy( 'name' );

    expect( $lines['Mug'] )
        ->quantity->toBe( 2 )
        ->unit->formatted->toBe( '$12.50' )
        ->total->formatted->toBe( '$25.00' )
        ->url->toEndWith( '/shop/products/' . $mug->slug )
        ->free->toBeFalse()
        ->unsellable->toBeNull()
        ->and( $lines['Linen shirt']['options'] )->toContain( 'Red / M' )
        ->and( $props['cart']['count'] )->toBe( 3 )
        ->and( $props['cart']['totals']['total']['formatted'] )->toBe( '$45.00' )
        ->and( $props['cart']['totals']['shipping']['state'] )->toBe( 'checkout' )
        ->and( $props['cart']['totals']['tax']['estimated'] )->toBeTrue()
        ->and( $props['cart']['checkoutBlocked'] )->toBeNull()
        ->and( $props['estimate'] )->not->toBeNull()
        ->and( $props['sections'] )->toBe( [ [ 'key' => 'cross-sells', 'component' => 'related-products', 'props' => [ 'type' => 'cross_sell' ] ] ] );
} );

it( 'changes a quantity and announces the new total', function (): void {
    $mug  = makeProduct( 1000, [ 'name' => 'Mug' ] );
    $line = shopperCartWith( [ $mug ] )->items()->sole();

    $this->from( '/shop/cart' )->patch( '/shop/cart/lines/' . $line->id, [ 'quantity' => 3 ] )
        ->assertRedirect( '/shop/cart' )
        ->assertSessionHasNoErrors();

    $props = cartPage();

    expect( $line->refresh()->quantity )->toBe( 3 )
        ->and( $props['feedback']['announcement'] )->toBe( 'Cart updated. Total: $30.00.' )
        ->and( $props['cart']['totals']['total']['formatted'] )->toBe( '$30.00' )
        ->and( $props['ecommerceStorefront']['cart']['count'] )->toBe( 3 );
} );

it( 'rejects a bad quantity on the line\'s own field', function ( mixed $quantity, string $message ): void {
    $line = shopperCartWith( [ makeProduct() ] )->items()->sole();

    $this->patch( '/shop/cart/lines/' . $line->id, [ 'quantity' => $quantity ] )
        ->assertSessionHasErrors( [ 'quantities.' . $line->id => $message ] );

    expect( $line->refresh()->quantity )->toBe( 1 );
} )->with( [
    'empty'    => [ '', 'Enter a quantity.' ],
    'negative' => [ -1, 'Enter 0 or more.' ],
    'fraction' => [ '1.5', 'Enter a whole number.' ],
    'too many' => [ 10001, 'You can add at most 10000 at once.' ],
] );

it( 'shows the engine\'s refusal on the line', function (): void {
    $mug = makeProduct( 1000, [ 'name' => 'Mug' ] );
    setStock( $mug, 2 );

    $line = shopperCartWith( [ $mug ] )->items()->sole();

    $this->patch( '/shop/cart/lines/' . $line->id, [ 'quantity' => 5 ] )
        ->assertSessionHasErrors( 'quantities.' . $line->id );

    expect( $line->refresh()->quantity )->toBe( 1 );
} );

it( 'removes a line at quantity 0 or with Remove, and can undo it', function (): void {
    $mug  = makeProduct( 1000, [ 'name' => 'Mug' ] );
    $line = shopperCartWith( [ $mug ], 2 )->items()->sole();

    $this->delete( '/shop/cart/lines/' . $line->id )->assertRedirect();

    $this->get( '/shop/cart' )->assertInertia( fn ( Assert $page ) => $page
        ->where( 'cart.lines', [] )
        ->where( 'feedback.removedLine', [ 'name' => 'Mug', 'undoable' => true ] )
        ->where( 'feedback.announcement', 'Mug was removed from your cart.' )
        // The inverse toast with Undo, which posts to the undo route.
        ->where( 'ecommerceStorefront.toasts.0.title', 'Mug was removed from your cart.' )
        ->where( 'ecommerceStorefront.toasts.0.id', 'ecommerce-cart-line-removed' )
        ->where( 'ecommerceStorefront.toasts.0.variant', 'inverse' )
        ->where( 'ecommerceStorefront.toasts.0.icon', 'trash' )
        ->where( 'ecommerceStorefront.toasts.0.action', [ 'label' => 'Undo', 'url' => '/shop/cart/undo', 'method' => 'post' ] ) );

    $this->post( '/shop/cart/undo' )->assertRedirect();

    $restored = Cart::query()->sole()->items()->sole();
    $props    = cartPage();

    expect( $restored->quantity )->toBe( 2 )
        ->and( $props['feedback']['announcement'] )->toBe( 'Mug is back in your cart. Total: $20.00.' )
        ->and( $props['feedback']['restoredLineId'] )->toBe( $restored->id )
        ->and( session()->has( CartFeedback::REMOVED_LINE ) )->toBeFalse();

    // Quantity 0 removes too.
    $this->patch( '/shop/cart/lines/' . $restored->id, [ 'quantity' => 0 ] );

    expect( Cart::query()->sole()->items()->count() )->toBe( 0 )
        ->and( session( CartFeedback::REMOVED_LINE )['quantity'] )->toBe( 2 );
} );

it( 'only restores the line removed last', function (): void {
    $mug  = makeProduct( 1000, [ 'name' => 'Mug' ] );
    $bowl = makeProduct( 1500, [ 'name' => 'Bowl' ] );
    $cart = shopperCartWith( [ $mug, $bowl ] );

    $this->delete( '/shop/cart/lines/' . cartLineOf( $cart, $mug )->id );
    $this->delete( '/shop/cart/lines/' . cartLineOf( $cart, $bowl )->id );

    $this->post( '/shop/cart/undo' );
    // A second undo has nothing left to restore.
    $this->post( '/shop/cart/undo' );

    expect( Cart::query()->sole()->items()->pluck( 'product_id' )->all() )->toBe( [ $bowl->id ] );
} );

it( 'keeps the removed line on the server, out of the browser\'s reach', function (): void {
    $line = shopperCartWith( [ makeProduct( 1000, [ 'name' => 'Mug' ] ) ] )->items()->sole();

    $this->delete( '/shop/cart/lines/' . $line->id );

    // Whatever the browser sends, undo restores only what the session holds.
    $this->post( '/shop/cart/undo', [ 'product_id' => 999, 'quantity' => 50 ] );

    expect( Cart::query()->sole()->items()->sole()->quantity )->toBe( 1 );
} );

it( 'ignores another cart\'s line', function (): void {
    shopperCartWith( [ makeProduct() ] );

    $other = app( StorefrontCartService::class )->create( 'USD' );
    $line  = app( StorefrontCartService::class )->addItem( $other, makeProduct()->id, null, 1 );

    $this->delete( '/shop/cart/lines/' . $line->id )->assertSessionHasNoErrors();
    $this->patch( '/shop/cart/lines/' . $line->id, [ 'quantity' => 4 ] )->assertSessionHasNoErrors();

    expect( $line->refresh()->quantity )->toBe( 1 )
        ->and( session()->has( CartFeedback::REMOVED_LINE ) )->toBeFalse();
} );

it( 'applies a coupon and shows its discount by promotion', function (): void {
    percentCoupon( 'SAVE10', 10, 'Spring sale' );
    shopperCartWith( [ makeProduct( 5000 ) ] );

    $this->post( '/shop/cart/coupon', [ 'code' => ' save10 ' ] )->assertSessionHasNoErrors();

    $props = cartPage();

    expect( $props['cart']['coupon'] )->toBe( 'SAVE10' )
        ->and( $props['cart']['totals']['discounts'][0]['label'] )->toBe( 'Spring sale' )
        ->and( $props['cart']['totals']['discounts'][0]['amount']['formatted'] )->toBe( '$5.00' )
        ->and( $props['cart']['totals']['total']['formatted'] )->toBe( '$45.00' )
        ->and( $props['feedback']['announcement'] )->toBe( 'Coupon applied. Total: $45.00.' );

    $this->delete( '/shop/cart/coupon', [ 'code' => 'SAVE10' ] )->assertSessionHasNoErrors();

    $props = cartPage();

    expect( $props['cart']['coupon'] )->toBeNull()
        ->and( $props['cart']['totals']['discounts'] )->toBe( [] )
        ->and( $props['feedback']['announcement'] )->toBe( 'Coupon removed. Total: $50.00.' );
} );

it( 'shows the coupon messages on the field', function ( string $code, string $message ): void {
    shopperCartWith( [ makeProduct() ] );

    $this->post( '/shop/cart/coupon', [ 'code' => $code ] )->assertSessionHasErrors( [ 'code' => $message ] );
} )->with( [
    'empty'   => [ '  ', 'Enter a coupon code.' ],
    'unknown' => [ 'NOPE', 'That coupon code is not valid.' ],
    'long'    => [ str_repeat( 'A', 65 ), 'That coupon code is not valid.' ],
] );

it( 'says so when removing a coupon that isn\'t applied', function (): void {
    shopperCartWith( [ makeProduct() ] );

    $this->delete( '/shop/cart/coupon', [ 'code' => 'OTHER' ] )
        ->assertSessionHasErrors( [ 'code' => 'That coupon is not applied to this cart.' ] );
} );

it( 'rate limits coupon attempts', function (): void {
    config()->set( 'artisanpack.ecommerce.rate_limits.coupon.attempt.per_cart', 2 );

    shopperCartWith( [ makeProduct() ] );

    foreach ( range( 1, 3 ) as $attempt ) {
        $this->post( '/shop/cart/coupon', [ 'code' => 'GUESS' . $attempt ] );
    }

    $this->get( '/shop/cart' )->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceStorefront.toasts.0.title', 'Slow down' ) );
} );

it( 'estimates shipping, and the chosen rate carries into the cart', function (): void {
    usShipping( [ 'Standard' => 500, 'Express' => 1500 ] );
    $cart = shopperCartWith( [ makeProduct( 2000 ) ] );

    $quote = $this->postJson( '/shop/cart/shipping-rates', [ 'country' => 'US', 'region' => 'IL', 'postcode' => '60601' ] )
        ->assertOk()
        ->assertJsonPath( 'announcement', '2 shipping options found.' )
        ->assertJsonPath( 'rates.1.label', 'Express' )
        ->assertJsonPath( 'rates.1.amount.formatted', '$15.00' );

    $express = $quote->json( 'rates.1.id' );

    $this->post( '/shop/cart/shipping', [ 'country' => 'US', 'region' => 'IL', 'postcode' => '60601', 'rate' => $express ] )
        ->assertSessionHasNoErrors();

    $cart->refresh();

    expect( $cart->shipping_amount )->toBe( 1500 )
        ->and( $cart->meta[ StorefrontCartService::SHIPPING_RATE_META_KEY ]['destination']['country_code'] )->toBe( 'US' );

    $props = cartPage();

    expect( $props['cart']['totals']['shipping']['state'] )->toBe( 'chosen' )
        ->and( $props['cart']['totals']['shipping']['label'] )->toBe( 'Express' )
        ->and( $props['cart']['totals']['tax']['estimated'] )->toBeFalse()
        ->and( $props['feedback']['announcement'] )->toBe( 'Shipping estimate updated. Total: $35.00.' )
        // The page remembers the estimate on the next visit.
        ->and( $props['estimate'] )->toMatchArray( [ 'country' => 'US', 'region' => 'IL', 'postcode' => '60601', 'selectedRate' => $express ] )
        ->and( $props['estimate']['format']['country'] )->toBe( 'US' );
} );

it( 'says when no shipping options reach an address', function (): void {
    usShipping();
    shopperCartWith( [ makeProduct() ] );

    $this->postJson( '/shop/cart/shipping-rates', [ 'country' => 'FR' ] )
        ->assertOk()
        ->assertJsonPath( 'rates', [] )
        ->assertJsonPath( 'announcement', 'No shipping options for this address.' );
} );

it( 'validates the estimate destination', function ( array $input, string $field, string $message ): void {
    shopperCartWith( [ makeProduct() ] );

    $this->postJson( '/shop/cart/shipping-rates', $input )
        ->assertUnprocessable()
        ->assertJsonPath( 'errors.' . $field . '.0', $message );
} )->with( [
    'no country'     => [ [], 'country', 'Choose a country.' ],
    'bad country'    => [ [ 'country' => 'XX' ], 'country', 'Choose a country.' ],
    'unknown region' => [ [ 'country' => 'US', 'region' => 'ZZ' ], 'region', 'Choose a region from the list.' ],
] );

it( 'only selects a rate the engine quotes', function (): void {
    usShipping();
    $cart = shopperCartWith( [ makeProduct() ] );

    $this->post( '/shop/cart/shipping', [ 'country' => 'US', 'rate' => '999:made-up' ] )
        ->assertSessionHasErrors( 'rate' );

    expect( $cart->refresh()->shipping_amount )->toBe( 0 );
} );

it( 'throttles shipping quotes with a 429', function (): void {
    config()->set( 'artisanpack.ecommerce.rate_limits.cart.mutate.per_cart', 1 );

    usShipping();
    shopperCartWith( [ makeProduct() ] );

    $this->postJson( '/shop/cart/shipping-rates', [ 'country' => 'US' ] )->assertOk();
    $this->postJson( '/shop/cart/shipping-rates', [ 'country' => 'US' ] )
        ->assertStatus( 429 )
        ->assertJsonPath( 'rates', null )
        ->assertJsonPath( 'toasts.0.title', 'Slow down' );
} );

it( 'hides the estimate for a cart that doesn\'t ship', function (): void {
    $ebook = Product::factory()->digital()->create( [ 'name' => 'E-book' ] );
    ProductPrice::factory()->forPriceable( $ebook )->create( [ 'currency' => 'USD', 'price_amount' => 900 ] );

    shopperCartWith( [ $ebook ] );

    $props = cartPage();

    expect( $props['estimate'] )->toBeNull()
        ->and( $props['cart']['requiresShipping'] )->toBeFalse()
        ->and( $props['cart']['totals']['shipping']['state'] )->toBe( 'none' );
} );

it( 'flags lines that can no longer be bought and blocks checkout until they are removed', function (): void {
    $mug  = makeProduct( 1000, [ 'name' => 'Mug' ] );
    $lamp = makeProduct( 3000, [ 'name' => 'Lamp' ] );
    $cart = shopperCartWith( [ $mug, $lamp ] );

    $lamp->forceFill( [ 'status' => 'draft' ] )->save();

    $props = cartPage();

    expect( collect( $props['cart']['lines'] )->firstWhere( 'name', 'Lamp' )['unsellable'] )->toBe( 'This product is no longer available.' )
        ->and( collect( $props['cart']['lines'] )->firstWhere( 'name', 'Lamp' )['url'] )->toBeNull()
        ->and( $props['cart']['checkoutBlocked'] )->toBe( 'unsellable' );

    $this->delete( '/shop/cart/lines/' . cartLineOf( $cart, $lamp )->id );

    expect( cartPage()['cart']['checkoutBlocked'] )->toBeNull()
        ->and( session( CartFeedback::REMOVED_LINE ) )->toBe( [ 'product_id' => $lamp->id, 'variant_id' => null, 'quantity' => 1, 'options' => [], 'name' => 'Lamp' ] );
} );

it( 'flags an out-of-stock line', function (): void {
    $mug = makeProduct( 1000, [ 'name' => 'Mug' ] );
    shopperCartWith( [ $mug ] );

    setStock( $mug, 0 );

    $props = cartPage();

    expect( $props['cart']['lines'][0]['unsellable'] )->toBe( 'This item is out of stock.' )
        ->and( $props['cart']['checkoutBlocked'] )->toBe( 'unsellable' );
} );

it( 'flags a line asking for more than the stock left and blocks checkout until it is lowered', function (): void {
    $mug = makeProduct( 1000, [ 'name' => 'Mug' ] );
    setStock( $mug, 10 );
    $line = shopperCartWith( [ $mug ], 5 )->items()->sole();

    $mug->inventoryItems()->update( [ 'quantity_on_hand' => 2 ] );

    $props = cartPage();

    expect( $props['cart']['lines'][0] )->unsellable->toBe( 'Only 2 are left in stock.' )->short->toBeTrue()
        ->and( $props['cart']['checkoutBlocked'] )->toBe( 'short' );

    $this->patch( '/shop/cart/lines/' . $line->id, [ 'quantity' => 2 ] )->assertSessionHasNoErrors();

    expect( cartPage()['cart'] )->checkoutBlocked->toBeNull()
        ->and( cartPage()['cart']['lines'][0]['unsellable'] )->toBeNull();
} );

it( 'says when only one is left, and counts what the cart already holds', function (): void {
    $mug = makeProduct( 1000, [ 'name' => 'Mug' ] );
    setStock( $mug, 10 );
    $cart = shopperCartWith( [ $mug ], 3 );

    $mug->inventoryItems()->update( [ 'quantity_on_hand' => 1 ] );

    expect( cartPage()['cart']['lines'][0]['unsellable'] )->toBe( 'Only 1 is left in stock.' );

    // Stock this cart has reserved (at checkout) is still its to buy.
    $mug->inventoryItems()->update( [ 'quantity_on_hand' => 3, 'quantity_reserved' => 3 ] );
    InventoryReservation::query()->create( [
        'inventory_item_id' => $mug->inventoryItems()->sole()->id,
        'reservable_type'   => $cart->getMorphClass(),
        'reservable_id'     => $cart->id,
        'quantity'          => 3,
        'expires_at'        => now()->addMinutes( 30 ),
    ] );

    expect( cartPage()['cart'] )->checkoutBlocked->toBeNull()
        ->and( cartPage()['cart']['lines'][0]['unsellable'] )->toBeNull();
} );

it( 'notes when a quantity change makes the engine drop the chosen rate', function (): void {
    $line = cartWithChosenRateThatMoves()->items()->sole();

    $this->patch( '/shop/cart/lines/' . $line->id, [ 'quantity' => 3 ] )->assertSessionHasNoErrors();

    $props = cartPage();

    expect( $props['cart']['totals']['shipping']['state'] )->toBe( 'checkout' )
        ->and( $props['estimate']['selectedRate'] )->toBeNull()
        ->and( $props['feedback']['announcement'] )->toBe( 'Cart updated. Your shipping estimate changed. Get shipping rates again. Total: $60.00.' );
} );

it( 'notes when a coupon makes the engine drop the chosen rate', function (): void {
    percentCoupon( 'SAVE10', 10 );
    cartWithChosenRateThatMoves();

    $this->post( '/shop/cart/coupon', [ 'code' => 'SAVE10' ] )->assertSessionHasNoErrors();

    expect( cartPage()['feedback']['announcement'] )->toBe( 'Coupon applied. Your shipping estimate changed. Get shipping rates again. Total: $18.00.' );
} );

it( 'keeps the chosen rate when the engine keeps it', function (): void {
    $cart = cartWithChosenRateThatMoves( 500 );

    $this->patch( '/shop/cart/lines/' . $cart->items()->sole()->id, [ 'quantity' => 2 ] );

    $props = cartPage();

    expect( $props['cart']['totals']['shipping']['state'] )->toBe( 'chosen' )
        ->and( $props['estimate']['selectedRate'] )->not->toBeNull()
        ->and( $props['feedback']['announcement'] )->toBe( 'Cart updated. Total: $45.00.' );
} );

it( 'counts units, not lines, in the item count', function (): void {
    $cart = shopperCartWith( [ makeProduct( 1000 ) ], 3 );
    app( StorefrontCartService::class )->addItem( $cart, makeProduct( 500 )->id, null, 2 );

    expect( cartPage()['cart']['count'] )->toBe( 5 );
} );

it( 'throttles line changes per cart', function (): void {
    config()->set( 'artisanpack.ecommerce.rate_limits.cart.mutate.per_cart', 1 );

    $line = shopperCartWith( [ makeProduct() ] )->items()->sole();

    $this->patch( '/shop/cart/lines/' . $line->id, [ 'quantity' => 2 ] );
    $this->patch( '/shop/cart/lines/' . $line->id, [ 'quantity' => 3 ] );

    expect( $line->refresh()->quantity )->toBe( 2 );

    $this->get( '/shop/cart' )->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceStorefront.toasts.0.title', 'Slow down' ) );
} );

it( 'escapes nothing itself: product names reach the client as text', function (): void {
    shopperCartWith( [ makeProduct( 1000, [ 'name' => '<b>Mug</b>' ] ) ] );

    expect( cartPage()['cart']['lines'][0]['name'] )->toBe( '<b>Mug</b>' );
} );
