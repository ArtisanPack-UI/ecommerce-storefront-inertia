<?php

/**
 * The shopper's answer to the cart merge prompt.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests;

use ArtisanPackUI\Ecommerce\ValueObjects\CartMergeResolution;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * How to combine a guest cart with the account's cart in another
 * currency: `resolution`, one of the engine's `CartMergeResolution`
 * values. Only a signed-in shopper can answer.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class ResolveCartMergeRequest extends FormRequest
{
    /**
     * Only a signed-in shopper has carts to combine.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return null !== $this->user();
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
            'resolution' => [ 'required', 'string', Rule::enum( CartMergeResolution::class ) ],
        ];
    }

    /**
     * The chosen resolution.
     *
     * @since 1.0.0
     *
     * @return CartMergeResolution
     */
    public function resolution(): CartMergeResolution
    {
        return CartMergeResolution::from( (string) $this->validated( 'resolution' ) );
    }
}
