<?php

/**
 * Props shared with every storefront page.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Support;

use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\LayoutPresenter;
use Illuminate\Http\Request;

/**
 * Builds the `ecommerceStorefront` shared prop (typed as `EcommerceStorefrontSharedProps`
 * in `@artisanpack-ui/ecommerce-storefront-core`).
 *
 * Besides the locale, routes, toasts and the page's SEO tags
 * ({@see StorefrontSeo::props()}; plus the locale's translations on a full
 * page load that SSR may render, {@see StorefrontSsr::mayRender()}) it
 * carries what the storefront layout draws around every page
 * ({@see LayoutPresenter}: the store, the header and footer navigation,
 * the header actions, the account and auth links, search, the cart count
 * and the currency switcher). Feature areas
 * add their keys here; satellites and hosts add theirs with the
 * `ap.ecommerceStorefrontInertia.sharedProps` filter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class SharedProps
{
    /**
     * The shared prop's key.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const KEY = 'ecommerceStorefront';

    /**
     * The filter that can change the shared props.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const FILTER = 'ap.ecommerceStorefrontInertia.sharedProps';

    /**
     * The shared props for a request.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return array<string, mixed>
     */
    public static function resolve( Request $request ): array
    {
        $locale = app()->getLocale();

        $props = [
            'locale'    => $locale,
            'direction' => Translations::direction( $locale ),
            'routes'    => [
                'storefront' => self::routeGroup( StorefrontRoutes::STOREFRONT, 'catalog' ),
                'account'    => self::routeGroup( StorefrontRoutes::ACCOUNT, 'dashboard' ),
            ],
            'toasts'    => Toasts::pull(),
            'seo'       => app( StorefrontSeo::class )->props(),
            ...LayoutPresenter::present( $request->user() ),
        ];

        // The SSR server can't read the root view's translations element.
        if ( StorefrontSsr::mayRender( $request ) ) {
            $catalogue             = Translations::catalogue( $locale );
            $props['translations'] = [] === $catalogue ? (object) [] : $catalogue;
        }

        /**
         * Filters the props shared with every storefront page under `ecommerceStorefront`.
         *
         * @since 1.0.0
         *
         * @hook ap.ecommerceStorefrontInertia.sharedProps
         *
         * @param  array<string, mixed>  $props    The shared props.
         * @param  Request               $request  The request.
         *
         * @return array<string, mixed>
         */
        return (array) applyFilters( self::FILTER, $props, $request );
    }

    /**
     * One route group's naming: its name prefix and its home URL.
     *
     * @since 1.0.0
     *
     * @param  string  $group  `storefront` or `account`.
     * @param  string  $home   The group's home route, after the prefix.
     *
     * @return array{namePrefix: string, base: string|null}
     */
    private static function routeGroup( string $group, string $home ): array
    {
        return [
            'namePrefix' => StorefrontRoutes::prefix( $group ),
            'base'       => StorefrontRoutes::has( $home, $group ) ? StorefrontRoutes::url( $home, [], true, $group ) : null,
        ];
    }
}
