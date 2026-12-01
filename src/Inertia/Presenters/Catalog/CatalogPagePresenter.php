<?php

/**
 * Catalog, category and tag page headers.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\Catalog;

use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\Ecommerce\Models\ProductTag;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CategoryPaths;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ProductImages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\SafeHtml;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;

/**
 * What the catalog, category and tag pages draw above the listing: the
 * title, breadcrumbs, and for a category its description, image and
 * sub-categories (ecommerce-storefront-livewire's catalog page,
 * `Catalog\CategoryShow` and `Catalog\TagShow`).
 *
 * Breadcrumbs are `{ label, url }`; the current page's has no URL.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class CatalogPagePresenter
{
    /**
     * The catalog page's header (`StorefrontCatalogHeader`).
     *
     * @since 1.0.0
     *
     * @return array{title: string, description: string|null, breadcrumbs: array<int, array{label: string, url: string|null}>}
     */
    public static function catalog(): array
    {
        $description = config( 'artisanpack.ecommerce-storefront-inertia.catalog.description' );

        return [
            'title'       => __( 'All products' ),
            'description' => is_string( $description ) && '' !== trim( $description ) ? $description : null,
            'breadcrumbs' => [
                ...self::shop(),
                [ 'label' => __( 'All products' ), 'url' => null ],
            ],
        ];
    }

    /**
     * A category page's header (`StorefrontCategoryHeader`).
     *
     * The description is the category's HTML, cleaned by {@see SafeHtml}.
     *
     * @since 1.0.0
     *
     * @param  ProductCategory  $category  The category.
     *
     * @return array<string, mixed>
     */
    public static function category( ProductCategory $category ): array
    {
        $paths = app( CategoryPaths::class );
        $id    = (int) $category->id;
        $items = self::shop();

        foreach ( $paths->ancestry( $id ) as $node ) {
            $items[] = [ 'label' => $node['name'], 'url' => $node['id'] === $id ? null : $paths->url( $node['id'] ) ];
        }

        return [
            'id'            => $id,
            'name'          => (string) $category->name,
            'url'           => $paths->url( $id ),
            'description'   => SafeHtml::clean( $category->description ),
            'image'         => self::image( null === $category->image_media_id ? null : (int) $category->image_media_id, (string) $category->name ),
            'breadcrumbs'   => $items,
            'subcategories' => array_map( static fn ( array $node ): array => [
                'id'   => $node['id'],
                'name' => $node['name'],
                'url'  => $paths->url( $node['id'] ),
            ], $paths->children( $id ) ),
        ];
    }

    /**
     * A tag page's header (`StorefrontTagHeader`).
     *
     * @since 1.0.0
     *
     * @param  ProductTag  $tag  The tag.
     *
     * @return array{id: int, name: string, breadcrumbs: array<int, array{label: string, url: string|null}>}
     */
    public static function tag( ProductTag $tag ): array
    {
        $shop = self::shop();

        return [
            'id'          => (int) $tag->id,
            'name'        => (string) $tag->name,
            'breadcrumbs' => [] === $shop ? [] : [ ...$shop, [ 'label' => (string) $tag->name, 'url' => null ] ],
        ];
    }

    /**
     * The "Shop" breadcrumb, when the catalog route is registered.
     *
     * @since 1.0.0
     *
     * @return array<int, array{label: string, url: string}>
     */
    private static function shop(): array
    {
        return StorefrontRoutes::has( 'catalog' ) ? [ [ 'label' => __( 'Shop' ), 'url' => StorefrontRoutes::url( 'catalog' ) ] ] : [];
    }

    /**
     * The category's hero image, sized for its 1200×800 slot, or null.
     *
     * @since 1.0.0
     *
     * @param  int|null  $mediaId  The media id.
     * @param  string    $alt      The alt text.
     *
     * @return array{url: string, srcset: string|null, alt: string, width: int, height: int}|null
     */
    private static function image( ?int $mediaId, string $alt ): ?array
    {
        $image = ProductImages::media( $mediaId, $alt );

        if ( null === $image ) {
            return null;
        }

        $size = ProductImages::dimensions( $image, 1200, 800 );

        return [
            'url'    => (string) $image['url'],
            'srcset' => isset( $image['srcset'] ) ? (string) $image['srcset'] : null,
            'alt'    => (string) $image['alt'],
            'width'  => $size['width'],
            'height' => $size['height'],
        ];
    }
}
