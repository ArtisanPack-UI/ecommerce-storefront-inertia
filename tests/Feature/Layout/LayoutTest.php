<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Catalog\CategoryTree;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\Ecommerce\Services\StorefrontCartService;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CategoryPaths;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontContext;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontNavigation;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * The storefront layout's shared props (#129).
 */
beforeEach( function (): void {
    CategoryTree::flush();
    app()->forgetInstance( CategoryPaths::class );

    $this->ceramics = ProductCategory::factory()->create( [ 'name' => 'Ceramics', 'slug' => 'ceramics', 'position' => 0 ] );
    $this->mugs     = ProductCategory::factory()->create( [ 'name' => 'Mugs', 'slug' => 'mugs', 'parent_id' => $this->ceramics->id ] );
    $this->linen    = ProductCategory::factory()->create( [ 'name' => 'Linen', 'slug' => 'linen', 'position' => 1 ] );
    $this->candles  = ProductCategory::factory()->create( [ 'name' => 'Candles', 'slug' => 'candles', 'position' => 2 ] );
    $this->glass    = ProductCategory::factory()->create( [ 'name' => 'Glassware', 'slug' => 'glassware', 'position' => 3 ] );

    config( [ 'app.name' => 'Field & Kiln' ] );

    // The category, lookup and account pages are ported later; stand-ins
    // give the navigation their URLs.
    Route::middleware( 'web' )->group( static function (): void {
        Route::get( 'login', static fn (): string => 'login' )->name( 'login' );
        Route::get( 'shop/category/{path}', static fn (): string => 'category' )->where( 'path', '.*' )->name( 'artisanpack.ecommerce.storefront.category' );
        Route::get( 'shop/order-lookup', static fn (): string => 'lookup' )->name( 'artisanpack.ecommerce.storefront.lookup' );
        Route::get( 'account', static fn (): string => 'account' )->name( 'artisanpack.ecommerce.account.dashboard' );
        Route::get( 'account/orders', static fn (): string => 'orders' )->name( 'artisanpack.ecommerce.account.orders.index' );
        Route::get( 'account/addresses', static fn (): string => 'addresses' )->name( 'artisanpack.ecommerce.account.addresses' );
    } );
    app( 'router' )->getRoutes()->refreshNameLookups();
} );

afterEach( function (): void {
    removeAllFilters( 'ap.ecommerceStorefrontInertia.layout.navigation' );
    removeAllFilters( 'ap.ecommerceStorefrontInertia.layout.footerLinks' );
    removeAllFilters( 'ap.ecommerceStorefrontInertia.header.actions' );
} );

it( 'shares the store\'s name, mark and home', function (): void {
    config( [ 'artisanpack.ecommerce-storefront-inertia.storefront.tagline' => 'Small-batch ceramics.' ] );

    $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'ecommerceStorefront.store', [
                'name'    => 'Field & Kiln',
                'mark'    => 'FK',
                'url'     => route( 'artisanpack.ecommerce.storefront.catalog' ),
                'tagline' => 'Small-batch ceramics.',
            ] ) );
} );

it( 'leaves the tagline out unless it is configured', function ( mixed $tagline ): void {
    config( [ 'artisanpack.ecommerce-storefront-inertia.storefront.tagline' => $tagline ] );

    $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceStorefront.store.tagline', null ) );
} )->with( [ 'null' => null, 'blank' => '   ', 'array' => [ [ 'x' ] ] ] );

it( 'heads the page with "Shop all" plus the first three top-level categories', function (): void {
    $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceStorefront.navigation', [
            [ 'label' => 'Shop all', 'url' => route( 'artisanpack.ecommerce.storefront.catalog' ), 'current' => true ],
            [ 'label' => 'Ceramics', 'url' => url( 'shop/category/ceramics' ), 'current' => false ],
            [ 'label' => 'Linen', 'url' => url( 'shop/category/linen' ), 'current' => false ],
            [ 'label' => 'Candles', 'url' => url( 'shop/category/candles' ), 'current' => false ],
        ] ) );
} );

it( 'marks the top-level category of the category being viewed as current', function (): void {
    app( StorefrontContext::class )->setCategory( $this->mugs );

    expect( array_column( StorefrontNavigation::header(), 'current', 'label' ) )
        ->toBe( [ 'Shop all' => false, 'Ceramics' => true, 'Linen' => false, 'Candles' => false ] );
} );

it( 'lists as many categories as storefront.nav_categories allows', function (): void {
    config( [ 'artisanpack.ecommerce-storefront-inertia.storefront.nav_categories' => 0 ] );

    expect( array_column( StorefrontNavigation::header(), 'label' ) )->toBe( [ 'Shop all' ] );

    config( [ 'artisanpack.ecommerce-storefront-inertia.storefront.nav_categories' => 10 ] );

    expect( StorefrontNavigation::header() )->toHaveCount( 5 );
} );

it( 'lets hosts change the header navigation, dropping incomplete links', function (): void {
    addFilter( 'ap.ecommerceStorefrontInertia.layout.navigation', static fn ( array $links ): array => [
        ...$links,
        [ 'label' => 'Journal', 'url' => 'https://shop.test/journal', 'current' => true ],
        [ 'label' => '', 'url' => 'https://shop.test/nothing' ],
        'nope',
    ] );

    $links = StorefrontNavigation::header();

    expect( end( $links ) )->toBe( [ 'label' => 'Journal', 'url' => 'https://shop.test/journal', 'current' => true ] )
        ->and( $links )->toHaveCount( 5 );
} );

it( 'shares the footer\'s link columns, in order', function (): void {
    $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'ecommerceStorefront.footer.0.key', 'shop' )
            ->where( 'ecommerceStorefront.footer.0.title', 'Shop' )
            ->where( 'ecommerceStorefront.footer.0.links.0', [ 'label' => 'All products', 'url' => route( 'artisanpack.ecommerce.storefront.catalog' ) ] )
            ->where( 'ecommerceStorefront.footer.1.key', 'help' )
            ->where( 'ecommerceStorefront.footer.1.links', [ [ 'label' => 'Find an order', 'url' => url( 'shop/order-lookup' ) ] ] )
            ->where( 'ecommerceStorefront.footer.2.key', 'account' ) );
} );

it( 'links a signed-in shopper\'s footer to their account rather than sign in', function (): void {
    expect( array_column( StorefrontNavigation::footer()['account']['links'], 'label' ) )->toBe( [ 'Sign in', 'Orders', 'Addresses' ] );

    $this->actingAs( makeUser() );

    expect( array_column( StorefrontNavigation::footer()['account']['links'], 'label' ) )->toBe( [ 'Account', 'Orders', 'Addresses' ] );
} );

it( 'lets hosts add, change and remove footer columns', function (): void {
    addFilter( 'ap.ecommerceStorefrontInertia.layout.footerLinks', static function ( array $columns ): array {
        $columns['help']['links'][] = [ 'label' => 'Shipping & returns', 'url' => 'https://shop.test/shipping' ];
        unset( $columns['account'] );
        $columns['empty'] = [ 'title' => 'Nothing', 'links' => [] ];
        $columns[0]       = [ 'title' => 'Numbered', 'links' => [ [ 'label' => 'x', 'url' => 'y' ] ] ];

        return $columns;
    } );

    $footer = StorefrontNavigation::footer();

    expect( array_keys( $footer ) )->toBe( [ 'shop', 'help' ] )
        ->and( array_column( $footer['help']['links'], 'label' ) )->toBe( [ 'Find an order', 'Shipping & returns' ] );
} );

it( 'drops header and footer links with an unsafe URL', function (): void {
    addFilter( 'ap.ecommerceStorefrontInertia.layout.navigation', static fn ( array $links ): array => [
        ...$links,
        [ 'label' => 'Script', 'url' => 'javascript:alert(1)' ],
        [ 'label' => 'Data', 'url' => 'data:text/html,<script>alert(1)</script>' ],
        [ 'label' => 'Relative', 'url' => '/journal' ],
    ] );
    addFilter( 'ap.ecommerceStorefrontInertia.layout.footerLinks', static function ( array $columns ): array {
        $columns['help']['links'][] = [ 'label' => 'Sneaky', 'url' => ' JavaScript:alert(1)' ];

        return $columns;
    } );

    $json = json_encode( $this->withHeaders( [ 'X-Inertia' => 'true' ] )->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )->json() );

    expect( array_column( StorefrontNavigation::header(), 'label' ) )->not->toContain( 'Script', 'Data' )->toContain( 'Relative' )
        ->and( array_column( StorefrontNavigation::footer()['help']['links'], 'label' ) )->toBe( [ 'Find an order' ] )
        ->and( $json )->not->toContain( 'javascript:' )->not->toContain( 'JavaScript:' )->not->toContain( 'data:text' );
} );

it( 'makes the store mark from the first two words', function ( string $name, string $mark ): void {
    expect( StorefrontNavigation::mark( $name ) )->toBe( $mark );
} )->with( [
    'two words'   => [ 'Field & Kiln', 'FK' ],
    'one word'    => [ 'Laravel', 'L' ],
    'three words' => [ 'the little shop', 'TL' ],
    'accented'    => [ 'école ouverte', 'ÉO' ],
    'no letters'  => [ '& — !', '' ],
] );

it( 'links a guest to the host\'s sign-in route and a signed-in shopper to their account', function (): void {
    $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'ecommerceStorefront.account', [ 'url' => url( 'login' ), 'label' => 'Sign in', 'signedIn' => false ] )
            ->where( 'ecommerceStorefront.auth.login', url( 'login' ) )
            ->where( 'ecommerceStorefront.auth.register', null ) );

    $this->actingAs( makeUser() )
        ->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'ecommerceStorefront.account', [ 'url' => url( 'account' ), 'label' => 'Account', 'signedIn' => true ] ) );
} );

it( 'leaves the sign-in link out when the host has no such route', function (): void {
    config( [ 'artisanpack.ecommerce-storefront-inertia.auth.login_route' => 'missing.login' ] );

    $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'ecommerceStorefront.account', null )
            ->where( 'ecommerceStorefront.auth.login', null ) );
} );

it( 'shares the currency, account and cart header actions by default', function (): void {
    $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceStorefront.headerActions', [
            [ 'key' => 'currency', 'component' => 'currency' ],
            [ 'key' => 'account', 'component' => 'account' ],
            [ 'key' => 'cart', 'component' => 'cart' ],
        ] ) );
} );

it( 'lets satellites add, replace, and remove header actions', function (): void {
    addFilter( 'ap.ecommerceStorefrontInertia.header.actions', static function ( array $actions ): array {
        unset( $actions['currency'] );
        $actions['account']  = 'loyalty-account';
        $actions['wishlist'] = 'wishlist';
        $actions['view']     = 'ecommerce-storefront::partials.header.cart';
        $actions['markup']   = '<b>x</b>';
        $actions[3]          = 'numbered';

        return $actions;
    } );

    $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceStorefront.headerActions', [
            [ 'key' => 'account', 'component' => 'loyalty-account' ],
            [ 'key' => 'cart', 'component' => 'cart' ],
            [ 'key' => 'wishlist', 'component' => 'wishlist' ],
        ] ) );
} );

it( 'shares the search page and the "/" shortcut setting', function (): void {
    Route::get( 'shop/search', static fn (): string => 'search' )->name( 'artisanpack.ecommerce.storefront.search' );
    app( 'router' )->getRoutes()->refreshNameLookups();
    config( [ 'artisanpack.ecommerce-storefront-inertia.search.keyboard_shortcut' => false ] );

    $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceStorefront.search', [ 'url' => url( 'shop/search' ), 'shortcut' => false ] ) );
} );

it( 'shows the cart count in the header', function (): void {
    $cart = app( StorefrontCart::class )->current( true );
    app( StorefrontCartService::class )->addItem( $cart, makeProduct( 1000 )->id, null, 3 );

    $this->withCookie( (string) config( 'artisanpack.ecommerce.cart.cookie.name', 'ecommerce_cart' ), (string) $cart->fresh()->token )
        ->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'ecommerceStorefront.cart.count', 3 )
            ->where( 'ecommerceStorefront.cart.url', url( 'shop/cart' ) ) );
} );
