<?php

/**
 * Account shell presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Registries\AccountMenuRegistry;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\AccountPages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\OrderAccess;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * The frame around every account page (the Inertia port of Livewire's
 * `<x-artisanpack-ec-account-shell>`): the page title, who is signed in,
 * the account navigation and the "Sign out" form's URL.
 *
 * The navigation lists the core account pages that are registered —
 * "Claim an order" only for a shopper who may claim
 * ({@see OrderAccess::canClaim()}) — and the entries satellites add
 * through the engine's `AccountMenuRegistry`, sorted by position. An
 * engine entry for a core page (`ecommerce.account.orders`, ...) is left
 * out, since the storefront has its own. The current page is `active`;
 * an order's page keeps "Orders" active.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class AccountShellPresenter
{
    /**
     * The core account pages: route name (after the account prefix) =>
     * icon and position.
     *
     * @since 1.0.0
     *
     * @var array<string, array{icon: string, position: int}>
     */
    public const CORE_ENTRIES = [
        'dashboard'    => [ 'icon' => 'layout-grid', 'position' => 10 ],
        'orders.index' => [ 'icon' => 'package', 'position' => 20 ],
        'addresses'    => [ 'icon' => 'map-pin', 'position' => 30 ],
        'downloads'    => [ 'icon' => 'download', 'position' => 40 ],
        'profile'      => [ 'icon' => 'user', 'position' => 50 ],
        'claim'        => [ 'icon' => 'tag', 'position' => 60 ],
    ];

    /**
     * The engine's own account entries for pages the storefront provides:
     * registry key => the route name it points at.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    public const ENGINE_CORE_ENTRIES = [
        'profile'       => 'ecommerce.account.profile',
        'orders'        => 'ecommerce.account.orders',
        'addresses'     => 'ecommerce.account.addresses',
        'downloads'     => 'ecommerce.account.downloads',
        'license-keys'  => 'ecommerce.account.license-keys',
        'notifications' => 'ecommerce.account.notifications',
    ];

    /**
     * The shell for the signed-in shopper.
     *
     * @since 1.0.0
     *
     * @param  string                $title  The page's title (its one h1).
     * @param  Authenticatable|null  $user   The signed-in shopper.
     *
     * @return array{title: string, shopper: array{name: string, email: string, initials: string}|null, entries: array<int, array{key: string, label: string, url: string, icon: string|null, active: bool}>, signOutUrl: string|null}
     */
    public static function present( string $title, ?Authenticatable $user ): array
    {
        return [
            'title'      => $title,
            'shopper'    => self::shopper( $user ),
            'entries'    => self::entries( $user ),
            'signOutUrl' => AccountPages::hostRoute( 'logout_route' ),
        ];
    }

    /**
     * The navigation entries, sorted by position.
     *
     * @since 1.0.0
     *
     * @param  Authenticatable|null  $user  The signed-in shopper.
     *
     * @return array<int, array{key: string, label: string, url: string, icon: string|null, active: bool}>
     */
    public static function entries( ?Authenticatable $user ): array
    {
        $entries = [];
        $current = (string) Route::currentRouteName();
        $url     = rtrim( request()->url(), '/' );

        foreach ( self::CORE_ENTRIES as $route => $entry ) {
            if ( ! StorefrontRoutes::has( $route, StorefrontRoutes::ACCOUNT ) || ( 'claim' === $route && ! OrderAccess::canClaim( $user ) ) ) {
                continue;
            }

            $name      = StorefrontRoutes::name( $route, StorefrontRoutes::ACCOUNT );
            $section   = str_ends_with( $name, '.index' ) ? substr( $name, 0, -strlen( 'index' ) ) : $name . '.';
            $entries[] = [
                'key'      => $route,
                'label'    => self::coreLabel( $route ),
                'url'      => route( $name ),
                'icon'     => $entry['icon'],
                'position' => $entry['position'],
                'active'   => $current === $name || str_starts_with( $current, $section ),
            ];
        }

        foreach ( self::satelliteEntries( $user ) as $entry ) {
            if ( null === $entry['url'] || '' === trim( (string) $entry['label'] ) || ( self::ENGINE_CORE_ENTRIES[ $entry['key'] ] ?? null ) === $entry['route'] ) {
                continue;
            }

            $entries[] = [
                'key'      => 'satellite-' . $entry['key'],
                'label'    => (string) $entry['label'],
                'url'      => (string) $entry['url'],
                'icon'     => isset( $entry['icon'] ) ? (string) $entry['icon'] : null,
                'position' => (int) $entry['position'],
                'active'   => $current === $entry['route'] || rtrim( (string) $entry['url'], '/' ) === $url,
            ];
        }

        $order = array_flip( array_column( $entries, 'key' ) );

        usort( $entries, static fn ( array $a, array $b ): int => [ $a['position'], $order[ $a['key'] ] ] <=> [ $b['position'], $order[ $b['key'] ] ] );

        return array_map( static fn ( array $entry ): array => array_diff_key( $entry, [ 'position' => true ] ), $entries );
    }

    /**
     * Who is signed in: name (the email when there is none), email and up
     * to two initials for the avatar.
     *
     * @since 1.0.0
     *
     * @param  Authenticatable|null  $user  The signed-in shopper.
     *
     * @return array{name: string, email: string, initials: string}|null
     */
    public static function shopper( ?Authenticatable $user ): ?array
    {
        if ( null === $user ) {
            return null;
        }

        $email = is_string( $user->email ?? null ) ? $user->email : '';
        $name  = is_string( $user->name ?? null ) ? trim( $user->name ) : '';
        $name  = '' === $name ? $email : $name;
        $words = preg_split( '/[\s@._-]+/u', $name, -1, PREG_SPLIT_NO_EMPTY ) ?: [];

        return [
            'name'     => $name,
            'email'    => $email,
            'initials' => mb_strtoupper( implode( '', array_map( static fn ( string $word ): string => mb_substr( $word, 0, 1 ), array_slice( $words, 0, 2 ) ) ) ),
        ];
    }

    /**
     * A core page's label.
     *
     * @since 1.0.0
     *
     * @param  string  $route  The route name after the account prefix.
     *
     * @return string
     */
    private static function coreLabel( string $route ): string
    {
        return match ( $route ) {
            'dashboard'    => __( 'Dashboard' ),
            'orders.index' => __( 'Orders' ),
            'addresses'    => __( 'Addresses' ),
            'downloads'    => __( 'Downloads' ),
            'profile'      => __( 'Profile' ),
            default        => __( 'Claim an order' ),
        };
    }

    /**
     * The satellites' entries the shopper may see; none when the registry
     * fails.
     *
     * @since 1.0.0
     *
     * @param  Authenticatable|null  $user  The signed-in shopper.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function satelliteEntries( ?Authenticatable $user ): array
    {
        try {
            return app( AccountMenuRegistry::class )->visibleTo( Customer::forUser( $user ) );
        } catch ( Throwable $exception ) {
            report( $exception );

            return [];
        }
    }
}
