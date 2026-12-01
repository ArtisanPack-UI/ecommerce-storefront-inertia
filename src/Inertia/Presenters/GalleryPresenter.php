<?php

/**
 * Gallery presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters;

use ArtisanPackUI\EcommerceStorefrontInertia\Support\ProductImages;

/**
 * The data ecommerce-storefront-livewire's `<x-artisanpack-ec-gallery>`
 * draws, as a `StorefrontGallery` prop: the product images (from
 * `ProductImages::gallery()` or `withVariants()`), each with a safe URL, its
 * srcset, the full-size image for the lightbox and its alt text (the product
 * name when it has none); the active image; and where the thumbnails sit.
 *
 * Images without a safe URL are dropped. The element ids the Livewire
 * component derives on the server are left to the React and Vue gallery.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class GalleryPresenter
{
    /**
     * Where the thumbnails can sit.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const THUMBNAIL_POSITIONS = [ 'bottom', 'start', 'end', 'none' ];

    /**
     * A gallery.
     *
     * @since 1.0.0
     *
     * @param  array<int, mixed>  $images      The images (`url`, `srcset`, `full`, `alt`, `width`, `height`, `key`, `media_id`).
     * @param  string             $name        The product name: the default alt text and the lightbox caption.
     * @param  int                $active      The image shown first.
     * @param  string             $thumbnails  `bottom`, `start`, `end` or `none`.
     * @param  bool               $zoom        Whether the main image opens the lightbox.
     *
     * @return array{name: string, items: array<int, array{key: string, mediaId: int|null, url: string, srcset: string|null, full: string, alt: string, width: int|null, height: int|null}>, active: int, thumbnails: string, zoom: bool}
     */
    public static function present( array $images, string $name, int $active = 0, string $thumbnails = 'bottom', bool $zoom = true ): array
    {
        $items = [];

        foreach ( $images as $index => $image ) {
            $url = is_array( $image ) ? ProductImages::safeUrl( $image['url'] ?? null ) : null;

            if ( null === $url ) {
                continue;
            }

            $items[] = [
                'key'     => is_string( $image['key'] ?? null ) && '' !== $image['key'] ? $image['key'] : 'image-' . $index,
                'mediaId' => is_int( $image['media_id'] ?? null ) ? $image['media_id'] : null,
                'url'     => $url,
                'srcset'  => ProductImages::safeSrcset( $image['srcset'] ?? null ),
                'full'    => ProductImages::safeUrl( $image['full'] ?? null ) ?? $url,
                'alt'     => is_string( $image['alt'] ?? null ) && '' !== $image['alt'] ? $image['alt'] : $name,
                'width'   => is_int( $image['width'] ?? null ) ? $image['width'] : null,
                'height'  => is_int( $image['height'] ?? null ) ? $image['height'] : null,
            ];
        }

        return [
            'name'       => $name,
            'items'      => $items,
            'active'     => max( 0, min( $active, count( $items ) - 1 ) ),
            'thumbnails' => in_array( $thumbnails, self::THUMBNAIL_POSITIONS, true ) ? $thumbnails : 'bottom',
            'zoom'       => $zoom,
        ];
    }
}
