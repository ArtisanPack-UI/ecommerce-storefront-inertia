<?php

/**
 * A cart shipping estimate's destination.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests;

use ArtisanPackUI\Ecommerce\ValueObjects\Address;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\AddressFormats;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Countries;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The cart page's shipping estimate: `country`, an optional `region` (one
 * of the country's listed regions, when it has a list) and `postcode`.
 * Choosing a rate adds `rate`, one of the ids the quote returned.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class ShippingEstimateRequest extends FormRequest
{
    /**
     * Anyone may estimate shipping for their own cart.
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
        $rules = [
            'country'  => [ 'required', 'string', 'size:2' ],
            'region'   => [ 'nullable', 'string', 'max:64' ],
            'postcode' => [ 'nullable', 'string', 'max:255' ],
        ];

        if ( $this->routeIs( '*cart.shipping' ) ) {
            $rules['rate'] = [ 'required', 'string', 'max:255' ];
        }

        return $rules;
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
            'country.*'     => __( 'Choose a country.' ),
            'region.*'      => __( 'Choose a region from the list.' ),
            'rate.*'        => __( 'Choose a shipping option.' ),
        ];
    }

    /**
     * Checks the country is one the storefront lists and the region one of
     * its regions.
     *
     * @since 1.0.0
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function ( Validator $validator ): void {
                if ( $validator->errors()->has( 'country' ) ) {
                    return;
                }

                if ( ! in_array( $this->country(), Countries::CODES, true ) ) {
                    $validator->errors()->add( 'country', __( 'Choose a country.' ) );

                    return;
                }

                $regions = AddressFormats::regions( $this->country() );
                $region  = $this->region();

                if ( null !== $region && [] !== $regions && ! in_array( $region, array_column( $regions, 'id' ), true ) ) {
                    $validator->errors()->add( 'region', __( 'Choose a region from the list.' ) );
                }
            },
        ];
    }

    /**
     * The upper-cased country code.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function country(): string
    {
        return strtoupper( trim( (string) $this->input( 'country', '' ) ) );
    }

    /**
     * The region code, or null.
     *
     * @since 1.0.0
     *
     * @return string|null
     */
    public function region(): ?string
    {
        $region = trim( (string) $this->input( 'region', '' ) );

        return '' === $region ? null : mb_substr( $region, 0, 64 );
    }

    /**
     * The destination to quote: a country, region and postcode (32
     * characters at most) with no street.
     *
     * @since 1.0.0
     *
     * @return Address
     */
    public function destination(): Address
    {
        $postcode = mb_substr( trim( (string) $this->input( 'postcode', '' ) ), 0, 32 );

        return new Address(
            address1: '',
            city: '',
            countryCode: $this->country(),
            regionCode: $this->region(),
            postalCode: '' === $postcode ? null : $postcode,
        );
    }
}
