<?php

/**
 * Account dashboard controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\Account;

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\CustomerAddress;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Services\CustomerOrderHistory;
use ArtisanPackUI\Ecommerce\Services\CustomerService;
use ArtisanPackUI\Ecommerce\Services\DigitalDownloadService;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\AddressPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\OrderPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\AccountPages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\OrderAccess;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * The account dashboard (Livewire's `Account\Dashboard`): a greeting, the
 * three latest orders, the default addresses, how many downloads are
 * still usable, a prompt to claim guest orders placed with the account's
 * email, and links to the host's profile and password screens.
 *
 * The greeting is the page title (the shell's h1). A signed-in user the store has no customer record for sees an empty
 * dashboard; when the engine fails, the page still renders with
 * `failed`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class DashboardController extends Controller
{
    /**
     * How many recent orders the dashboard lists.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const RECENT_ORDERS = 3;

    /**
     * The dashboard.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function show( Request $request ): Response
    {
        $user     = $request->user();
        $customer = AccountPages::customer( $user );
        $failed   = false;
        $orders   = [];
        $shipping = null;
        $billing  = null;
        $count    = 0;

        if ( null !== $customer ) {
            try {
                $orders = app( CustomerOrderHistory::class )->query( $customer )->limit( self::RECENT_ORDERS )->get()
                    ->map( static fn ( Order $order ): array => OrderPresenter::row( $order ) )
                    ->all();

                $addresses = $customer->addresses()->where( static fn ( $query ) => $query->where( 'is_default_shipping', true )->orWhere( 'is_default_billing', true ) )->get();
                $shipping  = $addresses->firstWhere( 'is_default_shipping', true );
                $billing   = $addresses->firstWhere( 'is_default_billing', true );
                $count     = app( DigitalDownloadService::class )->forCustomer( $customer )
                    ->where( static fn ( $query ) => $query->whereNull( 'expires_at' )->orWhere( 'expires_at', '>', now() ) )
                    ->where( static fn ( $query ) => $query->whereNull( 'downloads_remaining' )->orWhere( 'downloads_remaining', '>', 0 ) )
                    ->count();
            } catch ( Throwable $exception ) {
                report( $exception );

                $failed = true;
            }
        }

        $name     = self::greetingName( $user, $customer );
        $greeting = null === $name ? __( 'Welcome back.' ) : __( 'Welcome back, :name.', [ 'name' => $name ] );

        return AccountPages::render( $request, Pages::ACCOUNT_DASHBOARD, [
            'name'            => $name,
            'orders'          => $orders,
            'shippingAddress' => $shipping instanceof CustomerAddress ? AddressPresenter::present( $shipping->toArray() ) : null,
            'billingAddress'  => $billing instanceof CustomerAddress ? AddressPresenter::present( $billing->toArray() ) : null,
            'billingSame'     => $shipping instanceof CustomerAddress && $billing instanceof CustomerAddress && $shipping->is( $billing ),
            'downloads'       => $count,
            'failed'          => $failed,
            'claimable'       => self::claimableOrders( $user, $customer ),
            'claimUrl'        => AccountPages::url( 'claim' ),
            'ordersUrl'       => AccountPages::url( 'orders.index' ),
            'addressesUrl'    => AccountPages::url( 'addresses' ),
            'downloadsUrl'    => AccountPages::url( 'downloads' ),
            'catalogUrl'      => AccountPages::catalogUrl(),
            'profileUrl'      => AccountPages::hostRoute( 'profile_route' ),
            'passwordUrl'     => AccountPages::hostRoute( 'password_route' ),
        ], $greeting );
    }

    /**
     * The name to greet: the customer's first name, else the user's name.
     *
     * @since 1.0.0
     *
     * @param  Authenticatable|null  $user      The signed-in user.
     * @param  Customer|null         $customer  Their customer record.
     *
     * @return string|null
     */
    protected static function greetingName( ?Authenticatable $user, ?Customer $customer ): ?string
    {
        foreach ( [ $customer?->first_name, is_string( $user->name ?? null ) ? $user->name : null ] as $name ) {
            if ( is_string( $name ) && '' !== trim( $name ) ) {
                return trim( $name );
            }
        }

        return null;
    }

    /**
     * How many unclaimed guest orders were placed with the account's
     * email; 0 when the account may not claim.
     *
     * @since 1.0.0
     *
     * @param  Authenticatable|null  $user      The signed-in user.
     * @param  Customer|null         $customer  Their customer record.
     *
     * @return int
     */
    protected static function claimableOrders( ?Authenticatable $user, ?Customer $customer ): int
    {
        $email = OrderAccess::claimEmail( $user, $customer );

        if ( null === $email ) {
            return 0;
        }

        try {
            return Order::query()
                ->whereNull( 'customer_id' )
                ->where( 'is_claimed', false )
                ->where( 'email', $email )
                ->where( 'email', '!=', CustomerService::ANONYMIZED_EMAIL )
                ->count();
        } catch ( Throwable $exception ) {
            report( $exception );

            return 0;
        }
    }
}
