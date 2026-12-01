<?php

/**
 * Order pages controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Support\OrderViewToken;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\OrderPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\OrderShowPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\OrderAccess;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\PrivatePages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontContext;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The order confirmation page and the guest order view: the Inertia ports
 * of Livewire's `Order\Confirmation` and of `Account\OrderShow` opened
 * with a signed order-view token.
 *
 * The signed-in owner is authorized by the engine's order policy; anyone
 * else needs the signed order-view token (E12) checkout put in the link.
 * Without either the page is a 404, so an order's existence isn't given
 * away. Both pages only read the order, and are private
 * ({@see PrivatePages}).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class OrderController extends Controller
{
    /**
     * The page a shopper lands on after placing an order (spec §7.4, S24),
     * and can come back to. Takes the signed `token` query for guests.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  string   $order    The order id.
     *
     * @return Response
     */
    public function confirmation( Request $request, string $order ): Response
    {
        $model = OrderAccess::owned( $order );
        $owner = null !== $model;
        $token = $request->query( 'token' );
        $model ??= OrderAccess::signed( $order, is_string( $token ) ? $token : '' );

        abort_if( null === $model, 404 );

        app( StorefrontContext::class )->setPage( 'confirmation' )->setOrder( $model );

        return PrivatePages::render( $request, Pages::ORDER_CONFIRMATION, [
            'order'        => OrderPresenter::details( $model ),
            'owner'        => $owner,
            'accountUrl'   => $owner ? OrderPresenter::accountOrderUrl( $model ) : null,
            'downloadsUrl' => $owner && StorefrontRoutes::has( 'downloads', StorefrontRoutes::ACCOUNT ) ? StorefrontRoutes::url( 'downloads', [], true, StorefrontRoutes::ACCOUNT ) : null,
            'registerUrl'  => $owner || null !== $request->user() ? null : self::hostRoute( 'register_route' ),
            'lookupUrl'    => ! $owner && StorefrontRoutes::has( 'lookup' ) ? StorefrontRoutes::url( 'lookup' ) : null,
            'catalogUrl'   => StorefrontRoutes::has( 'catalog' ) ? StorefrontRoutes::url( 'catalog' ) : null,
        ], 'confirmation', __( 'Thank you for your order' ) );
    }

    /**
     * An order opened with a signed order-view token (a lookup or a guest
     * confirmation email). A malformed, tampered or expired token is a
     * 404. The signed-in owner sees their order as in their account;
     * anyone else read only.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  string   $token    The signed order-view token.
     *
     * @return Response
     */
    public function view( Request $request, string $token ): Response
    {
        $verified = OrderViewToken::verify( $token );

        abort_if( null === $verified, 404 );

        $model    = OrderAccess::owned( (string) $verified->id );
        $readOnly = null === $model;
        $model ??= OrderAccess::signed( (string) $verified->id, $token );

        abort_if( ! $model instanceof Order, 404 );

        app( StorefrontContext::class )->setPage( 'order-view' )->setOrder( $model );

        return PrivatePages::render( $request, Pages::ACCOUNT_ORDER_SHOW, OrderShowPresenter::present( $model, $readOnly ), 'order-view', __( 'Order :number', [ 'number' => (string) $model->order_number ] ) );
    }

    /**
     * A host route named in `auth.{$key}`, when it exists.
     *
     * @since 1.0.0
     *
     * @param  string  $key  The `auth` config key.
     *
     * @return string|null
     */
    private static function hostRoute( string $key ): ?string
    {
        $name = config( 'artisanpack.ecommerce-storefront-inertia.auth.' . $key );

        return is_string( $name ) && '' !== $name && Route::has( $name ) ? route( $name ) : null;
    }
}
