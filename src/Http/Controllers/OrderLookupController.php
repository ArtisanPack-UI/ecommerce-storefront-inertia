<?php

/**
 * Guest order lookup controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Exceptions\GuestLookupLockedException;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Services\GuestOrderLookupService;
use ArtisanPackUI\Ecommerce\Support\OrderViewToken;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests\OrderLookupRequest;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\PrivatePages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontContext;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRateLimits;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Lets a guest find an order with the email it was placed with and its
 * number (spec §7.6, S31): the Inertia port of Livewire's `Order\Lookup`.
 *
 * A match opens the order's signed page (`order-view`), which shows it
 * read only and stops working after `order_lookup.link_ttl_minutes`. Any
 * failure — no such order, the wrong email, an anonymized order — gets one
 * message, so the form can't tell anyone which order numbers exist. Every
 * attempt counts against `ecommerce.lookup.attempt`, and the engine locks
 * an order number or address out after repeated failures; a locked-out
 * shopper is told how long to wait. The failure reaches the next page as
 * the `failure` prop: `message`, and `notFound` (the order number field
 * is then marked invalid).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class OrderLookupController extends Controller
{
    /**
     * The flash key holding the last lookup's failure.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const FAILURE = 'ecommerce-storefront-inertia.lookup.failure';

    /**
     * The lookup form.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function show( Request $request ): Response
    {
        app( StorefrontContext::class )->setPage( 'lookup' );

        $login   = config( 'artisanpack.ecommerce-storefront-inertia.auth.login_route', 'login' );
        $failure = session( self::FAILURE );

        return PrivatePages::render( $request, Pages::ORDER_LOOKUP, [
            'findUrl'  => StorefrontRoutes::url( 'lookup.find' ),
            'loginUrl' => null === $request->user() && is_string( $login ) && '' !== $login && Route::has( $login ) ? route( $login ) : null,
            'failure'  => is_array( $failure ) && is_string( $failure['message'] ?? null )
                ? [ 'message' => $failure['message'], 'notFound' => true === ( $failure['notFound'] ?? false ) ]
                : null,
        ], 'lookup', __( 'Find your order' ) );
    }

    /**
     * Looks the order up and, when it matches, opens it.
     *
     * @since 1.0.0
     *
     * @param  OrderLookupRequest  $request  The validated lookup.
     *
     * @return RedirectResponse
     */
    public function find( OrderLookupRequest $request ): RedirectResponse
    {
        $email      = (string) $request->validated( 'email' );
        $number     = (string) $request->validated( 'order_number' );
        $ip         = $request->ip();
        $retryAfter = null;

        $outcome = StorefrontRateLimits::attempt(
            'ecommerce.lookup.attempt',
            fn (): Order|string|null => $this->attempt( $email, $number, $ip ),
            retryAfter: $retryAfter,
        );

        if ( null !== $retryAfter ) {
            return $this->failed( $this->lockedOut( $retryAfter ), false );
        }

        if ( ! $outcome instanceof Order ) {
            return is_string( $outcome )
                ? $this->failed( $outcome, false )
                : $this->failed( __( 'We couldn\'t find an order with that email address and order number.' ), true );
        }

        $ttl   = max( 1, (int) config( 'artisanpack.ecommerce-storefront-inertia.order_lookup.link_ttl_minutes', 60 ) );
        $token = OrderViewToken::for( $outcome, Carbon::now()->addMinutes( $ttl ) );

        return PrivatePages::keep( redirect()->to( StorefrontRoutes::url( 'order-view', [ 'token' => $token ] ) ) );
    }

    /**
     * Asks the engine for the order.
     *
     * @since 1.0.0
     *
     * @param  string       $email   The email.
     * @param  string       $number  The order number.
     * @param  string|null  $ip      The client IP.
     *
     * @return Order|string|null The order, a lockout message, or null when nothing matched.
     */
    protected function attempt( string $email, string $number, ?string $ip ): Order|string|null
    {
        try {
            return app( GuestOrderLookupService::class )->find( $email, $number, $ip );
        } catch ( GuestLookupLockedException $exception ) {
            return $this->lockedOut( $exception->retryAfter );
        } catch ( Throwable $exception ) {
            report( $exception );

            return __( 'We couldn\'t look up orders right now. Try again in a moment.' );
        }
    }

    /**
     * Back to the form with the failure.
     *
     * @since 1.0.0
     *
     * @param  string  $message   What went wrong.
     * @param  bool    $notFound  Whether nothing matched (rather than a lockout or an outage).
     *
     * @return RedirectResponse
     */
    protected function failed( string $message, bool $notFound ): RedirectResponse
    {
        session()->flash( self::FAILURE, [ 'message' => $message, 'notFound' => $notFound ] );

        return redirect()->back( 302, [], StorefrontRoutes::url( 'lookup' ) );
    }

    /**
     * The lockout message, with the wait in minutes (or seconds under one
     * minute).
     *
     * @since 1.0.0
     *
     * @param  int  $seconds  Seconds until another attempt is allowed.
     *
     * @return string
     */
    protected function lockedOut( int $seconds ): string
    {
        $seconds = max( 1, $seconds );

        if ( $seconds < 60 ) {
            return trans_choice( 'Too many attempts. Try again in :seconds second.|Too many attempts. Try again in :seconds seconds.', $seconds, [ 'seconds' => $seconds ] );
        }

        $minutes = (int) ceil( $seconds / 60 );

        return trans_choice( 'Too many attempts. Try again in :minutes minute.|Too many attempts. Try again in :minutes minutes.', $minutes, [ 'minutes' => $minutes ] );
    }
}
