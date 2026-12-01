<?php

/**
 * A product card's quick add.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests;

use ArtisanPackUI\Ecommerce\Services\StorefrontCartService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A quick add from a product card (catalog grids, related products):
 * `product_id` and an optional `quantity` (1 by default).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class QuickAddRequest extends FormRequest
{
    /**
     * Anyone may add to the cart (the storefront is public).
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
            'product_id' => [ 'required', 'integer', 'min:1' ],
            'quantity'   => [ 'nullable', 'integer', 'min:1', 'max:' . StorefrontCartService::MAX_LINE_QUANTITY ],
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
            'quantity.integer' => __( 'Enter a whole number.' ),
            'quantity.min'     => __( 'Add at least 1.' ),
            'quantity.max'     => __( 'You can add at most :max at once.', [ 'max' => StorefrontCartService::MAX_LINE_QUANTITY ] ),
        ];
    }
}
