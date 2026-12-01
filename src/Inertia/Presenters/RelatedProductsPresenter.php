<?php

/**
 * Related products presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Catalog\RelatedProducts;
use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductRelation;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\GridColumns;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ProductImages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use Throwable;

/**
 * Builds a product's related-product suggestions (typed as
 * `StorefrontRelatedProducts` in -core).
 *
 * Ported from ecommerce-storefront-livewire's `Product\RelatedProducts`:
 * upsells ("You may also like"), related products and cross-sells as
 * product cards with quick add, from the engine's `RelatedProducts`. The
 * product page sends them as a deferred prop, the Inertia counterpart of
 * the Livewire component's lazy loading. A failing engine or listener
 * leaves the section empty rather than taking the page down. The cart's
 * cross-sells ("Complete your order") belong to the cart page.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class RelatedProductsPresenter
{
    /**
     * One kind of suggestion for a product.
     *
     * @since 1.0.0
     *
     * @param  Product      $product  The product.
     * @param  string       $type     `upsell`, `related` or `cross_sell`; anything else is `related`.
     * @param  int|null     $limit    How many (1–12); `related.limit` when null.
     * @param  string|null  $heading  A heading in place of the default one.
     * @param  int          $columns  Grid columns from `md` (clamped).
     *
     * @return array{type: string, title: string, columns: int, products: array<int, array<string, mixed>>}
     */
    public static function present( Product $product, string $type = ProductRelation::RELATED, ?int $limit = null, ?string $heading = null, int $columns = 4 ): array
    {
        $type  = in_array( $type, ProductRelation::TYPES, true ) ? $type : ProductRelation::RELATED;
        $limit = max( 1, min( 12, $limit ?? (int) config( 'artisanpack.ecommerce-storefront-inertia.related.limit', 4 ) ) );

        try {
            $products = app( RelatedProducts::class )->for( $product, $type, $limit, ProductCardPresenter::relations() );
        } catch ( Throwable $exception ) {
            report( $exception );

            $products = collect();
        }

        ProductImages::preloadCards( $products );

        $currency = app( StorefrontCart::class )->currency();

        return [
            'type'     => $type,
            'title'    => null !== $heading && '' !== trim( $heading ) ? $heading : self::heading( $type ),
            'columns'  => GridColumns::clamp( $columns ),
            'products' => $products->map( static fn ( Product $related ): array => ProductCardPresenter::present( $related, $currency ) )->values()->all(),
        ];
    }

    /**
     * The cart's cross-sells ("Complete your order"), for the cart page's
     * `cross-sells` section: products cross-sold by the cart's lines that
     * aren't in it already, from the engine's
     * `RelatedProducts::crossSellsForCart()`. A failure in the engine or a
     * listener leaves the list empty rather than taking the page down.
     *
     * @since 1.0.0
     *
     * @param  Cart|null    $cart     The shopper's cart.
     * @param  int|null     $limit    How many (1–12); `related.limit` when null.
     * @param  string|null  $heading  A heading; "Complete your order" when null.
     * @param  int          $columns  Grid columns.
     *
     * @return array{type: string, title: string, columns: int, products: array<int, array<string, mixed>>}
     */
    public static function forCart( ?Cart $cart, ?int $limit = null, ?string $heading = null, int $columns = 4 ): array
    {
        $limit    = max( 1, min( 12, $limit ?? (int) config( 'artisanpack.ecommerce-storefront-inertia.related.limit', 4 ) ) );
        $products = collect();

        if ( null !== $cart ) {
            try {
                $products = app( RelatedProducts::class )->crossSellsForCart( $cart, $limit, ProductCardPresenter::relations() );
            } catch ( Throwable $exception ) {
                report( $exception );
            }
        }

        ProductImages::preloadCards( $products );

        $currency = app( StorefrontCart::class )->currency();

        return [
            'type'     => ProductRelation::CROSS_SELL,
            'title'    => null !== $heading && '' !== trim( $heading ) ? $heading : __( 'Complete your order' ),
            'columns'  => GridColumns::clamp( $columns ),
            'products' => $products->map( static fn ( Product $related ): array => ProductCardPresenter::present( $related, $currency ) )->values()->all(),
        ];
    }

    /**
     * The default heading of a kind of suggestion.
     *
     * @since 1.0.0
     *
     * @param  string  $type  The relation type.
     *
     * @return string
     */
    public static function heading( string $type ): string
    {
        return match ( $type ) {
            ProductRelation::UPSELL     => __( 'You may also like' ),
            ProductRelation::CROSS_SELL => __( 'Frequently bought together' ),
            default                     => __( 'Related products' ),
        };
    }
}
