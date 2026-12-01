<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\TaxRate;
use ArtisanPackUI\Ecommerce\Pricing\DisplayPrice;
use ArtisanPackUI\Ecommerce\Pricing\PriceDisplayResolver;
use ArtisanPackUI\Ecommerce\ValueObjects\Address;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\PricePresenter;
use Money\Money;

/**
 * A display price without tax.
 */
function plainPrice( int $amount, ?int $compareAt = null, ?int $min = null, ?int $max = null ): DisplayPrice
{
    return new DisplayPrice(
        Money::USD( $amount ),
        null === $compareAt ? null : Money::USD( $compareAt ),
        null === $min ? null : Money::USD( $min ),
        null === $max ? null : Money::USD( $max ),
        Money::USD( $amount ),
        Money::USD( $amount ),
        false,
        null,
    );
}

it( 'presents a regular price', function (): void {
    expect( PricePresenter::present( plainPrice( 1900 ) ) )->toBe( [
        'kind'       => 'regular',
        'amount'     => '$19.00',
        'was'        => null,
        'min'        => null,
        'max'        => null,
        'onSale'     => false,
        'percentOff' => null,
        'taxNote'    => null,
        'currency'   => 'USD',
    ] );
} );

it( 'presents a sale price with the original and the percentage off', function (): void {
    expect( PricePresenter::present( plainPrice( 1900, 2500 ) ) )
        ->kind->toBe( 'sale' )
        ->amount->toBe( '$19.00' )
        ->was->toBe( '$25.00' )
        ->onSale->toBeTrue()
        ->percentOff->toBe( 24 );
} );

it( 'leaves the percentage off out when it rounds to zero', function (): void {
    expect( PricePresenter::present( plainPrice( 99_999, 100_000 ) )['percentOff'] )->toBeNull();
} );

it( 'says "Free" for a zero price', function (): void {
    expect( PricePresenter::present( plainPrice( 0 ) )['kind'] )->toBe( 'free' );
} );

it( 'presents a variable product\'s range', function (): void {
    expect( PricePresenter::present( plainPrice( 1000, null, 1000, 2400 ) ) )
        ->kind->toBe( 'range' )
        ->min->toBe( '$10.00' )
        ->max->toBe( '$24.00' );
} );

it( 'presents a single price when every variant costs the same', function (): void {
    expect( PricePresenter::present( plainPrice( 1000, null, 1000, 1000 ) ) )
        ->kind->toBe( 'regular' )
        ->min->toBeNull();
} );

it( 'says the price is unavailable when there is none', function (): void {
    expect( PricePresenter::present( null ) )
        ->kind->toBe( 'unavailable' )
        ->amount->toBeNull();
} );

it( 'formats in the app locale', function (): void {
    app()->setLocale( 'de' );

    expect( PricePresenter::present( plainPrice( 123456 ) )['amount'] )->toContain( '1.234,56' );
} );

it( 'labels a tax-inclusive store\'s price "incl." the tax, from the engine resolver', function (): void {
    config()->set( 'artisanpack.ecommerce.store.country', 'GB' );
    config()->set( 'artisanpack.ecommerce.tax.prices_include_tax', true );
    TaxRate::factory()->create( [ 'country_code' => 'GB', 'rate_ubps' => 200_000_000, 'label' => 'VAT' ] );

    $price = app( PriceDisplayResolver::class )->for( makeProduct( 1200 ), 'USD' );

    expect( PricePresenter::present( $price ) )
        ->amount->toBe( '$12.00' )
        ->taxNote->toBe( 'incl. VAT' );
} );

it( 'labels a tax-exclusive store\'s price "excl." the tax, unless the tax is hidden', function (): void {
    config()->set( 'artisanpack.ecommerce.store.country', 'US' );
    TaxRate::factory()->create( [ 'country_code' => 'US', 'rate_ubps' => 100_000_000, 'label' => 'Sales tax' ] );

    $price = app( PriceDisplayResolver::class )->for( makeProduct( 1000 ), 'USD', Address::fromArray( [ 'country_code' => 'US' ] ) );

    expect( PricePresenter::present( $price )['taxNote'] )->toBe( 'excl. Sales tax' )
        ->and( PricePresenter::present( $price, false )['taxNote'] )->toBeNull();
} );

it( 'presents an engine sale price', function (): void {
    $price = app( PriceDisplayResolver::class )->for( makeProduct( 1900, [], 2500 ), 'USD' );

    expect( PricePresenter::present( $price ) )
        ->kind->toBe( 'sale' )
        ->amount->toBe( '$19.00' )
        ->was->toBe( '$25.00' );
} );
