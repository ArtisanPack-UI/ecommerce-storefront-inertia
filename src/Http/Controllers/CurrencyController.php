<?php

/**
 * Currency switcher controller.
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
use ArtisanPackUI\Ecommerce\Services\StorefrontCartService;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests\SwitchCurrencyRequest;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRateLimits;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;

/**
 * Switches the shopper's currency (spec §7.3, S16): the Inertia port of
 * ecommerce-storefront-livewire's `Currency\Switcher`.
 *
 * The choice is stored through the engine's `CurrencyResolver` (the default
 * keeps it in the session) and in the engine's `currency.cookie` cookie, so
 * catalog, product, and search prices use it. When the resolver won't keep
 * it (it still resolves another currency), nothing changes and the shopper
 * is told. An existing cart is re-priced through
 * `StorefrontCartService::changeCurrency()`, counting against
 * `ecommerce.cart.mutate`; if it can't be, or the shopper is throttled, the
 * choice is undone and the shopper told why. Otherwise the page reloads in
 * the new currency with a toast, which says the cart total changed when it
 * was re-priced.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class CurrencyController extends Controller
{
    /**
     * Switches to the chosen currency and goes back.
     *
     * @since 1.0.0
     *
     * @param  SwitchCurrencyRequest  $request  The request.
     * @param  StorefrontCart         $carts    The shopper's cart.
     *
     * @return RedirectResponse
     */
    public function update( SwitchCurrencyRequest $request, StorefrontCart $carts ): RedirectResponse
    {
        $chosen   = $request->currency();
        $previous = $carts->currency();
        $cart     = $carts->current();
        $repriced = null !== $cart && $chosen !== strtoupper( (string) $cart->currency );

        if ( $chosen === $previous && ! $repriced ) {
            return back();
        }

        // Store the choice first: a resolver that won't keep it (a geo-IP
        // resolver, say) would put the shopper straight back, so nothing is
        // changed and they are told.
        if ( ! $carts->rememberCurrency( $chosen ) ) {
            $carts->rememberCurrency( $previous );
            Toasts::error( __( 'Prices can\'t be shown in :currency here.', [ 'currency' => $chosen ] ) );

            return back();
        }

        if ( $repriced ) {
            try {
                $updated = StorefrontRateLimits::attempt(
                    'ecommerce.cart.mutate',
                    static fn (): Cart => app( StorefrontCartService::class )->changeCurrency( $cart, $chosen ),
                    retryAfter: $retryAfter,
                );
            } catch ( CartOperationException $exception ) {
                $carts->rememberCurrency( $previous );
                Toasts::error( __( 'Your cart can\'t be shown in :currency.', [ 'currency' => $chosen ] ), $exception->getMessage() );

                return back();
            }

            if ( null !== $retryAfter ) {
                $carts->rememberCurrency( $previous );

                return back();
            }

            $carts->remember( $updated?->fresh() ?? $updated );
        }

        Toasts::success(
            __( 'Prices are now shown in :currency.', [ 'currency' => $chosen ] ),
            $repriced ? __( 'Your cart was re-priced in :currency, so its total has changed.', [ 'currency' => $chosen ] ) : null,
        );

        return back();
    }
}
