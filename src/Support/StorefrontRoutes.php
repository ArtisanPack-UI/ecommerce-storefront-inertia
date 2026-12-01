<?php

/**
 * Storefront and account route naming.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Support;

use ArtisanPackUI\EcommerceStorefrontInertia\Http\Middleware\HandleStorefrontInertiaRequests;
use Illuminate\Support\Facades\Route;

/**
 * Builds the storefront's route names and paths from the config.
 *
 * Two route groups: `storefront` (catalog, product, cart, checkout, orders)
 * and `account` (the customer account pages). Each takes its names from
 * `{group}.route_name_prefix` and its paths from `{group}.route_prefix`.
 * The name prefixes default to `artisanpack.ecommerce.storefront.` and
 * `artisanpack.ecommerce.account.`, the names ecommerce-storefront-livewire
 * uses. Package code names its routes through this class so an app running
 * both storefronts side by side can give this one other prefixes.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class StorefrontRoutes
{
    /**
     * The storefront route group.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const STOREFRONT = 'storefront';

    /**
     * The customer account route group.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ACCOUNT = 'account';

    /**
     * Each group's default route-name prefix, shared with
     * ecommerce-storefront-livewire.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    public const DEFAULT_NAME_PREFIXES = [
        self::STOREFRONT => 'artisanpack.ecommerce.storefront.',
        self::ACCOUNT    => 'artisanpack.ecommerce.account.',
    ];

    /**
     * Each group's default path prefix.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    public const DEFAULT_PATH_PREFIXES = [
        self::STOREFRONT => 'shop',
        self::ACCOUNT    => 'account',
    ];

    /**
     * A group's configured route-name prefix, always ending in a dot.
     *
     * @since 1.0.0
     *
     * @param  string  $group  `storefront` or `account`.
     *
     * @return string The prefix, for example `artisanpack.ecommerce.storefront.`.
     */
    public static function prefix( string $group = self::STOREFRONT ): string
    {
        $default = self::DEFAULT_NAME_PREFIXES[ $group ] ?? self::DEFAULT_NAME_PREFIXES[ self::STOREFRONT ];
        $prefix  = config( 'artisanpack.ecommerce-storefront-inertia.' . $group . '.route_name_prefix', $default );
        $prefix  = is_string( $prefix ) ? trim( $prefix ) : '';

        if ( '' === $prefix ) {
            return $default;
        }

        return rtrim( $prefix, '.' ) . '.';
    }

    /**
     * The full name of a route.
     *
     * @since 1.0.0
     *
     * @param  string  $name   The name after the prefix, for example `product`.
     * @param  string  $group  `storefront` or `account`.
     *
     * @return string The full route name.
     */
    public static function name( string $name, string $group = self::STOREFRONT ): string
    {
        return self::prefix( $group ) . $name;
    }

    /**
     * Whether a route is registered.
     *
     * @since 1.0.0
     *
     * @param  string  $name   The name after the prefix.
     * @param  string  $group  `storefront` or `account`.
     *
     * @return bool
     */
    public static function has( string $name, string $group = self::STOREFRONT ): bool
    {
        return Route::has( self::name( $name, $group ) );
    }

    /**
     * The URL of a route.
     *
     * @since 1.0.0
     *
     * @param  string                $name        The name after the prefix.
     * @param  array<string, mixed>  $parameters  The route parameters.
     * @param  bool                  $absolute    Whether to return an absolute URL.
     * @param  string                $group       `storefront` or `account`.
     *
     * @return string The URL.
     */
    public static function url( string $name, array $parameters = [], bool $absolute = true, string $group = self::STOREFRONT ): string
    {
        return route( self::name( $name, $group ), $parameters, $absolute );
    }

    /**
     * The URI prefix a group's paths sit under.
     *
     * @since 1.0.0
     *
     * @param  string  $group  `storefront` or `account`.
     *
     * @return string The prefix without surrounding slashes, for example `shop`.
     */
    public static function pathPrefix( string $group = self::STOREFRONT ): string
    {
        $default = self::DEFAULT_PATH_PREFIXES[ $group ] ?? self::DEFAULT_PATH_PREFIXES[ self::STOREFRONT ];

        return trim( (string) config( 'artisanpack.ecommerce-storefront-inertia.' . $group . '.route_prefix', $default ), '/' );
    }

    /**
     * The middleware a group's routes run, from `{group}.middleware`.
     *
     * The storefront's Inertia middleware is added last, so it runs after
     * any Inertia middleware the host has in its `web` group.
     *
     * @since 1.0.0
     *
     * @param  string  $group  `storefront` or `account`.
     *
     * @return array<int, mixed>
     */
    public static function middleware( string $group = self::STOREFRONT ): array
    {
        $default = self::ACCOUNT === $group ? [ 'web', 'auth' ] : [ 'web' ];

        return [
            ...array_values( (array) config( 'artisanpack.ecommerce-storefront-inertia.' . $group . '.middleware', $default ) ),
            HandleStorefrontInertiaRequests::class,
        ];
    }
}
