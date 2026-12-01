<?php

/**
 * Storefront rate limits.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Support;

use ArtisanPackUI\Ecommerce\Exceptions\RateLimitExceededException;
use ArtisanPackUI\Ecommerce\RateLimiting\EcommerceRateLimiter;
use ArtisanPackUI\Ecommerce\RateLimiting\RateLimitSubject;

/**
 * Runs storefront actions through the engine's rate-limit policies (spec
 * §5.2), as ecommerce-storefront-livewire's `RateLimitsStorefront` does.
 *
 * Actions count against the shopper's cart (or the signed-in customer, or
 * the IP when there is neither) in the same buckets the REST API and the
 * Livewire storefront use, so switching surfaces doesn't reset them:
 *
 * ```php
 * $cart = StorefrontRateLimits::attempt(
 *     'ecommerce.cart.mutate',
 *     fn () => $carts->changeCurrency( $cart, $code ),
 *     retryAfter: $retryAfter,
 * );
 *
 * if ( null !== $retryAfter ) {
 *     return back();
 * }
 * ```
 *
 * Over the limit, the action doesn't run, `$retryAfter` holds the seconds
 * to wait, and a "Slow down" toast is queued for the next page.
 *
 * Policies: `ecommerce.cart.mutate`, `ecommerce.coupon.attempt`,
 * `ecommerce.review.submit`, `ecommerce.lookup.attempt`,
 * `ecommerce.claim.attempt`, `ecommerce.checkout.finalize`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class StorefrontRateLimits
{
    /**
     * Runs `$callback` within `$policy`, or queues a toast telling the
     * shopper to wait.
     *
     * @since 1.0.0
     *
     * @template TResult
     *
     * @param  string                 $policy      The engine policy name.
     * @param  callable(): TResult    $callback    The action.
     * @param  RateLimitSubject|null  $subject     Who it counts against; defaults to the shopper's cart.
     * @param  int|null               $retryAfter  Set to the seconds to wait when throttled, else null.
     *
     * @return TResult|null Null when throttled; check `$retryAfter` when the action may return null.
     */
    public static function attempt( string $policy, callable $callback, ?RateLimitSubject $subject = null, ?int &$retryAfter = null ): mixed
    {
        $retryAfter = null;

        try {
            return app( EcommerceRateLimiter::class )->attempt(
                $policy,
                $subject ?? app( StorefrontCart::class )->subject(),
                $callback,
            );
        } catch ( RateLimitExceededException $exception ) {
            $retryAfter = max( 1, $exception->retryAfter );

            Toasts::warning(
                __( 'Slow down' ),
                trans_choice(
                    'Too many attempts. Try again in :seconds second.|Too many attempts. Try again in :seconds seconds.',
                    $retryAfter,
                    [ 'seconds' => $retryAfter ],
                ),
            );

            return null;
        }
    }
}
