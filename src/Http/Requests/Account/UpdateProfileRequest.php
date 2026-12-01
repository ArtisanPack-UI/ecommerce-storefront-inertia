<?php

/**
 * Account profile form request.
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
 * Validates the profile form: first and last name (up to 255 characters),
 * a phone number of digits, spaces and `+ ( ) - .` (up to 50), and the
 * marketing consent. The names and phone are trimmed.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class UpdateProfileRequest extends FormRequest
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
            'first_name'        => [ 'present', 'nullable', 'string', 'max:255' ],
            'last_name'         => [ 'present', 'nullable', 'string', 'max:255' ],
            'phone'             => [ 'present', 'nullable', 'string', 'max:50', 'regex:/^[0-9+().\-\s]*$/' ],
            'accepts_marketing' => [ 'present', 'boolean' ],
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
            'first_name.max' => __( 'Keep this under :max characters.' ),
            'last_name.max'  => __( 'Keep this under :max characters.' ),
            'phone.max'      => __( 'Keep this under :max characters.' ),
            'phone.regex'    => __( 'Use only numbers, spaces, and + ( ) - .' ),
        ];
    }

    /**
     * The profile to save.
     *
     * @since 1.0.0
     *
     * @return array{first_name: string, last_name: string, phone: string, accepts_marketing: bool}
     */
    public function profile(): array
    {
        $text = fn ( string $key ): string => is_string( $this->validated( $key ) ) ? trim( $this->validated( $key ) ) : '';

        return [
            'first_name'        => $text( 'first_name' ),
            'last_name'         => $text( 'last_name' ),
            'phone'             => $text( 'phone' ),
            'accepts_marketing' => true === filter_var( $this->validated( 'accepts_marketing', false ), FILTER_VALIDATE_BOOLEAN ),
        ];
    }
}
