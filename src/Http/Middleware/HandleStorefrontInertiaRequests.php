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

use ArtisanPackUI\EcommerceStorefrontInertia\Support\SharedProps;
use Illuminate\Http\Request;
use Inertia\Middleware;

/**
 * Renders storefront pages into the storefront's root view and shares the props every
 * storefront page reads, under the `ecommerceStorefront` key.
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
     * The props shared with every storefront page.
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
            SharedProps::KEY => static fn (): array => SharedProps::resolve( $request ),
        ];
    }
}
