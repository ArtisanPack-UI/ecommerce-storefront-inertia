<?php

/**
 * Category grid block block.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Blocks;

use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\CategoryGridPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\GridColumns;

/**
 * Shop by category: category tiles with images and product counts.
 * Props: `CategoryGridPresenter::present()`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class CategoryGridBlock extends StorefrontBlock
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
        return 'category-grid';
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
        return __( 'Category Grid' );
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
        return __( 'Shop by category: category tiles with images and product counts.' );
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
            'parent'     => [ 'type' => 'string', 'default' => '', 'apControl' => [ 'control' => 'text', 'label' => __( 'Parent category slug' ), 'help' => __( 'Show this category\'s sub-categories. Leave empty for the top-level categories.' ) ] ],
            'limit'      => [ 'type' => 'number', 'default' => 6, 'apControl' => [ 'control' => 'range', 'label' => __( 'Number of categories' ), 'min' => 1, 'max' => CategoryGridPresenter::MAX_LIMIT ] ],
            'columns'    => [ 'type' => 'number', 'default' => 3, 'apControl' => [ 'control' => 'range', 'label' => __( 'Columns' ), 'min' => GridColumns::MIN, 'max' => GridColumns::MAX ] ],
            'showCounts' => [ 'type' => 'boolean', 'default' => true, 'apControl' => [ 'label' => __( 'Show product counts' ) ] ],
            'showImages' => [ 'type' => 'boolean', 'default' => true, 'apControl' => [ 'label' => __( 'Show images' ) ] ],
            'heading'    => [ 'type' => 'string', 'default' => '', 'apControl' => [ 'control' => 'text', 'label' => __( 'Heading' ) ] ],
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
        return 'category';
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
        return [ __( 'categories' ) ];
    }

    /**
     * What an editor preview says when there are no categories.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function emptyMessage(): string
    {
        return __( 'No categories to show. Check the parent category slug.' );
    }

    /**
     * The tiles' props, or null without tiles.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $attrs  Clamped attributes.
     *
     * @return array<string, mixed>|null
     */
    protected function props( array $attrs ): ?array
    {
        $grid = CategoryGridPresenter::present(
            '' === $attrs['parent'] ? null : $attrs['parent'],
            $attrs['limit'],
            $attrs['columns'],
            $attrs['showCounts'],
            $attrs['showImages'],
            '' === $attrs['heading'] ? null : $attrs['heading'],
        );

        return [] === $grid['tiles'] ? null : $grid;
    }

    /**
     * The tiles as links.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $props  The props.
     *
     * @return array{heading: string|null, items: array<int, array{label: string, url: string|null, detail: string|null}>}
     */
    protected function fallback( array $props ): array
    {
        $items = [];

        foreach ( is_array( $props['tiles'] ?? null ) ? $props['tiles'] : [] as $tile ) {
            $items[] = [
                'label'  => (string) ( $tile['name'] ?? '' ),
                'url'    => is_string( $tile['url'] ?? null ) ? $tile['url'] : null,
                'detail' => ( $props['showCounts'] ?? false ) && is_int( $tile['count'] ?? null )
                    ? trans_choice( ':count product|:count products', $tile['count'], [ 'count' => $tile['count'] ] )
                    : null,
            ];
        }

        return [ 'heading' => is_string( $props['heading'] ?? null ) ? $props['heading'] : null, 'items' => $items ];
    }
}
