<?php

declare( strict_types=1 );

use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\AddressFormPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\AddressInput;

function usAddress( array $overrides = [] ): array
{
    return array_merge( [
        'first_name'   => 'Ada',
        'last_name'    => 'Lovelace',
        'company'      => '',
        'phone'        => '',
        'country_code' => 'US',
        'address1'     => '1 Main St',
        'address2'     => '',
        'city'         => 'Springfield',
        'region'       => '',
        'region_code'  => 'IL',
        'postal_code'  => '62701',
    ], $overrides );
}

it( 'accepts a complete address', function (): void {
    expect( AddressInput::errors( usAddress(), 'shipping' ) )->toBe( [] );
} );

it( 'keys every missing field under the prefix', function (): void {
    $errors = AddressInput::errors( [ 'country_code' => 'US' ], 'billing' );

    expect( $errors )->toHaveKeys( [ 'billing.first_name', 'billing.last_name', 'billing.address1', 'billing.city', 'billing.region_code', 'billing.postal_code' ] )
        ->and( $errors['billing.address1'] )->toBe( 'Enter the street address.' )
        ->and( $errors['billing.region_code'] )->toBe( 'Choose a state or region.' );
} );

it( 'uses bare field keys without a prefix', function (): void {
    expect( AddressInput::errors( usAddress( [ 'city' => ' ' ] ), '' ) )->toBe( [ 'city' => 'Enter the city.' ] );
} );

it( 'rejects an unknown country, a bad postcode, and long values', function (): void {
    expect( AddressInput::errors( usAddress( [ 'country_code' => 'ZZ', 'region_code' => '' ] ), 'a' ) )->toHaveKey( 'a.country_code', 'Choose a country.' )
        ->and( AddressInput::errors( usAddress( [ 'postal_code' => 'ABC' ] ), 'a' ) )->toHaveKey( 'a.postal_code' )
        ->and( AddressInput::errors( usAddress( [ 'company' => str_repeat( 'x', 256 ) ] ), 'a' ) )->toBe( [ 'a.company' => 'Keep this under 255 characters.' ] );
} );

it( 'treats arrays and non-array input as empty', function (): void {
    expect( AddressInput::errors( usAddress( [ 'city' => [ 'x' ] ] ), 's' ) )->toBe( [ 's.city' => 'Enter the city.' ] )
        ->and( AddressInput::errors( 'nope', 's' ) )->toHaveKey( 's.country_code' );
} );

it( 'converts the fields to an engine address with the region name', function (): void {
    $address = AddressInput::toAddress( usAddress( [ 'country_code' => 'us', 'company' => '  ' ] ) )->toArray();

    expect( $address['country_code'] )->toBe( 'US' )
        ->and( $address['region_code'] )->toBe( 'IL' )
        ->and( $address['region'] )->toBe( 'Illinois' )
        ->and( $address['company'] )->toBeNull();
} );

it( 'drops a stray region code for a country without a region list', function (): void {
    $address = AddressInput::toAddress( usAddress( [ 'country_code' => 'FR', 'region_code' => 'IL', 'region' => 'Île-de-France', 'postal_code' => '75001' ] ) )->toArray();

    expect( $address['region_code'] )->toBeNull()
        ->and( $address['region'] )->toBe( 'Île-de-France' );
} );

it( 'starts a blank form in the store country and fills a stored one', function (): void {
    config()->set( 'artisanpack.ecommerce.store.country', 'gb' );

    expect( AddressInput::blank() )->toHaveKeys( AddressFormPresenter::FIELDS )
        ->and( AddressInput::blank()['country_code'] )->toBe( 'GB' )
        ->and( AddressInput::fromStored( [ 'city' => 'Leeds', 'phone' => null, 'extra' => 'x' ] ) )->toBe( array_merge( array_fill_keys( AddressFormPresenter::FIELDS, '' ), [ 'city' => 'Leeds' ] ) );

    config()->set( 'artisanpack.ecommerce.store.country', 'XX' );

    expect( AddressInput::blank()['country_code'] )->toBe( '' );
} );
