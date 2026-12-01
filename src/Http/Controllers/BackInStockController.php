<?php

/**
 * Back-in-stock signup controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Services\BackInStockService;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests\BackInStockRequest;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ProductViewGuard;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRateLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Signs a shopper up to hear when a sold-out product (or the chosen
 * variant) is back: the Inertia port of Livewire's
 * `PurchaseForm::notifyMe()`.
 *
 * Only a product whose form offers the signup takes one. Signups run
 * under the engine's `ecommerce.backInStock.subscribe` limiter, per
 * shopper and per email address. A second signup for the same email is a
 * success. On success the next page gets `feedback.notifySubscribed`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class BackInStockController extends Controller
{
    /**
     * The flash key telling the product page the signup went through.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SUBSCRIBED = 'ecommerce-storefront-inertia.back-in-stock.subscribed';

    /**
     * Signs the shopper up and goes back.
     *
     * @since 1.0.0
     *
     * @param  BackInStockRequest  $request  The validated signup.
     *
     * @throws ValidationException When the engine can't take the signup.
     *
     * @return RedirectResponse
     */
    public function store( BackInStockRequest $request ): RedirectResponse
    {
        ProductViewGuard::skipNext();

        $form  = $request->purchaseForm();
        $input = $request->validated();

        if ( ! $form->offersBackInStock( $input ) ) {
            return back();
        }

        $email   = (string) $input['email'];
        $carts   = app( StorefrontCart::class );
        $failed  = false;
        $variant = $form->notifyVariant( $input );

        $subscribed = StorefrontRateLimits::attempt( 'ecommerce.backInStock.subscribe', static function () use ( $form, $variant, $email, $carts, &$failed ): bool {
            try {
                app( BackInStockService::class )->subscribe( $form->product(), $variant, $email, $carts->customer(), app()->getLocale() );
            } catch ( Throwable $exception ) {
                report( $exception );
                $failed = true;

                return false;
            }

            return true;
        }, $carts->subject()->with( [ 'email' => $email ] ) );

        if ( $failed ) {
            throw ValidationException::withMessages( [ 'email' => __( 'We couldn\'t sign you up just now. Try again in a moment.' ) ] );
        }

        if ( true === $subscribed ) {
            session()->flash( self::SUBSCRIBED, true );
        }

        return back();
    }
}
