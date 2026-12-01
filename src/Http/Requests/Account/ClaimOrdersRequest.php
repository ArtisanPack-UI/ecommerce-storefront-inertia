<?php

/**
 * Order claim form request.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the claim form: a guest order's number (up to 50 characters)
 * and the postcode it was shipped to (up to 20), both trimmed.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class ClaimOrdersRequest extends FormRequest
{
    /**
     * Whether the shopper may send this (the route already needs a signed-in user).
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
            'order_number' => [ 'required', 'string', 'max:50' ],
            'postal_code'  => [ 'required', 'string', 'max:20' ],
        ];
    }

    /**
     * The error messages.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'order_number.required' => __( 'Enter the order number.' ),
            'order_number.string'   => __( 'Enter the order number.' ),
            'order_number.max'      => __( 'Keep this under :max characters.' ),
            'postal_code.required'  => __( 'Enter the postcode the order was shipped to.' ),
            'postal_code.string'    => __( 'Enter the postcode the order was shipped to.' ),
            'postal_code.max'       => __( 'Keep this under :max characters.' ),
        ];
    }

    /**
     * Trims the fields before they are checked.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        foreach ( [ 'order_number', 'postal_code' ] as $field ) {
            if ( is_string( $this->input( $field ) ) ) {
                $this->merge( [ $field => trim( $this->input( $field ) ) ] );
            }
        }
    }
}
