<?php

/**
 * When a product page request counts as a view.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Support;

use Illuminate\Http\Request;

/**
 * Decides whether a product page request records a view
 * (`ap.ecommerce.product.viewed`).
 *
 * Livewire recorded a view once, when the page mounted; adding to the cart,
 * signing up for a restock, filing a review, paging reviews and choosing a
 * variant all happened on the mounted page. Under Inertia each of those is
 * a request for the page again, so these are left out:
 *
 * - partial reloads (`X-Inertia-Partial-Component`), such as the deferred
 *   related products;
 * - prefetches (`Purpose: prefetch` or `Sec-Purpose: prefetch`), which a
 *   shopper may never open;
 * - the page load that follows a write route's redirect back, which the
 *   write marks with {@see self::skipNext()};
 * - Inertia visits from the same product page that only change the query
 *   string (`?variant=`, `?reviews-page=`, `?review-rating=`).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class ProductViewGuard
{
    /**
     * The session key a write route flashes.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SESSION_KEY = 'ecommerce-storefront-inertia.skip-product-view';

    /**
     * Leaves the next product page load (the redirect back) uncounted.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function skipNext(): void
    {
        if ( app()->bound( 'session' ) ) {
            app( 'session' )->flash( self::SESSION_KEY, true );
        }
    }

    /**
     * Whether the request records a product view.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The product page request.
     *
     * @return bool
     */
    public static function shouldRecord( Request $request ): bool
    {
        if ( null !== $request->header( 'X-Inertia-Partial-Component' ) ) {
            return false;
        }

        if ( self::isPrefetch( $request ) ) {
            return false;
        }

        if ( $request->hasSession() && true === $request->session()->get( self::SESSION_KEY ) ) {
            return false;
        }

        return ! ( $request->header( 'X-Inertia' ) && self::fromSamePage( $request ) );
    }

    /**
     * Whether the request is a browser prefetch (`Purpose` or
     * `Sec-Purpose: prefetch`), which a person may never follow: such a
     * request mustn't record a view or spend a download.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return bool
     */
    public static function isPrefetch( Request $request ): bool
    {
        foreach ( [ 'Purpose', 'Sec-Purpose' ] as $header ) {
            if ( str_contains( strtolower( (string) $request->header( $header, '' ) ), 'prefetch' ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the visit came from the same page (same path, any query).
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return bool
     */
    private static function fromSamePage( Request $request ): bool
    {
        $referer = $request->headers->get( 'referer' );

        if ( ! is_string( $referer ) || '' === $referer ) {
            return false;
        }

        $from = parse_url( $referer );

        if ( ! is_array( $from ) || ( isset( $from['host'] ) && strtolower( $from['host'] ) !== strtolower( $request->getHost() ) ) ) {
            return false;
        }

        return '/' . trim( (string) ( $from['path'] ?? '' ), '/' ) === '/' . trim( $request->getPathInfo(), '/' );
    }
}
