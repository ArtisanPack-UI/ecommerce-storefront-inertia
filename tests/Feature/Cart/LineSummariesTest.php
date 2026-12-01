<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\OrderItem;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductPrice;
use ArtisanPackUI\Ecommerce\Registries\ProductTypeRegistry;
use ArtisanPackUI\Ecommerce\Services\StorefrontCartService;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\LineSummaries;
use Tests\Fixtures\ProductTypes\ConfiguredPrintProductType;

/*
 * Configuration summaries on cart and order lines (LineSummariesTest).
 */

it( 'summarizes a cart line with the product type\'s own labels, on the cart page and in the drawer', function (): void {
    if ( ! LineSummaries::engineDescribes() ) {
        $this->markTestSkipped( 'Needs engine 1.4 (LineOptionDescriber).' );
    }

    app( ProductTypeRegistry::class )->register( ConfiguredPrintProductType::KEY, new ConfiguredPrintProductType() );

    $print = Product::factory()->create( [ 'type' => ConfiguredPrintProductType::KEY, 'name' => 'Harbour print' ] );
    ProductPrice::factory()->forPriceable( $print )->create( [ 'currency' => 'USD', 'price_amount' => 6000, 'compare_at_amount' => null ] );
    setStock( $print, 10 );

    $cart = shopperCartWith( [] );
    app( StorefrontCartService::class )->addItem( $cart, $print->id, null, 1, [ 'frame' => 'oak', 'size' => 'large', 'paper' => 'matte', 'mat' => 'black', 'gift' => false ] );

    $expected = [ 'Frame: Black oak', 'Size: 24 × 36', 'Paper: Matte', 'Mat: Black' ];

    expect( cartPage()['cart']['lines'][0]['options'] )->toBe( $expected )
        ->and( drawerProps()['ecommerceStorefrontCart']['lines'][0]['options'] )->toBe( $expected );
} );

it( 'falls back to the variant name and headlined options with an older engine', function (): void {
    $made = makeVariableProduct( [ 'red/m' => [ 'price' => 2000 ] ] );
    $cart = shopperCartWith( [] );

    app( StorefrontCartService::class )->addItem( $cart, $made['product']->id, $made['variants']['red/m']->id, 1 );

    expect( LineSummaries::forCartItem( $cart->items()->with( 'variant' )->sole() ) )->toContain( 'Red / M' );
} );

it( 'reads a row without a label as its value and drops rows without a value', function (): void {
    if ( ! LineSummaries::engineDescribes() ) {
        $this->markTestSkipped( 'Needs engine 1.4 (LineOptionDescriber).' );
    }

    $item = new OrderItem( [ 'product_snapshot' => [ 'option_lines' => [ [ 'label' => '', 'value' => 'Red' ], [ 'label' => 'Note', 'value' => '' ], [ 'label' => 'Size', 'value' => 'M' ] ] ] ] );

    expect( LineSummaries::forOrderItem( $item ) )->toBe( [ 'Red', 'Size: M' ] );
} );

it( 'keeps a value of 0 in an order line\'s summary', function (): void {
    if ( ! LineSummaries::engineDescribes() ) {
        $this->markTestSkipped( 'Needs engine 1.4 (LineOptionDescriber).' );
    }

    $item = new OrderItem( [ 'product_snapshot' => [ 'option_lines' => [ [ 'label' => '', 'value' => '0' ], [ 'label' => 'Extra copies', 'value' => '0' ] ] ] ] );

    expect( LineSummaries::forOrderItem( $item ) )->toBe( [ '0', 'Extra copies: 0' ] );
} );

it( 'falls back to an order line\'s snapshot variant name', function (): void {
    $item = new OrderItem( [ 'product_snapshot' => [ 'variant_name' => 'Blue / Large' ] ] );

    expect( LineSummaries::forOrderItem( $item ) )->toBe( [ 'Blue / Large' ] );
} );
