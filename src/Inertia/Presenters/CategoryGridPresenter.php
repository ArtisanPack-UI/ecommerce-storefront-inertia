<?php

/**
 * Category grid presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Catalog\CatalogQuery;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CategoryPaths;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\GridColumns;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ProductImages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCache;
use Throwable;

/**
 * The data ecommerce-storefront-livewire's `<x-artisanpack-ec-category-grid>`
 * draws, as a `StorefrontCategoryGrid` prop: the sub-categories of a parent
 * (by slug or id; the top-level categories without one) as tiles with
 * their page URL, image and product count.
 *
 * Counts include every category under a tile and only products a shopper
 * can see (the engine's `CatalogQuery`), in one cached query
 * ({@see StorefrontCache}). If counting fails, `showCounts` turns off
 * instead of failing the page. An unknown parent gives no tiles.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class CategoryGridPresenter
{
    /**
     * The most tiles a grid shows.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_LIMIT = 24;

    /**
     * A category grid.
     *
     * @since 1.0.0
     *
     * @param  int|string|null  $parent      The parent category's slug or id; null for the top level.
     * @param  int              $limit       The most tiles (1–24).
     * @param  int              $columns     Columns from the large breakpoint (see GridColumns).
     * @param  bool             $showCounts  Count each tile's products.
     * @param  bool             $showImages  Show each tile's image.
     * @param  string|null      $heading     The grid's heading; blank for none.
     *
     * @return array{tiles: array<int, array{id: int, name: string, url: string|null, image: array<string, mixed>|null, count: int}>, columns: int, showCounts: bool, showImages: bool, heading: string|null}
     */
    public static function present( int|string|null $parent = null, int $limit = 6, int $columns = 3, bool $showCounts = true, bool $showImages = true, ?string $heading = null ): array
    {
        $paths    = app( CategoryPaths::class );
        $limit    = max( 1, min( self::MAX_LIMIT, $limit ) );
        $parentId = null;
        $nodes    = [];

        if ( null !== $parent && '' !== trim( (string) $parent ) ) {
            $key      = trim( (string) $parent );
            $parentId = ( $paths->bySlug( $key ) ?? ( ctype_digit( $key ) ? $paths->node( (int) $key ) : null ) )['id'] ?? null;
        }

        if ( null === $parent || '' === trim( (string) $parent ) || null !== $parentId ) {
            $nodes = array_slice( $paths->children( $parentId ), 0, $limit );
        }

        $counts = [];

        if ( $showCounts ) {
            try {
                $counts = self::counts( $nodes );
            } catch ( Throwable $exception ) {
                report( $exception );
                $showCounts = false;
            }
        }

        if ( $showImages ) {
            ProductImages::preload( array_column( $nodes, 'image_media_id' ) );
        }

        $tiles = [];

        foreach ( $nodes as $node ) {
            $tiles[] = [
                'id'    => $node['id'],
                'name'  => $node['name'],
                'url'   => $paths->url( $node['id'] ),
                'image' => $showImages ? ProductImages::media( $node['image_media_id'], $node['name'] ) : null,
                'count' => $counts[ $node['id'] ] ?? 0,
            ];
        }

        return [
            'tiles'      => $tiles,
            'columns'    => GridColumns::clamp( $columns ),
            'showCounts' => $showCounts,
            'showImages' => $showImages,
            'heading'    => null === $heading || '' === trim( $heading ) ? null : trim( $heading ),
        ];
    }

    /**
     * Product counts per tile, each including its whole sub-tree.
     *
     * @since 1.0.0
     *
     * @param  array<int, array{id: int}>  $nodes  The tiles' categories.
     *
     * @return array<int, int>
     */
    private static function counts( array $nodes ): array
    {
        if ( [] === $nodes ) {
            return [];
        }

        $paths   = app( CategoryPaths::class );
        $subtree = [];

        foreach ( $nodes as $node ) {
            $subtree[ $node['id'] ] = [ $node['id'], ...array_column( $paths->descendants( $node['id'] ), 'id' ) ];
        }

        return StorefrontCache::remember(
            StorefrontCache::key( 'category-counts', $subtree ),
            static fn (): array => self::countSubtrees( $subtree ),
        );
    }

    /**
     * Counts the visible products in each tile's sub-tree in one query.
     *
     * @since 1.0.0
     *
     * @param  array<int, array<int, int>>  $subtree  Tile id => the category ids under it (itself included).
     *
     * @return array<int, int>
     */
    private static function countSubtrees( array $subtree ): array
    {
        $category = new ProductCategory();
        $pivot    = $category->products()->getTable();
        $cases    = [];
        $bindings = [];

        foreach ( $subtree as $tile => $ids ) {
            $cases[]  = 'WHEN product_category_id IN (' . implode( ', ', array_fill( 0, count( $ids ), '?' ) ) . ') THEN ?';
            $bindings = [ ...$bindings, ...$ids, $tile ];
        }

        $visible = app( CatalogQuery::class )->builder( false )->select( ( new Product() )->qualifyColumn( 'id' ) );

        return $category->getConnection()->table( $pivot )
            ->whereIn( 'product_category_id', array_merge( ...array_values( $subtree ) ) )
            ->whereIn( 'product_id', $visible )
            ->selectRaw( 'CASE ' . implode( ' ', $cases ) . ' END as tile_id, COUNT(DISTINCT product_id) as products', $bindings )
            ->groupBy( 'tile_id' )
            ->pluck( 'products', 'tile_id' )
            ->mapWithKeys( static fn ( mixed $count, mixed $tile ): array => [ (int) $tile => (int) $count ] )
            ->all();
    }
}
