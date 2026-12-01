<?php

/**
 * Currency switch request.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests;

use ArtisanPackUI\Ecommerce\Services\StoreCurrencies;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The currency switcher's choice: one of the store's enabled currencies
 * (the engine's `StoreCurrencies`). Anything else is refused with the
 * Livewire switcher's message, "Choose one of the listed currencies."
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class SwitchCurrencyRequest extends FormRequest
{
    /**
     * Anyone may switch (the storefront is public).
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
            'currency' => [ 'required', 'string', 'max:10' ],
        ];
    }

    /**
     * Refuses a currency the store doesn't sell in.
     *
     * @since 1.0.0
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function ( Validator $validator ): void {
                if ( $validator->errors()->has( 'currency' ) ) {
                    return;
                }

                if ( ! app( StoreCurrencies::class )->isEnabled( $this->currency() ) ) {
                    $validator->errors()->add( 'currency', __( 'Choose one of the listed currencies.' ) );
                }
            },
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
            'currency.required' => __( 'Choose one of the listed currencies.' ),
            'currency.string'   => __( 'Choose one of the listed currencies.' ),
            'currency.max'      => __( 'Choose one of the listed currencies.' ),
        ];
    }

    /**
     * The chosen currency code, upper case.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function currency(): string
    {
        return strtoupper( trim( (string) $this->input( 'currency', '' ) ) );
    }
}
