<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Contracts\CurrencyResolver;
use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductPrice;
use ArtisanPackUI\Ecommerce\Services\StorefrontCartService;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\CurrencySwitcherPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CurrencyNames;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    config()->set( 'artisanpack.ecommerce.currency.enabled', [ 'USD', 'EUR' ] );

    // Keeps the choice in memory, the way the session does across real
    // requests, and records what it was asked to remember.
    $this->resolver = new class implements CurrencyResolver {
        public string $currency = 'USD';

        public bool $keeps = true;

        /** @var array<int, string> */
        public array $remembered = [];

        public function resolve( Request $request ): string
        {
            return $this->currency;
        }

        public function remember( Request $request, string $currency ): string
        {
            $this->remembered[] = $currency;

            if ( $this->keeps ) {
                $this->currency = $currency;
            }

            return $currency;
        }
    };

    $this->app->instance( CurrencyResolver::class, $this->resolver );
} );

/**
 * A product priced in USD and EUR.
 */
function twoCurrencyProduct( string $name = 'Mug', int $usd = 1000, int $eur = 900 ): Product
{
    $product = makeProduct( $usd, [ 'name' => $name ] );
    ProductPrice::factory()->forPriceable( $product )->create( [ 'currency' => 'EUR', 'price_amount' => $eur ] );

    return $product;
}

/**
 * Posts a currency choice from the catalog.
 */
function switchCurrency( mixed $currency ): Illuminate\Testing\TestResponse
{
    return test()->from( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->post( route( 'artisanpack.ecommerce.storefront.currency' ), [ 'currency' => $currency ] );
}

/**
 * Gives the shopper a cart holding `$product`.
 */
function cartWith( Product $product, int $quantity = 1 ): Cart
{
    $cart = app( StorefrontCart::class )->current( true );
    app( StorefrontCartService::class )->addItem( $cart, $product->id, null, $quantity );

    return $cart;
}

it( 'shares the enabled currencies by name, with the code, the current one checked', function (): void {
    $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'ecommerceStorefront.currency.current', 'USD' )
            ->where( 'ecommerceStorefront.currency.show', true )
            ->where( 'ecommerceStorefront.currency.url', '/shop/currency' )
            ->where( 'ecommerceStorefront.currency.items', [
                [ 'type' => 'radio', 'value' => 'USD', 'label' => CurrencyNames::name( 'USD' ), 'shortcut' => 'USD', 'checked' => true ],
                [ 'type' => 'radio', 'value' => 'EUR', 'label' => CurrencyNames::name( 'EUR' ), 'shortcut' => 'EUR', 'checked' => false ],
            ] ) );
} );

it( 'is hidden when the store sells in one currency', function (): void {
    config()->set( 'artisanpack.ecommerce.currency.enabled', [] );

    expect( CurrencySwitcherPresenter::present()['show'] )->toBeFalse();
} );

it( 'switches the shopper\'s currency and goes back with a toast', function (): void {
    switchCurrency( 'eur' )
        ->assertRedirect( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertSessionHasNoErrors()
        ->assertCookie( 'ecommerce_currency', 'EUR' );

    expect( $this->resolver->remembered )->toBe( [ 'EUR' ] )
        ->and( session( Toasts::SESSION_KEY ) )->toBe( [
            [ 'title' => 'Prices are now shown in EUR.', 'description' => null, 'color' => 'success' ],
        ] );

    $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'ecommerceStorefront.currency.current', 'EUR' )
            ->where( 'ecommerceStorefront.toasts.0.title', 'Prices are now shown in EUR.' ) );
} );

it( 'reprices an existing cart and says its total changed', function (): void {
    cartWith( twoCurrencyProduct(), 2 );

    switchCurrency( 'EUR' )->assertRedirect();

    $cart = Cart::query()->sole();

    expect( $cart->currency )->toBe( 'EUR' )
        ->and( $cart->total_amount )->toBe( 1800 )
        ->and( session( Toasts::SESSION_KEY )[0]['description'] )->toBe( 'Your cart was re-priced in EUR, so its total has changed.' );
} );

it( 'keeps the old currency when the cart can\'t be repriced', function (): void {
    cartWith( makeProduct( 1000, [ 'name' => 'USD only' ] ) );

    switchCurrency( 'EUR' )->assertRedirect();

    expect( Cart::query()->sole()->currency )->toBe( 'USD' )
        ->and( $this->resolver->currency )->toBe( 'USD' )
        ->and( session( Toasts::SESSION_KEY )[0]['title'] )->toBe( 'Your cart can\'t be shown in EUR.' )
        ->and( session( Toasts::SESSION_KEY )[0]['color'] )->toBe( 'error' );
} );

it( 'rejects a currency the store doesn\'t sell in', function ( mixed $currency ): void {
    switchCurrency( $currency )
        ->assertRedirect( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertSessionHasErrors( [ 'currency' => 'Choose one of the listed currencies.' ] )
        ->assertCookieMissing( 'ecommerce_currency' );

    expect( $this->resolver->remembered )->toBe( [] )
        ->and( session()->has( Toasts::SESSION_KEY ) )->toBeFalse();
} )->with( [ 'GBP', 'not-a-code', '', 'array' => [ [ 'EUR' ] ] ] );

it( 'does nothing when the current currency is chosen again', function (): void {
    switchCurrency( 'USD' )->assertRedirect();

    expect( $this->resolver->remembered )->toBe( [] )
        ->and( session()->has( Toasts::SESSION_KEY ) )->toBeFalse();
} );

it( 'rate limits repricing the cart', function (): void {
    config()->set( 'artisanpack.ecommerce.rate_limits.cart.mutate.per_cart', 1 );

    $cart = cartWith( twoCurrencyProduct() );

    switchCurrency( 'EUR' )->assertRedirect();

    // The next request finds the cart by its cookie.
    $this->withCookie( (string) config( 'artisanpack.ecommerce.cart.cookie.name', 'ecommerce_cart' ), (string) $cart->fresh()->token );
    app( StorefrontCart::class )->refresh();

    switchCurrency( 'USD' )->assertRedirect();

    // The second switch was throttled: the cart and the shopper's choice stay in EUR.
    expect( Cart::query()->sole()->currency )->toBe( 'EUR' )
        ->and( $this->resolver->currency )->toBe( 'EUR' )
        ->and( collect( session( Toasts::SESSION_KEY ) )->pluck( 'description' )->implode( ' ' ) )->toContain( 'Too many attempts' );
} );

it( 'changes nothing when the resolver won\'t keep the choice', function (): void {
    $this->resolver->keeps = false;

    cartWith( twoCurrencyProduct() );

    switchCurrency( 'EUR' )->assertRedirect();

    expect( Cart::query()->sole()->currency )->toBe( 'USD' )
        ->and( session( Toasts::SESSION_KEY ) )->toBe( [
            [ 'title' => 'Prices can\'t be shown in EUR here.', 'description' => null, 'color' => 'error' ],
        ] );
} );

it( 'names currencies in the shopper\'s language', function (): void {
    expect( CurrencyNames::label( 'EUR', 'de' ) )->toBe( 'Euro (EUR, €)' )
        ->and( CurrencyNames::label( 'USD', 'fr' ) )->toContain( 'USD' )
        ->and( CurrencyNames::label( 'CHF', 'en' ) )->toBe( 'Swiss Franc (CHF)' )
        ->and( CurrencyNames::label( 'ZZZ', 'en' ) )->toBe( 'ZZZ' );
} );

it( 'needs the CSRF token like any web form', function (): void {
    expect( app( 'router' )->getRoutes()->getByName( 'artisanpack.ecommerce.storefront.currency' )->gatherMiddleware() )->toContain( 'web' )
        ->and( app( 'router' )->getRoutes()->getByName( 'artisanpack.ecommerce.storefront.currency' )->methods() )->toBe( [ 'POST' ] );
} );
