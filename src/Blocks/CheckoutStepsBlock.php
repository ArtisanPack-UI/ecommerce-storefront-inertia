<?php

/**
 * Checkout steps block block.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Blocks;

use ArtisanPackUI\EcommerceStorefrontInertia\Support\CheckoutLayout;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CheckoutSteps;

/**
 * The checkout: contact, address, shipping, payment, and review. Props:
 * `{ layout, layoutOverride, steps }`: the layout the block resolves
 * (the store's, or the block's override), and the core steps. On the
 * checkout page the client renders the page's own checkout in that
 * layout; elsewhere (and in the editor) it previews the steps.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class CheckoutStepsBlock extends StorefrontBlock
{
    /**
     * The `layout` value that follows the store's setting.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const STORE_LAYOUT = 'store';

    /**
     * The block's name after the namespace.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function slug(): string
    {
        return 'checkout-steps';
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
        return __( 'Checkout Steps' );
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
        return __( 'The checkout: contact, address, shipping, payment, and review.' );
    }

    /**
     * The checkout is an island.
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
            'layout' => [
                'type'      => 'string',
                'enum'      => [ self::STORE_LAYOUT, CheckoutLayout::MULTI_STEP, CheckoutLayout::SINGLE_PAGE ],
                'default'   => self::STORE_LAYOUT,
                'apControl' => [ 'control' => 'select', 'label' => __( 'Layout' ), 'options' => self::options( [
                    self::STORE_LAYOUT          => __( 'Store setting' ),
                    CheckoutLayout::MULTI_STEP  => __( 'Multi-step' ),
                    CheckoutLayout::SINGLE_PAGE => __( 'Single page' ),
                ] ) ],
            ],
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
        return 'money-alt';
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
        return [ __( 'checkout' ), __( 'payment' ) ];
    }

    /**
     * The layout and the core steps.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $attrs  Clamped attributes.
     *
     * @return array<string, mixed>|null
     */
    protected function props( array $attrs ): ?array
    {
        $override = self::STORE_LAYOUT === $attrs['layout'] ? '' : $attrs['layout'];

        return [
            'layout'         => CheckoutLayout::resolve( $override ),
            'layoutOverride' => '' === $override ? null : $override,
            'steps'          => array_values( array_map(
                static fn ( array $step ): array => [ 'key' => $step['key'], 'label' => $step['label'] ],
                CheckoutSteps::core( true ),
            ) ),
        ];
    }

    /**
     * The steps, in order.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $props  The props.
     *
     * @return array{heading: string|null, items: array<int, array{label: string, url: string|null, detail: string|null}>}
     */
    protected function fallback( array $props ): array
    {
        return [
            'heading' => null,
            'items'   => array_map( static fn ( array $step ): array => [ 'label' => (string) $step['label'], 'url' => null, 'detail' => null ], is_array( $props['steps'] ?? null ) ? $props['steps'] : [] ),
        ];
    }
}
