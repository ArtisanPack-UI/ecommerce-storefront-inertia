<?php

/**
 * Order presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Models\DigitalDownload;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderItem;
use ArtisanPackUI\Ecommerce\Models\OrderNote;
use ArtisanPackUI\Ecommerce\Models\Refund;
use ArtisanPackUI\Ecommerce\Models\Shipment;
use ArtisanPackUI\Ecommerce\Registries\PaymentGatewayRegistry;
use ArtisanPackUI\Ecommerce\Support\LocalizedDate;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\LineSummaries;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ProductImages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use Illuminate\Support\Str;
use Throwable;

/**
 * Turns a placed order into the props the confirmation page, the account
 * screens and the guest order view show (spec §7.4, §7.5): the Inertia
 * port of Livewire's `Concerns\DescribesOrder`.
 *
 * Money goes out as `StorefrontMoney` ({@see MoneyPresenter}) and dates
 * formatted in the shopper's locale, so the React and Vue pages only lay
 * them out. `details()` is everything the shared order-details block
 * draws (lines, downloads, addresses, payment and totals); `row()` is an
 * order in a list (the account dashboard and order history).
 *
 * ```php
 * $props = [ 'order' => OrderPresenter::details( $order ) + [
 *     'shipments' => OrderPresenter::shipments( $order ),
 * ] ];
 * ```
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class OrderPresenter
{
    /**
     * The status a shopper sees for an order, through
     * `ap.ecommerceStorefrontInertia.order.statusLabel`.
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order.
     *
     * @return string
     */
    public static function statusLabel( Order $order ): string
    {
        $status = (string) $order->system_status;
        $label  = match ( $status ) {
            'pending'    => __( 'Awaiting payment' ),
            'processing' => __( 'Processing' ),
            'complete'   => __( 'Completed' ),
            'cancelled'  => __( 'Cancelled' ),
            'refunded'   => __( 'Refunded' ),
            'failed'     => __( 'Payment failed' ),
            default      => Str::headline( $status ),
        };

        /**
         * Filters the order status a shopper reads.
         *
         * @since 1.0.0
         *
         * @hook ap.ecommerceStorefrontInertia.order.statusLabel
         *
         * @param  string  $label  The label.
         * @param  Order   $order  The order.
         *
         * @return string A non-empty label; anything else keeps the default.
         */
        $filtered = applyFilters( 'ap.ecommerceStorefrontInertia.order.statusLabel', $label, $order );

        return is_string( $filtered ) && '' !== trim( $filtered ) ? $filtered : $label;
    }

    /**
     * The design-system color of an order status's soft badge. The status
     * word is always shown, so the color only reinforces it.
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order.
     *
     * @return string `info`, `success`, `warning`, `error` or `neutral`.
     */
    public static function statusColor( Order $order ): string
    {
        return match ( (string) $order->system_status ) {
            'processing'          => 'info',
            'complete'            => 'success',
            'pending', 'refunded' => 'warning',
            'failed'              => 'error',
            default               => 'neutral',
        };
    }

    /**
     * The icon at the start of an order status's badge, so the status
     * doesn't rest on its color.
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order.
     *
     * @return string
     */
    public static function statusIcon( Order $order ): string
    {
        return match ( (string) $order->system_status ) {
            'complete'  => 'circle-check',
            'cancelled' => 'circle-x',
            'refunded'  => 'rotate-ccw',
            'failed'    => 'circle-alert',
            default     => 'clock',
        };
    }

    /**
     * The order's status badge: `key` (the engine's system status),
     * `label`, `color` and `icon`.
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order.
     *
     * @return array{key: string, label: string, color: string, icon: string}
     */
    public static function status( Order $order ): array
    {
        return [
            'key'   => (string) $order->system_status,
            'label' => self::statusLabel( $order ),
            'color' => self::statusColor( $order ),
            'icon'  => self::statusIcon( $order ),
        ];
    }

    /**
     * An order as a row in a list: `id`, `number`, `date`, `status`,
     * `color`, `total`, `items` (units) and `url` (its page in the account,
     * when the route exists).
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order, with its items.
     *
     * @return array{id: int, number: string, date: string, status: string, color: string, total: array<string, mixed>, items: int, url: string|null}
     */
    public static function row( Order $order ): array
    {
        return [
            'id'     => (int) $order->id,
            'number' => (string) $order->order_number,
            'date'   => self::date( $order ),
            'status' => self::statusLabel( $order ),
            'color'  => self::statusColor( $order ),
            'total'  => MoneyPresenter::present( (int) $order->total_amount, (string) $order->currency ),
            'items'  => self::itemCount( $order ),
            'url'    => self::accountOrderUrl( $order ),
        ];
    }

    /**
     * What the shared order-details block draws: `id`, `number`, `date`,
     * `status`, `email`, `customerNote`, `lines`, `itemCount`, `downloads`,
     * `shippingAddress`, `billingAddress` (null when the same as shipping;
     * see `billingSameAsShipping`), `paymentMethod` and `totals`.
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order, with its items.
     *
     * @return array<string, mixed>
     */
    public static function details( Order $order ): array
    {
        $shipping = is_array( $order->shipping_address ) ? $order->shipping_address : null;
        $billing  = is_array( $order->billing_address ) ? $order->billing_address : null;
        $same     = null !== $shipping && null !== $billing && $shipping == $billing;
        $note     = trim( (string) $order->customer_note );

        return [
            'id'                    => (int) $order->id,
            'number'                => (string) $order->order_number,
            'date'                  => self::date( $order ),
            'status'                => self::status( $order ),
            'email'                 => (string) $order->email,
            'customerNote'          => '' === $note ? null : $note,
            'lines'                 => self::lines( $order ),
            'itemCount'             => self::itemCount( $order ),
            'downloads'             => self::downloads( $order ),
            'shippingAddress'       => null === $shipping ? null : AddressPresenter::present( $shipping ),
            'billingAddress'        => null === $billing || $same ? null : AddressPresenter::present( $billing ),
            'billingSameAsShipping' => $same,
            'paymentMethod'         => self::paymentMethod( $order ),
            'totals'                => self::totals( $order ),
        ];
    }

    /**
     * The order's lines: `id`, `name`, `variant`, `options` (the
     * configuration summary recorded at placement, {@see LineSummaries}),
     * `sku`, `quantity`, `unit`, `total` (before discounts), `free`,
     * `productId` (null once the product is gone) and `image` (the
     * variant's, else the product's card image).
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order, with its items.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function lines( Order $order ): array
    {
        $order->loadMissing( [ 'items.product.images', 'items.variant' ] );

        ProductImages::preload( $order->items->pluck( 'variant.image_media_id' ) );
        ProductImages::preloadCards( $order->items->pluck( 'product' )->filter() );

        return $order->items->map( static function ( OrderItem $item ): array {
            $snapshot = (array) ( $item->product_snapshot ?? [] );
            $name     = self::snapshotText( $snapshot, 'name' ) ?? __( 'Item' );
            $currency = (string) $item->unit_price_currency;

            return [
                'id'        => (int) $item->id,
                'name'      => $name,
                'variant'   => self::snapshotText( $snapshot, 'variant_name' ),
                'options'   => LineSummaries::forOrderItem( $item ),
                'sku'       => self::snapshotText( $snapshot, 'sku' ),
                'quantity'  => (int) $item->quantity,
                'unit'      => MoneyPresenter::present( (int) $item->unit_price_amount, $currency ),
                'total'     => MoneyPresenter::present( (int) $item->unit_price_amount * (int) $item->quantity, $currency ),
                'free'      => true === ( $snapshot['free_item'] ?? false ),
                'productId' => null === $item->product_id ? null : (int) $item->product_id,
                'image'     => self::lineImage( $item, $name ),
            ];
        } )->values()->all();
    }

    /**
     * How many units the order holds.
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order, with its items.
     *
     * @return int
     */
    public static function itemCount( Order $order ): int
    {
        return (int) $order->items->sum( 'quantity' );
    }

    /**
     * The order's totals: the shape Livewire's `partials.order-totals`
     * takes, with every amount as a `StorefrontMoney`. `shipping.state` is
     * `none` (nothing to ship), `free` or `chosen`; discounts are positive
     * amounts the page prints with a minus.
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order.
     *
     * @return array<string, mixed>
     */
    public static function totals( Order $order ): array
    {
        $meta     = (array) ( $order->meta ?? [] );
        $rate     = is_array( $meta['shipping_rate'] ?? null ) ? $meta['shipping_rate'] : null;
        $coupon   = is_string( $meta['coupon_code'] ?? null ) && '' !== $meta['coupon_code'] ? $meta['coupon_code'] : null;
        $discount = (int) $order->discount_amount;
        $currency = (string) $order->currency;
        $refunded = (int) $order->total_refunded_amount;

        $shipping = match ( true ) {
            ! is_array( $order->shipping_address ) && (int) $order->shipping_amount <= 0 => [ 'state' => 'none', 'label' => null, 'amount' => 0 ],
            (int) $order->shipping_amount <= 0                                           => [ 'state' => 'free', 'label' => null, 'amount' => 0 ],
            default                                                                      => [ 'state' => 'chosen', 'label' => (string) ( $rate['label'] ?? '' ), 'amount' => (int) $order->shipping_amount ],
        };

        return [
            'currency'  => $currency,
            'subtotal'  => MoneyPresenter::present( (int) $order->subtotal_amount, $currency ),
            'discounts' => $discount > 0 ? [ [
                'label'        => null === $coupon ? __( 'Discount' ) : __( 'Discount (:code)', [ 'code' => $coupon ] ),
                'amount'       => MoneyPresenter::present( $discount, $currency ),
                'freeShipping' => false,
            ] ] : [],
            'discount'  => MoneyPresenter::present( $discount, $currency ),
            'shipping'  => [
                'state'  => $shipping['state'],
                'label'  => $shipping['label'],
                'amount' => MoneyPresenter::present( $shipping['amount'], $currency ),
            ],
            'tax'       => [
                'amount'    => MoneyPresenter::present( (int) $order->tax_amount, $currency ),
                'estimated' => false,
                'inclusive' => true === ( $meta['prices_include_tax'] ?? false ),
            ],
            'total'     => MoneyPresenter::present( (int) $order->total_amount, $currency ),
            'refunded'  => $refunded > 0 ? MoneyPresenter::present( $refunded, $currency ) : null,
        ];
    }

    /**
     * The name of the gateway that took the payment, or null when the
     * order needed none.
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order.
     *
     * @return string|null
     */
    public static function paymentMethod( Order $order ): ?string
    {
        $key = trim( (string) $order->payment_gateway_key );

        if ( '' === $key ) {
            return null;
        }

        try {
            $gateway = app( PaymentGatewayRegistry::class )->find( $key );
        } catch ( Throwable $exception ) {
            report( $exception );

            $gateway = null;
        }

        return null === $gateway ? Str::headline( $key ) : $gateway->label();
    }

    /**
     * When the order was placed, in the shopper's locale.
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order.
     *
     * @return string
     */
    public static function date( Order $order ): string
    {
        return LocalizedDate::format( $order->placed_at ?? $order->created_at );
    }

    /**
     * The digital downloads the order unlocked: `id`, `name`, `remaining`
     * (null for unlimited) and `expires` (a date, or null).
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order, with its items.
     *
     * @return array<int, array{id: int, name: string, remaining: int|null, expires: string|null}>
     */
    public static function downloads( Order $order ): array
    {
        return DigitalDownload::query()
            ->whereIn( 'order_item_id', $order->items->pluck( 'id' ) )
            ->with( 'file' )
            ->orderBy( 'id' )
            ->get()
            ->map( static fn ( DigitalDownload $download ): array => [
                'id'        => (int) $download->id,
                'name'      => '' !== trim( (string) $download->file?->label ) ? trim( (string) $download->file?->label ) : __( 'Download' ),
                'remaining' => null === $download->downloads_remaining ? null : (int) $download->downloads_remaining,
                'expires'   => null === $download->expires_at ? null : LocalizedDate::format( $download->expires_at ),
            ] )
            ->values()
            ->all();
    }

    /**
     * The order's shipments: `id`, `carrier`, `status` (as the shopper
     * reads it), `tracking`, `url` (an http(s) tracking link, else null),
     * `shipped` (the date) and `steps` (Placed, Shipped, In transit,
     * Delivered, each `complete`, `current`, `upcoming` or `error`).
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function shipments( Order $order ): array
    {
        return $order->shipments()->orderBy( 'id' )->get()->map( static function ( Shipment $shipment ) use ( $order ): array {
            $url = trim( (string) $shipment->tracking_url );

            return [
                'id'       => (int) $shipment->id,
                'carrier'  => '' !== trim( (string) $shipment->carrier ) ? trim( (string) $shipment->carrier ) : null,
                'status'   => self::shipmentStatusLabel( (string) $shipment->status ),
                'tracking' => '' !== trim( (string) $shipment->tracking_number ) ? trim( (string) $shipment->tracking_number ) : null,
                'url'      => 1 === preg_match( '#^https?://#i', $url ) && false !== filter_var( $url, FILTER_VALIDATE_URL ) ? $url : null,
                'shipped'  => null === $shipment->shipped_at ? null : LocalizedDate::format( $shipment->shipped_at ),
                'steps'    => self::shipmentSteps( $order, $shipment ),
            ];
        } )->values()->all();
    }

    /**
     * A shipment's progress as four steps, each with its date when there
     * is one and a state (`complete`, `current`, `upcoming`, or `error` for
     * the step a delivery problem stopped at).
     *
     * @since 1.0.0
     *
     * @param  Order     $order     The order.
     * @param  Shipment  $shipment  The shipment.
     *
     * @return array<int, array{label: string, date: string|null, state: string}>
     */
    public static function shipmentSteps( Order $order, Shipment $shipment ): array
    {
        $status  = (string) $shipment->status;
        $shipped = null !== $shipment->shipped_at || in_array( $status, [ Shipment::STATUS_IN_TRANSIT, Shipment::STATUS_EXCEPTION ], true );
        $done    = Shipment::STATUS_DELIVERED === $status ? 4 : ( $shipped ? 2 : 1 );

        $steps = [
            [ 'label' => __( 'Placed' ), 'date' => self::date( $order ) ],
            [ 'label' => __( 'Shipped' ), 'date' => null === $shipment->shipped_at ? null : LocalizedDate::format( $shipment->shipped_at ) ],
            [ 'label' => Shipment::STATUS_EXCEPTION === $status ? __( 'Delivery problem' ) : __( 'In transit' ), 'date' => null ],
            [ 'label' => __( 'Delivered' ), 'date' => null === $shipment->delivered_at ? null : LocalizedDate::format( $shipment->delivered_at ) ],
        ];

        foreach ( $steps as $index => $step ) {
            $number = $index + 1;

            $steps[ $index ]['state'] = match ( true ) {
                $number <= $done      => 'complete',
                $number === $done + 1 => Shipment::STATUS_EXCEPTION === $status ? 'error' : 'current',
                default               => 'upcoming',
            };
        }

        return $steps;
    }

    /**
     * A shipment status as the shopper reads it.
     *
     * @since 1.0.0
     *
     * @param  string  $status  The shipment's status.
     *
     * @return string
     */
    public static function shipmentStatusLabel( string $status ): string
    {
        return match ( $status ) {
            Shipment::STATUS_PENDING    => __( 'Preparing' ),
            Shipment::STATUS_IN_TRANSIT => __( 'In transit' ),
            Shipment::STATUS_DELIVERED  => __( 'Delivered' ),
            Shipment::STATUS_EXCEPTION  => __( 'Delivery problem' ),
            default                     => Str::headline( $status ),
        };
    }

    /**
     * The order's refunds that went through or are on their way: `id`,
     * `amount`, `date` and `pending`.
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order.
     *
     * @return array<int, array{id: int, amount: array<string, mixed>, date: string, pending: bool}>
     */
    public static function refunds( Order $order ): array
    {
        return $order->refunds()->counting()->orderBy( 'id' )->get()->map( static fn ( Refund $refund ): array => [
            'id'      => (int) $refund->id,
            'amount'  => MoneyPresenter::present( (int) $refund->amount, (string) $refund->currency ),
            'date'    => LocalizedDate::format( $refund->created_at ),
            'pending' => Refund::STATUS_PENDING === $refund->status,
        ] )->values()->all();
    }

    /**
     * The notes the store shared with the shopper: `id`, `body`, `date`
     * and `datetime` (ISO 8601, for the time element).
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order.
     *
     * @return array<int, array{id: int, body: string, date: string, datetime: string|null}>
     */
    public static function notes( Order $order ): array
    {
        return $order->customerNotes()->orderBy( 'id' )->get()->map( static fn ( OrderNote $note ): array => [
            'id'       => (int) $note->id,
            'body'     => (string) $note->body,
            'date'     => LocalizedDate::format( $note->created_at ),
            'datetime' => $note->created_at?->toIso8601String(),
        ] )->values()->all();
    }

    /**
     * The order's page in the customer account, when the account routes
     * are registered.
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order.
     *
     * @return string|null
     */
    public static function accountOrderUrl( Order $order ): ?string
    {
        return StorefrontRoutes::has( 'orders.show', StorefrontRoutes::ACCOUNT )
            ? StorefrontRoutes::url( 'orders.show', [ 'order' => $order->id ], true, StorefrontRoutes::ACCOUNT )
            : null;
    }

    /**
     * An order line's thumbnail: the variant's image, else the product's
     * card image, named after the line. Null when the product is gone or
     * has no image.
     *
     * @since 1.0.0
     *
     * @param  OrderItem  $item  The line, with its product and variant.
     * @param  string     $name  The line's name, for the alt text.
     *
     * @return array{url: string, srcset: string|null, alt: string, width: null, height: null}|null
     */
    private static function lineImage( OrderItem $item, string $name ): ?array
    {
        $image = null;

        if ( null !== $item->variant?->image_media_id ) {
            $image = ProductImages::media( (int) $item->variant->image_media_id, $name );
        }

        if ( null === $image && null !== $item->product ) {
            $image = ProductImages::card( $item->product );
        }

        if ( null === $image ) {
            return null;
        }

        return [
            'url'    => (string) $image['url'],
            'srcset' => is_string( $image['srcset'] ?? null ) ? $image['srcset'] : null,
            'alt'    => $name,
            'width'  => null,
            'height' => null,
        ];
    }

    /**
     * A non-empty string from the line's snapshot, trimmed.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $snapshot  The product snapshot.
     * @param  string                $key       The key.
     *
     * @return string|null
     */
    private static function snapshotText( array $snapshot, string $key ): ?string
    {
        return is_string( $snapshot[ $key ] ?? null ) && '' !== trim( $snapshot[ $key ] ) ? trim( $snapshot[ $key ] ) : null;
    }
}
