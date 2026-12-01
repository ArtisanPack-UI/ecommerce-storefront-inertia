<?php

/**
 * Storefront layout presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters;

use ArtisanPackUI\EcommerceStorefrontInertia\Support\CartAdditions;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontNavigation;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * What ecommerce-storefront-livewire's standalone layout (#129) draws
 * around every page, as the layout keys of the `ecommerceStorefront` shared
 * prop (typed as `StorefrontLayout` in `-core`):
 *
 * - `store`: the store's name, its two-letter mark, its home (the catalog)
 *   and `storefront.tagline`.
 * - `navigation`: the header's store navigation and `footer`: the footer's
 *   link columns ({@see StorefrontNavigation}, filterable).
 * - `headerActions`: the header's action slots, from the
 *   `ap.ecommerceStorefrontInertia.header.actions` filter (`currency`,
 *   `account` and `cart` by default; a satellite adds its own, such as a
 *   wishlist). Each is a key the React or Vue header renders from its
 *   `headerActions` client registry; the Livewire filter's view names and
 *   Htmlables have no meaning here and are dropped.
 * - `account`: the header's account link ("Account" for a signed-in
 *   shopper, else "Sign in"), and `auth`: the host's sign-in, registration,
 *   sign-out, profile and password URLs from `auth.*` (null when a route
 *   isn't registered).
 * - `search`: the search page URL and whether the "/" shortcut is on.
 * - `cart`: the cart page URL, the item count for the header button, and
 *   whether the drawer opens now (its lines are the separate
 *   `ecommerceStorefrontCart` prop, {@see CartDrawerPresenter}).
 * - `cartMerge`: the cart merge prompt while a signed-in shopper's carts
 *   wait to be combined, else null ({@see CartMergePresenter}).
 * - `currency`: the currency switcher ({@see CurrencySwitcherPresenter}).
 *
 * A page that wants the checkout's slim secure header passes
 * `chrome: 'checkout'` in its own props; that is per page, not shared.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class LayoutPresenter
{
    /**
     * The filter that changes the header actions.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const HEADER_ACTIONS_FILTER = 'ap.ecommerceStorefrontInertia.header.actions';

    /**
     * The header actions before the filter.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    public const HEADER_ACTIONS = [
        'currency' => 'currency',
        'account'  => 'account',
        'cart'     => 'cart',
    ];

    /**
     * The layout's props.
     *
     * @since 1.0.0
     *
     * @param  Authenticatable|null  $user  The signed-in shopper.
     *
     * @return array<string, mixed>
     */
    public static function present( ?Authenticatable $user ): array
    {
        $name    = (string) config( 'app.name' );
        $tagline = config( 'artisanpack.ecommerce-storefront-inertia.storefront.tagline' );
        $footer  = [];

        foreach ( StorefrontNavigation::footer() as $key => $column ) {
            $footer[] = [ 'key' => $key ] + $column;
        }

        return [
            'store'         => [
                'name'    => $name,
                'mark'    => StorefrontNavigation::mark( $name ),
                'url'     => StorefrontRoutes::has( 'catalog' ) ? StorefrontRoutes::url( 'catalog' ) : url( '/' ),
                'tagline' => is_string( $tagline ) && '' !== trim( $tagline ) ? $tagline : null,
            ],
            'navigation'    => StorefrontNavigation::header(),
            'footer'        => $footer,
            'headerActions' => self::headerActions(),
            'account'       => self::account( $user ),
            'auth'          => self::auth(),
            'search'        => [
                'url'      => StorefrontRoutes::has( 'search' ) ? StorefrontRoutes::url( 'search' ) : null,
                'shortcut' => (bool) config( 'artisanpack.ecommerce-storefront-inertia.search.keyboard_shortcut', true ),
            ],
            'cart'          => [
                'url'   => StorefrontRoutes::has( 'cart' ) ? StorefrontRoutes::url( 'cart' ) : null,
                'count' => self::cartCount(),
                // True right after an add when `cart.after_add` is `drawer` (#5).
                'open'  => CartAdditions::pull()['openCart'],
            ],
            'cartMerge'     => CartMergePresenter::present( $user ),
            'currency'      => CurrencySwitcherPresenter::present(),
        ];
    }

    /**
     * The header actions, in order: `[ key, component ]` pairs whose
     * component is a non-empty client registry key.
     *
     * @since 1.0.0
     *
     * @return array<int, array{key: string, component: string}>
     */
    public static function headerActions(): array
    {
        /**
         * Filters the header's actions: key => client component key, in
         * order. The React and Vue headers render each from their
         * `headerActions` registry.
         *
         * @since 1.0.0
         *
         * @hook ap.ecommerceStorefrontInertia.header.actions
         *
         * @param  array<string, string>  $actions  The actions.
         *
         * @return array<string, string>
         */
        $actions = applyFilters( self::HEADER_ACTIONS_FILTER, self::HEADER_ACTIONS );
        $clean   = [];

        foreach ( is_array( $actions ) ? $actions : [] as $key => $component ) {
            if ( is_string( $key ) && is_string( $component ) && 1 === preg_match( '/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $component ) ) {
                $clean[] = [ 'key' => $key, 'component' => $component ];
            }
        }

        return $clean;
    }

    /**
     * The header's account link: the account dashboard for a signed-in
     * shopper, else the host's sign-in route; null when that route isn't
     * registered.
     *
     * @since 1.0.0
     *
     * @param  Authenticatable|null  $user  The signed-in shopper.
     *
     * @return array{url: string, label: string, signedIn: bool}|null
     */
    public static function account( ?Authenticatable $user ): ?array
    {
        if ( null !== $user ) {
            return StorefrontRoutes::has( 'dashboard', StorefrontRoutes::ACCOUNT )
                ? [ 'url' => StorefrontRoutes::url( 'dashboard', [], true, StorefrontRoutes::ACCOUNT ), 'label' => __( 'Account' ), 'signedIn' => true ]
                : null;
        }

        $login = self::authUrl( 'login_route', 'login' );

        return null === $login ? null : [ 'url' => $login, 'label' => __( 'Sign in' ), 'signedIn' => false ];
    }

    /**
     * The host's auth routes from `auth.*`, null when one isn't registered.
     *
     * @since 1.0.0
     *
     * @return array{login: string|null, register: string|null, logout: string|null, profile: string|null, password: string|null}
     */
    public static function auth(): array
    {
        return [
            'login'    => self::authUrl( 'login_route', 'login' ),
            'register' => self::authUrl( 'register_route', 'register' ),
            'logout'   => self::authUrl( 'logout_route', 'logout' ),
            'profile'  => self::authUrl( 'profile_route', 'settings.profile' ),
            'password' => self::authUrl( 'password_route', 'settings.password' ),
        ];
    }

    /**
     * The URL of one `auth.*` route, or null.
     *
     * @since 1.0.0
     *
     * @param  string  $key      The config key under `auth`.
     * @param  string  $default  The default route name.
     *
     * @return string|null
     */
    private static function authUrl( string $key, string $default ): ?string
    {
        $name = config( 'artisanpack.ecommerce-storefront-inertia.auth.' . $key, $default );

        return is_string( $name ) && '' !== $name && Route::has( $name ) ? route( $name ) : null;
    }

    /**
     * How many units the shopper's cart holds; 0 when it can't be read.
     *
     * @since 1.0.0
     *
     * @return int
     */
    private static function cartCount(): int
    {
        try {
            return app( StorefrontCart::class )->count();
        } catch ( Throwable $exception ) {
            report( $exception );

            return 0;
        }
    }
}
