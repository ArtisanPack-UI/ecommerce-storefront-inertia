<?php

/**
 * A back-in-stock signup.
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
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The "Notify me" signup on a sold-out product: an email address (a
 * signed-in shopper's own, whatever is sent) and, for a variable product,
 * the chosen `variant_id` / `selected` values.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class BackInStockRequest extends FormRequest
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
     * Anyone may sign up (the storefront is public).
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
     * The validation rules.
     *
     * @since 1.0.0
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'email'      => [ 'required', 'string', 'email:rfc', 'max:254' ],
            'variant_id' => [ 'nullable' ],
            'selected'   => [ 'nullable', 'array' ],
        ];
    }

    /**
     * The validation messages.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => __( 'Enter your email address.' ),
            'email.email'    => __( 'Enter an email address like name@example.com.' ),
            'email.max'      => __( 'Enter an email address like name@example.com.' ),
        ];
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
     * Uses a signed-in shopper's own email, trimmed.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        $own   = app( StorefrontCart::class )->customer()?->email ?? $this->user()?->email ?? null;
        $typed = $this->input( 'email' );

        if ( is_string( $own ) && '' !== trim( $own ) ) {
            $this->merge( [ 'email' => trim( $own ) ] );

            return;
        }

        // A non-string email (an array) is left for the rules to refuse.
        if ( is_string( $typed ) || null === $typed ) {
            $this->merge( [ 'email' => trim( (string) $typed ) ] );
        }
    }
}
