<?php

/**
 * A coupon code for the cart.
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
 * The cart page's coupon field, applying or removing `code`. The code is
 * trimmed; the engine judges whether it is valid.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class CartCouponRequest extends FormRequest
{
    /**
     * Anyone may use a coupon on their own cart.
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
            'code' => [ 'required', 'string', 'max:64' ],
        ];
    }

    /**
     * The validation messages (as the Livewire cart words them).
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => __( 'Enter a coupon code.' ),
            'code.string'   => __( 'That coupon code is not valid.' ),
            'code.max'      => __( 'That coupon code is not valid.' ),
        ];
    }

    /**
     * The trimmed code.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function code(): string
    {
        return trim( (string) $this->validated( 'code' ) );
    }

    /**
     * Trims the code before it is checked.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        $code = $this->input( 'code' );

        if ( is_string( $code ) ) {
            $this->merge( [ 'code' => trim( $code ) ] );
        }
    }
}
