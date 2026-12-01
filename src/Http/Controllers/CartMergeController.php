<?php

/**
 * Cart merge controller.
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
use ArtisanPackUI\Ecommerce\Services\CurrentCart;
use ArtisanPackUI\Ecommerce\ValueObjects\CartMergeResolution;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests\ResolveCartMergeRequest;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\CartMergePresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRateLimits;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;

/**
 * Answers the cart merge prompt.
 *
 * The Inertia port of ecommerce-storefront-livewire's `Cart\MergePrompt`
 * action. When a shopper signs in with a guest cart in one currency and an
 * account cart in another, the engine parks the merge in the session
 * (`PendingCartMerge`) and the layout's `cartMerge` prop asks what to do
 * ({@see CartMergePresenter}); this applies the choice under
 * `ecommerce.cart.mutate`. Once answered (or when nothing is pending any
 * more) the prop is null, which closes the prompt.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class CartMergeController extends Controller
{
    /**
     * Applies the shopper's choice to the pending merge.
     *
     * @since 1.0.0
     *
     * @param  ResolveCartMergeRequest  $request  The validated choice.
     * @param  StorefrontCart           $carts    The shopper's cart.
     *
     * @return RedirectResponse
     */
    public function resolve( ResolveCartMergeRequest $request, StorefrontCart $carts ): RedirectResponse
    {
        $choice  = $request->resolution();
        $user    = $request->user();
        $session = $request->session();
        $pending = app( CurrentCart::class )->pendingMerge( $session );

        // Already resolved elsewhere: the prompt just closes.
        if ( null === $pending ) {
            return back();
        }

        try {
            $cart = StorefrontRateLimits::attempt(
                'ecommerce.cart.mutate',
                static fn (): ?Cart => app( CurrentCart::class )->resolvePendingMerge( $session, $user, $choice ),
                retryAfter: $retryAfter,
            );
        } catch ( CartOperationException $exception ) {
            // The engine dropped the pending merge; the prompt closes.
            Toasts::error( __( 'Your carts could not be combined.' ), $exception->getMessage() );

            return back();
        }

        if ( null !== $retryAfter ) {
            return back();
        }

        null === $cart ? $carts->refresh() : $carts->remember( $cart->fresh() ?? $cart );

        if ( null === $cart && CartMergeResolution::CancelMerge !== $choice ) {
            Toasts::warning( __( 'Your guest cart has expired.' ), __( 'Your saved cart is unchanged.' ) );

            return back();
        }

        $current = $carts->current();

        if ( null !== $current ) {
            $carts->rememberCurrency( (string) $current->currency );
        }

        Toasts::success( match ( $choice ) {
            CartMergeResolution::KeepGuestCurrency       => __( 'Your carts are combined in :currency.', [ 'currency' => $pending->guestCurrency ] ),
            CartMergeResolution::SwitchToAccountCurrency => __( 'Your carts are combined in :currency.', [ 'currency' => $pending->accountCurrency ] ),
            CartMergeResolution::CancelMerge             => __( 'Your saved cart is unchanged.' ),
        } );

        return back();
    }
}
