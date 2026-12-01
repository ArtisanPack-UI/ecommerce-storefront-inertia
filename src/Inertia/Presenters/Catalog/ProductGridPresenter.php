<?php

/**
 * A product grid.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\Catalog;

use ArtisanPackUI\Ecommerce\Catalog\CatalogQuery;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductTag;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\ProductCardPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CategoryPaths;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\GridColumns;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ProductImages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

/**
 * The Inertia port of ecommerce-storefront-livewire's `Catalog\ProductGrid`.
 *
 * A fixed set of product cards without filters or pagination, for blocks
 * and patterns (spec §11): the newest products, featured, on sale, one
 * category or tag, or hand-picked ids, limited to `limit` (at most 24) and
 * laid out in `columns` (2–6). Hand-picked products keep the order they
 * were picked in. A source that can't be listed (an unknown category, no
 * picks, an engine error) gives an empty grid rather than an error.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class ProductGridPresenter
{
    /**
     * Where the products come from.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const SOURCES = [ 'newest', 'featured', 'on_sale', 'category', 'tag', 'hand_picked' ];

    /**
     * The sorts a grid can use.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const SORTS = [ 'newest', 'price', '-price', 'popularity', 'rating', 'name' ];

    /**
     * The most products a grid shows.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_LIMIT = 24;

    /**
     * A grid's props (`StorefrontProductGrid` in
     * `@artisanpack-ui/ecommerce-storefront-core`).
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $options  `source`, `category`, `tag`, `ids`, `sort`, `limit`, `columns`,
     *                                         `showPrice`, `showRating`, `showAddToCart`, `heading`.
     *
     * @return array{heading: string|null, columns: int, currency: string, showPrice: bool, showRating: bool, showAddToCart: bool, products: array<int, array<string, mixed>>, addToCartUrl: string|null}
     */
    public static function present( array $options = [] ): array
    {
        $source   = in_array( $options['source'] ?? null, self::SOURCES, true ) ? $options['source'] : 'newest';
        $sort     = in_array( $options['sort'] ?? null, self::SORTS, true ) ? $options['sort'] : 'newest';
        $limit    = max( 1, min( self::MAX_LIMIT, is_int( $options['limit'] ?? null ) ? $options['limit'] : 8 ) );
        $category = is_scalar( $options['category'] ?? null ) ? trim( (string) $options['category'] ) : '';
        $tag      = is_scalar( $options['tag'] ?? null ) ? trim( (string) $options['tag'] ) : '';
        $ids      = array_slice( array_values( array_unique( array_filter(
            array_map( 'intval', array_filter( is_array( $options['ids'] ?? null ) ? $options['ids'] : [], 'is_scalar' ) ),
            static fn ( int $id ): bool => $id > 0,
        ) ) ), 0, self::MAX_LIMIT );
        $heading   = is_string( $options['heading'] ?? null ) && '' !== trim( $options['heading'] ) ? trim( $options['heading'] ) : null;
        $addToCart = false !== ( $options['showAddToCart'] ?? true );
        $currency  = app( StorefrontCart::class )->currency();
        $products  = self::products( $source, $sort, $limit, $category, $tag, $ids, $currency );

        return [
            'heading'       => $heading,
            'columns'       => GridColumns::clamp( is_int( $options['columns'] ?? null ) ? $options['columns'] : 4 ),
            'currency'      => $currency,
            'showPrice'     => false !== ( $options['showPrice'] ?? true ),
            'showRating'    => false !== ( $options['showRating'] ?? true ),
            'showAddToCart' => $addToCart,
            'products'      => $products->map(
                static fn ( Product $product ): array => ProductCardPresenter::present( $product, $currency, null, null, $addToCart, null !== $heading ? 3 : 2 ),
            )->all(),
            'addToCartUrl'  => $addToCart && StorefrontRoutes::has( 'cart.add' ) ? StorefrontRoutes::url( 'cart.add' ) : null,
        ];
    }

    /**
     * The grid's products.
     *
     * @since 1.0.0
     *
     * @param  string           $source    The source.
     * @param  string           $sort      The sort.
     * @param  int              $limit     The most products.
     * @param  string           $category  The category slug or id (`category` source).
     * @param  string           $tag       The tag slug or id (`tag` source).
     * @param  array<int, int>  $ids       The picks (`hand_picked` source).
     * @param  string           $currency  The display currency.
     *
     * @return Collection<int, Product>
     */
    private static function products( string $source, string $sort, int $limit, string $category, string $tag, array $ids, string $currency ): Collection
    {
        try {
            $query = app( CatalogQuery::class )->currency( $currency )->sort( $sort );
            $query = match ( $source ) {
                'featured'    => $query->featured(),
                'on_sale'     => $query->onSale(),
                'category'    => '' === $category ? null : $query->inCategory( self::categoryId( $category ) ),
                'tag'         => '' === $tag ? null : $query->withTag( self::tagId( $tag ) ),
                // The first picks in the editor's order, not the first by the sort.
                'hand_picked' => [] === $ids ? null : $query->ids( array_slice( $ids, 0, $limit ) ),
                // "Newest" is a sort of its own; the block's "Sort by" says so.
                default       => $query->sort( 'newest' ),
            };

            if ( null === $query ) {
                return new Collection();
            }

            $products = $query->builder()->with( ProductCardPresenter::relations() )->limit( $limit )->get();
        } catch ( Throwable $exception ) {
            report( $exception );

            return new Collection();
        }

        ProductImages::preloadCards( $products );

        if ( 'hand_picked' !== $source ) {
            return $products;
        }

        $order = array_flip( $ids );

        return $products->sortBy( static fn ( Product $product ): int => $order[ (int) $product->id ] ?? PHP_INT_MAX )->values();
    }

    /**
     * A category's id from its slug or id (0 when unknown).
     *
     * @since 1.0.0
     *
     * @param  string  $category  The slug or id.
     *
     * @return int
     */
    private static function categoryId( string $category ): int
    {
        $paths = app( CategoryPaths::class );
        $node  = $paths->bySlug( $category ) ?? ( ctype_digit( $category ) ? $paths->node( (int) $category ) : null );

        return (int) ( $node['id'] ?? 0 );
    }

    /**
     * A tag's id from its slug or id (0 when unknown).
     *
     * @since 1.0.0
     *
     * @param  string  $tag  The slug or id.
     *
     * @return int
     */
    private static function tagId( string $tag ): int
    {
        $id = ProductTag::query()->where( 'slug', $tag )->value( 'id' );

        if ( null === $id && ctype_digit( $tag ) ) {
            $id = ProductTag::query()->whereKey( (int) $tag )->value( 'id' );
        }

        return (int) ( $id ?? 0 );
    }
}
