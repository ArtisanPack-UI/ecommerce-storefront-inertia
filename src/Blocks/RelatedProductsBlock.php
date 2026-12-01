<?php

/**
 * Related products block block.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Blocks;

use ArtisanPackUI\Ecommerce\Models\ProductRelation;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\RelatedProductsPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\GridColumns;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;

/**
 * Related products, upsells, or cross-sells for the product on the page
 * (cross-sells fall back to the cart's). Props:
 * `RelatedProductsPresenter::present()` / `forCart()`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class RelatedProductsBlock extends StorefrontBlock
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
        return 'related-products';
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
        return __( 'Related Products' );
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
        return __( 'Related products, upsells, or cross-sells for the product on the page.' );
    }

    /**
     * The block's attributes.
     *
     * @since 1.0.0
     *
     * @return array<string, array<string, mixed>>
     */
    public function attributes(): array
    {
        return [
            'type'      => [
                'type'      => 'string',
                'enum'      => ProductRelation::TYPES,
                'default'   => ProductRelation::RELATED,
                'apControl' => [ 'control' => 'select', 'label' => __( 'Show' ), 'options' => self::options( [
                    ProductRelation::RELATED    => __( 'Related products' ),
                    ProductRelation::UPSELL     => __( 'Upsells' ),
                    ProductRelation::CROSS_SELL => __( 'Cross-sells' ),
                ] ) ],
            ],
            'limit'     => [ 'type' => 'number', 'default' => 4, 'apControl' => [ 'control' => 'range', 'label' => __( 'Number of products' ), 'min' => 1, 'max' => 12 ] ],
            'columns'   => [ 'type' => 'number', 'default' => 4, 'apControl' => [ 'control' => 'range', 'label' => __( 'Columns' ), 'min' => GridColumns::MIN, 'max' => GridColumns::MAX ] ],
            'productId' => self::productIdAttribute(),
            'heading'   => [ 'type' => 'string', 'default' => '', 'apControl' => [ 'control' => 'text', 'label' => __( 'Heading' ) ] ],
        ];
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
        return 'networking';
    }

    /**
     * Extra inserter keywords.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    protected function keywords(): array
    {
        return [ __( 'upsells' ), __( 'cross-sells' ) ];
    }

    /**
     * What an editor preview says without a product.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function emptyMessage(): string
    {
        return __( 'Add this block to a product template, or set a product ID in the block settings.' );
    }

    /**
     * The suggestions' props: the product's, or for cross-sells without a
     * product, the cart's. Null without a product (other types) or without
     * any suggestions.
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
        $heading = '' === $attrs['heading'] ? null : $attrs['heading'];

        if ( null === $product ) {
            if ( ProductRelation::CROSS_SELL !== $attrs['type'] ) {
                return null;
            }

            $related = RelatedProductsPresenter::forCart( app( StorefrontCart::class )->current(), $attrs['limit'], $heading, $attrs['columns'] );
        } else {
            $related = RelatedProductsPresenter::present( $product, $attrs['type'], $attrs['limit'], $heading, $attrs['columns'] );
        }

        return [] === $related['products'] ? null : $related;
    }
}
