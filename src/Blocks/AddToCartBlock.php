<?php

/**
 * Add-to-cart block block.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Blocks;

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\EcommerceStorefrontInertia\Registries\ProductFormRegistry;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;

/**
 * An "Add to cart" button for a product, with its options: the product's
 * purchase form (`{ product, form: { component, props }, showQuantity,
 * buttonText }`, the form as on the product page), or `form: null` for a
 * product that can't be bought online.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class AddToCartBlock extends ProductBlock
{
    /**
     * The longest button text, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_BUTTON_TEXT = 60;

    /**
     * The block's name after the namespace.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function slug(): string
    {
        return 'add-to-cart';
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
        return __( 'Add-to-Cart Button' );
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
        return __( 'An "Add to cart" button for a product, with its options.' );
    }

    /**
     * The purchase form makes the block an island.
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
     * Clamps the attributes, and the button text to
     * {@see self::MAX_BUTTON_TEXT} characters.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $attrs  Attributes.
     *
     * @return array<string, mixed>
     */
    public function validateAttrs( array $attrs ): array
    {
        $clean = parent::validateAttrs( $attrs );

        $clean['buttonText'] = mb_substr( $clean['buttonText'], 0, self::MAX_BUTTON_TEXT );

        return $clean;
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
            'showQuantity' => [ 'type' => 'boolean', 'default' => true, 'apControl' => [ 'label' => __( 'Show quantity' ) ] ],
            'buttonText'   => [ 'type' => 'string', 'default' => '', 'apControl' => [ 'control' => 'text', 'label' => __( 'Button text' ), 'help' => __( 'Leave empty for "Add to cart".' ) ] ],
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
        return 'cart';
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
        return [ __( 'product' ), __( 'buy' ), __( 'button' ) ];
    }

    /**
     * The product's purchase form, without the quantity stepper when the
     * block hides it.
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
        $form  = app( ProductFormRegistry::class )->for( $product );
        $props = null === $form ? null : $form->present();

        if ( null !== $props ) {
            // The block can hide the stepper, never bring back one the form leaves out (grouped).
            $props['showQuantity'] = $attrs['showQuantity'] && ( ! array_key_exists( 'showQuantity', $props ) || (bool) $props['showQuantity'] );
        }

        return [
            'product'      => [ 'id' => (int) $product->id, 'name' => (string) $product->name, 'url' => self::productUrl( $product ) ],
            'form'         => null === $form ? null : [ 'component' => $form->key(), 'props' => $props ],
            'showQuantity' => $attrs['showQuantity'],
            'buttonText'   => '' === $attrs['buttonText'] ? null : $attrs['buttonText'],
            'unavailable'  => null === $form ? __( 'This product can\'t be purchased online' ) : null,
        ];
    }

    /**
     * The product's name, linked, or why it can't be bought.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $props  The props.
     *
     * @return array{heading: string|null, items: array<int, array{label: string, url: string|null, detail: string|null}>}
     */
    protected function fallback( array $props ): array
    {
        return self::productFallback( $props, is_string( $props['unavailable'] ?? null ) ? $props['unavailable'] : null );
    }

    /**
     * The product page's URL, when the route exists.
     *
     * @since 1.0.0
     *
     * @param  Product  $product  The product.
     *
     * @return string|null
     */
    private static function productUrl( Product $product ): ?string
    {
        return StorefrontRoutes::has( 'product' )
            ? StorefrontRoutes::url( 'product', [ 'product' => $product->slug ] )
            : null;
    }
}
