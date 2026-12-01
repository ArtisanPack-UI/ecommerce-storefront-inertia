<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\BackInStockSubscription;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductChild;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    if ( ! engineHasBackInStock() ) {
        $this->markTestSkipped( 'Needs engine 1.4 (BackInStockService).' );
    }

    $this->mug = makeProduct( 2800, [ 'name' => 'Oxbow mug' ] );
    setStock( $this->mug, 0 );

    $this->notify = fn ( Product $product, array $data ) => $this->post( '/shop/products/' . $product->slug . '/notify', $data );
} );

afterEach( function (): void {
    removeAllFilters( 'ap.ecommerceStorefrontInertia.product.backInStockEnabled' );
} );

it( 'offers the signup in place of the button when the product is out of stock', function (): void {
    $this->get( '/shop/products/' . $this->mug->slug )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'form.props.canAdd', false )
            ->where( 'form.props.backInStock', [
                'title'       => 'This product is sold out',
                'email'       => '',
                'emailLocked' => false,
                'url'         => '/shop/products/' . $this->mug->slug . '/notify',
                'variantId'   => null,
            ] ) );
} );

it( 'does not offer it for an unpriced product, one in stock, or a grouped product', function ( Closure $make ): void {
    $this->get( '/shop/products/' . $make()->slug )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'form.props.backInStock', null ) );
} )->with( [
    'unpriced' => [ function (): Product {
        $product = Product::factory()->create();
        setStock( $product, 0 );

        return $product;
    } ],
    'in stock' => [ fn (): Product => makeProduct() ],
    'grouped'  => [ function (): Product {
        $group = Product::factory()->grouped()->create();
        $cup   = makeProduct( 800 );
        setStock( $cup, 0 );
        ProductChild::factory()->create( [ 'parent_product_id' => $group->id, 'child_product_id' => $cup->id ] );

        return $group;
    } ],
] );

it( 'signs the shopper up and tells the next page', function (): void {
    ( $this->notify )( $this->mug, [ 'email' => '  Sam@Example.com ' ] )->assertSessionHasNoErrors();

    $subscription = BackInStockSubscription::query()->sole();

    expect( $subscription->email )->toBe( 'sam@example.com' )
        ->and( (int) $subscription->product_id )->toBe( (int) $this->mug->id )
        ->and( $subscription->product_variant_id )->toBeNull()
        ->and( $subscription->locale )->toBe( 'en' );

    $this->get( '/shop/products/' . $this->mug->slug )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'feedback.notifySubscribed', true ) );
} );

it( 'treats a second signup for the same email as a success', function (): void {
    ( $this->notify )( $this->mug, [ 'email' => 'sam@example.com' ] )->assertSessionHasNoErrors();
    ( $this->notify )( $this->mug, [ 'email' => 'sam@example.com' ] )->assertSessionHasNoErrors();

    expect( BackInStockSubscription::query()->count() )->toBe( 1 );
} );

it( 'validates the email', function ( string $email, string $message ): void {
    ( $this->notify )( $this->mug, [ 'email' => $email ] )->assertSessionHasErrors( [ 'email' => $message ] );

    expect( BackInStockSubscription::query()->count() )->toBe( 0 );
} )->with( [
    'empty'   => [ '', 'Enter your email address.' ],
    'invalid' => [ 'not-an-email', 'Enter an email address like name@example.com.' ],
] );

it( 'rate-limits signups per shopper and per email address', function (): void {
    config()->set( 'artisanpack.ecommerce.rate_limits.backInStock.subscribe.per_email', 1 );

    $other = makeProduct( 1000 );
    setStock( $other, 0 );

    ( $this->notify )( $this->mug, [ 'email' => 'sam@example.com' ] );
    ( $this->notify )( $other, [ 'email' => 'Sam@Example.com' ] );

    expect( BackInStockSubscription::query()->count() )->toBe( 1 );

    $this->get( '/shop/products/' . $other->slug )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceStorefront.toasts.0.title', 'Slow down' )->where( 'feedback.notifySubscribed', false ) );

    ( $this->notify )( $other, [ 'email' => 'alex@example.com' ] );

    expect( BackInStockSubscription::query()->count() )->toBe( 2 );
} );

it( 'prefills a signed-in shopper\'s email read-only and signs them up with it', function (): void {
    shopper( [ 'email' => 'regular@example.com' ] );

    $this->get( '/shop/products/' . $this->mug->slug )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'form.props.backInStock.email', 'regular@example.com' )->where( 'form.props.backInStock.emailLocked', true ) );

    ( $this->notify )( $this->mug, [ 'email' => 'someone-else@example.com' ] )->assertSessionHasNoErrors();

    expect( BackInStockSubscription::query()->sole()->email )->toBe( 'regular@example.com' );
} );

it( 'signs up for the chosen sold-out variant', function (): void {
    $made = makeVariableProduct( [ 'red/m' => [ 'price' => 2000, 'stock' => 0 ], 'blue/m' => [ 'price' => 2000, 'stock' => 4 ] ], [], 'VAR' );

    ( $this->notify )( $made['product'], [ 'email' => 'sam@example.com', 'variant_id' => $made['variants']['red/m']->id ] )->assertSessionHasNoErrors();

    expect( (int) BackInStockSubscription::query()->sole()->product_variant_id )->toBe( $made['variants']['red/m']->id );
} );

it( 'takes no signup while a choice is missing, for a product in stock, or when the filter turns it off', function (): void {
    $made = makeVariableProduct( [ 'red/m' => [ 'price' => 2000, 'stock' => 0 ] ], [], 'VAR' );

    ( $this->notify )( $made['product'], [ 'email' => 'sam@example.com', 'selected' => [ $made['groups']['colour']->id => $made['values']['red']->id ] ] );
    ( $this->notify )( makeProduct(), [ 'email' => 'sam@example.com' ] );

    addFilter( 'ap.ecommerceStorefrontInertia.product.backInStockEnabled', static fn (): bool => false );

    ( $this->notify )( $this->mug, [ 'email' => 'sam@example.com' ] );

    expect( BackInStockSubscription::query()->count() )->toBe( 0 );
} );

it( 'refuses an array email with a validation error, not a server error', function (): void {
    ( $this->notify )( $this->mug, [ 'email' => [ 'sam@example.com' ] ] )->assertSessionHasErrors( 'email' );

    expect( BackInStockSubscription::query()->count() )->toBe( 0 );
} );
