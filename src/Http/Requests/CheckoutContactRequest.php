<?php

/**
 * Checkout contact step request.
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
 * Validates the checkout's contact step: the email (the checkout checks its format) and the marketing choice.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class CheckoutContactRequest extends FormRequest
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
            'email'             => [ 'nullable', 'string', 'max:1000' ],
            'marketing_consent' => [ 'sometimes', 'boolean' ],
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
            'email.string'              => __( 'Enter a valid email address.' ),
            'email.max'                 => __( 'Enter a valid email address.' ),
            'marketing_consent.boolean' => __( 'Something went wrong. Try again in a moment.' ),
        ];
    }
}
