<?php

/**
 * Product reviews block block.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Blocks;

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\ReviewsPresenter;

/**
 * A product's ratings and reviews, and the form to write one. Props:
 * `{ product, reviews, showForm }`, the reviews from
 * `ReviewsPresenter::present()` paged by the block's `perPage`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class ProductReviewsBlock extends ProductBlock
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
        return 'product-reviews';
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
        return __( 'Reviews' );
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
        return __( 'A product\'s ratings and reviews, and the form to write one.' );
    }

    /**
     * The review form makes the block an island.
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
     * The block's own attributes.
     *
     * @since 1.0.0
     *
     * @return array<string, array<string, mixed>>
     */
    protected function productAttributes(): array
    {
        return [
            'perPage'  => [ 'type' => 'number', 'default' => 5, 'apControl' => [ 'control' => 'range', 'label' => __( 'Reviews per page' ), 'min' => 1, 'max' => 50 ] ],
            'showForm' => [ 'type' => 'boolean', 'default' => true, 'apControl' => [ 'label' => __( 'Show the review form' ) ] ],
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
        return 'star-filled';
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
        return [ __( 'product' ), __( 'ratings' ) ];
    }

    /**
     * The reviews' props.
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
        return [
            'product'  => [ 'id' => (int) $product->id, 'name' => (string) $product->name ],
            'reviews'  => ReviewsPresenter::present( $product, request(), $attrs['perPage'] ),
            'showForm' => $attrs['showForm'],
        ];
    }
}
