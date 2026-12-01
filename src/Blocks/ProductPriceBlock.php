<?php

/**
 * Product price block block.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Blocks;

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Pricing\PriceDisplayResolver;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\PricePresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;

/**
 * A product's price, with any sale price. Props: `{ price, size }`, the
 * price from `PricePresenter::present()`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class ProductPriceBlock extends ProductBlock
{
    /**
     * The block's name after the namespace.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function slug(): string
    {
        return 'product-price';
    }

    /**
     * The inserter title.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function title(): string
    {
        return __( 'Price' );
    }

    /**
     * The inserter description.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function description(): string
    {
        return __( 'A product\'s price, with any sale price.' );
    }

    /**
     * No attributes of its own.
     *
     * @since 1.0.0
     *
     * @return array<string, array<string, mixed>>
     */
    protected function productAttributes(): array
    {
        return [];
    }

    /**
     * The inserter icon.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function icon(): string
    {
        return 'money-alt';
    }

    /**
     * The display price in the shopper's currency.
     *
     * @since 1.0.0
     *
     * @param  Product               $product  The product.
     * @param  array<string, mixed>  $attrs    Clamped attributes.
     *
     * @return array<string, mixed>|null
     */
    protected function productProps( Product $product, array $attrs ): ?array
    {
        $carts = app( StorefrontCart::class );
        $price = app( PriceDisplayResolver::class )->for( $product, $carts->currency(), null, $carts->customer() );

        return [ 'price' => PricePresenter::present( $price ), 'size' => 'lg' ];
    }

    /**
     * The price as text.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $props  The props.
     *
     * @return array{heading: string|null, items: array<int, array{label: string, url: string|null, detail: string|null}>}
     */
    protected function fallback( array $props ): array
    {
        $price = self::priceText( $props['price'] ?? null );

        return [ 'heading' => null, 'items' => null === $price ? [] : [ [ 'label' => $price, 'url' => null, 'detail' => null ] ] ];
    }
}
