<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Catalog\CategoryTree;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\Ecommerce\Models\ProductPrice;
use ArtisanPackUI\Ecommerce\Models\ProductTag;
use ArtisanPackUI\Ecommerce\Models\ProductVariant;
use ArtisanPackUI\Ecommerce\Pricing\PriceDisplayResolver;
use ArtisanPackUI\Ecommerce\Support\OrderViewToken;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\PrivatePages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontSeo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

afterEach( function (): void {
    removeAllFilters( 'ap.ecommerceStorefrontInertia.seo.meta' );
    removeAllFilters( 'ap.ecommerceStorefrontInertia.seo.schema' );
} );

/**
 * The JSON-LD entries a page printed.
 *
 * @return array<int, array<string, mixed>>
 */
function jsonLd( TestResponse $response ): array
{
    preg_match_all( '#<script type="application/ld\+json" inertia data-inertia>(.*?)</script>#s', (string) $response->getContent(), $matches );

    return array_map( static fn ( string $json ): array => json_decode( $json, true, flags: JSON_THROW_ON_ERROR ), $matches[1] );
}

/**
 * The JSON-LD entry of `$type`.
 *
 * @return array<string, mixed>|null
 */
function jsonLdOf( TestResponse $response, string $type ): ?array
{
    return collect( jsonLd( $response ) )->firstWhere( '@type', $type );
}

/**
 * Registers a private test page under the storefront's middleware.
 */
function privateTestPage(): string
{
    Route::middleware( StorefrontRoutes::middleware() )->get( 'private-test-page', static fn ( Request $request ) => PrivatePages::render( $request, 'EcommerceStorefront/Cart/Index', [ 'cart' => null ], 'cart', 'Your cart' ) );

    return 'private-test-page';
}

it( 'prints the head tags the -core head-manager test replays', function (): void {
    config()->set( 'app.name', 'Acme' );
    makeProduct( 1900, [ 'name' => 'Linen shirt', 'slug' => 'linen-shirt', 'sku' => 'LINEN-1', 'short_description' => 'A breezy shirt.', 'description' => 'A breezy linen shirt.' ] );

    $html = (string) $this->get( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => 'linen-shirt' ] ) )->assertOk()->getContent();

    preg_match( '#<head>(.*?)</head>#s', $html, $head );
    preg_match_all( '#<(title|meta|link|script)\b[^>]* data-inertia>(?:.*?</\1>)?#s', $head[1] ?? '', $tags );

    $printed = implode( "\n", $tags[0] ) . "\n";
    $fixture = dirname( __DIR__, 3 ) . '/packages/ecommerce-storefront-core/tests/fixtures/seo-head.html';

    if ( '1' === getenv( 'UPDATE_FIXTURES' ) ) {
        file_put_contents( $fixture, $printed );
    }

    expect( $printed )->toBe( (string) file_get_contents( $fixture ), 'The root view\'s head tags changed: rerun with UPDATE_FIXTURES=1 and check packages/ecommerce-storefront-core/tests/head-manager.test.ts still passes.' );
} );

it( 'describes a product page: title, description, canonical, and social tags', function (): void {
    makeProduct( 1900, [ 'name' => 'Linen shirt', 'slug' => 'linen-shirt', 'short_description' => '<p>A <strong>breezy</strong>   shirt.</p>' ] );

    $this->get( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => 'linen-shirt', 'variant' => 4, 'utm_source' => 'x' ] ) )
        ->assertOk()
        ->assertSee( '<title inertia data-inertia>Linen shirt · ' . config( 'app.name' ) . '</title>', false )
        ->assertSee( '<meta name="description" content="A breezy shirt." inertia data-inertia>', false )
        ->assertSee( '<link rel="canonical" href="' . route( 'artisanpack.ecommerce.storefront.product', [ 'product' => 'linen-shirt' ] ) . '" inertia data-inertia>', false )
        ->assertSee( '<meta property="og:type" content="product" inertia data-inertia>', false )
        ->assertSee( '<meta property="og:title" content="Linen shirt" inertia data-inertia>', false )
        ->assertDontSee( '<meta name="robots"', false );
} );

it( 'shares the same tags as the seo prop for client navigations', function (): void {
    makeProduct( 1900, [ 'name' => 'Linen shirt', 'slug' => 'linen-shirt', 'sku' => 'LINEN-1', 'short_description' => 'A breezy shirt.', 'description' => 'A breezy linen shirt.' ] );

    $this->get( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => 'linen-shirt' ] ) )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'ecommerceStorefront.seo.title', 'Linen shirt' )
            ->where( 'ecommerceStorefront.seo.description', 'A breezy shirt.' )
            ->where( 'ecommerceStorefront.seo.canonical', route( 'artisanpack.ecommerce.storefront.product', [ 'product' => 'linen-shirt' ] ) )
            ->where( 'ecommerceStorefront.seo.robots', null )
            ->where( 'ecommerceStorefront.seo.type', 'product' )
            ->where( 'ecommerceStorefront.seo.siteName', config( 'app.name' ) )
            ->where( 'ecommerceStorefront.seo.openGraph', true )
            ->where( 'ecommerceStorefront.seo.schemas.0.@type', 'Product' )
            ->where( 'ecommerceStorefront.seo.schemas.1.@type', 'BreadcrumbList' ) );
} );

it( 'adds Product, Offer, and AggregateRating structured data', function (): void {
    $product = makeProduct( 1900, [ 'name' => 'Linen shirt', 'slug' => 'linen-shirt', 'sku' => 'LS-1', 'avg_rating' => 4.5, 'reviews_count' => 12 ] );
    setStock( $product, 3 );

    $schema = jsonLdOf( $this->get( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => 'linen-shirt' ] ) ), 'Product' );

    expect( $schema )->toMatchArray( [
        '@context' => 'https://schema.org',
        'name'     => 'Linen shirt',
        'sku'      => 'LS-1',
        'url'      => route( 'artisanpack.ecommerce.storefront.product', [ 'product' => 'linen-shirt' ] ),
    ] )
        ->and( $schema['offers'] )->toBe( [
            '@type'         => 'Offer',
            'price'         => '19.00',
            'priceCurrency' => 'USD',
            'availability'  => 'https://schema.org/InStock',
            'url'           => route( 'artisanpack.ecommerce.storefront.product', [ 'product' => 'linen-shirt' ] ),
        ] )
        ->and( $schema['aggregateRating'] )->toBe( [ '@type' => 'AggregateRating', 'ratingValue' => 4.5, 'reviewCount' => 12, 'bestRating' => 5, 'worstRating' => 1 ] );
} );

it( 'marks a product out of stock and leaves out a rating it doesn\'t have', function (): void {
    $product = makeProduct( 1900, [ 'slug' => 'mug' ] );
    setStock( $product, 0 );

    $schema = jsonLdOf( $this->get( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => 'mug' ] ) ), 'Product' );

    expect( $schema['offers']['availability'] )->toBe( 'https://schema.org/OutOfStock' )
        ->and( $schema )->not->toHaveKey( 'aggregateRating' );
} );

it( 'gives a product with a price range an AggregateOffer', function (): void {
    $product = Product::factory()->variable()->create( [ 'slug' => 'tee' ] );

    foreach ( [ 1500, 2500 ] as $position => $amount ) {
        $variant = ProductVariant::factory()->create( [ 'product_id' => $product->id, 'position' => $position ] );
        ProductPrice::factory()->forPriceable( $variant )->create( [ 'currency' => 'USD', 'price_amount' => $amount, 'compare_at_amount' => null ] );
    }

    $offer = jsonLdOf( $this->get( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => 'tee' ] ) ), 'Product' )['offers'];

    expect( $offer )->toMatchArray( [ '@type' => 'AggregateOffer', 'lowPrice' => '15.00', 'highPrice' => '25.00', 'priceCurrency' => 'USD' ] );
} );

it( 'reports a pricing failure and still describes the product', function (): void {
    $product = makeProduct( 1900, [ 'name' => 'Mug', 'slug' => 'mug' ] );
    $this->mock( PriceDisplayResolver::class, static fn ( $mock ) => $mock->shouldReceive( 'for' )->andThrow( new RuntimeException( 'Pricing is down.' ) ) );

    $seo = app( StorefrontSeo::class )->product( $product, 'USD' );

    expect( collect( $seo->schemas() )->firstWhere( '@type', 'Product' ) )->toHaveKey( 'name', 'Mug' )->not->toHaveKey( 'offers' );
} );

it( 'adds breadcrumbs from the shop through the product\'s category', function (): void {
    $home    = ProductCategory::factory()->create( [ 'name' => 'Home', 'slug' => 'home' ] );
    $kitchen = ProductCategory::factory()->create( [ 'name' => 'Kitchen', 'slug' => 'kitchen', 'parent_id' => $home->id ] );
    $product = makeProduct( 1900, [ 'name' => 'Kettle', 'slug' => 'kettle' ] );
    $product->categories()->attach( $kitchen->id );
    CategoryTree::flush();

    $crumbs = jsonLdOf( $this->get( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => 'kettle' ] ) ), 'BreadcrumbList' )['itemListElement'];

    expect( array_column( $crumbs, 'name' ) )->toBe( [ 'Shop', 'Home', 'Kitchen', 'Kettle' ] )
        ->and( array_column( $crumbs, 'position' ) )->toBe( [ 1, 2, 3, 4 ] )
        ->and( $crumbs[2]['item'] )->toBe( route( 'artisanpack.ecommerce.storefront.category', [ 'path' => 'home/kitchen' ] ) );
} );

it( 'keeps a closing script tag in a product name from breaking out of the JSON-LD', function (): void {
    makeProduct( 1900, [ 'name' => 'Mug </script><script>alert(1)</script>', 'slug' => 'mug' ] );

    $response = $this->get( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => 'mug' ] ) );

    expect( (string) $response->getContent() )->not->toContain( '<script>alert(1)' )
        ->and( jsonLdOf( $response, 'Product' )['name'] )->toBe( 'Mug </script><script>alert(1)</script>' );
} );

it( 'describes a category page with its own description and page number', function (): void {
    ProductCategory::factory()->create( [ 'name' => 'Kitchen', 'slug' => 'kitchen', 'description' => 'Pots, pans, and kettles.' ] );
    CategoryTree::flush();

    $url = route( 'artisanpack.ecommerce.storefront.category', [ 'path' => 'kitchen' ] );

    $this->get( $url . '?sort=price&in_stock=1&page=2' )
        ->assertSee( '<title inertia data-inertia>Kitchen – Page 2', false )
        ->assertSee( '<meta name="description" content="Pots, pans, and kettles." inertia data-inertia>', false )
        ->assertSee( '<link rel="canonical" href="' . $url . '?page=2" inertia data-inertia>', false );

    $this->get( $url . '?page=1&sort=name' )->assertSee( '<link rel="canonical" href="' . $url . '" inertia data-inertia>', false );
} );

it( 'drops an unknown category filter from the catalog\'s canonical URL', function (): void {
    $url = route( 'artisanpack.ecommerce.storefront.catalog' );

    $this->get( $url . '?category=nope' )->assertSee( '<link rel="canonical" href="' . $url . '" inertia data-inertia>', false );
} );

it( 'points a category filter\'s canonical URL at the category page, keeps the page, and drops the rest', function (): void {
    $kitchen = ProductCategory::factory()->create( [ 'name' => 'Kitchen', 'slug' => 'kitchen' ] );
    ProductCategory::factory()->create( [ 'name' => 'Tea', 'slug' => 'tea', 'parent_id' => $kitchen->id ] );
    CategoryTree::flush();

    $url = route( 'artisanpack.ecommerce.storefront.catalog' );

    $this->get( $url . '?sort=-price&price_min=100&category=kitchen&attr[colour][]=red&page=3' )
        ->assertSee( '<link rel="canonical" href="' . route( 'artisanpack.ecommerce.storefront.category', [ 'path' => 'kitchen' ] ) . '?page=3" inertia data-inertia>', false )
        ->assertSee( '<title inertia data-inertia>Shop – Page 3', false );

    $this->get( $url . '?per_page=48&on_sale=1' )->assertSee( '<link rel="canonical" href="' . $url . '" inertia data-inertia>', false );

    $this->get( $url . '?category=tea&page=2' )
        ->assertSee( '<link rel="canonical" href="' . route( 'artisanpack.ecommerce.storefront.category', [ 'path' => 'kitchen/tea' ] ) . '?page=2" inertia data-inertia>', false );
} );

it( 'describes a tag page', function (): void {
    ProductTag::factory()->create( [ 'name' => 'Gift', 'slug' => 'gift' ] );

    $this->get( route( 'artisanpack.ecommerce.storefront.tag', [ 'tag' => 'gift' ] ) . '?sort=name' )
        ->assertSee( '<title inertia data-inertia>Gift', false )
        ->assertSee( '<meta name="description" content="Shop products tagged Gift." inertia data-inertia>', false )
        ->assertSee( '<link rel="canonical" href="' . route( 'artisanpack.ecommerce.storefront.tag', [ 'tag' => 'gift' ] ) . '" inertia data-inertia>', false );
} );

it( 'keeps search results out of the index but follows their links', function (): void {
    $this->get( route( 'artisanpack.ecommerce.storefront.search', [ 'q' => 'mug' ] ) )
        ->assertSee( '<title inertia data-inertia>Search results for &quot;mug&quot;', false )
        ->assertSee( '<meta name="robots" content="' . StorefrontSeo::NOINDEX_FOLLOW . '" inertia data-inertia>', false )
        ->assertHeader( 'X-Robots-Tag', StorefrontSeo::NOINDEX_FOLLOW )
        ->assertDontSee( 'og:title', false )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'ecommerceStorefront.seo.robots', StorefrontSeo::NOINDEX_FOLLOW )
            ->where( 'ecommerceStorefront.seo.openGraph', false ) );
} );

it( 'keeps a private page out of search engines and caches', function (): void {
    $this->get( privateTestPage() )
        ->assertOk()
        ->assertSee( '<title inertia data-inertia>Your cart · ' . config( 'app.name' ) . '</title>', false )
        ->assertSee( '<meta name="robots" content="' . StorefrontSeo::NOINDEX . '" inertia data-inertia>', false )
        ->assertHeader( 'X-Robots-Tag', StorefrontSeo::NOINDEX )
        ->assertHeader( 'Referrer-Policy', 'same-origin' )
        ->assertDontSee( 'og:title', false )
        ->assertDontSee( 'rel="canonical"', false )
        ->assertInertia( fn ( Assert $page ) => $page
            ->component( 'EcommerceStorefront/Cart/Index' )
            ->where( 'ecommerceStorefront.seo.robots', StorefrontSeo::NOINDEX )
            ->where( 'ecommerceStorefront.seo.title', 'Your cart' ) );

    expect( (string) $this->get( privateTestPage() )->headers->get( 'Cache-Control' ) )->toContain( 'no-store' )->toContain( 'private' );
} );

it( 'keeps a private page private on an Inertia visit too', function (): void {
    $this->get( privateTestPage(), [ 'X-Inertia' => 'true' ] )
        ->assertOk()
        ->assertHeader( 'X-Inertia', 'true' )
        ->assertHeader( 'X-Robots-Tag', StorefrontSeo::NOINDEX )
        ->assertJsonPath( 'props.ecommerceStorefront.seo.robots', StorefrontSeo::NOINDEX )
        ->assertJsonPath( 'encryptHistory', true );
} );

it( 'keeps the shopper\'s own pages out of search engines', function ( string $route, string $component, bool $auth ): void {
    if ( $auth ) {
        shopper();
    }

    $this->get( route( $route ) )
        ->assertOk()
        ->assertSee( '<meta name="robots" content="' . StorefrontSeo::NOINDEX . '" inertia data-inertia>', false )
        ->assertHeader( 'X-Robots-Tag', StorefrontSeo::NOINDEX )
        ->assertHeader( 'Referrer-Policy', 'same-origin' )
        ->assertDontSee( 'og:title', false )
        ->assertInertia( fn ( Assert $page ) => $page
            ->component( $component )
            ->where( 'ecommerceStorefront.seo.robots', StorefrontSeo::NOINDEX ) );
} )->with( [
    'cart'      => [ 'artisanpack.ecommerce.storefront.cart', 'EcommerceStorefront/Cart/Index', false ],
    'lookup'    => [ 'artisanpack.ecommerce.storefront.lookup', 'EcommerceStorefront/Order/Lookup', false ],
    'account'   => [ 'artisanpack.ecommerce.account.dashboard', 'EcommerceStorefront/Account/Dashboard', true ],
    'orders'    => [ 'artisanpack.ecommerce.account.orders.index', 'EcommerceStorefront/Account/Orders', true ],
    'addresses' => [ 'artisanpack.ecommerce.account.addresses', 'EcommerceStorefront/Account/Addresses', true ],
] );

it( 'keeps the checkout out of search engines', function (): void {
    checkoutCart();
    keepCheckoutSession();

    $this->get( route( 'artisanpack.ecommerce.storefront.checkout' ) )
        ->assertOk()
        ->assertSee( '<meta name="robots" content="' . StorefrontSeo::NOINDEX . '" inertia data-inertia>', false )
        ->assertHeader( 'X-Robots-Tag', StorefrontSeo::NOINDEX )
        ->assertDontSee( 'og:title', false )
        ->assertInertia( fn ( Assert $page ) => $page
            ->component( 'EcommerceStorefront/Checkout/Index' )
            ->where( 'ecommerceStorefront.seo.robots', StorefrontSeo::NOINDEX ) );
} );

it( 'keeps an order confirmation and a signed order view out of search engines', function (): void {
    [, $customer ] = shopper();
    $order         = placedOrder( [], $customer );

    $this->get( route( 'artisanpack.ecommerce.storefront.confirmation', [ 'order' => $order->id ] ) )
        ->assertOk()
        ->assertHeader( 'X-Robots-Tag', StorefrontSeo::NOINDEX )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceStorefront.seo.robots', StorefrontSeo::NOINDEX ) );

    $token = OrderViewToken::for( $order );

    $this->get( route( 'artisanpack.ecommerce.storefront.order-view', [ 'token' => $token ] ) )
        ->assertOk()
        ->assertHeader( 'X-Robots-Tag', StorefrontSeo::NOINDEX )
        ->assertHeader( 'Referrer-Policy', 'same-origin' )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceStorefront.seo.robots', StorefrontSeo::NOINDEX ) );
} );

it( 'marks any response private', function (): void {
    $response = PrivatePages::keep( redirect()->to( '/shop' ) );

    expect( $response->headers->get( 'X-Robots-Tag' ) )->toBe( StorefrontSeo::NOINDEX )
        ->and( $response->headers->get( 'Referrer-Policy' ) )->toBe( 'same-origin' )
        ->and( (string) $response->headers->get( 'Cache-Control' ) )->toContain( 'no-store' );
} );

it( 'lets a filter change any page\'s tags', function (): void {
    makeProduct( 1900, [ 'name' => 'Linen shirt', 'slug' => 'linen-shirt' ] );

    addFilter( 'ap.ecommerceStorefrontInertia.seo.meta', static function ( array $meta, ?string $page, $subject ): array {
        if ( 'product' === $page ) {
            $meta['title']       = 'Buy ' . $subject->name;
            $meta['description'] = str_repeat( 'Long ', 60 );
            $meta['image']       = 'javascript:alert(1)';
        }

        return $meta;
    }, 10, 3 );

    $this->get( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => 'linen-shirt' ] ) )
        ->assertSee( '<title inertia data-inertia>Buy Linen shirt', false )
        ->assertSee( 'content="' . trim( str_repeat( 'Long ', 32 ) ) . '...', false )
        ->assertDontSee( 'javascript:alert', false );
} );

it( 'keeps the tags a filter leaves out, and drops the ones it sets to null', function (): void {
    addFilter( 'ap.ecommerceStorefrontInertia.seo.meta', static fn ( array $meta ): array => [ 'title' => 'Your basket' ] );

    $this->get( privateTestPage() )
        ->assertSee( '<title inertia data-inertia>Your basket', false )
        ->assertSee( '<meta name="robots" content="noindex, nofollow" inertia data-inertia>', false );

    removeAllFilters( 'ap.ecommerceStorefrontInertia.seo.meta' );
    addFilter( 'ap.ecommerceStorefrontInertia.seo.meta', static fn ( array $meta ): array => [ 'canonical' => null ] );

    $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertDontSee( 'rel="canonical"', false )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceStorefront.seo.canonical', null ) );
} );

it( 'lets a filter change the structured data', function (): void {
    makeProduct( 1900, [ 'slug' => 'mug' ] );

    addFilter( 'ap.ecommerceStorefrontInertia.seo.schema', static function ( array $schemas, ?string $page ): array {
        $schemas   = array_values( array_filter( $schemas, static fn ( array $schema ): bool => 'BreadcrumbList' !== $schema['@type'] ) );
        $schemas[] = [ '@context' => 'https://schema.org', '@type' => 'Organization', 'name' => 'Acme ' . $page ];
        $schemas[] = 'not an entry';

        return $schemas;
    }, 10, 2 );

    $types = array_column( jsonLd( $this->get( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => 'mug' ] ) ) ), '@type' );

    expect( $types )->toBe( [ 'Product', 'Organization' ] );
} );

it( 'seo.meta and seo.schema: change a page\'s tags and structured data', function (): void {
    addFilter( 'ap.ecommerceStorefrontInertia.seo.meta', static fn ( array $meta, ?string $page ): array => [ 'description' => 'Handmade in ' . $page ] + $meta, 10, 2 );
    addFilter( 'ap.ecommerceStorefrontInertia.seo.schema', static fn ( array $schemas ): array => [ [ '@context' => 'https://schema.org', '@type' => 'Store', 'name' => 'Acme' ] ] );

    $this->get( route( 'artisanpack.ecommerce.storefront.catalog' ) )
        ->assertSee( '<meta name="description" content="Handmade in catalog" inertia data-inertia>', false )
        ->assertSee( '"@type":"Store"', false );

    expect( app( StorefrontSeo::class )->schemas() )->toBe( [ [ '@context' => 'https://schema.org', '@type' => 'Store', 'name' => 'Acme' ] ] );
} );

it( 'hands the structured data to the SEO package when it is installed', function (): void {
    require_once dirname( __DIR__, 2 ) . '/Fixtures/Seo/SchemaCollectorStub.php';

    $collector = new ArtisanPackUI\SEO\Support\SchemaCollector();
    app()->instance( StorefrontSeo::SCHEMA_COLLECTOR, $collector );

    makeProduct( 1900, [ 'name' => 'Linen shirt', 'slug' => 'linen-shirt' ] );

    $seo = app( StorefrontSeo::class )->product( Product::query()->first(), 'USD' );

    expect( StorefrontSeo::seoPackageInstalled() )->toBeTrue()
        ->and( $seo->inlineSchemas() )->toBe( [] )
        ->and( $seo->props()['schemas'] )->toBe( [] )
        ->and( array_column( $collector->entries, '@type' ) )->toBe( [ 'Product', 'BreadcrumbList' ] );
} );

it( 'renders the structured data itself without the SEO package', function (): void {
    expect( StorefrontSeo::seoPackageInstalled() )->toBeFalse();

    makeProduct( 1900, [ 'slug' => 'mug' ] );

    expect( jsonLd( $this->get( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => 'mug' ] ) ) ) )->toHaveCount( 2 );
} );

it( 'prints the tags in the root view\'s head, once', function (): void {
    makeProduct( 1900, [ 'slug' => 'mug' ] );

    $html = (string) $this->get( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => 'mug' ] ) )->getContent();

    expect( strpos( $html, '<link rel="canonical"' ) )->toBeLessThan( strpos( $html, '</head>' ) )
        ->and( strpos( $html, 'application/ld+json' ) )->toBeLessThan( strpos( $html, '</head>' ) )
        ->and( substr_count( $html, '<title' ) )->toBe( 1 )
        ->and( substr_count( $html, 'rel="canonical"' ) )->toBe( 1 );
} );

it( 'titles a page with no tags of its own "Shop"', function (): void {
    Route::middleware( StorefrontRoutes::middleware() )->get( 'plain-test-page', static fn () => Inertia\Inertia::render( 'EcommerceStorefront/Plain' ) );

    $this->get( 'plain-test-page' )
        ->assertSee( '<title inertia data-inertia>Shop · ' . config( 'app.name' ) . '</title>', false )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceStorefront.seo.title', null )->where( 'ecommerceStorefront.seo.schemas', [] ) );
} );
