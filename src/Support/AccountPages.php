<?php

/**
 * Account page helpers.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Support;

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\RateLimiting\RateLimitSubject;
use ArtisanPackUI\Ecommerce\Services\CustomerService;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\AccountShellPresenter;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * What every customer account page shares.
 *
 * {@see self::render()} renders a private page (never indexed or cached)
 * with the account shell as its `shell` prop
 * ({@see AccountShellPresenter}). The other helpers look up the signed-in
 * shopper's customer record — never creating one under an email the user
 * hasn't verified, since it may belong to someone else — and who the
 * account's writes are rate limited against.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class AccountPages
{
    /**
     * The storefront-context page every account page reports.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PAGE = 'account';

    /**
     * Renders an account page with its shell.
     *
     * @since 1.0.0
     *
     * @param  Request               $request    The request.
     * @param  string                $component  The page name ({@see \ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Pages}).
     * @param  array<string, mixed>  $props      The page's own props.
     * @param  string                $title      The page title (its one h1).
     *
     * @return Response
     */
    public static function render( Request $request, string $component, array $props, string $title ): Response
    {
        return PrivatePages::render(
            $request,
            $component,
            $props + [ 'shell' => AccountShellPresenter::present( $title, $request->user() ) ],
            self::PAGE,
            $title,
        );
    }

    /**
     * The signed-in shopper's customer record.
     *
     * With `$create`, one is created when the user has none — unless the
     * user's model verifies email and this user hasn't, since the email
     * may be someone else's (the engine never moves a record to a new
     * email). An engine failure is reported and counts as no record.
     *
     * @since 1.0.0
     *
     * @param  Authenticatable|null  $user    The signed-in user.
     * @param  bool                  $create  Create the record when there is none.
     *
     * @return Customer|null
     */
    public static function customer( ?Authenticatable $user, bool $create = false ): ?Customer
    {
        if ( null === $user ) {
            return null;
        }

        if ( $user instanceof MustVerifyEmail && ! $user->hasVerifiedEmail() ) {
            $create = false;
        }

        try {
            return $create ? app( CustomerService::class )->customerForUser( $user, true ) : Customer::forUser( $user );
        } catch ( Throwable $exception ) {
            report( $exception );

            return null;
        }
    }

    /**
     * Who an account write counts against: the signed-in shopper (and
     * their IP), else the IP.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return RateLimitSubject
     */
    public static function subject( Request $request ): RateLimitSubject
    {
        $ip   = $request->ip() ?? '127.0.0.1';
        $user = $request->user();

        return null === $user ? RateLimitSubject::ip( $ip ) : RateLimitSubject::customer( $user, $ip );
    }

    /**
     * The URL of a host route named in the `auth` config (`profile_route`,
     * `logout_route`, ...); null when it isn't set or registered.
     *
     * @since 1.0.0
     *
     * @param  string  $key  The `auth` config key.
     *
     * @return string|null
     */
    public static function hostRoute( string $key ): ?string
    {
        $name = config( 'artisanpack.ecommerce-storefront-inertia.auth.' . $key );

        return is_string( $name ) && '' !== $name && Route::has( $name ) ? route( $name ) : null;
    }

    /**
     * The URL of an account route; null when it isn't registered.
     *
     * @since 1.0.0
     *
     * @param  string                $name        The route name after the account prefix.
     * @param  array<string, mixed>  $parameters  The route parameters.
     *
     * @return string|null
     */
    public static function url( string $name, array $parameters = [] ): ?string
    {
        return StorefrontRoutes::has( $name, StorefrontRoutes::ACCOUNT ) ? StorefrontRoutes::url( $name, $parameters, true, StorefrontRoutes::ACCOUNT ) : null;
    }

    /**
     * The catalog's URL; null when it isn't registered.
     *
     * @since 1.0.0
     *
     * @return string|null
     */
    public static function catalogUrl(): ?string
    {
        return StorefrontRoutes::has( 'catalog' ) ? StorefrontRoutes::url( 'catalog' ) : null;
    }
}
