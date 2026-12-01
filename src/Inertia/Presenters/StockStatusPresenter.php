<?php

/**
 * Stock status presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Inventory\StockStatus;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductVariant;

/**
 * The data ecommerce-storefront-livewire's `<x-artisanpack-ec-stock-status>`
 * draws, as a `StorefrontStockStatus` prop: the engine status, its label
 * ("In stock", "Low stock" or "Only 3 left", "Available on backorder",
 * "Out of stock"), the design-system icon and color, and whether a buyer
 * can add it to the cart.
 *
 * "Only :count left" needs `catalog.show_stock_count` (or `$showCount`) and
 * the engine's `inventory.show_quantity`, which gives the status a quantity.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class StockStatusPresenter
{
    /**
     * Each status's icon and color.
     *
     * @since 1.0.0
     *
     * @var array<string, array{icon: string, color: string}>
     */
    public const STATES = [
        StockStatus::IN_STOCK     => [ 'icon' => 'circle-check', 'color' => 'success' ],
        StockStatus::LOW_STOCK    => [ 'icon' => 'circle-alert', 'color' => 'warning' ],
        StockStatus::BACKORDER    => [ 'icon' => 'clock', 'color' => 'info' ],
        StockStatus::OUT_OF_STOCK => [ 'icon' => 'x', 'color' => 'error' ],
    ];

    /**
     * A product's, a variant's or a status's stock.
     *
     * @since 1.0.0
     *
     * @param  Product|ProductVariant|StockStatus|null  $stock      The status, or what to read it from; null is in stock.
     * @param  bool|null                                $showCount  Say "Only 3 left"; defaults to `catalog.show_stock_count`.
     *
     * @return array{status: string, quantity: int|null, label: string, icon: string, color: string, purchasable: bool}
     */
    public static function present( StockStatus|Product|ProductVariant|null $stock, ?bool $showCount = null ): array
    {
        $status = self::status( $stock );
        $state  = self::STATES[ $status->status ] ?? self::STATES[ StockStatus::IN_STOCK ];

        return [
            'status'      => $status->status,
            'quantity'    => $status->quantity,
            'label'       => self::label( $status, $showCount ?? (bool) config( 'artisanpack.ecommerce-storefront-inertia.catalog.show_stock_count', false ) ),
            'icon'        => $state['icon'],
            'color'       => $state['color'],
            'purchasable' => $status->purchasable(),
        ];
    }

    /**
     * The engine status for a product, a variant or a status.
     *
     * @since 1.0.0
     *
     * @param  Product|ProductVariant|StockStatus|null  $stock  The status, or what to read it from.
     *
     * @return StockStatus
     */
    public static function status( StockStatus|Product|ProductVariant|null $stock ): StockStatus
    {
        return match ( true ) {
            $stock instanceof StockStatus => $stock,
            null === $stock               => new StockStatus( StockStatus::IN_STOCK ),
            default                       => StockStatus::for( $stock ),
        };
    }

    /**
     * The status's label.
     *
     * @since 1.0.0
     *
     * @param  StockStatus  $status     The status.
     * @param  bool         $showCount  Say "Only 3 left" when the quantity is known.
     *
     * @return string
     */
    public static function label( StockStatus $status, bool $showCount ): string
    {
        return match ( $status->status ) {
            StockStatus::LOW_STOCK    => $showCount && null !== $status->quantity
                ? trans_choice( 'Only :count left|Only :count left', $status->quantity, [ 'count' => $status->quantity ] )
                : __( 'Low stock' ),
            StockStatus::BACKORDER    => __( 'Available on backorder' ),
            StockStatus::OUT_OF_STOCK => __( 'Out of stock' ),
            default                   => __( 'In stock' ),
        };
    }
}
