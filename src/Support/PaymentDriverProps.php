<?php

/**
 * Props for the core payment drivers.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Support;

/**
 * Turns a gateway's client config into the props of the two drivers the
 * storefront ships ({@see \ArtisanPackUI\EcommerceStorefrontInertia\Registries\PaymentDriverRegistry}):
 *
 * - `redirect` ({@see self::redirect()}): `redirectUrl`, the provider page
 *   to send the shopper to (http or https only; null when missing or
 *   unsafe, and the component says the method isn't available).
 * - `stripe-payment-element` ({@see self::stripe()}): what Stripe.js needs
 *   to mount the Payment Element — the publishable key, the PaymentIntent's
 *   client secret, the locale and appearance — and the URL Stripe returns
 *   to after a redirecting payment method. The component loads Stripe.js
 *   through `@stripe/stripe-js`; no card data passes through the server.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class PaymentDriverProps
{
    /**
     * Props for the `redirect` driver.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $config  The gateway's client config.
     *
     * @return array{redirectUrl: string|null}
     */
    public static function redirect( array $config ): array
    {
        $url = $config['redirect_url'] ?? null;

        if ( ! is_string( $url ) || false === filter_var( $url, FILTER_VALIDATE_URL ) || ! in_array( strtolower( (string) parse_url( $url, PHP_URL_SCHEME ) ), [ 'https', 'http' ], true ) ) {
            $url = null;
        }

        return [ 'redirectUrl' => $url ];
    }

    /**
     * Props for the `stripe-payment-element` driver.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $config  The gateway's client config.
     *
     * @return array{available: bool, publishableKey: string, clientSecret: string, locale: string, appearance: array<string, mixed>, returnUrl: string|null}
     */
    public static function stripe( array $config ): array
    {
        $publishableKey = is_string( $config['publishable_key'] ?? null ) ? trim( $config['publishable_key'] ) : '';
        $clientSecret   = is_string( $config['client_secret'] ?? null ) ? trim( $config['client_secret'] ) : '';
        $options        = is_array( $config['options'] ?? null ) ? $config['options'] : [];

        return [
            'available'      => '' !== $publishableKey && '' !== $clientSecret,
            'publishableKey' => $publishableKey,
            'clientSecret'   => $clientSecret,
            'locale'         => is_string( $options['locale'] ?? null ) && '' !== $options['locale'] ? $options['locale'] : 'auto',
            'appearance'     => is_array( $options['appearance'] ?? null ) ? $options['appearance'] : [],
            'returnUrl'      => match ( true ) {
                StorefrontRoutes::has( 'checkout.return' ) => StorefrontRoutes::url( 'checkout.return' ),
                StorefrontRoutes::has( 'checkout' )        => StorefrontRoutes::url( 'checkout', [ 'step' => 'payment' ] ),
                default                                    => null,
            },
        ];
    }
}
