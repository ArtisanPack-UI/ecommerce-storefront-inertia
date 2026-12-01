<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Exceptions\CartOperationException;
use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductPrice;
use ArtisanPackUI\Ecommerce\RateLimiting\EcommerceRateLimiter;
use ArtisanPackUI\Ecommerce\Services\CurrentCart;
use ArtisanPackUI\Ecommerce\Services\CustomerService;
use ArtisanPackUI\Ecommerce\Services\StorefrontCartService;
use ArtisanPackUI\Ecommerce\Support\GuestCartCookie;
use ArtisanPackUI\Ecommerce\ValueObjects\PendingCartMerge;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\User;

/*
 * The cart merge prompt (Livewire's `Cart\MergePrompt`, MergePromptTest).
 */

beforeEach( function (): void {
    config()->set( 'artisanpack.ecommerce.currency.enabled', [ 'USD', 'EUR' ] );
} );

/**
 * A product priced in USD and EUR.
 */
function mergeDualPricedProduct( string $name ): Product
{
    $product = makeProduct( 1000, [ 'name' => $name ] );
    ProductPrice::factory()->forPriceable( $product )->create( [ 'currency' => 'EUR', 'price_amount' => 900 ] );

    return $product;
}

/**
 * A guest cart in `$currency` holding one `$product`.
 */
function mergeGuestCartWith( Product $product, string $currency = 'USD' ): Cart
{
    $cart = app( StorefrontCartService::class )->create( $currency );
    app( StorefrontCartService::class )->addItem( $cart, $product->id, null, 1 );

    return $cart->fresh();
}

/**
 * `$user`'s account cart in `$currency` holding one `$product`.
 */
function mergeAccountCartWith( User $user, Product $product, string $currency ): Cart
{
    $customer = app( CustomerService::class )->customerForUser( $user, true );
    $cart     = app( StorefrontCartService::class )->create( $currency, $customer->email, $customer );
    app( StorefrontCartService::class )->addItem( $cart, $product->id, null, 1 );

    return $cart->fresh();
}

/**
 * Signs `$user` in with the guest cookie on the request, as the host's
 * login screen would, so the engine's login listener runs the merge; the
 * test's next requests are `$user`'s.
 */
function mergeSignInWithGuestCart( User $user, Cart $guest ): void
{
    $request = app( 'request' );
    $request->cookies->set( GuestCartCookie::name(), $guest->token );
    $request->setLaravelSession( session()->driver() );

    Auth::login( $user );
    app()->forgetScopedInstances();

    test()->actingAs( $user );
}

/**
 * A signed-in shopper with an EUR account cart and a USD guest cart
 * waiting to be combined.
 */
function pendingMergeShopper(): User
{
    $user = makeUser();

    mergeAccountCartWith( $user, mergeDualPricedProduct( 'Tea' ), 'EUR' );
    mergeSignInWithGuestCart( $user, mergeGuestCartWith( mergeDualPricedProduct( 'Mug' ), 'USD' ) );

    return $user;
}

it( 'keeps a guest\'s items after they sign in (same currency), with no prompt', function (): void {
    $user = makeUser();
    $mug  = mergeDualPricedProduct( 'Mug' );

    mergeSignInWithGuestCart( $user, mergeGuestCartWith( $mug ) );

    expect( app( StorefrontCart::class )->current()->items()->pluck( 'product_id' )->all() )->toBe( [ $mug->id ] )
        ->and( session()->has( PendingCartMerge::SESSION_KEY ) )->toBeFalse();

    $this->get( '/shop' )->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceStorefront.cartMerge', null ) );
} );

it( 'asks a shopper whose carts are in different currencies what to do, on any page', function (): void {
    pendingMergeShopper();

    expect( session()->has( PendingCartMerge::SESSION_KEY ) )->toBeTrue();

    $this->get( '/shop' )->assertInertia( fn ( Assert $page ) => $page
        ->where( 'ecommerceStorefront.cartMerge.guestCurrency', 'USD' )
        ->where( 'ecommerceStorefront.cartMerge.accountCurrency', 'EUR' )
        ->where( 'ecommerceStorefront.cartMerge.url', '/shop/cart/merge' )
        // The primary action (solid) is last.
        ->where( 'ecommerceStorefront.cartMerge.choices', [
            [ 'value' => 'cancel_merge', 'label' => "Don't merge", 'variant' => 'ghost' ],
            [ 'value' => 'switch_to_account_currency', 'label' => 'Switch to EUR', 'variant' => 'outline' ],
            [ 'value' => 'keep_guest_currency', 'label' => 'Keep USD', 'variant' => 'solid' ],
        ] ) );
} );

it( 'applies each choice to the pending merge and closes the prompt', function ( string $resolution, string $currency, int $lines, string $toast ): void {
    $user = pendingMergeShopper();

    $this->from( '/shop' )->post( '/shop/cart/merge', [ 'resolution' => $resolution ] )->assertRedirect( '/shop' );

    $cart = app( CurrentCart::class )->accountCart( app( CustomerService::class )->customerForUser( $user ) );

    expect( $cart->currency )->toBe( $currency )
        ->and( $cart->items()->count() )->toBe( $lines )
        ->and( session()->has( PendingCartMerge::SESSION_KEY ) )->toBeFalse();

    $this->get( '/shop' )->assertInertia( fn ( Assert $page ) => $page
        ->where( 'ecommerceStorefront.cartMerge', null )
        ->where( 'ecommerceStorefront.cart.count', $lines )
        ->where( 'ecommerceStorefront.currency.current', $currency )
        ->where( 'ecommerceStorefront.toasts.0.title', $toast ) );
} )->with( [
    'keep the guest currency'            => [ 'keep_guest_currency', 'USD', 2, 'Your carts are combined in USD.' ],
    'switch to the account\'s'           => [ 'switch_to_account_currency', 'EUR', 2, 'Your carts are combined in EUR.' ],
    'don\'t merge (keep the saved cart)' => [ 'cancel_merge', 'EUR', 1, 'Your saved cart is unchanged.' ],
] );

it( 'says the saved cart is unchanged when the guest cart expired before the choice', function (): void {
    $user    = makeUser();
    $account = mergeAccountCartWith( $user, mergeDualPricedProduct( 'Tea' ), 'EUR' );
    $guest   = mergeGuestCartWith( mergeDualPricedProduct( 'Mug' ), 'USD' );

    mergeSignInWithGuestCart( $user, $guest );

    $guest->forceFill( [ 'expires_at' => now()->subMinute() ] )->save();

    $this->post( '/shop/cart/merge', [ 'resolution' => 'switch_to_account_currency' ] );

    $this->get( '/shop' )->assertInertia( fn ( Assert $page ) => $page
        ->where( 'ecommerceStorefront.cartMerge', null )
        ->where( 'ecommerceStorefront.toasts.0.title', 'Your guest cart has expired.' )
        ->where( 'ecommerceStorefront.toasts.0.description', 'Your saved cart is unchanged.' )
        ->where( 'ecommerceStorefront.toasts.0.color', 'warning' ) );

    expect( $account->fresh()->items()->count() )->toBe( 1 )
        ->and( $account->fresh()->currency )->toBe( 'EUR' );
} );

it( 'refuses an unknown choice and keeps asking', function (): void {
    pendingMergeShopper();

    $this->post( '/shop/cart/merge', [ 'resolution' => 'merge_everything' ] )->assertSessionHasErrors( 'resolution' );

    expect( session()->has( PendingCartMerge::SESSION_KEY ) )->toBeTrue();
} );

it( 'is for signed-in shoppers only, and shows no prompt to guests', function (): void {
    $this->post( '/shop/cart/merge', [ 'resolution' => 'cancel_merge' ] )->assertForbidden();

    $this->get( '/shop' )->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceStorefront.cartMerge', null ) );
} );

it( 'closes without changes when the merge was already resolved elsewhere', function (): void {
    pendingMergeShopper();

    session()->forget( PendingCartMerge::SESSION_KEY );

    $this->post( '/shop/cart/merge', [ 'resolution' => 'keep_guest_currency' ] )->assertSessionHasNoErrors();

    $this->get( '/shop' )->assertInertia( fn ( Assert $page ) => $page
        ->where( 'ecommerceStorefront.cartMerge', null )
        ->where( 'ecommerceStorefront.toasts', [] ) );
} );

it( 'explains an engine failure and closes', function (): void {
    pendingMergeShopper();

    // A proxy over the real resolver that fails only the merge itself.
    $currentCart = Mockery::mock( app( CurrentCart::class ) );
    $currentCart->shouldReceive( 'resolvePendingMerge' )->once()->andThrow( new CartOperationException( 'cart', 'cart-not-found', 'That cart could not be found.' ) );
    $this->instance( CurrentCart::class, $currentCart );
    app()->forgetScopedInstances();

    $this->post( '/shop/cart/merge', [ 'resolution' => 'keep_guest_currency' ] );

    $this->get( '/shop' )->assertInertia( fn ( Assert $page ) => $page
        ->where( 'ecommerceStorefront.toasts.0.title', 'Your carts could not be combined.' )
        ->where( 'ecommerceStorefront.toasts.0.description', 'That cart could not be found.' ) );
} );

it( 'throttles repeated choices per shopper', function (): void {
    config()->set( 'artisanpack.ecommerce.rate_limits.cart.mutate.per_cart', 1 );

    pendingMergeShopper();

    // Spend the shopper's one allowed cart change.
    app( EcommerceRateLimiter::class )->hit( 'ecommerce.cart.mutate', app( StorefrontCart::class )->subject()->toRequest() );

    $this->post( '/shop/cart/merge', [ 'resolution' => 'keep_guest_currency' ] );

    expect( session()->has( PendingCartMerge::SESSION_KEY ) )->toBeTrue();

    $this->get( '/shop' )->assertInertia( fn ( Assert $page ) => $page
        ->where( 'ecommerceStorefront.toasts.0.title', 'Slow down' )
        ->where( 'ecommerceStorefront.cartMerge.guestCurrency', 'USD' ) );
} );
