<?php

/**
 * Checkout controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers;

use ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests\CheckoutAddressRequest;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests\CheckoutContactRequest;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests\CheckoutGatewayRequest;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests\CheckoutPaymentRequest;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests\CheckoutReviewRequest;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests\CheckoutShippingRequest;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\CheckoutPagePresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CheckoutFlow;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\PrivatePages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontContext;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\Response;

/**
 * The checkout page and what its steps submit (Livewire's
 * `Checkout\Index`), on {@see CheckoutFlow}.
 *
 * Each submit runs one step's action, then goes back to the checkout on
 * the step to show next (`?step=`), with the step's errors and the
 * live-region message flashed. The payment driver reports a confirmed or
 * failed payment the same way; Stripe's Payment Element first asks
 * whether its session still pays for the order (JSON). Every response is
 * private ({@see PrivatePages}): never cached or indexed.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class CheckoutController extends Controller
{
    /**
     * The checkout page.
     *
     * @since 1.0.0
     *
     * @param  Request       $request  The request (`step` query string).
     * @param  CheckoutFlow  $flow     The checkout.
     *
     * @return Response
     */
    public function show( Request $request, CheckoutFlow $flow ): Response
    {
        app( StorefrontContext::class )->setPage( 'checkout' );

        $flow->mount( $request->query( 'step' ) );

        if ( null !== $flow->redirect() ) {
            return PrivatePages::keep( redirect()->to( (string) $flow->redirect() ) );
        }

        return PrivatePages::render( $request, Pages::CHECKOUT_INDEX, CheckoutPagePresenter::present( $flow ), 'checkout', __( 'Checkout' ) );
    }

    /**
     * Saves the contact step.
     *
     * @since 1.0.0
     *
     * @param  CheckoutContactRequest  $request  The validated request.
     * @param  CheckoutFlow            $flow     The checkout.
     *
     * @return RedirectResponse
     */
    public function contact( CheckoutContactRequest $request, CheckoutFlow $flow ): RedirectResponse
    {
        $flow->saveContact( (string) ( $request->validated( 'email' ) ?? '' ), $request->boolean( 'marketing_consent' ) );

        return $this->respond( $flow );
    }

    /**
     * Saves the address step.
     *
     * @since 1.0.0
     *
     * @param  CheckoutAddressRequest  $request  The validated request.
     * @param  CheckoutFlow            $flow     The checkout.
     *
     * @return RedirectResponse
     */
    public function address( CheckoutAddressRequest $request, CheckoutFlow $flow ): RedirectResponse
    {
        $flow->saveAddress( [
            'shipping'                 => $request->validated( 'shipping' ),
            'billing'                  => $request->validated( 'billing' ),
            'billing_same_as_shipping' => $request->has( 'billing_same_as_shipping' ) ? $request->boolean( 'billing_same_as_shipping' ) : true,
            'saved_shipping'           => $request->validated( 'saved_shipping' ),
            'saved_billing'            => $request->validated( 'saved_billing' ),
            'save_to_address_book'     => $request->boolean( 'save_to_address_book' ),
        ] );

        return $this->respond( $flow );
    }

    /**
     * Chooses a shipping rate, staying on the shipping step.
     *
     * @since 1.0.0
     *
     * @param  CheckoutShippingRequest  $request  The validated request.
     * @param  CheckoutFlow             $flow     The checkout.
     *
     * @return RedirectResponse
     */
    public function chooseRate( CheckoutShippingRequest $request, CheckoutFlow $flow ): RedirectResponse
    {
        $flow->chooseRate( (string) $request->validated( 'rate' ) );

        return $this->respond( $flow );
    }

    /**
     * Saves the shipping step.
     *
     * @since 1.0.0
     *
     * @param  CheckoutShippingRequest  $request  The validated request.
     * @param  CheckoutFlow             $flow     The checkout.
     *
     * @return RedirectResponse
     */
    public function shipping( CheckoutShippingRequest $request, CheckoutFlow $flow ): RedirectResponse
    {
        $flow->saveShipping( (string) $request->validated( 'rate' ) );

        return $this->respond( $flow );
    }

    /**
     * A satellite's step reports it is done.
     *
     * @since 1.0.0
     *
     * @param  CheckoutFlow  $flow  The checkout.
     * @param  string        $step  The step key.
     *
     * @return RedirectResponse
     */
    public function stepCompleted( CheckoutFlow $flow, string $step ): RedirectResponse
    {
        $flow->stepCompleted( $step );

        return $this->respond( $flow );
    }

    /**
     * Saves the review step.
     *
     * @since 1.0.0
     *
     * @param  CheckoutReviewRequest  $request  The validated request.
     * @param  CheckoutFlow           $flow     The checkout.
     *
     * @return RedirectResponse
     */
    public function review( CheckoutReviewRequest $request, CheckoutFlow $flow ): RedirectResponse
    {
        $flow->saveReview( [
            'note'           => $request->validated( 'note' ),
            'accept_terms'   => $request->boolean( 'accept_terms' ),
            'create_account' => $request->boolean( 'create_account' ),
            'password'       => $request->validated( 'password' ),
        ] );

        return $this->respond( $flow );
    }

    /**
     * Sets the payment up with the gateway the shopper chose.
     *
     * @since 1.0.0
     *
     * @param  CheckoutGatewayRequest  $request  The validated request.
     * @param  CheckoutFlow            $flow     The checkout.
     *
     * @return RedirectResponse
     */
    public function gateway( CheckoutGatewayRequest $request, CheckoutFlow $flow ): RedirectResponse
    {
        $flow->chooseGateway( (string) $request->validated( 'gateway' ) );

        return $this->respond( $flow );
    }

    /**
     * The payment driver reports a confirmed payment: places the order.
     *
     * @since 1.0.0
     *
     * @param  CheckoutPaymentRequest  $request  The validated request.
     * @param  CheckoutFlow            $flow     The checkout.
     *
     * @return RedirectResponse
     */
    public function paymentConfirmed( CheckoutPaymentRequest $request, CheckoutFlow $flow ): RedirectResponse
    {
        $flow->paymentConfirmed( $request->reference(), $request->token() );

        return $this->respond( $flow );
    }

    /**
     * The payment driver reports a failed payment.
     *
     * @since 1.0.0
     *
     * @param  CheckoutFlow  $flow  The checkout.
     *
     * @return RedirectResponse
     */
    public function paymentFailed( CheckoutFlow $flow ): RedirectResponse
    {
        $flow->paymentFailed();

        return $this->respond( $flow );
    }

    /**
     * JSON: whether a payment session still pays for the order, so a
     * driver doesn't charge a total that changed in another tab.
     * `{ payable: bool }`; 429 with the toasts when throttled.
     *
     * @since 1.0.0
     *
     * @param  CheckoutPaymentRequest  $request  The validated request.
     * @param  CheckoutFlow            $flow     The checkout.
     *
     * @return JsonResponse
     */
    public function payable( CheckoutPaymentRequest $request, CheckoutFlow $flow ): JsonResponse
    {
        $payable = $flow->stillPayable( $request->reference() );

        if ( null === $payable ) {
            return PrivatePages::keep( response()->json( [ 'payable' => false, 'toasts' => Toasts::pull() ], 429 ) );
        }

        return PrivatePages::keep( response()->json( [ 'payable' => $payable ] ) );
    }

    /**
     * Places an order that needs no payment, or whose payment is already
     * confirmed.
     *
     * @since 1.0.0
     *
     * @param  CheckoutPaymentRequest  $request  The validated request.
     * @param  CheckoutFlow            $flow     The checkout.
     *
     * @return RedirectResponse
     */
    public function place( CheckoutPaymentRequest $request, CheckoutFlow $flow ): RedirectResponse
    {
        $flow->placeOrder( $request->token() );

        return $this->respond( $flow );
    }

    /**
     * Where a submit goes: the flow's redirect (the confirmation, or back
     * to the cart), else the checkout on the step to show, with the
     * errors.
     *
     * @since 1.0.0
     *
     * @param  CheckoutFlow  $flow  The checkout, after its action.
     *
     * @return RedirectResponse
     */
    protected function respond( CheckoutFlow $flow ): RedirectResponse
    {
        if ( null !== $flow->redirect() ) {
            return PrivatePages::keep( redirect()->to( (string) $flow->redirect() ) );
        }

        $flow->flashAnnouncement();

        $step     = $flow->step();
        $response = redirect()->to( StorefrontRoutes::url( 'checkout', '' === $step ? [] : [ 'step' => $step ] ) );

        if ( [] !== $flow->errors() ) {
            $response->withErrors( $flow->errors() )->withInput( request()->except( [ 'password' ] ) );
        }

        return PrivatePages::keep( $response );
    }
}
