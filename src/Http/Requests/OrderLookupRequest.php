<?php

/**
 * A guest order lookup.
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
 * The order lookup form: the `email` the order was placed with and its
 * `order_number`, both trimmed before they are checked.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class OrderLookupRequest extends FormRequest
{
    /**
     * Anyone may look an order up (the engine limits and locks out guesses).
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
            'email'        => [ 'required', 'string', 'email', 'max:255' ],
            'order_number' => [ 'required', 'string', 'max:50' ],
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
            'email.required'        => __( 'Enter the email address you used for the order.' ),
            'email.email'           => __( 'Enter a valid email address.' ),
            'email.max'             => __( 'Keep this under :max characters.' ),
            'order_number.required' => __( 'Enter the order number.' ),
            'order_number.max'      => __( 'Keep this under :max characters.' ),
        ];
    }

    /**
     * Trims both fields before validation.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        $this->merge( [
            'email'        => is_string( $this->input( 'email' ) ) ? trim( $this->input( 'email' ) ) : $this->input( 'email' ),
            'order_number' => is_string( $this->input( 'order_number' ) ) ? trim( $this->input( 'order_number' ) ) : $this->input( 'order_number' ),
        ] );
    }
}
