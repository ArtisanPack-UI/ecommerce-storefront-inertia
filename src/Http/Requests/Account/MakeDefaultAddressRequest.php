<?php

/**
 * Default address form request.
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
 * Validates "Use for shipping" / "Use for billing": `type` is `shipping`
 * or `billing`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class MakeDefaultAddressRequest extends FormRequest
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
            'type' => [ 'required', 'string', 'in:shipping,billing' ],
        ];
    }
}
