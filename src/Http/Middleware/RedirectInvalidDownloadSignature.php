<?php

/**
 * Download link signature middleware.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Middleware;

use ArtisanPackUI\EcommerceStorefrontInertia\Support\PrivatePages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Routing\Middleware\ValidateSignature;
use Symfony\Component\HttpFoundation\Response;

/**
 * Checks a download link's signature like `ValidateSignature`, but sends a
 * shopper whose link expired (or was altered) back to the downloads page
 * with a toast, rather than a bare 403: the page signs a fresh link. When
 * the downloads page isn't registered, the 403 stands.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class RedirectInvalidDownloadSignature extends ValidateSignature
{
    /**
     * Handles the request.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  Closure  $next     The next handler.
     * @param  mixed    ...$args  `relative` and ignored parameters, as `ValidateSignature` takes them.
     *
     * @throws InvalidSignatureException When the downloads page isn't registered.
     *
     * @return Response
     */
    public function handle( $request, Closure $next, ...$args ): Response
    {
        try {
            return parent::handle( $request, $next, ...$args );
        } catch ( InvalidSignatureException $exception ) {
            if ( ! StorefrontRoutes::has( 'downloads', StorefrontRoutes::ACCOUNT ) ) {
                throw $exception;
            }

            Toasts::warning( __( 'This download link has expired' ), __( 'Try again from your downloads.' ) );

            return PrivatePages::keep( redirect()->to( StorefrontRoutes::url( 'downloads', [], true, StorefrontRoutes::ACCOUNT ) ) );
        }
    }
}
