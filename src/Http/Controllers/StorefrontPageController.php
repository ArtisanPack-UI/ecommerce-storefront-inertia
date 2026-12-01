<?php

/**
 * Storefront screen controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers;

use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Pages;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Renders the storefront's Inertia pages.
 *
 * Every storefront route is a controller action, so the routes survive
 * `route:cache`. Each action renders a stack-neutral page name from
 * {@see Pages} with props typed in `@artisanpack-ui/ecommerce-storefront-core`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class StorefrontPageController extends Controller
{
    /**
     * The catalog (all products).
     *
     * @since 1.0.0
     *
     * @return Response
     */
    public function catalog(): Response
    {
        return Inertia::render( Pages::CATALOG_INDEX );
    }
}
