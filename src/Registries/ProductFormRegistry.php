<?php

/**
 * Product purchase form registry.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Registries;

use ArtisanPackUI\Ecommerce\Contracts\ProvidesStorefrontOptions;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\EcommerceStorefrontInertia\Forms\PurchaseForm;
use InvalidArgumentException;

/**
 * Maps a product type to the purchase form the product page shows.
 *
 * The Inertia counterpart of ecommerce-storefront-livewire's
 * `ProductFormRegistry`: each entry is the server half of a form, a
 * {@see PurchaseForm} subclass that builds the form's props and turns a
 * submission into cart lines. The client half is the React or Vue
 * component registered under the same key in `-core`'s `productForms`
 * registry; the product page's `form.component` prop names that key.
 *
 * Core forms: `simple`, `variable`, `grouped`, `bundled` and `digital`. A
 * product type with no form of its own that provides storefront options
 * (`ProvidesStorefrontOptions`) falls back to the `options` form.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class ProductFormRegistry
{
    /**
     * The key of the fallback form for product types with storefront options.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const OPTIONS_FORM = 'options';

    /**
     * Registered forms: product type key => form class.
     *
     * @since 1.0.0
     *
     * @var array<string, class-string<PurchaseForm>>
     */
    protected array $forms = [];

    /**
     * Registers (or replaces) the form for a product type.
     *
     * @since 1.0.0
     *
     * @param  string                      $typeKey  The product type key, also the client component key.
     * @param  class-string<PurchaseForm>  $form     The form class.
     *
     * @throws InvalidArgumentException When the key is empty or the class isn't a purchase form.
     *
     * @return void
     */
    public function register( string $typeKey, string $form ): void
    {
        if ( '' === trim( $typeKey ) || ! is_subclass_of( $form, PurchaseForm::class ) ) {
            throw new InvalidArgumentException( 'A product form needs a product type key and a PurchaseForm class.' );
        }

        $this->forms[ $typeKey ] = $form;
    }

    /**
     * Whether a product type has a form.
     *
     * @since 1.0.0
     *
     * @param  string  $typeKey  The product type key.
     *
     * @return bool
     */
    public function has( string $typeKey ): bool
    {
        return isset( $this->forms[ $typeKey ] );
    }

    /**
     * Every registered form.
     *
     * @since 1.0.0
     *
     * @return array<string, class-string<PurchaseForm>>
     */
    public function all(): array
    {
        return $this->forms;
    }

    /**
     * The key of the form a product uses, or null when it has none.
     *
     * @since 1.0.0
     *
     * @param  Product  $product  The product.
     *
     * @return string|null
     */
    public function keyFor( Product $product ): ?string
    {
        if ( $product->typeIsMissing() ) {
            return null;
        }

        $type = (string) $product->type;

        if ( isset( $this->forms[ $type ] ) ) {
            return $type;
        }

        return $product->productType() instanceof ProvidesStorefrontOptions && isset( $this->forms[ self::OPTIONS_FORM ] )
            ? self::OPTIONS_FORM
            : null;
    }

    /**
     * The form a product uses, or null when it has none.
     *
     * @since 1.0.0
     *
     * @param  Product  $product  The product.
     *
     * @return PurchaseForm|null
     */
    public function for( Product $product ): ?PurchaseForm
    {
        $key = $this->keyFor( $product );

        if ( null === $key ) {
            return null;
        }

        $class = $this->forms[ $key ];

        return new $class( $product, $key );
    }
}
