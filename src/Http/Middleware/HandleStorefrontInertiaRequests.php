<?php

/**
 * Inertia request handling for the storefront routes.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Middleware;

use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\StorefrontTemplates;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\CartDrawerPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\SharedProps;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontSsr;
use Closure;
use Illuminate\Http\Request;
use Inertia\Middleware;

/**
 * Renders storefront pages into the storefront's root view and shares the props every
 * storefront page reads, under the `ecommerceStorefront` key, and the cart drawer's
 * contents under `ecommerceStorefrontCart` (optional: see CartDrawerPresenter).
 *
 * Registered as `ecommerce-storefront.inertia` and added last to the storefront route
 * group, so it runs after any Inertia middleware the host has in its `web`
 * group: the storefront's root view wins, and the host's own shared props are
 * kept.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class HandleStorefrontInertiaRequests extends Middleware
{
    /**
     * The middleware alias.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ALIAS = 'ecommerce-storefront.inertia';

    /**
     * Handles the request. With `inertia.ssr` off in the storefront config,
     * Inertia's `inertia.ssr.enabled` is switched off while the storefront
     * page renders and put back afterwards, so the host's own pages keep
     * SSR (and a long-running worker doesn't carry the change over).
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  Closure  $next     The next middleware.
     *
     * @return mixed
     */
    public function handle( Request $request, Closure $next )
    {
        if ( ! StorefrontSsr::optedOut() ) {
            return parent::handle( $request, $next );
        }

        $previous = config( 'inertia.ssr.enabled' );

        config( [ 'inertia.ssr.enabled' => false ] );

        try {
            return parent::handle( $request, $next );
        } finally {
            config( [ 'inertia.ssr.enabled' => $previous ] );
        }
    }

    /**
     * The root view storefront pages render into (`inertia.root_view`).
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return string The view name.
     */
    public function rootView( Request $request ): string
    {
        $view = config( 'artisanpack.ecommerce-storefront-inertia.inertia.root_view' );

        return is_string( $view ) && '' !== $view ? $view : 'ecommerce-storefront-inertia::app';
    }

    /**
     * The props shared with every storefront page: the layout's, the
     * cart drawer's (loaded only on request, or when it opens), and the
     * visual-editor template the page renders through, if any
     * (`ecommerceStorefrontTemplate`, null otherwise; see
     * Blocks\StorefrontTemplates::prop()).
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return array<string, mixed>
     */
    public function share( Request $request ): array
    {
        return [
            ...parent::share( $request ),
            SharedProps::KEY          => static fn (): array => SharedProps::resolve( $request ),
            CartDrawerPresenter::PROP => CartDrawerPresenter::prop(),
            StorefrontTemplates::PROP => static fn (): ?array => StorefrontTemplates::prop(),
        ];
    }
}
