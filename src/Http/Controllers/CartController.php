<?php

/**
 * Cart controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Exceptions\CartOperationException;
use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\Models\CartItem;
use ArtisanPackUI\Ecommerce\Services\StorefrontCartService;
use ArtisanPackUI\Ecommerce\ValueObjects\ShippingRate;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests\CartCouponRequest;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests\ShippingEstimateRequest;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests\UpdateCartLineRequest;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\CartPagePresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\CartPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\MoneyPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CartFeedback;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\PrivatePages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontContext;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRateLimits;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * The cart page and the changes made on it and in the cart drawer.
 *
 * The Inertia port of ecommerce-storefront-livewire's `Cart\Index` and
 * `Cart\Drawer` actions (`ManagesCartLines`): change a line's quantity
 * (0 removes it), remove a line and undo that, apply and remove a coupon,
 * and estimate shipping. Each change runs on the engine's
 * `StorefrontCartService` under the engine's rate limits
 * (`ecommerce.cart.mutate`, `ecommerce.coupon.attempt` for coupons) and
 * redirects back with its live-region announcement in
 * {@see CartFeedback}; the engine's refusal comes back as a validation
 * error on the field it concerns. Shipping quotes are a JSON route, since
 * they change nothing until a rate is chosen.
 *
 * The cart page is never cached or indexed: it is the shopper's own.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class CartController extends Controller
{
    /**
     * The cart page.
     *
     * @since 1.0.0
     *
     * @param  Request         $request  The request.
     * @param  StorefrontCart  $carts    The shopper's cart.
     *
     * @return Response
     */
    public function index( Request $request, StorefrontCart $carts ): Response
    {
        app( StorefrontContext::class )->setPage( 'cart' );

        return PrivatePages::render( $request, Pages::CART_INDEX, CartPagePresenter::present( $carts->current() ), 'cart', __( 'Your cart' ) );
    }

    /**
     * Changes a line's quantity; 0 removes it.
     *
     * @since 1.0.0
     *
     * @param  UpdateCartLineRequest  $request  The validated request.
     * @param  StorefrontCart         $carts    The shopper's cart.
     * @param  int                    $line     The line id.
     *
     * @throws ValidationException When the engine refuses the quantity.
     *
     * @return RedirectResponse
     */
    public function update( UpdateCartLineRequest $request, StorefrontCart $carts, int $line ): RedirectResponse
    {
        $quantity = (int) $request->validated( 'quantity' );
        $cart     = $carts->current();
        $item     = null === $cart ? null : $this->ownLine( $cart, $line );

        // Another cart's line, or one already gone: nothing to change.
        if ( null === $cart || null === $item || $quantity === (int) $item->quantity ) {
            return back();
        }

        if ( 0 === $quantity ) {
            return $this->remove( $carts, $line );
        }

        $before = CartPresenter::chosenRate( $cart );

        try {
            StorefrontRateLimits::attempt(
                'ecommerce.cart.mutate',
                static fn (): ?CartItem => app( StorefrontCartService::class )->updateItem( $cart, $item, $quantity ),
                retryAfter: $retryAfter,
            );
        } catch ( CartOperationException $exception ) {
            throw ValidationException::withMessages( [ $request->errorKey() => $exception->getMessage() ] );
        }

        if ( null !== $retryAfter ) {
            return back();
        }

        $this->changed( $carts, $cart, __( 'Cart updated.' ), $before );

        return back();
    }

    /**
     * Removes a line, keeping it for "Undo" (announced, and in an inverse
     * toast with Undo; every removal toast shares an id, so the newest
     * replaces the last).
     *
     * @since 1.0.0
     *
     * @param  StorefrontCart  $carts  The shopper's cart.
     * @param  int             $line   The line id.
     *
     * @throws ValidationException When the engine refuses.
     *
     * @return RedirectResponse
     */
    public function remove( StorefrontCart $carts, int $line ): RedirectResponse
    {
        $cart = $carts->current();
        $item = null === $cart ? null : $this->ownLine( $cart, $line );

        if ( null === $cart || null === $item ) {
            return back();
        }

        $item->loadMissing( 'product' );

        $name    = (string) ( $item->product?->name ?? __( 'Item' ) );
        $removed = [
            'product_id' => (int) $item->product_id,
            'variant_id' => null === $item->product_variant_id ? null : (int) $item->product_variant_id,
            'quantity'   => (int) $item->quantity,
            'options'    => (array) ( $item->options ?? [] ),
            'name'       => $name,
        ];
        $before  = CartPresenter::chosenRate( $cart );

        try {
            StorefrontRateLimits::attempt(
                'ecommerce.cart.mutate',
                static function () use ( $cart, $item ): bool {
                    app( StorefrontCartService::class )->removeItem( $cart, $item );

                    return true;
                },
                retryAfter: $retryAfter,
            );
        } catch ( CartOperationException $exception ) {
            throw ValidationException::withMessages( [ 'quantities.' . $line => $exception->getMessage() ] );
        }

        if ( null !== $retryAfter ) {
            return back();
        }

        // A line whose product is gone can't be added back.
        $undoable = null !== $item->product;

        CartFeedback::removed( $undoable ? $removed : null, $name );

        $this->changed( $carts, $cart, __( ':name was removed from your cart.', [ 'name' => $name ] ), $before );

        Toasts::success( __( ':name was removed from your cart.', [ 'name' => $name ] ), null, [
            'id'      => CartFeedback::REMOVED_TOAST_ID,
            'variant' => 'inverse',
            'icon'    => 'trash',
            'action'  => $undoable && StorefrontRoutes::has( 'cart.undo' )
                ? [ 'label' => __( 'Undo' ), 'url' => StorefrontRoutes::url( 'cart.undo', [], false ), 'method' => 'post' ]
                : null,
        ] );

        return back();
    }

    /**
     * Adds the line removed last back to the cart.
     *
     * @since 1.0.0
     *
     * @param  StorefrontCart  $carts  The shopper's cart.
     *
     * @return RedirectResponse
     */
    public function undo( StorefrontCart $carts ): RedirectResponse
    {
        $line = CartFeedback::pullRemoved();

        if ( null === $line ) {
            return back();
        }

        $before = CartPresenter::chosenRate( $carts->current() );

        try {
            $item = StorefrontRateLimits::attempt(
                'ecommerce.cart.mutate',
                static fn (): CartItem => app( StorefrontCartService::class )->addItem( $carts->current( true ), $line['product_id'], $line['variant_id'], $line['quantity'], $line['options'] ),
                retryAfter: $retryAfter,
            );
        } catch ( CartOperationException $exception ) {
            Toasts::error( __( ':name could not be added back.', [ 'name' => $line['name'] ] ), $exception->getMessage() );

            return back();
        }

        if ( ! $item instanceof CartItem ) {
            // Throttled: keep the line so Undo can be tried again.
            CartFeedback::keepRemoved( $line );

            return back();
        }

        $item->loadMissing( 'cart' );

        CartFeedback::restored( (int) $item->id );

        $this->changed( $carts, $item->cart, __( ':name is back in your cart.', [ 'name' => $line['name'] ] ), $before );

        return back();
    }

    /**
     * Applies a coupon code.
     *
     * @since 1.0.0
     *
     * @param  CartCouponRequest  $request  The validated request.
     * @param  StorefrontCart     $carts    The shopper's cart.
     *
     * @throws ValidationException When the engine refuses the code.
     *
     * @return RedirectResponse
     */
    public function applyCoupon( CartCouponRequest $request, StorefrontCart $carts ): RedirectResponse
    {
        $cart = $carts->current();

        if ( null === $cart ) {
            return back();
        }

        $code   = $request->code();
        $before = CartPresenter::chosenRate( $cart );

        try {
            StorefrontRateLimits::attempt(
                'ecommerce.coupon.attempt',
                static fn (): Cart => app( StorefrontCartService::class )->applyCoupon( $cart, $code ),
                retryAfter: $retryAfter,
            );
        } catch ( CartOperationException $exception ) {
            throw ValidationException::withMessages( [ 'code' => $exception->getMessage() ] );
        }

        if ( null !== $retryAfter ) {
            return back()->withInput();
        }

        $this->changed( $carts, $cart, __( 'Coupon applied.' ), $before );

        return back();
    }

    /**
     * Removes an applied coupon code.
     *
     * @since 1.0.0
     *
     * @param  CartCouponRequest  $request  The validated request.
     * @param  StorefrontCart     $carts    The shopper's cart.
     *
     * @throws ValidationException When the code isn't applied.
     *
     * @return RedirectResponse
     */
    public function removeCoupon( CartCouponRequest $request, StorefrontCart $carts ): RedirectResponse
    {
        $cart = $carts->current();

        if ( null === $cart ) {
            return back();
        }

        $code   = $request->code();
        $before = CartPresenter::chosenRate( $cart );

        try {
            StorefrontRateLimits::attempt(
                'ecommerce.cart.mutate',
                static fn (): Cart => app( StorefrontCartService::class )->removeCoupon( $cart, $code ),
                retryAfter: $retryAfter,
            );
        } catch ( CartOperationException $exception ) {
            throw ValidationException::withMessages( [ 'code' => $exception->getMessage() ] );
        }

        if ( null !== $retryAfter ) {
            return back();
        }

        $this->changed( $carts, $cart, __( 'Coupon removed.' ), $before );

        return back();
    }

    /**
     * Quotes shipping rates for the estimate's destination (JSON): `rates`
     * (`id`, `label`, `amount`) and the live-region `announcement`. A
     * throttled quote answers 429; a failing rate provider a validation
     * error on `rate`, since the shopper can still check out.
     *
     * @since 1.0.0
     *
     * @param  ShippingEstimateRequest  $request  The validated destination.
     * @param  StorefrontCart           $carts    The shopper's cart.
     *
     * @throws ValidationException When the rates can't be quoted.
     *
     * @return JsonResponse
     */
    public function quoteShipping( ShippingEstimateRequest $request, StorefrontCart $carts ): JsonResponse
    {
        $cart = $carts->current();

        if ( null === $cart ) {
            return response()->json( [ 'rates' => [], 'announcement' => __( 'No shipping options for this address.' ) ] );
        }

        $destination = $request->destination();

        try {
            $rates = StorefrontRateLimits::attempt(
                'ecommerce.cart.mutate',
                static fn (): array => app( StorefrontCartService::class )->quoteShipping( $cart, $destination )
                    ->map( static fn ( ShippingRate $rate ): array => [
                        'id'     => $rate->id(),
                        'label'  => $rate->label,
                        'amount' => MoneyPresenter::present( (int) $rate->amount->getAmount(), $rate->amount->getCurrency()->getCode() ),
                    ] )
                    ->values()
                    ->all(),
                retryAfter: $retryAfter,
            );
        } catch ( Throwable $exception ) {
            report( $exception );

            throw ValidationException::withMessages( [ 'rate' => __( 'Shipping rates are unavailable right now. You can still check out.' ) ] );
        }

        if ( null !== $retryAfter || ! is_array( $rates ) ) {
            return response()->json( [
                'rates'        => null,
                'announcement' => trans_choice(
                    'Too many attempts. Try again in :seconds second.|Too many attempts. Try again in :seconds seconds.',
                    (int) $retryAfter,
                    [ 'seconds' => (int) $retryAfter ],
                ),
                // The throttle toast is for the next page; this answer carries it.
                'toasts'       => Toasts::pull(),
            ], 429, [ 'Retry-After' => (string) $retryAfter ] );
        }

        return response()->json( [
            'rates'        => $rates,
            'announcement' => [] === $rates
                ? __( 'No shipping options for this address.' )
                : trans_choice( ':count shipping option found.|:count shipping options found.', count( $rates ), [ 'count' => count( $rates ) ] ),
        ] );
    }

    /**
     * Chooses a quoted rate, so it carries into checkout and the engine can
     * estimate tax. The engine quotes again and refuses a rate that isn't
     * among them.
     *
     * @since 1.0.0
     *
     * @param  ShippingEstimateRequest  $request  The validated destination and rate.
     * @param  StorefrontCart           $carts    The shopper's cart.
     *
     * @throws ValidationException When the engine refuses the rate.
     *
     * @return RedirectResponse
     */
    public function selectShipping( ShippingEstimateRequest $request, StorefrontCart $carts ): RedirectResponse
    {
        $cart = $carts->current();

        if ( null === $cart ) {
            return back();
        }

        $destination = $request->destination();
        $rateId      = (string) $request->validated( 'rate' );

        try {
            StorefrontRateLimits::attempt(
                'ecommerce.cart.mutate',
                static fn (): Cart => app( StorefrontCartService::class )->selectShippingMethod( $cart, $destination, $rateId ),
                retryAfter: $retryAfter,
            );
        } catch ( CartOperationException $exception ) {
            CartFeedback::announce( $exception->getMessage() );

            throw ValidationException::withMessages( [ 'rate' => $exception->getMessage() ] );
        }

        if ( null !== $retryAfter ) {
            return back();
        }

        $this->changed( $carts, $cart, __( 'Shipping estimate updated.' ), null );

        return back();
    }

    /**
     * Remembers the changed cart and announces `$message` with the new
     * total, noting when the change made the engine drop the chosen
     * shipping estimate.
     *
     * @since 1.0.0
     *
     * @param  StorefrontCart             $carts    The shopper's cart.
     * @param  Cart|null                  $cart     The changed cart.
     * @param  string                     $message  What changed.
     * @param  array<string, mixed>|null  $before   The rate chosen before the change.
     *
     * @return void
     */
    protected function changed( StorefrontCart $carts, ?Cart $cart, string $message, ?array $before ): void
    {
        null === $cart ? $carts->refresh() : $carts->remember( $cart->fresh() ?? $cart );

        $current = $carts->current();

        if ( null !== $before && null === CartPresenter::chosenRate( $current ) ) {
            $message .= ' ' . __( 'Your shipping estimate changed. Get shipping rates again.' );
        }

        CartFeedback::announce(
            null === $current || 0 === (int) $current->items()->count()
                ? $message
                : __( ':message Total: :total.', [ 'message' => $message, 'total' => MoneyPresenter::present( (int) $current->total_amount, (string) $current->currency )['formatted'] ] ),
        );
    }

    /**
     * A line of the shopper's own cart, or null.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart    The shopper's cart.
     * @param  int   $itemId  The line id.
     *
     * @return CartItem|null
     */
    protected function ownLine( Cart $cart, int $itemId ): ?CartItem
    {
        return $cart->items()->whereKey( $itemId )->first();
    }
}
