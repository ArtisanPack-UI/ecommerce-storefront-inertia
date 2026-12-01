<?php

/**
 * Product grid block block.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Blocks;

use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\Catalog\ProductGridPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\GridColumns;

/**
 * A grid of products: newest, featured, on sale, from a category or tag,
 * or hand-picked. Props: `ProductGridPresenter::present()`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class ProductGridBlock extends StorefrontBlock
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
        return 'product-grid';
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
        return __( 'Product Grid' );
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
        return __( 'A grid of products: newest, featured, on sale, from a category or tag, or hand-picked.' );
    }

    /**
     * Quick add makes the grid an island.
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
     * The block's attributes.
     *
     * @since 1.0.0
     *
     * @return array<string, array<string, mixed>>
     */
    public function attributes(): array
    {
        return [
            'source'        => [
                'type'      => 'string',
                'enum'      => ProductGridPresenter::SOURCES,
                'default'   => 'newest',
                'apControl' => [ 'control' => 'select', 'label' => __( 'Products' ), 'options' => self::options( [
                    'newest'      => __( 'Newest' ),
                    'featured'    => __( 'Featured' ),
                    'on_sale'     => __( 'On sale' ),
                    'category'    => __( 'From a category' ),
                    'tag'         => __( 'With a tag' ),
                    'hand_picked' => __( 'Hand-picked' ),
                ] ) ],
            ],
            'category'      => [ 'type' => 'string', 'default' => '', 'apControl' => [ 'control' => 'text', 'label' => __( 'Category slug' ), 'help' => __( 'For "From a category". Sub-categories are included.' ) ] ],
            'tag'           => [ 'type' => 'string', 'default' => '', 'apControl' => [ 'control' => 'text', 'label' => __( 'Tag slug' ), 'help' => __( 'For "With a tag".' ) ] ],
            'ids'           => [ 'type' => 'string', 'default' => '', 'apControl' => [ 'control' => 'text', 'label' => __( 'Product IDs' ), 'help' => __( 'For "Hand-picked": IDs separated by commas, in the order to show them.' ) ] ],
            'sort'          => [
                'type'      => 'string',
                'enum'      => ProductGridPresenter::SORTS,
                'default'   => 'newest',
                'apControl' => [ 'control' => 'select', 'label' => __( 'Sort by' ), 'help' => __( 'Not used for "Newest" or "Hand-picked".' ), 'options' => self::options( [
                    'newest'     => __( 'Newest' ),
                    'price'      => __( 'Price: low to high' ),
                    '-price'     => __( 'Price: high to low' ),
                    'popularity' => __( 'Most popular' ),
                    'rating'     => __( 'Top rated' ),
                    'name'       => __( 'Name' ),
                ] ) ],
            ],
            'limit'         => [ 'type' => 'number', 'default' => 8, 'apControl' => [ 'control' => 'range', 'label' => __( 'Number of products' ), 'min' => 1, 'max' => ProductGridPresenter::MAX_LIMIT ] ],
            'columns'       => [ 'type' => 'number', 'default' => 4, 'apControl' => [ 'control' => 'range', 'label' => __( 'Columns' ), 'min' => GridColumns::MIN, 'max' => GridColumns::MAX ] ],
            'showPrice'     => [ 'type' => 'boolean', 'default' => true, 'apControl' => [ 'label' => __( 'Show price' ) ] ],
            'showRating'    => [ 'type' => 'boolean', 'default' => true, 'apControl' => [ 'label' => __( 'Show rating' ) ] ],
            'showAddToCart' => [ 'type' => 'boolean', 'default' => true, 'apControl' => [ 'label' => __( 'Show "Add to cart"' ) ] ],
            'heading'       => [ 'type' => 'string', 'default' => '', 'apControl' => [ 'control' => 'text', 'label' => __( 'Heading' ) ] ],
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
        return 'grid-view';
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
        return [ __( 'products' ), __( 'featured' ), __( 'sale' ) ];
    }

    /**
     * The grid's props.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $attrs  Clamped attributes.
     *
     * @return array<string, mixed>|null
     */
    protected function props( array $attrs ): ?array
    {
        return ProductGridPresenter::present( [
            'source'        => $attrs['source'],
            'category'      => $attrs['category'],
            'tag'           => $attrs['tag'],
            'ids'           => array_map( 'intval', array_filter( array_map( 'trim', explode( ',', (string) $attrs['ids'] ) ), 'ctype_digit' ) ),
            'sort'          => $attrs['sort'],
            'limit'         => $attrs['limit'],
            'columns'       => $attrs['columns'],
            'showPrice'     => $attrs['showPrice'],
            'showRating'    => $attrs['showRating'],
            'showAddToCart' => $attrs['showAddToCart'],
            'heading'       => '' === $attrs['heading'] ? null : $attrs['heading'],
        ] );
    }
}
