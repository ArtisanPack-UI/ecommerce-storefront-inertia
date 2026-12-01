<?php

declare( strict_types=1 );

use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\AddressFormPresenter;

afterEach( function (): void {
    removeAllFilters( 'ap.ecommerceStorefrontInertia.address.regions' );
    removeAllFilters( 'ap.ecommerceStorefrontInertia.address.postcodeExamples' );
} );

it( 'lists every field with its autocomplete token, required and width', function (): void {
    expect( array_column( AddressFormPresenter::fields(), 'autocomplete', 'name' ) )->toBe( [
        'first_name' => 'given-name',
        'last_name'  => 'family-name',
        'company'    => 'organization',
        'phone'      => 'tel',
        'address1'   => 'address-line1',
        'address2'   => 'address-line2',
        'city'       => 'address-level2',
    ] )
        ->and( array_column( AddressFormPresenter::fields(), 'required', 'name' ) )->toMatchArray( [ 'first_name' => false, 'address1' => true, 'city' => true ] )
        ->and( array_column( AddressFormPresenter::fields( true, true ), 'required', 'name' ) )->toMatchArray( [ 'first_name' => true, 'last_name' => true ] );
} );

it( 'leaves out the name, company, and phone fields when asked', function (): void {
    expect( array_column( AddressFormPresenter::fields( false ), 'name' ) )->toBe( [ 'address1', 'address2', 'city' ] );
} );

it( 'offers a state select and ZIP code hint for the United States', function (): void {
    $format = AddressFormPresenter::format( 'us' );

    expect( $format )
        ->country->toBe( 'US' )
        ->regionLabel->toBe( 'State' )
        ->postcodeLabel->toBe( 'ZIP code' )
        ->postcodeHint->toBe( 'For example: 12345' )
        ->postcodeRequired->toBeTrue()
        ->and( array_column( $format['regions'], 'label' ) )->toContain( 'Illinois' );
} );

it( 'offers province and territory names for Canada', function (): void {
    expect( AddressFormPresenter::format( 'CA' ) )
        ->regionLabel->toBe( 'Province or territory' )
        ->postcodeHint->toBe( 'For example: K1A 0B1' )
        ->and( array_column( AddressFormPresenter::format( 'CA' )['regions'], 'label' ) )->toContain( 'Quebec' );
} );

it( 'types the region freely and hints the postcode elsewhere', function ( string $country, string $label, ?string $hint ): void {
    expect( AddressFormPresenter::format( $country ) )
        ->regions->toBe( [] )
        ->regionLabel->toBe( 'State / region' )
        ->postcodeLabel->toBe( $label )
        ->postcodeHint->toBe( $hint );
} )->with( [
    'France'         => [ 'FR', 'Postal code', 'For example: 75001' ],
    'United Kingdom' => [ 'GB', 'Postcode', 'For example: SW1A 1AA' ],
    'Kenya'          => [ 'KE', 'Postal code', null ],
] );

it( 'has no country-specific parts without a country', function (): void {
    expect( AddressFormPresenter::format( '  ' ) )->country->toBeNull()->regions->toBe( [] );
} );

it( 'lists countries by localized name', function (): void {
    app()->setLocale( 'de' );

    expect( AddressFormPresenter::present( 'DE' )['countries'] )->toContain( [ 'value' => 'DE', 'label' => 'Deutschland' ] );
} );

it( 'lets a store add regions and postcode examples', function (): void {
    addFilter( 'ap.ecommerceStorefrontInertia.address.regions', static fn ( array $regions ): array => $regions + [ 'NZ' => [ 'AUK' => 'Auckland' ] ] );
    addFilter( 'ap.ecommerceStorefrontInertia.address.postcodeExamples', static fn ( array $examples ): array => [ ...$examples, 'KE' => '00100' ] );

    expect( AddressFormPresenter::format( 'NZ' )['regions'] )->toBe( [ [ 'value' => 'AUK', 'label' => 'Auckland' ] ] )
        ->and( AddressFormPresenter::format( 'KE' )['postcodeHint'] )->toBe( 'For example: 00100' );
} );

it( 'answers the address-format JSON route', function (): void {
    $this->getJson( route( 'artisanpack.ecommerce.storefront.address-format', [ 'country' => 'ca' ] ) )
        ->assertOk()
        ->assertJsonPath( 'country', 'CA' )
        ->assertJsonPath( 'regionLabel', 'Province or territory' );

    $this->getJson( route( 'artisanpack.ecommerce.storefront.address-format' ) )
        ->assertOk()
        ->assertJsonPath( 'country', null );
} );

it( 'answers a country that isn\'t a two-letter code with the generic format, even from a plain fetch', function ( mixed $country ): void {
    $this->get( route( 'artisanpack.ecommerce.storefront.address-format', [ 'country' => $country ] ) )
        ->assertOk()
        ->assertJsonPath( 'country', null );
} )->with( [ 'too long' => 'USA', 'digit' => '1', 'markup' => '<x>', 'array' => [ [ 'US' ] ] ] );
