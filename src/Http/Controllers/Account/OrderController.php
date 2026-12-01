<?php

/**
 * Account orders controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\Account;

use ArtisanPackUI\Ecommerce\Exceptions\CartOperationException;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Services\CustomerOrderHistory;
use ArtisanPackUI\Ecommerce\Services\StorefrontCartService;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\Catalog\CatalogListing;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\OrderPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\OrderShowPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\AccountPages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CartAdditions;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\OrderAccess;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ProductViewGuard;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontContext;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRateLimits;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * The shopper's order history (Livewire's `Account\Orders`), one order
 * (`Account\OrderShow`) and its "Buy again".
 *
 * The history filters by the engine's status groups (`?status=open`,
 * `completed`, `cancelled`; anything else shows every order) and pages
 * by ten. An order that isn't the shopper's — another customer's, a
 * guest's, or none — is a 404.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class OrderController extends Controller
{
    /**
     * Orders per page.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const PER_PAGE = 10;

    /**
     * The order history.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function index( Request $request ): Response
    {
        $status   = $request->query( 'status' );
        $status   = is_string( $status ) && array_key_exists( $status, CustomerOrderHistory::GROUPS ) ? $status : '';
        $customer = AccountPages::customer( $request->user() );
        $orders   = [];
        $paging   = null;
        $failed   = false;

        if ( null !== $customer ) {
            try {
                $page      = $request->query( 'page' );
                $paginator = app( CustomerOrderHistory::class )
                    ->query( $customer, '' === $status ? null : $status )
                    ->paginate( self::PER_PAGE, [ '*' ], 'page', is_numeric( $page ) ? max( 1, (int) $page ) : 1 )
                    ->withQueryString();

                $orders = array_map( static fn ( Order $order ): array => OrderPresenter::row( $order ), $paginator->items() );
                $paging = CatalogListing::pagination( $paginator );
            } catch ( Throwable $exception ) {
                report( $exception );

                $failed = true;
            }
        }

        return AccountPages::render( $request, Pages::ACCOUNT_ORDERS, [
            'orders'     => $orders,
            'pagination' => $paging,
            'status'     => $status,
            'filters'    => [
                [ 'value' => '', 'label' => __( 'All orders' ) ],
                [ 'value' => 'open', 'label' => __( 'Open' ) ],
                [ 'value' => 'completed', 'label' => __( 'Completed' ) ],
                [ 'value' => 'cancelled', 'label' => __( 'Cancelled or refunded' ) ],
            ],
            'failed'     => $failed,
            'catalogUrl' => AccountPages::catalogUrl(),
        ], __( 'Orders' ) );
    }

    /**
     * One of the shopper's orders.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  string   $order    The order id.
     *
     * @return Response
     */
    public function show( Request $request, string $order ): Response
    {
        $model = OrderAccess::owned( $order );

        abort_if( null === $model, 404 );

        app( StorefrontContext::class )->setOrder( $model );

        return AccountPages::render(
            $request,
            Pages::ACCOUNT_ORDER_SHOW,
            OrderShowPresenter::present( $model, false ),
            __( 'Order :number', [ 'number' => $model->order_number ] ),
        );
    }

    /**
     * Adds the order's lines that can still be bought to the cart, then
     * opens the cart drawer. Free gifts are skipped; lines the engine
     * refuses (a deleted product, no stock) are named in a warning.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  string   $order    The order id.
     *
     * @return RedirectResponse
     */
    public function buyAgain( Request $request, string $order ): RedirectResponse
    {
        $model = OrderAccess::owned( $order );

        abort_if( null === $model, 404 );

        ProductViewGuard::skipNext();

        $result = StorefrontRateLimits::attempt( 'ecommerce.cart.mutate', fn (): array => $this->addLines( $model ) );

        if ( ! is_array( $result ) ) {
            return back();
        }

        [ $added, $missing ] = $result;

        if ( 0 === $added ) {
            Toasts::error( __( 'Nothing was added to your cart' ), __( 'None of the items in this order can be bought right now.' ) );

            return back();
        }

        $title = trans_choice( 'Added :count item to your cart|Added :count items to your cart', $added, [ 'count' => $added ] );

        if ( [] !== $missing ) {
            Toasts::warning( $title, __( 'These can\'t be bought right now: :items', [ 'items' => implode( ', ', array_unique( $missing ) ) ] ) );
        } else {
            Toasts::success( $title );
        }

        session()->flash( CartAdditions::OPEN_DRAWER, true );

        return back();
    }

    /**
     * Adds each line to the shopper's cart.
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order.
     *
     * @return array{0: int, 1: array<int, string>} How many lines were added, and the names of those that couldn't be.
     */
    protected function addLines( Order $order ): array
    {
        $carts   = app( StorefrontCart::class );
        $service = app( StorefrontCartService::class );
        $cart    = $carts->current( true );
        $added   = 0;
        $missing = [];

        foreach ( $order->items as $item ) {
            $snapshot = (array) ( $item->product_snapshot ?? [] );

            if ( true === ( $snapshot['free_item'] ?? false ) ) {
                continue;
            }

            $name = is_string( $snapshot['name'] ?? null ) && '' !== trim( $snapshot['name'] ) ? trim( $snapshot['name'] ) : __( 'Item' );

            if ( null === $item->product_id || null === $cart ) {
                $missing[] = $name;

                continue;
            }

            try {
                $service->addItem( $cart, (int) $item->product_id, null === $item->product_variant_id ? null : (int) $item->product_variant_id, max( 1, (int) $item->quantity ), is_array( $snapshot['options'] ?? null ) ? $snapshot['options'] : [] );
                $added++;
            } catch ( CartOperationException ) {
                $missing[] = $name;
            } catch ( Throwable $exception ) {
                report( $exception );

                $missing[] = $name;
            }
        }

        if ( null !== $cart && $added > 0 ) {
            $carts->remember( $cart->fresh() ?? $cart );
        }

        return [ $added, $missing ];
    }
}
