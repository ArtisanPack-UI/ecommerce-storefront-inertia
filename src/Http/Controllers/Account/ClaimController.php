<?php

/**
 * Order claim controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\Account;

use ArtisanPackUI\Ecommerce\Exceptions\ClaimRateLimitedException;
use ArtisanPackUI\Ecommerce\Exceptions\ClaimVerificationFailedException;
use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Services\CustomerClaimService;
use ArtisanPackUI\Ecommerce\Services\CustomerService;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests\Account\ClaimOrdersRequest;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\AccountPages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\OrderAccess;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRateLimits;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Claiming guest orders (Livewire's `Account\Claim`).
 *
 * The shopper gives one guest order's number and shipping postcode; the
 * engine checks them and moves every unclaimed guest order under the
 * account's email into the order history. Because of that, only an
 * account that has proved it owns the email may claim
 * ({@see OrderAccess::canClaim()}), and only when its customer record is
 * under that same email. Attempts run under `ecommerce.claim.attempt` per
 * shopper and IP, and the engine's own failed-attempt cap. Every miss
 * gives the same message, so a guess can't tell a wrong number from a
 * wrong postcode or someone else's order.
 *
 * The result comes back as a flash the page reads as `result`:
 * `{ claimed: { count, number } }` or `{ failure }`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class ClaimController extends Controller
{
    /**
     * The flash key holding the last attempt's result.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const RESULT = 'ecommerce-storefront-inertia.claim.result';

    /**
     * The claim page.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function show( Request $request ): Response
    {
        $result  = session( self::RESULT );
        $claimed = is_array( $result ) && is_array( $result['claimed'] ?? null ) ? $result['claimed'] : null;
        $failure = is_array( $result ) && is_string( $result['failure'] ?? null ) ? $result['failure'] : null;

        return AccountPages::render( $request, Pages::ACCOUNT_CLAIM, [
            'claimUrl'  => AccountPages::url( 'claim.store' ),
            'ordersUrl' => AccountPages::url( 'orders.index' ),
            'claimed'   => null === $claimed ? null : [ 'count' => (int) ( $claimed['count'] ?? 0 ), 'number' => (string) ( $claimed['number'] ?? '' ) ],
            'failure'   => $failure,
        ], __( 'Claim orders' ) );
    }

    /**
     * Claims the shopper's guest orders.
     *
     * @since 1.0.0
     *
     * @param  ClaimOrdersRequest  $request  The validated claim.
     *
     * @return RedirectResponse
     */
    public function store( ClaimOrdersRequest $request ): RedirectResponse
    {
        $user   = $request->user();
        $number = (string) $request->validated( 'order_number' );
        $code   = (string) $request->validated( 'postal_code' );

        if ( ! OrderAccess::canClaim( $user ) ) {
            return $this->failed( null === $user || $user instanceof MustVerifyEmail
                ? __( 'Your account can\'t claim orders yet. Verify your email address and try again.' )
                : __( 'Guest orders can\'t be added to your account. Contact us if you need help with an earlier order.' ) );
        }

        $customer = null;

        try {
            $customer = app( CustomerService::class )->customerForUser( $user, true );
        } catch ( Throwable $exception ) {
            report( $exception );
        }

        // The engine claims under the customer record's email, which can be
        // older than the user's verified one: only claim when they match.
        if ( null === $customer || null === OrderAccess::claimEmail( $user, $customer ) ) {
            return $this->failed( __( 'Your account can\'t claim orders yet. Verify your email address and try again.' ) );
        }

        $ip         = $request->ip() ?? '127.0.0.1';
        $retryAfter = null;
        $outcome    = StorefrontRateLimits::attempt(
            'ecommerce.claim.attempt',
            fn (): Collection|string => $this->attempt( $customer, $number, $code, $ip ),
            AccountPages::subject( $request ),
            $retryAfter,
        );

        if ( null !== $retryAfter ) {
            return $this->failed( trans_choice(
                'Too many attempts. Try again in :seconds second.|Too many attempts. Try again in :seconds seconds.',
                $retryAfter,
                [ 'seconds' => $retryAfter ],
            ) );
        }

        if ( is_string( $outcome ) ) {
            return $this->failed( $outcome );
        }

        session()->flash( self::RESULT, [ 'claimed' => [ 'count' => $outcome instanceof Collection ? $outcome->count() : 0, 'number' => $number ] ] );

        return back();
    }

    /**
     * Asks the engine to claim, turning its refusals into messages.
     *
     * @since 1.0.0
     *
     * @param  Customer  $customer  The shopper's customer record.
     * @param  string    $number    The order number.
     * @param  string    $code      The shipping postcode.
     * @param  string    $ip        The client IP.
     *
     * @return Collection<int, \ArtisanPackUI\Ecommerce\Models\Order>|string The claimed orders, or why not.
     */
    protected function attempt( Customer $customer, string $number, string $code, string $ip ): Collection|string
    {
        try {
            return app( CustomerClaimService::class )->claim( $customer, $number, $code, $ip );
        } catch ( ClaimVerificationFailedException ) {
            return __( 'We couldn\'t find a guest order with that order number and postcode under your email address.' );
        } catch ( ClaimRateLimitedException ) {
            return __( 'Too many attempts. Try again later.' );
        } catch ( Throwable $exception ) {
            report( $exception );

            return __( 'We couldn\'t claim your orders right now. Try again in a moment.' );
        }
    }

    /**
     * Back to the form with a failure message, keeping what was typed.
     *
     * @since 1.0.0
     *
     * @param  string  $message  What went wrong.
     *
     * @return RedirectResponse
     */
    protected function failed( string $message ): RedirectResponse
    {
        session()->flash( self::RESULT, [ 'failure' => $message ] );

        return back()->withInput();
    }
}
