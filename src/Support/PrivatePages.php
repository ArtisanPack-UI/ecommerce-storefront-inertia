<?php

/**
 * Private page responses.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Support;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Marks the pages that show one shopper's data (order confirmation,
 * order lookup, the guest order view) private, as Livewire's
 * `StorefrontPageController::keepPrivate()` does: not stored by any cache
 * (`Cache-Control: no-store, private`), not indexed (`X-Robots-Tag:
 * noindex, nofollow`, spec §12), and not leaking their URL — which can
 * carry a guest's signed order-view token — to other sites in the
 * `Referer` (`Referrer-Policy: same-origin`).
 *
 * ```php
 * return PrivatePages::respond( $request, Inertia::render( Pages::ORDER_LOOKUP, $props ) );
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
     * The robots directive of a private page.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const NOINDEX = 'noindex, nofollow';

    /**
     * `$response` (an Inertia response is resolved first), marked private.
     *
     * @since 1.0.0
     *
     * @param  Request                 $request   The request.
     * @param  Responsable|Response    $response  The response.
     *
     * @return Response
     */
    public static function respond( Request $request, Responsable|Response $response ): Response
    {
        return self::keep( $response instanceof Responsable ? $response->toResponse( $request ) : $response );
    }

    /**
     * Marks a response private.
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
        $response->headers->set( 'X-Robots-Tag', self::NOINDEX );
        $response->headers->set( 'Referrer-Policy', 'same-origin' );

        return $response;
    }
}
