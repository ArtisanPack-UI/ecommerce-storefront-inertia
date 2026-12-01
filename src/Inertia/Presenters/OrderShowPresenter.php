<?php

/**
 * Order detail page presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderItem;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;

/**
 * The props of the `Account/OrderShow` page (Livewire's
 * `Account\OrderShow`): one order's number, date, status, lines, totals,
 * addresses, payment method, shipments with their tracking links,
 * refunds, the notes the store shared, and downloads.
 *
 * The page serves the signed-in owner (the account order page) and, read
 * only, a guest who opened a signed order-view link (S31). Read only, it
 * offers no "Buy again" and links back to the order lookup instead of the
 * account.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class OrderShowPresenter
{
    /**
     * The page's props.
     *
     * `buyAgainUrl` is the account group's `orders.buy-again` route (a
     * POST), when it is registered and the owner has a line that can be
     * bought again.
     *
     * @since 1.0.0
     *
     * @param  Order  $order     The authorized order, with its items.
     * @param  bool   $readOnly  Whether a guest is viewing it through a signed link.
     *
     * @return array<string, mixed>
     */
    public static function present( Order $order, bool $readOnly ): array
    {
        $canBuyAgain = ! $readOnly && $order->items->contains(
            static fn ( OrderItem $item ): bool => null !== $item->product_id && true !== ( $item->product_snapshot['free_item'] ?? false ),
        );

        return [
            'order'       => OrderPresenter::details( $order ) + [
                'shipments' => OrderPresenter::shipments( $order ),
                'refunds'   => OrderPresenter::refunds( $order ),
                'notes'     => OrderPresenter::notes( $order ),
            ],
            'readOnly'     => $readOnly,
            'canBuyAgain'  => $canBuyAgain,
            'buyAgainUrl'  => $canBuyAgain ? self::accountUrl( 'orders.buy-again', [ 'order' => $order->id ] ) : null,
            'downloadsUrl' => $readOnly ? null : self::accountUrl( 'downloads' ),
            'ordersUrl'    => $readOnly ? null : self::accountUrl( 'orders.index' ),
            'lookupUrl'    => $readOnly && StorefrontRoutes::has( 'lookup' ) ? StorefrontRoutes::url( 'lookup' ) : null,
            'storeName'    => (string) config( 'app.name' ),
        ];
    }

    /**
     * An account route's URL, when the route is registered.
     *
     * @since 1.0.0
     *
     * @param  string                $name        The route name after the account prefix.
     * @param  array<string, mixed>  $parameters  The route parameters.
     *
     * @return string|null
     */
    private static function accountUrl( string $name, array $parameters = [] ): ?string
    {
        return StorefrontRoutes::has( $name, StorefrontRoutes::ACCOUNT )
            ? StorefrontRoutes::url( $name, $parameters, true, StorefrontRoutes::ACCOUNT )
            : null;
    }
}
