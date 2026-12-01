<?php

/**
 * Checkout shipping step request.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the shipping rate the shopper chose.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class CheckoutShippingRequest extends FormRequest
{
    /**
     * Anyone with a cart may check out; the checkout checks the cart.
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
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'rate' => [ 'required', 'string', 'max:255' ],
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
            'rate.required' => __( 'Choose a shipping option.' ),
            'rate.string'   => __( 'Choose a shipping option.' ),
            'rate.max'      => __( 'Choose a shipping option.' ),
        ];
    }
}
