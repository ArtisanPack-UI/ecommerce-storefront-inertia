<?php

/**
 * A product page purchase form submission.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests;

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\EcommerceStorefrontInertia\Forms\PurchaseForm;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\ProductPagePresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Registries\ProductFormRegistry;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a purchase form submission against the rules of the form the
 * product uses (`Registries\ProductFormRegistry`), so each form keeps the
 * Livewire form's rules and messages. A hidden product, one whose type is
 * uninstalled and one without a form are a 404.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class AddToCartRequest extends FormRequest
{
    /**
     * The resolved form.
     *
     * @since 1.0.0
     *
     * @var PurchaseForm|null
     */
    protected ?PurchaseForm $purchaseForm = null;

    /**
     * Anyone may add to the cart (the storefront is public).
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The form's rules.
     *
     * @since 1.0.0
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return $this->purchaseForm()->rules( $this->all() );
    }

    /**
     * The form's messages.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->purchaseForm()->messages( $this->all() );
    }

    /**
     * The form's attribute names.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->purchaseForm()->attributes( $this->all() );
    }

    /**
     * The form of the product in the route.
     *
     * @since 1.0.0
     *
     * @return PurchaseForm
     */
    public function purchaseForm(): PurchaseForm
    {
        if ( null !== $this->purchaseForm ) {
            return $this->purchaseForm;
        }

        $slug    = $this->route( 'product' );
        $product = is_string( $slug ) ? ProductPagePresenter::find( $slug ) : null;
        $form    = $product instanceof Product ? app( ProductFormRegistry::class )->for( $product ) : null;

        abort_if( null === $form, 404 );

        return $this->purchaseForm = $form;
    }

    /**
     * Lets the form fill in what the submission left out.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        $this->replace( $this->purchaseForm()->prepare( $this->all() ) );
    }
}
