<?php

/**
 * Safe link URLs.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Support;

/**
 * Keeps a link URL only when its scheme is safe to put in an `href`.
 *
 * The same check as the design system's `SafeUrl::href()` (which the
 * Livewire storefront uses): a relative URL, or `http`, `https`, `mailto`,
 * `tel` or `sms`. `javascript:`, `data:` and every other scheme are
 * refused, including ones hidden behind control characters or spaces.
 * The React and Vue pages print these URLs as they are, so the check
 * happens on the server.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class SafeUrl
{
    /**
     * Schemes a link may use.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const LINK_SCHEMES = [ 'http', 'https', 'mailto', 'tel', 'sms' ];

    /**
     * The URL when it is safe for an `href`, else null.
     *
     * @since 1.0.0
     *
     * @param  string|null  $url  The URL.
     *
     * @return string|null
     */
    public static function href( ?string $url ): ?string
    {
        if ( null === $url ) {
            return null;
        }

        $normalized = strtolower( (string) preg_replace( '/[\x00-\x20\x7f]+/', '', $url ) );

        if ( '' === $normalized ) {
            return null;
        }

        if ( 1 !== preg_match( '/^([a-z][a-z0-9+.\-]*):/', $normalized, $match ) ) {
            return $url;
        }

        return in_array( $match[1], self::LINK_SCHEMES, true ) ? $url : null;
    }
}
