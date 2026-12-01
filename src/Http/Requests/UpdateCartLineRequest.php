<?php

/**
 * A cart line's new quantity.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests;

use ArtisanPackUI\Ecommerce\Services\StorefrontCartService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

/**
 * A quantity stepper's change on the cart page or in the cart drawer:
 * `quantity`, 0 to remove the line. A refusal is reported under
 * `quantities.{line}`, so a page listing several lines shows it on the
 * line it belongs to.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class UpdateCartLineRequest extends FormRequest
{
    /**
     * Anyone may change their own cart (the controller only finds lines in
     * the shopper's cart).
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
            'quantity' => [ 'required', 'integer', 'min:0', 'max:' . StorefrontCartService::MAX_LINE_QUANTITY ],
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
            'quantity.required' => __( 'Enter a quantity.' ),
            'quantity.integer'  => __( 'Enter a whole number.' ),
            'quantity.min'      => __( 'Enter 0 or more.' ),
            'quantity.max'      => __( 'You can add at most :max at once.', [ 'max' => StorefrontCartService::MAX_LINE_QUANTITY ] ),
        ];
    }

    /**
     * The line's error key: `quantities.{line}`.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function errorKey(): string
    {
        return 'quantities.' . (int) $this->route( 'line' );
    }

    /**
     * Reports the error under the line's key.
     *
     * @since 1.0.0
     *
     * @param  Validator  $validator  The failed validator.
     *
     * @throws ValidationException Always.
     *
     * @return void
     */
    protected function failedValidation( Validator $validator ): void
    {
        throw ValidationException::withMessages( [ $this->errorKey() => (string) $validator->errors()->first( 'quantity' ) ] )
            ->errorBag( $this->errorBag )
            ->redirectTo( $this->getRedirectUrl() );
    }
}
