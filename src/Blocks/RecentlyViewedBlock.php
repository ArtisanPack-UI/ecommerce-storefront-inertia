<?php

/**
 * Recently viewed block block.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Blocks;

use ArtisanPackUI\Ecommerce\Registries\SatelliteRegistry;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\RecentlyViewedPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\GridColumns;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontContext;

/**
 * The products the shopper looked at last, registered only with the
 * recently-viewed satellite. Props: `RecentlyViewedPresenter::present()`
 * (an empty list when the shopper has no history; the client hides it).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class RecentlyViewedBlock extends StorefrontBlock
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
        return 'recently-viewed';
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
        return __( 'Recently Viewed' );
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
        return __( 'The products the shopper looked at last.' );
    }

    /**
     * Only with the recently-viewed satellite installed and active.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function available(): bool
    {
        $satellites = app( SatelliteRegistry::class );

        return $satellites->has( RecentlyViewedPresenter::SATELLITE ) && $satellites->isActive( RecentlyViewedPresenter::SATELLITE );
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
            'limit'   => [ 'type' => 'number', 'default' => 4, 'apControl' => [ 'control' => 'range', 'label' => __( 'Number of products' ), 'min' => 1, 'max' => 12 ] ],
            'columns' => [ 'type' => 'number', 'default' => 4, 'apControl' => [ 'control' => 'range', 'label' => __( 'Columns' ), 'min' => GridColumns::MIN, 'max' => GridColumns::MAX ] ],
            'heading' => [ 'type' => 'string', 'default' => '', 'apControl' => [ 'control' => 'text', 'label' => __( 'Heading' ) ] ],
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
        return 'backup';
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
        return [ __( 'history' ) ];
    }

    /**
     * The history's props, leaving out the page's product.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $attrs  Clamped attributes.
     *
     * @return array<string, mixed>|null
     */
    protected function props( array $attrs ): ?array
    {
        return RecentlyViewedPresenter::present(
            app( StorefrontContext::class )->product(),
            $attrs['limit'],
            $attrs['columns'],
            '' === $attrs['heading'] ? null : $attrs['heading'],
        );
    }
}
