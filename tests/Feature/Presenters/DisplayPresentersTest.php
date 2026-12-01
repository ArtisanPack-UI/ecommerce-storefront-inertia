<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Inventory\StockStatus;
use ArtisanPackUI\Ecommerce\Models\InventoryItem;
use ArtisanPackUI\Ecommerce\ValueObjects\Address;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\AddressPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\MoneyPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\RatingSummaryPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\StockStatusPresenter;

describe( 'money', function (): void {
    it( 'formats minor units in the app locale', function (): void {
        expect( MoneyPresenter::present( 123456, 'EUR' )['formatted'] )->toBe( '€1,234.56' );

        app()->setLocale( 'fr' );

        expect( MoneyPresenter::present( 123456, 'EUR' )['formatted'] )->toContain( '234,56' );
    } );

    it( 'presents a missing amount as no amount', function (): void {
        expect( MoneyPresenter::present( null, 'USD' ) )->toBe( [
            'amount'     => null,
            'currency'   => 'USD',
            'formatted'  => null,
            'magnitude'  => null,
            'negative'   => false,
            'equivalent' => null,
        ] );
    } );

    it( 'defaults to the store\'s base currency', function (): void {
        config()->set( 'artisanpack.ecommerce.base_currency', 'EUR' );

        expect( MoneyPresenter::present( 100 )['currency'] )->toBe( 'EUR' );
    } );

    it( 'writes a negative amount with a true minus sign and keeps the magnitude apart', function (): void {
        expect( MoneyPresenter::present( -1250, 'USD' ) )
            ->formatted->toBe( "\u{2212}" . '$12.50' )
            ->magnitude->toBe( '$12.50' )
            ->negative->toBeTrue();
    } );

    it( 'adds a converted amount\'s store-currency equivalent', function (): void {
        expect( MoneyPresenter::present( 2590, 'EUR', null, 2800, 'USD' )['equivalent'] )->toBe( '$28.00' )
            ->and( MoneyPresenter::present( -2590, 'EUR', null, -2800, 'USD' )['equivalent'] )->toBe( "\u{2212}" . '$28.00' );
    } );

    it( 'leaves the equivalent out when it is in the same currency or missing', function (): void {
        expect( MoneyPresenter::present( 2800, 'USD', null, 2800, 'USD' )['equivalent'] )->toBeNull()
            ->and( MoneyPresenter::present( 2800, 'EUR' )['equivalent'] )->toBeNull();
    } );
} );

describe( 'stock status', function (): void {
    it( 'pairs every state with text, an icon and a color', function ( string $status, string $text, string $icon, string $color, bool $purchasable ): void {
        expect( StockStatusPresenter::present( new StockStatus( $status ) ) )->toBe( [
            'status'      => $status,
            'quantity'    => null,
            'label'       => $text,
            'icon'        => $icon,
            'color'       => $color,
            'purchasable' => $purchasable,
        ] );
    } )->with( [
        'in stock'     => [ StockStatus::IN_STOCK, 'In stock', 'circle-check', 'success', true ],
        'low stock'    => [ StockStatus::LOW_STOCK, 'Low stock', 'circle-alert', 'warning', true ],
        'backorder'    => [ StockStatus::BACKORDER, 'Available on backorder', 'clock', 'info', true ],
        'out of stock' => [ StockStatus::OUT_OF_STOCK, 'Out of stock', 'x', 'error', false ],
    ] );

    it( 'says how many are left only when the count is on and known', function (): void {
        $low = new StockStatus( StockStatus::LOW_STOCK, 3 );

        expect( StockStatusPresenter::present( $low )['label'] )->toBe( 'Low stock' )
            ->and( StockStatusPresenter::present( $low, true )['label'] )->toBe( 'Only 3 left' );

        config()->set( 'artisanpack.ecommerce-storefront-inertia.catalog.show_stock_count', true );

        expect( StockStatusPresenter::present( $low )['label'] )->toBe( 'Only 3 left' )
            ->and( StockStatusPresenter::present( new StockStatus( StockStatus::LOW_STOCK ) )['label'] )->toBe( 'Low stock' );
    } );

    it( 'reads the status from a product, and treats none as in stock', function (): void {
        $product = makeProduct();
        InventoryItem::factory()->create( [ 'stockable_type' => $product->getMorphClass(), 'stockable_id' => $product->id, 'track_inventory' => true, 'allow_backorder' => false, 'quantity_on_hand' => 0 ] );

        expect( StockStatusPresenter::present( $product->fresh() )['status'] )->toBe( StockStatus::OUT_OF_STOCK )
            ->and( StockStatusPresenter::present( null )['status'] )->toBe( StockStatus::IN_STOCK );
    } );
} );

describe( 'rating summary', function (): void {
    it( 'names the whole summary and links to the reviews', function (): void {
        expect( RatingSummaryPresenter::present( 4.46, 12, '/p#reviews' ) )->toBe( [
            'rating'       => 4.46,
            'formatted'    => '4.5',
            'stars'        => 4,
            'starValue'    => 4.5,
            'count'        => 12,
            'countText'    => '12 reviews',
            'compactCount' => '(12)',
            'spokenLabel'  => 'Rated 4.5 out of 5, 12 reviews',
            'href'         => '/p#reviews',
        ] );
    } );

    it( 'does not link to an unsafe address', function (): void {
        expect( RatingSummaryPresenter::present( 4, 3, 'javascript:alert(1)' )['href'] )->toBeNull();
    } );

    it( 'draws the stars to the nearest half and clamps the rating', function (): void {
        expect( RatingSummaryPresenter::present( 4.4, 3 ) )->stars->toBe( 4 )->starValue->toBe( 4.5 )
            ->and( RatingSummaryPresenter::present( 9, 3 )['rating'] )->toBe( 5.0 )
            ->and( RatingSummaryPresenter::present( -1, -4 ) )->rating->toBe( 0.0 )->count->toBe( 0 );
    } );

    it( 'uses the singular for one review and the locale\'s decimal mark', function (): void {
        app()->setLocale( 'de' );

        expect( RatingSummaryPresenter::present( 3.5, 1 ) )->formatted->toBe( '3,5' );

        app()->setLocale( 'en' );

        expect( RatingSummaryPresenter::present( 3.5, 1 ) )->countText->toBe( '1 review' );
    } );
} );

describe( 'address', function (): void {
    it( 'formats an address with the country name and a region from its code', function (): void {
        $address = Address::fromArray( [
            'first_name'   => 'Dana',
            'last_name'    => 'Reyes',
            'company'      => 'Kiln & Co',
            'address1'     => '1408 Magnolia Ave',
            'address2'     => 'Unit 2',
            'city'         => 'Fort Worth',
            'region_code'  => 'TX',
            'postal_code'  => '76104',
            'country_code' => 'US',
            'phone'        => '(817) 555-0142',
        ] );

        expect( AddressPresenter::present( $address ) )->toBe( [
            'lines' => [ 'Dana Reyes', 'Kiln & Co', '1408 Magnolia Ave', 'Unit 2', 'Fort Worth, Texas 76104', 'United States' ],
            'phone' => '(817) 555-0142',
        ] );
    } );

    it( 'prefers the typed region and hides the phone when asked', function (): void {
        expect( AddressPresenter::present( [
            'address1'     => '1 High St',
            'city'         => 'Leeds',
            'region'       => 'West Yorkshire',
            'region_code'  => 'XX',
            'country_code' => 'GB',
            'phone'        => '0113',
        ], false ) )->toBe( [
            'lines' => [ '1 High St', 'Leeds, West Yorkshire', 'United Kingdom' ],
            'phone' => null,
        ] );
    } );

    it( 'has no lines for a missing address', function ( mixed $address ): void {
        expect( AddressPresenter::present( $address ) )->toBe( [ 'lines' => [], 'phone' => null ] );
    } )->with( [ 'null' => null, 'string' => 'nope', 'empty' => [ [] ] ] );
} );
