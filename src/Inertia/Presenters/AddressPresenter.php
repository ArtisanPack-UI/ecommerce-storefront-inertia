<?php

/**
 * Address presenter.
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
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * The data ecommerce-storefront-livewire's `<x-artisanpack-ec-address>`
 * draws, as a `StorefrontAddress` prop: the address as display lines (name,
 * company, street lines, "City, Region Postcode", the country's name in the
 * app locale) and the phone number.
 *
 * Takes an engine address model, an `Arrayable` / `JsonSerializable`, or an
 * array; blank lines are left out. A region code is shown by name when
 * `AddressFormats` knows it.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class AddressPresenter
{
    /**
     * An address.
     *
     * @since 1.0.0
     *
     * @param  mixed  $address    The address.
     * @param  bool   $showPhone  Include the phone number.
     *
     * @return array{lines: array<int, string>, phone: string|null}
     */
    public static function present( mixed $address, bool $showPhone = true ): array
    {
        $fields = self::fields( $address );

        if ( [] === $fields ) {
            return [ 'lines' => [], 'phone' => null ];
        }

        $locality = trim( implode( ' ', array_filter( [
            implode( ', ', array_filter( [ $fields['city'] ?? null, self::region( $fields ) ] ) ),
            $fields['postal_code'] ?? null,
        ] ) ) );

        $lines = array_values( array_filter( [
            trim( ( $fields['first_name'] ?? '' ) . ' ' . ( $fields['last_name'] ?? '' ) ),
            $fields['company'] ?? '',
            $fields['address1'] ?? '',
            $fields['address2'] ?? '',
            $locality,
            isset( $fields['country_code'] ) ? Countries::name( (string) $fields['country_code'] ) : '',
        ], static fn ( mixed $line ): bool => is_string( $line ) && '' !== trim( $line ) ) );

        return [
            'lines' => $lines,
            'phone' => $showPhone && ! empty( $fields['phone'] ) ? (string) $fields['phone'] : null,
        ];
    }

    /**
     * The region's name: the free-text region, else the region code's name.
     *
     * @since 1.0.0
     *
     * @param  array<string, string>  $fields  The address fields.
     *
     * @return string|null
     */
    private static function region( array $fields ): ?string
    {
        if ( '' !== ( $fields['region'] ?? '' ) ) {
            return $fields['region'];
        }

        if ( '' === ( $fields['region_code'] ?? '' ) ) {
            return null;
        }

        return AddressFormats::regionName( $fields['country_code'] ?? null, $fields['region_code'] );
    }

    /**
     * The address's scalar fields, trimmed.
     *
     * @since 1.0.0
     *
     * @param  mixed  $address  The address.
     *
     * @return array<string, string>
     */
    private static function fields( mixed $address ): array
    {
        $fields = match ( true ) {
            $address instanceof Arrayable                                 => $address->toArray(),
            is_object( $address ) && method_exists( $address, 'toArray' ) => (array) $address->toArray(),
            $address instanceof JsonSerializable                          => (array) $address->jsonSerialize(),
            is_array( $address )                                          => $address,
            default                                                       => [],
        };

        return array_map(
            static fn ( mixed $value ): string => is_scalar( $value ) ? trim( (string) $value ) : '',
            array_filter( $fields, static fn ( mixed $value ): bool => is_scalar( $value ) ),
        );
    }
}
