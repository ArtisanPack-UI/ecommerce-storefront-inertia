<?php

/**
 * Server-side rendering of the storefront pages.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Inertia\Ssr\BundleDetector;

/**
 * Whether storefront pages are rendered on the server by Inertia's SSR
 * server.
 *
 * Inertia's own `inertia.ssr.enabled` turns SSR on for the whole app; the
 * storefront follows it unless `inertia.ssr` in the storefront config is
 * false, which keeps the storefront's pages client-rendered while the
 * host's own pages keep SSR ({@see \ArtisanPackUI\EcommerceStorefrontInertia\Http\Middleware\HandleStorefrontInertiaRequests::handle()}).
 *
 * The storefront works either way: without SSR the root view still prints
 * the page's title, meta tags and JSON-LD ({@see StorefrontSeo}).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class StorefrontSsr
{
    /**
     * Whether the storefront config turns SSR off for storefront pages
     * (`inertia.ssr` set to false).
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public static function optedOut(): bool
    {
        return false === (bool) config( 'artisanpack.ecommerce-storefront-inertia.inertia.ssr', true );
    }

    /**
     * Whether storefront pages may be rendered on the server: Inertia's
     * `inertia.ssr.enabled` is on and the storefront hasn't opted out.
     *
     * Rendering still falls back to the client when the SSR server is down
     * or its bundle is missing.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public static function enabled(): bool
    {
        return ! self::optedOut() && (bool) config( 'inertia.ssr.enabled', true );
    }

    /**
     * Whether a response to `$request` may be rendered on the server: a
     * full page load (not an Inertia visit) while SSR is
     * {@see self::enabled()} and there is something to render with (the
     * SSR bundle is built, or Vite runs hot), as Inertia's gateway checks.
     * Such a page carries the locale's translations in its props, since
     * the SSR server can't read the root view's translations element.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return bool
     */
    public static function mayRender( Request $request ): bool
    {
        return self::enabled() && ! $request->hasHeader( 'X-Inertia' ) && self::hasRenderer();
    }

    /**
     * Whether Inertia has an SSR bundle to render with: Vite runs hot, the
     * bundle exists, or `inertia.ssr.ensure_bundle_exists` is off.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    private static function hasRenderer(): bool
    {
        if ( ! (bool) config( 'inertia.ssr.ensure_bundle_exists', true ) || Vite::isRunningHot() ) {
            return true;
        }

        return class_exists( BundleDetector::class ) && null !== ( new BundleDetector() )->detect();
    }
}
