<?php

/**
 * Address form input.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Support;

use ArtisanPackUI\Ecommerce\ValueObjects\Address;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\AddressFormPresenter;

/**
 * Validates and converts the fields of an address form (spec §8.1), so the
 * checkout and the address book accept the same addresses: a known
 * country, a name, a street and city, the country's region when it has a
 * list, and a postcode in the country's format.
 *
 * The Inertia port of ecommerce-storefront-livewire's `EditsAddresses`
 * concern. Form Requests call {@see self::errors()} from `after()` hooks,
 * and controllers turn the validated fields into the engine's address with
 * {@see self::toAddress()}.
 *
 * ```php
 * $errors  = AddressInput::errors( $request->input( 'shipping', [] ), 'shipping' );
 * $address = AddressInput::toAddress( $request->input( 'shipping', [] ) );
 * ```
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class AddressInput
{
    /**
     * The address errors for a form, keyed by field (`shipping.city`).
     *
     * @since 1.0.0
     *
     * @param  mixed   $address  The form's fields (anything that isn't an array counts as empty).
     * @param  string  $prefix   The key the form's fields sit under (`shipping`, `billing`); empty for top-level fields.
     *
     * @return array<string, string>
     */
    public static function errors( mixed $address, string $prefix ): array
    {
        $address = is_array( $address ) ? $address : [];
        $key     = static fn ( string $field ): string => '' === $prefix ? $field : $prefix . '.' . $field;
        $value   = static fn ( string $field ): string => self::text( $address[ $field ] ?? null );
        $country = strtoupper( $value( 'country_code' ) );
        $regions = AddressFormats::regions( $country );
        $errors  = [];

        if ( ! in_array( $country, Countries::CODES, true ) ) {
            $errors[ $key( 'country_code' ) ] = __( 'Choose a country.' );
        }

        foreach ( [ 'first_name' => __( 'Enter the first name.' ), 'last_name' => __( 'Enter the last name.' ), 'address1' => __( 'Enter the street address.' ), 'city' => __( 'Enter the city.' ) ] as $field => $message ) {
            if ( '' === $value( $field ) ) {
                $errors[ $key( $field ) ] = $message;
            }
        }

        foreach ( AddressFormPresenter::FIELDS as $field ) {
            if ( mb_strlen( $value( $field ) ) > 255 ) {
                $errors[ $key( $field ) ] = __( 'Keep this under 255 characters.' );
            }
        }

        if ( [] !== $regions && ! in_array( $value( 'region_code' ), array_column( $regions, 'id' ), true ) ) {
            $errors[ $key( 'region_code' ) ] = __( 'Choose a state or region.' );
        }

        $postcode = $value( 'postal_code' );
        $label    = AddressFormats::postcodeLabel( $country );

        if ( null !== AddressFormats::postcodePattern( $country ) ) {
            if ( '' === $postcode ) {
                $errors[ $key( 'postal_code' ) ] = __( 'Enter the :label.', [ 'label' => $label ] );
            } elseif ( ! AddressFormats::postcodeIsValid( $country, $postcode ) ) {
                $errors[ $key( 'postal_code' ) ] = (string) ( AddressFormats::postcodeHint( $country ) ?? __( 'Check the :label.', [ 'label' => $label ] ) );
            }
        }

        return $errors;
    }

    /**
     * A form's fields as the engine's address.
     *
     * A country with a region list stores the region's name beside its
     * code; any other country drops a stray `region_code`.
     *
     * @since 1.0.0
     *
     * @param  mixed  $address  The form's fields.
     *
     * @return Address
     */
    public static function toAddress( mixed $address ): Address
    {
        $address = is_array( $address ) ? $address : [];
        $fields  = [];
        $country = strtoupper( self::text( $address['country_code'] ?? null ) );

        foreach ( AddressFormPresenter::FIELDS as $field ) {
            $value            = self::text( $address[ $field ] ?? null );
            $fields[ $field ] = '' === $value ? null : $value;
        }

        $fields['country_code'] = $country;

        if ( [] !== AddressFormats::regions( $country ) && null !== $fields['region_code'] ) {
            $fields['region'] = AddressFormats::regionName( $country, $fields['region_code'] );
        } elseif ( [] === AddressFormats::regions( $country ) ) {
            $fields['region_code'] = null;
        }

        return Address::fromArray( $fields );
    }

    /**
     * An empty form, in the store's country.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public static function blank(): array
    {
        $country = strtoupper( (string) config( 'artisanpack.ecommerce.store.country', 'US' ) );

        return array_merge(
            array_fill_keys( AddressFormPresenter::FIELDS, '' ),
            [ 'country_code' => in_array( $country, Countries::CODES, true ) ? $country : '' ],
        );
    }

    /**
     * A stored address as the form's fields: every field present, as text.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $address  Stored address.
     *
     * @return array<string, string>
     */
    public static function fromStored( array $address ): array
    {
        $form = [];

        foreach ( AddressFormPresenter::FIELDS as $field ) {
            $form[ $field ] = is_scalar( $address[ $field ] ?? null ) ? (string) $address[ $field ] : '';
        }

        return $form;
    }

    /**
     * A field's trimmed text; anything that isn't a scalar (an array sent
     * from the browser) is empty.
     *
     * @since 1.0.0
     *
     * @param  mixed  $value  The submitted value.
     *
     * @return string
     */
    private static function text( mixed $value ): string
    {
        return is_scalar( $value ) ? trim( (string) $value ) : '';
    }
}
