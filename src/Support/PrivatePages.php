<?php

/**
 * Private storefront pages.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Support;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders the shopper's own pages (cart, checkout, order confirmation,
 * order lookup and view, account): never indexed, never cached, and not
 * leaking their URL to other sites (spec §12). The Inertia port of
 * ecommerce-storefront-livewire's `StorefrontPageController::privateView()`
 * and `keepPrivate()`.
 *
 * ```php
 * return PrivatePages::render( $request, Pages::CART_INDEX, $props, 'cart' );
 *
 * return PrivatePages::keep( redirect()->to( $url ) );
 * ```
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class PrivatePages
{
    /**
     * Renders an Inertia page as private: marks the page `noindex` for
     * {@see StorefrontSeo} (its `<meta name="robots">` and the `seo` prop)
     * and sends the private headers ({@see self::keep()}).
     *
     * The page is also kept encrypted in the browser's history: Inertia
     * restores Back/Forward visits from history state without asking the
     * server, so without encryption a guest's order, addresses and email
     * would come back for the next person on a shared computer even after
     * the session or signed link has ended. Hosts clear that history on
     * logout with `Inertia::clearHistory()`.
     *
     * @since 1.0.0
     *
     * @param  Request               $request    The request.
     * @param  string                $component  The page name ({@see \ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Pages}).
     * @param  array<string, mixed>  $props      The page's props.
     * @param  string                $page       The page, for `StorefrontSeo` and its filters (`cart`, `checkout`, ...).
     * @param  string|null           $title      The page title, for the first page load's `<title>`.
     *
     * @return Response
     */
    public static function render( Request $request, string $component, array $props, string $page, ?string $title = null ): Response
    {
        app( StorefrontSeo::class )->noindex( $page, $title );
        Inertia::encryptHistory();

        return self::keep( Inertia::render( $component, $props )->toResponse( $request ) );
    }

    /**
     * Marks a response private: not stored by any cache, not indexed, and
     * not sending its URL — which can carry a guest's signed order-view
     * token — to other sites in the `Referer`.
     *
     * @since 1.0.0
     *
     * @template TResponse of Response
     *
     * @param  TResponse  $response  The response.
     *
     * @return TResponse
     */
    public static function keep( Response $response ): Response
    {
        $response->headers->set( 'Cache-Control', 'no-store, private' );
        $response->headers->set( 'X-Robots-Tag', StorefrontSeo::NOINDEX );
        $response->headers->set( 'Referrer-Policy', 'same-origin' );

        return $response;
    }
}
