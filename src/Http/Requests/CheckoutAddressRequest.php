<?php

/**
 * Checkout address step request.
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
 * Validates the shape of the checkout's address step; the addresses themselves are checked by `Support\AddressInput`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class CheckoutAddressRequest extends FormRequest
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
            'shipping'                 => [ 'nullable', 'array' ],
            'billing'                  => [ 'nullable', 'array' ],
            'billing_same_as_shipping' => [ 'sometimes', 'boolean' ],
            'saved_shipping'           => [ 'nullable', 'string', 'max:20' ],
            'saved_billing'            => [ 'nullable', 'string', 'max:20' ],
            'save_to_address_book'     => [ 'sometimes', 'boolean' ],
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
            'shipping.array' => __( 'Enter the street address.' ),
            'billing.array'  => __( 'Enter the street address.' ),
        ];
    }
}
