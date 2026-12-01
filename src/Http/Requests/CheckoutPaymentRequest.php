<?php

/**
 * Checkout payment request.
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
 * Validates what a payment driver (or "Place order") sends: the payment session it confirmed and the action token the payment step gave it.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class CheckoutPaymentRequest extends FormRequest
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
            'reference' => [ 'nullable', 'string', 'max:255' ],
            'token'     => [ 'nullable', 'string', 'max:255' ],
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
            'reference.string' => __( 'That payment doesn\'t belong to this checkout. Try again.' ),
            'reference.max'    => __( 'That payment doesn\'t belong to this checkout. Try again.' ),
            'token.string'     => __( 'This page has expired.' ),
            'token.max'        => __( 'This page has expired.' ),
        ];
    }

    /**
     * The payment session the driver confirmed.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function reference(): string
    {
        return trim( (string) ( $this->validated( 'reference' ) ?? '' ) );
    }

    /**
     * The action token.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function token(): string
    {
        return (string) ( $this->validated( 'token' ) ?? '' );
    }
}
