<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\Models\ProductPrice;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    // Blue has no XL; red XL is sold out.
    $this->made = makeVariableProduct( [
        'red/m'  => [ 'price' => 2000, 'stock' => 5 ],
        'red/l'  => [ 'price' => 2000, 'stock' => 5 ],
        'red/xl' => [ 'price' => 2200, 'stock' => 0 ],
        'blue/m' => [ 'price' => 2100, 'stock' => 5 ],
        'blue/l' => [ 'price' => 2100, 'stock' => 5 ],
    ] );

    $this->values  = $this->made['values'];
    $this->colour  = $this->made['groups']['colour']->id;
    $this->size    = $this->made['groups']['size']->id;
    $this->slug    = $this->made['product']->slug;
    $this->redraw  = fn ( array $data ): TestResponse => $this->postJson( '/shop/products/' . $this->slug . '/options', $data )->assertOk();
    $this->option  = fn ( TestResponse $response, int $group, int $value ): array => collect( collect( $response->json( 'props.groups' ) )->firstWhere( 'id', $group )['options'] )->firstWhere( 'value', (string) $value );
} );

afterEach( function (): void {
    removeAllFilters( 'ap.ecommerceStorefrontInertia.product.backInStockEnabled' );
} );

it( 'sends one swatch group per variation attribute, the matrix, and an enabled button before choosing', function (): void {
    $this->get( '/shop/products/' . $this->slug )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'form.component', 'variable' )
            ->where( 'form.props.canAdd', true )
            ->where( 'form.props.variantId', null )
            ->where( 'form.props.unitPrice', null )
            ->has( 'form.props.groups', 2 )
            ->where( 'form.props.groups.0.label', 'Colour' )
            ->where( 'form.props.groups.0.control', 'swatches' )
            ->where( 'form.props.groups.0.placeholder', 'Select a colour' )
            ->where( 'form.props.groups.0.options.0', [ 'value' => (string) $this->values['red']->id, 'label' => 'Red', 'swatch' => '#ff0000', 'selected' => false, 'disabled' => false, 'soldOut' => false, 'reason' => null ] )
            ->has( 'form.props.matrix', 5 )
            ->where( 'form.props.matrix.0.variantId', $this->made['variants']['red/m']->id )
            ->where( 'form.props.matrix.2.available', false )
            ->where( 'form.props.matrix.2.priced', true )
            ->where( "form.props.missingChoice.{$this->size}", 'Choose a size to add this to your cart.' ) );
} );

it( 'disables a combination that does not exist after choosing blue, with a reason', function (): void {
    $response = ( $this->redraw )( [ 'selected' => [ $this->colour => $this->values['blue']->id ], 'changed' => $this->colour ] );

    expect( ( $this->option )( $response, $this->size, $this->values['xl']->id ) )->toMatchArray( [ 'disabled' => true, 'reason' => 'Not available with your other choices' ] )
        ->and( ( $this->option )( $response, $this->size, $this->values['l']->id )['disabled'] )->toBeFalse();
} );

it( 'says a sold-out combination is out of stock, and keeps it selectable while the signup is on', function ( bool $signup ): void {
    if ( ! $signup ) {
        addFilter( 'ap.ecommerceStorefrontInertia.product.backInStockEnabled', static fn (): bool => false );
    }

    $response = ( $this->redraw )( [ 'selected' => [ $this->colour => $this->values['red']->id ] ] );

    expect( ( $this->option )( $response, $this->size, $this->values['xl']->id ) )
        ->toMatchArray( [ 'soldOut' => true, 'reason' => 'Out of stock', 'disabled' => ! ( $signup && engineHasBackInStock() ) ] );
} )->with( [ 'signup on' => true, 'signup off' => false ] );

it( 'matches a variant from the choices and adds it', function (): void {
    $blueL = $this->made['variants']['blue/l'];

    expect( ( $this->redraw )( [ 'selected' => [ $this->colour => $this->values['blue']->id, $this->size => $this->values['l']->id ] ] )->json( 'props.variantId' ) )->toBe( $blueL->id );

    $this->post( '/shop/products/' . $this->slug . '/cart', [
        'quantity' => 1,
        'selected' => [ $this->colour => $this->values['blue']->id, $this->size => $this->values['l']->id ],
    ] )->assertSessionHasNoErrors();

    expect( Cart::query()->sole()->items()->sole()->product_variant_id )->toBe( $blueL->id );
} );

it( 'adds the variant sent as variant_id when no choices are sent', function (): void {
    $redM = $this->made['variants']['red/m'];

    $this->post( '/shop/products/' . $this->slug . '/cart', [ 'quantity' => 2, 'variant_id' => (string) $redM->id ] )->assertSessionHasNoErrors();

    expect( Cart::query()->sole()->items()->sole() )->product_variant_id->toBe( $redM->id )->quantity->toBe( 2 );
} );

it( 'clears a later choice an earlier one rules out, and says so', function (): void {
    $response = ( $this->redraw )( [
        'selected' => [ $this->colour => $this->values['blue']->id, $this->size => $this->values['xl']->id ],
        'changed'  => $this->colour,
    ] );

    expect( $response->json( 'props.selectionNotice' ) )->toBe( 'Size cleared: not available with Blue.' )
        ->and( $response->json( 'props.selected' ) )->toBe( [ (string) $this->colour => $this->values['blue']->id ] )
        ->and( $response->json( 'props.variantId' ) )->toBeNull();
} );

it( 'opens on the variant in the query string', function (): void {
    $redM = $this->made['variants']['red/m'];

    $this->get( '/shop/products/' . $this->slug . '?variant=' . $redM->id )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'form.props.variantId', $redM->id )
            ->where( 'form.props.selected', [ (string) $this->colour => $this->values['red']->id, (string) $this->size => $this->values['m']->id ] )
            ->where( 'form.props.groups.0.options.0.selected', true ) );
} );

it( 'refuses to add without every choice, on the missing group', function (): void {
    $this->post( '/shop/products/' . $this->slug . '/cart', [ 'quantity' => 1, 'selected' => [ $this->colour => $this->values['red']->id ] ] )
        ->assertSessionHasErrors( [ "selected.{$this->size}" => 'Choose a size to add this to your cart.' ] )
        ->assertSessionDoesntHaveErrors( [ 'variant', "selected.{$this->colour}" ] );

    expect( Cart::query()->first()?->items()->count() ?? 0 )->toBe( 0 );
} );

it( 'refuses a sold-out variant with its reason', function (): void {
    addFilter( 'ap.ecommerceStorefrontInertia.product.backInStockEnabled', static fn (): bool => false );

    $this->post( '/shop/products/' . $this->slug . '/cart', [ 'quantity' => 1, 'selected' => [ $this->colour => $this->values['red']->id, $this->size => $this->values['xl']->id ] ] )
        ->assertSessionHasErrors( [ 'variant' => 'This option is out of stock.' ] );
} );

it( 'uses a select for a group with more values than variation_select_after', function (): void {
    config()->set( 'artisanpack.ecommerce-storefront-inertia.product.variation_select_after', 2 );

    $this->get( '/shop/products/' . $this->slug )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'form.props.groups.0.control', 'swatches' )
            ->where( 'form.props.groups.1.control', 'select' )
            ->where( 'form.props.groups.1.placeholder', 'Select a size' ) );
} );

it( 'keeps an attribute name capitalized in German', function (): void {
    app()->setLocale( 'de' );

    $this->post( '/shop/products/' . $this->slug . '/cart', [ 'quantity' => 1 ] )
        ->assertSessionHasErrors( [ "selected.{$this->colour}" => 'Wähle eine Option für Colour, um den Artikel in den Warenkorb zu legen.' ] );
} );

it( 'drops a value that belongs to another attribute or group', function (): void {
    $response = ( $this->redraw )( [ 'selected' => [ $this->colour => $this->values['l']->id, 999999 => 1 ] ] );

    expect( $response->json( 'props.selected' ) )->toBe( [] );
} );

it( 'shows the engine\'s reason when the variant sells out before adding', function (): void {
    $this->post( '/shop/products/' . $this->slug . '/cart', [ 'quantity' => 9, 'selected' => [ $this->colour => $this->values['red']->id, $this->size => $this->values['m']->id ] ] )
        ->assertSessionHasErrors( 'quantity' );

    expect( Cart::query()->first()?->items()->count() ?? 0 )->toBe( 0 );
} );

it( 'preselects a group with a single option', function (): void {
    $made = makeVariableProduct( [ 'red/m' => [ 'price' => 2000, 'stock' => 5 ] ], [], 'SOLO' );
    $made['values']['blue']->delete();
    $made['values']['l']->delete();
    $made['values']['xl']->delete();

    $this->get( '/shop/products/' . $made['product']->slug )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'form.props.variantId', $made['variants']['red/m']->id ) );
} );

it( 'says an unpriced variant isn\'t for sale, not out of stock, and offers no signup', function (): void {
    ProductPrice::query()->where( 'priceable_id', $this->made['variants']['red/xl']->id )->where( 'priceable_type', $this->made['variants']['red/xl']->getMorphClass() )->delete();

    $response = ( $this->redraw )( [ 'selected' => [ $this->colour => $this->values['red']->id, $this->size => $this->values['xl']->id ] ] );

    expect( ( $this->option )( $response, $this->size, $this->values['xl']->id ) )->toMatchArray( [ 'disabled' => true, 'soldOut' => false, 'reason' => 'Not available to buy right now' ] )
        ->and( $response->json( 'props.blockedReason' ) )->toBe( 'This option isn\'t available to buy right now.' )
        ->and( $response->json( 'props.backInStock' ) )->toBeNull();
} );

it( 'still calls a priced, sold-out variant out of stock and offers the signup for it', function (): void {
    $response = ( $this->redraw )( [ 'selected' => [ $this->colour => $this->values['red']->id, $this->size => $this->values['xl']->id ] ] );

    expect( $response->json( 'props.blockedReason' ) )->toBe( 'This option is out of stock.' );

    if ( engineHasBackInStock() ) {
        expect( $response->json( 'props.backInStock.title' ) )->toBe( 'This option is sold out' )
            ->and( $response->json( 'props.backInStock.variantId' ) )->toBe( $this->made['variants']['red/xl']->id );
    }
} );
