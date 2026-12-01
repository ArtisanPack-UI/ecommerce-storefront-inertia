<?php

/**
 * Address book form request.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests\Account;

use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\AddressFormPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\AddressInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Validates an address book entry: the address form's fields (checked by
 * {@see AddressInput::errors()}, as at checkout), a label of up to
 * {@see self::LABEL_MAX} characters, and the two default flags. Errors are
 * keyed by field (`city`, `label`).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class SaveAddressRequest extends FormRequest
{
    /**
     * The longest label, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const LABEL_MAX = 120;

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
     * The validation rules; the address itself is checked in {@see self::withValidator()}.
     *
     * @since 1.0.0
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'label' => [ 'nullable', 'string', 'max:' . self::LABEL_MAX ],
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
            'label.string' => __( 'Keep this under :max characters.', [ 'max' => self::LABEL_MAX ] ),
            'label.max'    => __( 'Keep this under :max characters.', [ 'max' => self::LABEL_MAX ] ),
        ];
    }

    /**
     * Adds the address errors.
     *
     * @since 1.0.0
     *
     * @param  Validator  $validator  The validator.
     *
     * @return void
     */
    public function withValidator( Validator $validator ): void
    {
        $validator->after( function ( Validator $validator ): void {
            foreach ( AddressInput::errors( $this->all(), '' ) as $field => $message ) {
                $validator->errors()->add( $field, $message );
            }
        } );
    }

    /**
     * The engine attributes to save: the address, the trimmed label, and
     * each default flag that is on (a flag that is off is left out, so the
     * engine keeps the shopper's only address the default).
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function addressAttributes(): array
    {
        $attributes          = AddressInput::toAddress( $this->only( AddressFormPresenter::FIELDS ) )->toArray();
        $label               = $this->input( 'label' );
        $attributes['label'] = is_string( $label ) ? trim( $label ) : '';

        foreach ( [ 'is_default_shipping', 'is_default_billing' ] as $flag ) {
            if ( true === filter_var( $this->input( $flag, false ), FILTER_VALIDATE_BOOLEAN ) ) {
                $attributes[ $flag ] = true;
            }
        }

        return $attributes;
    }
}
