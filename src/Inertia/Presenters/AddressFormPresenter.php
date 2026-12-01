<?php

/**
 * Address form presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters;

use ArtisanPackUI\EcommerceStorefrontInertia\Support\AddressFormats;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Countries;

/**
 * The data ecommerce-storefront-livewire's `<x-artisanpack-ec-address-form>`
 * draws, as a `StorefrontAddressForm` prop: the country list, the fields
 * (labels, autocomplete tokens, required, full or half width) and the
 * country-specific parts from {@see self::format()}.
 *
 * The Livewire form re-renders on the server when the shopper picks
 * another country. The React and Vue forms fetch {@see self::format()} for
 * the new country from the `address-format` JSON route instead.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class AddressFormPresenter
{
    /**
     * The address fields a form edits, in order.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const FIELDS = [
        'first_name',
        'last_name',
        'company',
        'phone',
        'country_code',
        'address1',
        'address2',
        'city',
        'region',
        'region_code',
        'postal_code',
    ];

    /**
     * An address form.
     *
     * @since 1.0.0
     *
     * @param  string|null  $country      The selected country (ISO 3166-1 alpha-2).
     * @param  bool         $withName     Include the name, company and phone fields.
     * @param  bool         $requireName  Require the first and last name.
     *
     * @return array{countries: array<int, array{value: string, label: string}>, fields: array<int, array{name: string, label: string, autocomplete: string, required: bool, wide: bool}>, format: array<string, mixed>}
     */
    public static function present( ?string $country = null, bool $withName = true, bool $requireName = false ): array
    {
        return [
            'countries' => OptionsPresenter::selectOptions( Countries::options() ),
            'fields'    => self::fields( $withName, $requireName ),
            'format'    => self::format( $country ),
        ];
    }

    /**
     * The fields every country shares (the country, region and postcode
     * come from {@see self::format()}).
     *
     * @since 1.0.0
     *
     * @param  bool  $withName     Include the name, company and phone fields.
     * @param  bool  $requireName  Require the first and last name.
     *
     * @return array<int, array{name: string, label: string, autocomplete: string, required: bool, wide: bool}>
     */
    public static function fields( bool $withName = true, bool $requireName = false ): array
    {
        $fields = [
            'first_name' => [ 'label' => __( 'First name' ), 'autocomplete' => 'given-name', 'required' => $requireName, 'wide' => false ],
            'last_name'  => [ 'label' => __( 'Last name' ), 'autocomplete' => 'family-name', 'required' => $requireName, 'wide' => false ],
            'company'    => [ 'label' => __( 'Company' ), 'autocomplete' => 'organization', 'required' => false, 'wide' => true ],
            'phone'      => [ 'label' => __( 'Phone' ), 'autocomplete' => 'tel', 'required' => false, 'wide' => true ],
            'address1'   => [ 'label' => __( 'Address' ), 'autocomplete' => 'address-line1', 'required' => true, 'wide' => true ],
            'address2'   => [ 'label' => __( 'Apartment, suite, etc.' ), 'autocomplete' => 'address-line2', 'required' => false, 'wide' => true ],
            'city'       => [ 'label' => __( 'City' ), 'autocomplete' => 'address-level2', 'required' => true, 'wide' => false ],
        ];

        if ( ! $withName ) {
            unset( $fields['first_name'], $fields['last_name'], $fields['company'], $fields['phone'] );
        }

        $list = [];

        foreach ( $fields as $name => $field ) {
            $list[] = [ 'name' => $name ] + $field;
        }

        return $list;
    }

    /**
     * The country-specific parts: the regions to pick from (empty means a
     * free-text, optional "State / region" field), the region and postcode
     * labels, whether a postcode is required, and its hint ("e.g. 90210").
     *
     * @since 1.0.0
     *
     * @param  string|null  $country  ISO 3166-1 alpha-2 code.
     *
     * @return array{country: string|null, regions: array<int, array{value: string, label: string}>, regionLabel: string, postcodeLabel: string, postcodeRequired: bool, postcodeHint: string|null}
     */
    public static function format( ?string $country ): array
    {
        $country = '' === trim( (string) $country ) ? null : strtoupper( trim( (string) $country ) );

        return [
            'country'          => $country,
            'regions'          => OptionsPresenter::selectOptions( AddressFormats::regions( $country ) ),
            'regionLabel'      => match ( $country ) {
                'US'    => __( 'State' ),
                'CA'    => __( 'Province or territory' ),
                'AU'    => __( 'State or territory' ),
                default => __( 'State / region' ),
            },
            'postcodeLabel'    => AddressFormats::postcodeLabel( $country ),
            'postcodeRequired' => null !== AddressFormats::postcodePattern( $country ),
            'postcodeHint'     => AddressFormats::postcodeHint( $country ),
        ];
    }
}
