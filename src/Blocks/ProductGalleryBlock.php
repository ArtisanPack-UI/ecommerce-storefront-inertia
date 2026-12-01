<?php

/**
 * Product gallery block block.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Blocks;

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\GalleryPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ProductImages;

/**
 * A product's images with thumbnails and zoom. Props:
 * `GalleryPresenter::present()`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class ProductGalleryBlock extends ProductBlock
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
        return 'product-gallery';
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
        return __( 'Product Gallery' );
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
        return __( 'A product\'s images with thumbnails and zoom.' );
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
            'thumbnails' => [
                'type'      => 'string',
                'enum'      => GalleryPresenter::THUMBNAIL_POSITIONS,
                'default'   => 'bottom',
                'apControl' => [ 'control' => 'select', 'label' => __( 'Thumbnails' ), 'options' => self::options( [
                    'bottom' => __( 'Below the image' ),
                    'start'  => __( 'Beside the image (start)' ),
                    'end'    => __( 'Beside the image (end)' ),
                    'none'   => __( 'Hidden' ),
                ] ) ],
            ],
            'zoom'       => [ 'type' => 'boolean', 'default' => true, 'apControl' => [ 'label' => __( 'Zoom on click' ) ] ],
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
        return 'format-gallery';
    }

    /**
     * The gallery's props.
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
        return GalleryPresenter::present( ProductImages::withVariants( $product ), (string) $product->name, 0, $attrs['thumbnails'], $attrs['zoom'] );
    }

    /**
     * The product's name.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $props  The props.
     *
     * @return array{heading: string|null, items: array<int, array{label: string, url: string|null, detail: string|null}>}
     */
    protected function fallback( array $props ): array
    {
        return [ 'heading' => null, 'items' => is_string( $props['name'] ?? null ) ? [ [ 'label' => $props['name'], 'url' => null, 'detail' => null ] ] : [] ];
    }
}
