<?php

/**
 * Product block base block.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Blocks;

use ArtisanPackUI\Ecommerce\Models\Product;

/**
 * The base for blocks about one product (spec §11.1): a `productId`
 * attribute, and the product from {@see StorefrontBlock::product()}.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
abstract class ProductBlock extends StorefrontBlock
{
    /**
     * The block's attributes: `productId`, then its own.
     *
     * @since 1.0.0
     *
     * @return array<string, array<string, mixed>>
     */
    public function attributes(): array
    {
        return [ 'productId' => self::productIdAttribute(), ...$this->productAttributes() ];
    }

    /**
     * The block's own attributes.
     *
     * @since 1.0.0
     *
     * @return array<string, array<string, mixed>>
     */
    abstract protected function productAttributes(): array;

    /**
     * The props for the product, or null when there is nothing to show.
     *
     * @since 1.0.0
     *
     * @param  Product               $product  The product.
     * @param  array<string, mixed>  $attrs    Clamped attributes.
     *
     * @return array<string, mixed>|null
     */
    abstract protected function productProps( Product $product, array $attrs ): ?array;

    /**
     * Extra inserter keywords.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    protected function keywords(): array
    {
        return [ __( 'product' ) ];
    }

    /**
     * What an editor preview says when there is no product.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function emptyMessage(): string
    {
        return __( 'There are no products to show yet. Add a product, or set a product ID in the block settings.' );
    }

    /**
     * The props for the block's product.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $attrs  Clamped attributes.
     *
     * @return array<string, mixed>|null
     */
    protected function props( array $attrs ): ?array
    {
        $product = $this->product( $attrs );

        return null === $product ? null : $this->productProps( $product, $attrs );
    }

    /**
     * A product's name and link, the fallback's one item.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $props   The props.
     * @param  string|null           $detail  A detail beside the name.
     *
     * @return array{heading: string|null, items: array<int, array{label: string, url: string|null, detail: string|null}>}
     */
    protected static function productFallback( array $props, ?string $detail = null ): array
    {
        $product = is_array( $props['product'] ?? null ) ? $props['product'] : [];

        if ( ! is_string( $product['name'] ?? null ) ) {
            return [ 'heading' => null, 'items' => [] ];
        }

        return [
            'heading' => null,
            'items'   => [ [
                'label'  => $product['name'],
                'url'    => is_string( $product['url'] ?? null ) ? $product['url'] : null,
                'detail' => $detail,
            ] ],
        ];
    }
}
