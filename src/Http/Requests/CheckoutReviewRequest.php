<?php

/**
 * Checkout review step request.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests;

use ArtisanPackUI\EcommerceStorefrontInertia\Support\CheckoutFlow;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the shape of the checkout's review step; the checkout checks the note's length, the terms and the account.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class CheckoutReviewRequest extends FormRequest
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
            'note'           => [ 'nullable', 'string', 'max:100000' ],
            'accept_terms'   => [ 'sometimes', 'boolean' ],
            'create_account' => [ 'sometimes', 'boolean' ],
            'password'       => [ 'nullable', 'string', 'max:255' ],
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
            'note.string'     => __( 'Keep your note to :max characters or fewer.', [ 'max' => CheckoutFlow::NOTE_MAX_LENGTH ] ),
            'note.max'        => __( 'Keep your note to :max characters or fewer.', [ 'max' => CheckoutFlow::NOTE_MAX_LENGTH ] ),
            'password.string' => __( 'Choose a password for your account.' ),
            'password.max'    => __( 'Choose a password for your account.' ),
        ];
    }
}
