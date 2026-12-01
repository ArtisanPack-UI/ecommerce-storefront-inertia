<?php

/**
 * Checkout payment return controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Exceptions\RateLimitExceededException;
use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\RateLimiting\EcommerceRateLimiter;
use ArtisanPackUI\Ecommerce\Registries\PaymentGatewayRegistry;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CheckoutPlacement;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CheckoutSession;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\PaymentSessions;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\PrivatePages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StrandedPayments;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Throwable;

/**
 * Where the payment provider sends the shopper back (a redirect gateway,
 * 3-D Secure, or a payment method that redirects).
 *
 * The cart's payment session is checked with its gateway: confirmed for
 * the cart's current total goes back to checkout, which places the order;
 * anything else goes back to the payment step with the reason. A payment
 * confirmed for an earlier total — or for a session the checkout showed
 * that the cart has since replaced — is stranded ({@see StrandedPayments}):
 * the shopper is told it arrived and to contact the store, never to pay
 * again. A `reference` (or Stripe's `payment_intent`) in the query string
 * must be the cart's session.
 *
 * When the order was already placed and its payment needed confirming
 * ({@see CheckoutPlacement}), the order's own session is checked the same
 * way. Each return counts against the shopper's `ecommerce.cart.mutate`
 * limit, since it asks the provider about the session.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class CheckoutReturnController extends Controller
{
    /**
     * Handles the return.
     *
     * @since 1.0.0
     *
     * @param  Request                 $request   The request.
     * @param  StorefrontCart          $carts     The shopper's cart.
     * @param  PaymentGatewayRegistry  $gateways  The engine's gateways.
     *
     * @return RedirectResponse
     */
    public function __invoke( Request $request, StorefrontCart $carts, PaymentGatewayRegistry $gateways ): RedirectResponse
    {
        try {
            return app( EcommerceRateLimiter::class )->attempt(
                'ecommerce.cart.mutate',
                $carts->subject(),
                fn (): RedirectResponse => $this->resolve( $request, $carts, $gateways ),
            );
        } catch ( RateLimitExceededException ) {
            return $this->backToPayment( __( 'Slow down' ), __( 'Too many attempts. Try again in a moment.' ) );
        }
    }

    /**
     * Works out where a payment return goes.
     *
     * @since 1.0.0
     *
     * @param  Request                 $request   The request.
     * @param  StorefrontCart          $carts     The shopper's cart.
     * @param  PaymentGatewayRegistry  $gateways  The engine's gateways.
     *
     * @return RedirectResponse
     */
    protected function resolve( Request $request, StorefrontCart $carts, PaymentGatewayRegistry $gateways ): RedirectResponse
    {
        $cart      = $carts->current();
        $placement = CheckoutPlacement::current();
        $given     = $request->query( 'reference', $request->query( 'payment_intent' ) );
        $placed    = null === $placement ? '' : (string) ( $placement['order']->payment_reference ?? '' );

        if ( null !== $placement && ( null === $cart || ( is_string( $given ) && '' !== $placed && hash_equals( $placed, $given ) ) ) ) {
            return $this->placedOrderReturn( $request, $placement['order'], $gateways );
        }

        $reference = null === $cart ? '' : (string) ( $cart->payment_reference ?? '' );
        $gateway   = null === $cart || null === $cart->payment_gateway_key ? null : $gateways->find( (string) $cart->payment_gateway_key );

        if ( '' === $reference || null === $gateway ) {
            return $this->toCheckout();
        }

        if ( null !== $given && ( ! is_string( $given ) || ! hash_equals( $reference, $given ) ) ) {
            return $this->replacedPaymentReturn( $cart, $given );
        }

        try {
            $session = $gateway->retrievePaymentSession( $reference );
        } catch ( Throwable $exception ) {
            report( $exception );

            return $this->backToPayment( __( 'We couldn\'t check your payment.' ), __( 'Try again in a moment.' ) );
        }

        if ( ! $session->isConfirmed() ) {
            return $this->backToPayment(
                __( 'Your payment wasn\'t completed.' ),
                $session->requiresAction() ? __( 'Your bank needs you to confirm this payment. Try again.' ) : __( 'Try again or use another payment method.' ),
            );
        }

        if ( ! PaymentSessions::confirmedFor( $session, $cart ) ) {
            // The shopper paid for an earlier total: never ask them to pay
            // again. The checkout picks the stranded payment up and stays
            // locked.
            StrandedPayments::record( $cart, (string) $cart->payment_gateway_key, $session );

            return $this->backToPayment( StrandedPayments::title(), StrandedPayments::message() );
        }

        CheckoutSession::returnConfirmed( $reference, (int) $cart->total_amount );

        return $this->toCheckout( [ 'step' => 'payment' ] );
    }

    /**
     * A return for a payment session that isn't the cart's: stranded when
     * it is one the checkout showed for this cart and the gateway confirmed
     * it, refused otherwise.
     *
     * @since 1.0.0
     *
     * @param  Cart   $cart   The shopper's cart.
     * @param  mixed  $given  The reference the provider returned.
     *
     * @return RedirectResponse
     */
    protected function replacedPaymentReturn( Cart $cart, mixed $given ): RedirectResponse
    {
        $gatewayKey = is_string( $given ) ? StrandedPayments::shownGateway( $cart, $given ) : null;
        $session    = null === $gatewayKey ? null : StrandedPayments::retrieve( $gatewayKey, (string) $given );

        if ( null !== $gatewayKey && true === $session?->isConfirmed() ) {
            StrandedPayments::record( $cart, $gatewayKey, $session );

            return $this->backToPayment( StrandedPayments::title(), StrandedPayments::message() );
        }

        return $this->backToPayment( __( 'That payment doesn\'t belong to this checkout.' ), __( 'Choose a payment method and try again.' ) );
    }

    /**
     * The payment return for an order already placed: a paid order — or
     * one held for the store's review — goes to its confirmation; a session
     * the gateway confirms goes back to checkout, which finishes the order;
     * anything else back to the order's payment.
     *
     * @since 1.0.0
     *
     * @param  Request                 $request   The request.
     * @param  Order                   $order     The placed order.
     * @param  PaymentGatewayRegistry  $gateways  The engine's gateways.
     *
     * @return RedirectResponse
     */
    protected function placedOrderReturn( Request $request, Order $order, PaymentGatewayRegistry $gateways ): RedirectResponse
    {
        $held = ! CheckoutPlacement::isPaid( $order ) && CheckoutPlacement::isHeld( $order );

        if ( $held ) {
            Toasts::success( __( 'Thank you for your order' ), __( 'We\'re reviewing your order and will email you shortly.' ) );
        }

        if ( $held || CheckoutPlacement::isPaid( $order ) ) {
            CheckoutPlacement::forget();

            $url = CheckoutPlacement::confirmationUrl( $order );

            return null === $url ? $this->toCheckout() : PrivatePages::keep( redirect()->to( $url ) );
        }

        $reference = (string) ( $order->payment_reference ?? '' );
        $gateway   = null === $order->payment_gateway_key ? null : $gateways->find( (string) $order->payment_gateway_key );
        $given     = $request->query( 'reference', $request->query( 'payment_intent' ) );

        if ( '' === $reference || null === $gateway || ( null !== $given && ( ! is_string( $given ) || ! hash_equals( $reference, $given ) ) ) ) {
            return $this->backToPayment( __( 'That payment doesn\'t belong to this checkout.' ), __( 'Try paying for your order again.' ) );
        }

        try {
            $session = $gateway->retrievePaymentSession( $reference );
        } catch ( Throwable $exception ) {
            report( $exception );

            return $this->backToPayment( __( 'We couldn\'t check your payment.' ), __( 'Try again in a moment.' ) );
        }

        if ( ! $session->isConfirmed() ) {
            return $this->backToPayment( __( 'Your payment wasn\'t completed.' ), __( 'Try again or use another payment method.' ) );
        }

        CheckoutSession::returnConfirmed( $reference, (int) $order->total_amount );

        return $this->toCheckout();
    }

    /**
     * Back to the checkout's payment step, with a warning.
     *
     * @since 1.0.0
     *
     * @param  string  $title        What happened.
     * @param  string  $description  What to do.
     *
     * @return RedirectResponse
     */
    protected function backToPayment( string $title, string $description ): RedirectResponse
    {
        Toasts::warning( $title, $description );

        return $this->toCheckout( [ 'step' => 'payment' ] );
    }

    /**
     * To the checkout.
     *
     * @since 1.0.0
     *
     * @param  array<string, string>  $query  The query string.
     *
     * @return RedirectResponse
     */
    protected function toCheckout( array $query = [] ): RedirectResponse
    {
        return PrivatePages::keep( redirect()->to( StorefrontRoutes::url( 'checkout', $query ) ) );
    }
}
