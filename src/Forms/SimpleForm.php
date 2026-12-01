<?php

/**
 * The simple product purchase form.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Forms;

/**
 * A quantity and "Add to cart", for a simple product.
 *
 * Ported from ecommerce-storefront-livewire's `SimpleForm`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class SimpleForm extends PurchaseForm
{
    /**
     * The form's own props: none beyond the shared ones.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  Page state.
     *
     * @return array<string, mixed>
     */
    public function props( array $state = [] ): array
    {
        return [];
    }
}
