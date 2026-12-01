<?php

/**
 * Single product block block.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Blocks;

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\ProductPagePresenter;

/**
 * A whole product: images, price, add to cart, details, and reviews.
 * Props: the product page's (`ProductPagePresenter::present()`), with
 * the related products resolved rather than deferred.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class SingleProductBlock extends ProductBlock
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
        return 'single-product';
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
        return __( 'Single Product' );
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
        return __( 'A whole product: images, price, add to cart, details, and reviews.' );
    }

    /**
     * The purchase form makes the block an island.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function interactive(): bool
    {
        return true;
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
        return 'products';
    }

    /**
     * The product page's props.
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
        $props                    = ProductPagePresenter::present( $product, request() );
        $props['relatedProducts'] = ProductPagePresenter::related( $product, $props['sections'] );

        return $props;
    }

    /**
     * The product's name, linked, with its price.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $props  The props.
     *
     * @return array{heading: string|null, items: array<int, array{label: string, url: string|null, detail: string|null}>}
     */
    protected function fallback( array $props ): array
    {
        return self::productFallback( $props, self::priceText( $props['price'] ?? null ) );
    }
}
