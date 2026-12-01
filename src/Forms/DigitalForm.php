<?php

/**
 * The digital product purchase form.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Forms;

use ArtisanPackUI\Ecommerce\Models\DigitalFile;

/**
 * Notes on delivery, downloads and licenses, an optional license choice,
 * then a quantity and "Add to cart".
 *
 * Ported from ecommerce-storefront-livewire's `DigitalForm`. A product
 * offering several license types must have one chosen (`license_type`);
 * it goes on the cart line as an option.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class DigitalForm extends PurchaseForm
{
    /**
     * The form's own props.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  Page state.
     *
     * @return array{notes: array<int, string>, licenseTypes: array<int, array{value: string, label: string}>, licenseType: string}
     */
    public function props( array $state = [] ): array
    {
        $types = $this->licenseTypes();

        return [
            'notes'        => $this->notes(),
            'licenseTypes' => array_map( static fn ( string $type ): array => [ 'value' => $type, 'label' => $type ], array_values( $types ) ),
            'licenseType'  => 1 === count( $types ) ? (string) array_key_first( $types ) : '',
        ];
    }

    /**
     * Adds the license type to the quantity rules.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $input  The submitted fields.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules( array $input = [] ): array
    {
        return parent::rules( $input ) + [ 'license_type' => [ 'nullable', 'string', 'max:255' ] ];
    }

    /**
     * Requires a license type the product offers.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $input  The validated fields.
     *
     * @return void
     */
    protected function readyToAdd( array $input ): void
    {
        $types = $this->licenseTypes();

        if ( [] !== $types && ! array_key_exists( $this->licenseType( $input ), $types ) ) {
            $this->fail( 'license_type', __( 'Choose a license.' ) );
        }
    }

    /**
     * The license type on the line.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $input  The validated fields.
     *
     * @return array<string, mixed>
     */
    protected function lineOptions( array $input ): array
    {
        return [] === $this->licenseTypes() ? [] : [ 'license_type' => $this->licenseType( $input ) ];
    }

    /**
     * The chosen license type; the only one when the product offers one.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $input  The validated fields.
     *
     * @return string
     */
    protected function licenseType( array $input ): string
    {
        $chosen = is_string( $input['license_type'] ?? null ) ? $input['license_type'] : '';
        $types  = $this->licenseTypes();

        return '' === $chosen && 1 === count( $types ) ? (string) array_key_first( $types ) : $chosen;
    }

    /**
     * The license types the product offers.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    protected function licenseTypes(): array
    {
        $types = [];

        foreach ( (array) ( $this->product->meta['licensing']['types'] ?? [] ) as $type ) {
            if ( is_scalar( $type ) && '' !== (string) $type ) {
                $types[ (string) $type ] = (string) $type;
            }
        }

        return $types;
    }

    /**
     * The delivery, download and license notes.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    protected function notes(): array
    {
        $meta  = (array) ( $this->product->meta ?? [] );
        $notes = [ __( 'Delivered digitally — nothing is shipped.' ) ];

        $files = DigitalFile::query()
            ->where( 'product_id', $this->product->id )
            ->whereNull( 'product_variant_id' )
            ->whereNull( 'archived_at' )
            ->pluck( 'label' )
            ->filter( static fn ( mixed $label ): bool => is_string( $label ) && '' !== trim( $label ) )
            ->values()
            ->all();

        if ( [] !== $files ) {
            $notes[] = __( 'Includes: :files', [ 'files' => implode( ', ', $files ) ] );
        }

        $limit = (int) ( $meta['digital']['download_limit'] ?? config( 'artisanpack.ecommerce.digital.download_limit', 5 ) );
        $days  = (int) ( $meta['digital']['download_expiry_days'] ?? config( 'artisanpack.ecommerce.digital.download_expiry_days', 30 ) );

        $notes[] = match ( true ) {
            $limit > 0 && $days > 0 => trans_choice( 'Download up to :count time within :days days of purchase.|Download up to :count times within :days days of purchase.', $limit, [ 'count' => $limit, 'days' => $days ] ),
            $limit > 0              => trans_choice( 'Download up to :count time.|Download up to :count times.', $limit, [ 'count' => $limit ] ),
            $days > 0               => trans_choice( 'Download as often as you like for :count day after purchase.|Download as often as you like for :count days after purchase.', $days, [ 'count' => $days ] ),
            default                 => __( 'Download as often as you like.' ),
        };

        if ( true === ( $meta['licensing']['enabled'] ?? false ) ) {
            $activations = (int) ( $meta['licensing']['activations_limit'] ?? config( 'artisanpack.ecommerce.licenses.activations_limit', 5 ) );

            $notes[] = $activations > 0
                ? trans_choice( 'Includes a license key for :count activation per copy.|Includes a license key for :count activations per copy.', $activations, [ 'count' => $activations ] )
                : __( 'Includes a license key.' );
        }

        return $notes;
    }
}
