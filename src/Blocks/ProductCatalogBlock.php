<?php

/**
 * Product catalog block block.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Blocks;

use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\Catalog\CatalogListing;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\Catalog\CatalogPagePresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontContext;

/**
 * The products of the page the block is on (the catalog, a category, a
 * tag, or search results) with filters, sorting, and pages.
 *
 * On a storefront listing page the page's own `header` and `listing` props
 * are the block's data, so its props only name the page and the heading
 * level (`{ page, headingLevel, header: null, listing: null }`). Anywhere
 * else it presents the whole catalog (`header` and `listing` filled in).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class ProductCatalogBlock extends StorefrontBlock
{
    /**
     * The listing pages whose own props the block reads.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const LISTING_PAGES = [ 'catalog', 'category', 'tag', 'search' ];

    /**
     * The block's name after the namespace.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function slug(): string
    {
        return 'product-catalog';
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
        return __( 'Product Catalog' );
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
        return __( 'The products of the page this block is on (the catalog, a category, a tag, or search results) with filters, sorting, and pages.' );
    }

    /**
     * Filters and quick add make the catalog an island.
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
     * No attributes.
     *
     * @since 1.0.0
     *
     * @return array<string, array<string, mixed>>
     */
    public function attributes(): array
    {
        return [];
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
        return 'archive';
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
        return [ __( 'catalog' ), __( 'archive' ), __( 'category' ), __( 'search' ) ];
    }

    /**
     * Which listing the block shows. A category or tag page that fell back
     * to the shop's template already has that template's `<h1>`, so its
     * title steps down to `<h2>`.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $attrs  Clamped attributes.
     *
     * @return array<string, mixed>|null
     */
    protected function props( array $attrs ): ?array
    {
        $context = app( StorefrontContext::class );
        $page    = $context->page();

        if ( in_array( $page, self::LISTING_PAGES, true ) ) {
            $subject = $context->category() ?? $context->tag();

            return [
                'page'         => $page,
                'headingLevel' => in_array( $page, [ 'category', 'tag' ], true ) && 'product-archive' === StorefrontTemplates::resolved( $page, $subject ) ? 2 : 1,
                'header'       => null,
                'listing'      => null,
            ];
        }

        return [
            'page'         => 'catalog',
            'headingLevel' => 1,
            'header'       => CatalogPagePresenter::catalog(),
            'listing'      => ( new CatalogListing( [], request()->query() ) )->props(),
        ];
    }

    /**
     * The listed products, when the block carries them.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $props  The props.
     *
     * @return array{heading: string|null, items: array<int, array{label: string, url: string|null, detail: string|null}>}
     */
    protected function fallback( array $props ): array
    {
        $listing = is_array( $props['listing'] ?? null ) ? $props['listing'] : [];

        return [
            'heading' => is_string( $props['header']['title'] ?? null ) ? $props['header']['title'] : null,
            'items'   => self::productItems( is_array( $listing['products'] ?? null ) ? $listing['products'] : [] ),
        ];
    }
}
