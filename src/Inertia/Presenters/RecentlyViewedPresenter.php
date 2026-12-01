<?php

/**
 * Recently viewed products presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\GridColumns;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ProductImages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Builds the shopper's recently viewed products (typed as
 * `StorefrontRecentlyViewed` in -core).
 *
 * Ported from ecommerce-storefront-livewire's `Product\RecentlyViewed`. The
 * storefront keeps no history of its own: the ids come from the
 * `ap.ecommerceStorefrontInertia.recentlyViewed.productIds` filter, which
 * the ecommerce-recently-viewed satellite answers. Hidden products, ones
 * whose type is uninstalled and the product being viewed are left out
 * before the list is cut to the limit. Rows are compact cards: a
 * thumbnail, the name and link, and the price.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class RecentlyViewedPresenter
{
    /**
     * The satellite that records the history.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SATELLITE = 'artisanpack-ui/ecommerce-recently-viewed';

    /**
     * The most ids taken from the satellite.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_IDS = 50;

    /**
     * The shopper's recently viewed products.
     *
     * @since 1.0.0
     *
     * @param  Product|null  $product  The product being viewed, left out.
     * @param  int           $limit    How many (1–12).
     * @param  int           $columns  Grid columns (clamped).
     * @param  string|null   $heading  A heading in place of "Recently viewed".
     *
     * @return array{title: string, columns: int, products: array<int, array<string, mixed>>}
     */
    public static function present( ?Product $product = null, int $limit = 4, int $columns = 4, ?string $heading = null ): array
    {
        $limit    = max( 1, min( 12, $limit ) );
        $currency = app( StorefrontCart::class )->currency();
        $products = self::products( $product, $limit );

        ProductImages::preloadCards( $products );

        return [
            'title'    => null === $heading || '' === trim( $heading ) ? __( 'Recently viewed' ) : $heading,
            'columns'  => GridColumns::clamp( $columns ),
            'products' => $products->map( static function ( Product $viewed ) use ( $currency ): array {
                $card = ProductCardPresenter::present( $viewed, $currency, quickAdd: false );

                return [
                    'id'    => $card['id'],
                    'name'  => $card['name'],
                    'url'   => $card['url'],
                    'image' => $card['image'],
                    'price' => $card['price'],
                ];
            } )->values()->all(),
        ];
    }

    /**
     * The products, in the satellite's order.
     *
     * @since 1.0.0
     *
     * @param  Product|null  $product  The product being viewed.
     * @param  int           $limit    How many.
     *
     * @return Collection<int, Product>
     */
    private static function products( ?Product $product, int $limit ): Collection
    {
        try {
            /**
             * Filters the ids of the shopper's recently viewed products, most
             * recent first.
             *
             * @since 1.0.0
             *
             * @hook ap.ecommerceStorefrontInertia.recentlyViewed.productIds
             *
             * @param  array<int, int>  $ids       Product ids.
             * @param  int              $limit     How many are shown.
             * @param  Customer|null    $customer  The signed-in customer.
             * @param  Product|null     $product   The product being viewed.
             *
             * @return array<int, int>
             */
            $ids = applyFilters( 'ap.ecommerceStorefrontInertia.recentlyViewed.productIds', [], $limit, Customer::forUser( auth()->user() ), $product );
            $ids = array_values( array_unique( array_filter( array_map( 'intval', is_array( $ids ) ? $ids : [] ), static fn ( int $id ): bool => $id > 0 && $id !== (int) $product?->id ) ) );

            if ( [] === $ids ) {
                return new Collection();
            }

            $ids   = array_slice( $ids, 0, self::MAX_IDS );
            $order = array_flip( $ids );

            return Product::query()->storefrontVisible()->whereKey( $ids )->with( ProductCardPresenter::relations() )->get()
                ->reject( static fn ( Product $viewed ): bool => $viewed->typeIsMissing() )
                ->sortBy( static fn ( Product $viewed ): int => $order[ (int) $viewed->id ] )
                ->take( $limit )
                ->values()
                ->toBase();
        } catch ( Throwable $exception ) {
            report( $exception );

            return new Collection();
        }
    }
}
