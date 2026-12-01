<?php

declare( strict_types=1 );

use ArtisanPackUI\CMSFramework\Modules\SiteEditor\Resolution\TemplateResolver;
use ArtisanPackUI\Ecommerce\Catalog\CategoryTree;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\Ecommerce\Models\ProductTag;
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\ProductCatalogBlock;
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\StorefrontBlocks;
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\StorefrontTemplates;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontContext;
use Inertia\Testing\AssertableInertia as Assert;

require_once dirname( __DIR__, 2 ) . '/Fixtures/VisualEditor/helpers.php';

afterEach( function (): void {
    if ( class_exists( TemplateResolver::class, false ) ) {
        TemplateResolver::$saved  = [];
        TemplateResolver::$blocks = [];
        TemplateResolver::$fails  = false;
    }

    foreach ( [ 'ap.visualEditor.templates', 'ap.visualEditor.patterns', 'ap.visualEditor.resources', 'ap.ecommerceStorefrontInertia.templates', 'ap.ecommerceStorefrontInertia.patterns' ] as $hook ) {
        removeAllFilters( $hook );
    }
} );

it( 'offers the default templates to the site editor when templates are on', function (): void {
    installTemplates();

    StorefrontBlocks::boot( app() );

    $templates = applyFilters( 'ap.visualEditor.templates', [] );

    expect( array_keys( $templates ) )->toBe( StorefrontTemplates::TEMPLATES )
        ->and( $templates['single-product'] )->toMatchArray( [
            'slug'           => 'single-product',
            'theme'          => StorefrontTemplates::FALLBACK_THEME,
            'title'          => 'Single Product',
            'source'         => 'theme',
            'has_theme_file' => true,
            'is_custom'      => false,
            'raw_content'    => '<!-- wp:artisanpack-commerce/single-product /-->',
        ] )
        ->and( $templates['product-category']['raw_content'] )->toContain( '<!-- wp:artisanpack-commerce/product-catalog /-->' )
        ->and( $templates['cart']['raw_content'] )->toContain( '<!-- wp:artisanpack-commerce/cart-contents /-->' )->toContain( '>Cart</h1>' )
        ->and( $templates['checkout']['raw_content'] )->toContain( '<!-- wp:artisanpack-commerce/checkout-steps /-->' );
} );

it( 'offers no templates when templates are off, and keeps a template the host provides', function (): void {
    installTemplates( [], false );
    StorefrontBlocks::boot( app() );

    expect( applyFilters( 'ap.visualEditor.templates', [] ) )->toBe( [] );

    removeAllFilters( 'ap.visualEditor.patterns' );
    config( [ 'artisanpack.ecommerce-storefront-inertia.visual_editor.templates' => true ] );
    StorefrontBlocks::boot( app() );

    $templates = applyFilters( 'ap.visualEditor.templates', [ 'cart' => [ 'slug' => 'cart', 'title' => 'Our cart' ] ] );

    expect( $templates['cart']['title'] )->toBe( 'Our cart' );
} );

it( 'offers the commerce patterns whenever the blocks are registered', function (): void {
    installTemplates( [], false );

    StorefrontBlocks::boot( app() );

    $patterns = applyFilters( 'ap.visualEditor.patterns', [] );

    expect( array_keys( $patterns ) )->toBe( [
        'artisanpack-commerce/featured-products',
        'artisanpack-commerce/shop-by-category',
        'artisanpack-commerce/sale-banner-grid',
    ] )
        ->and( $patterns['artisanpack-commerce/featured-products'] )->toMatchArray( [ 'title' => 'Featured products', 'source' => 'theme', 'synced' => false, 'categories' => [ 'commerce' ] ] )
        ->and( $patterns['artisanpack-commerce/featured-products']['raw_content'] )->toContain( '<!-- wp:artisanpack-commerce/product-grid {"source":"featured","limit":4,"columns":4} /-->' )
        ->and( $patterns['artisanpack-commerce/shop-by-category']['raw_content'] )->toContain( 'wp:artisanpack-commerce/category-grid' )
        ->and( $patterns['artisanpack-commerce/sale-banner-grid']['raw_content'] )->toContain( 'On sale now' )->toContain( '"source":"on_sale"' );
} );

it( 'builds the featured products pattern from a heading row with a design-system "Shop all" link over the featured grid', function (): void {
    $content = StorefrontTemplates::patterns()['artisanpack-commerce/featured-products']['content'];

    preg_match( '#<!-- wp:paragraph \{"className":"ec-pattern__link"\} -->\n<p class="ec-pattern__link">(.+)</p>\n<!-- /wp:paragraph -->#', $content, $link );

    expect( $content )->toStartWith( '<!-- wp:group {"className":"ec-pattern"} -->' )
        ->toContain( '<!-- wp:group {"className":"ec-pattern__header","layout":{"type":"flex","justifyContent":"space-between","verticalAlignment":"center"}} -->' )
        ->toContain( '<h2 class="wp-block-heading ec-pattern__title">Featured products</h2>' )
        ->and( $link )->not->toBeEmpty()
        ->and( $link[1] )->toContain( 'href="' . route( 'artisanpack.ecommerce.storefront.catalog', [], false ) . '"' )
        ->not->toContain( 'href="http' )
        ->toContain( 'class="apui-link"' )
        ->toContain( 'data-standalone' )
        ->toContain( 'Shop all' )
        ->toContain( 'data-part="iconEnd"' )
        ->toContain( 'data-mirror' )
        ->not->toContain( "\n" )
        ->and( strpos( $content, 'ec-pattern__header' ) )->toBeLessThan( strpos( $content, 'wp:artisanpack-commerce/product-grid' ) );
} );

it( 'leaves the storefront links out of the patterns without the storefront routes', function (): void {
    app( 'router' )->setRoutes( new Illuminate\Routing\RouteCollection() );

    $patterns = StorefrontTemplates::patterns();

    expect( $patterns['artisanpack-commerce/featured-products']['content'] )->toContain( '>Featured products</h2>' )->not->toContain( 'Shop all' )
        ->and( $patterns['artisanpack-commerce/sale-banner-grid']['content'] )->toContain( 'On sale now' )->not->toContain( 'ec-sale-banner__action' );
} );

it( 'builds the sale banner on the accent fill, with design-system badge and button markup', function (): void {
    $content = StorefrontTemplates::patterns()['artisanpack-commerce/sale-banner-grid']['content'];

    preg_match( '#<p class="ec-sale-banner__badge">(.+)</p>#', $content, $badge );
    preg_match( '#<p class="ec-sale-banner__action">(.+)</p>#', $content, $action );

    expect( $content )->toContain( '<!-- wp:group {"className":"ec-sale-banner","layout":{"type":"flex","flexWrap":"wrap","verticalAlignment":"stretch"},"style":{"spacing":{"blockGap":"0"}}} -->' )
        ->toContain( '<figure class="wp-block-image ec-sale-banner__media" style="margin-bottom:0"><img alt=""/></figure>' )
        ->toContain( '<!-- wp:artisanpack-commerce/product-grid {"source":"on_sale","limit":4,"columns":4} /-->' )
        ->and( $badge[1] )->toMatch( '/class="apui-badge"[^>]*data-variant="solid"[^>]*data-color="accent"/' )->toContain( 'Sale' )
        ->and( $action[1] )->toContain( 'href="' . route( 'artisanpack.ecommerce.storefront.catalog', [ 'on_sale' => 1 ], false ) . '"' )
        ->toMatch( '/class="apui-button"[^>]*data-color="neutral"[^>]*data-size="lg"/' )
        ->toContain( 'Shop the sale' );
} );

it( 'translates and escapes the pattern and template copy', function (): void {
    app()->setLocale( 'fr' );
    app( 'translator' )->addLines( [
        '*.Featured products' => 'Produits phares',
        '*.Shop all'          => 'Tout voir',
        '*.Shop'              => '<script>alert(1)</script>',
    ], 'fr', '*' );

    expect( StorefrontTemplates::patterns()['artisanpack-commerce/featured-products']['content'] )->toContain( '>Produits phares</h2>' )->toContain( 'Tout voir' )
        ->and( StorefrontTemplates::templates()['product-archive']['content'] )->not->toContain( '<script>' )->toContain( '&lt;script&gt;' );
} );

it( 'builds each default template as a group of its blocks under a page heading', function ( string $slug, ?string $heading, string $block ): void {
    $content = StorefrontTemplates::templates()[ $slug ]['content'];

    expect( $content )->toStartWith( '<!-- wp:group {"className":"ec-template"} -->' )
        ->toContain( '<!-- wp:artisanpack-commerce/' . $block . ' /-->' );

    if ( null !== $heading ) {
        expect( $content )->toContain( '<h1 class="wp-block-heading ec-template__title">' . $heading . '</h1>' );
    } else {
        expect( $content )->not->toContain( 'wp:heading' );
    }
} )->with( [
    'archive'  => [ 'product-archive', 'Shop', 'product-catalog' ],
    'category' => [ 'product-category', null, 'product-catalog' ],
    'tag'      => [ 'product-tag', null, 'product-catalog' ],
    'cart'     => [ 'cart', 'Cart', 'cart-contents' ],
    'checkout' => [ 'checkout', 'Checkout', 'checkout-steps' ],
    'search'   => [ 'search-results', 'Search', 'product-catalog' ],
] );

it( 'lets hosts change the templates and patterns, dropping incomplete ones', function (): void {
    addFilter( 'ap.ecommerceStorefrontInertia.templates', static fn ( array $templates ): array => [
        'single-product' => [ 'title' => 'Product', 'content' => '<!-- wp:artisanpack-commerce/product-price /-->' ],
        'broken'         => [ 'title' => '', 'content' => 'x' ],
        'Bad Slug!'      => [ 'title' => 'Bad', 'content' => 'x' ],
    ] );
    addFilter( 'ap.ecommerceStorefrontInertia.patterns', static fn (): string => 'nope' );

    expect( StorefrontTemplates::templates() )->toBe( [ 'single-product' => [ 'title' => 'Product', 'description' => '', 'content' => '<!-- wp:artisanpack-commerce/product-price /-->' ] ] )
        ->and( StorefrontTemplates::patterns() )->toBe( [] );
} );

it( 'builds each page\'s template chain, most specific first', function (): void {
    $product  = makeProduct( 1000, [ 'slug' => 'linen-shirt', 'type' => 'simple' ] );
    $category = ProductCategory::factory()->create( [ 'slug' => 'gifts' ] );
    $tag      = ProductTag::factory()->create( [ 'slug' => 'sale' ] );

    expect( StorefrontTemplates::chain( 'product', $product ) )->toBe( [ 'single-product-linen-shirt', 'single-product-simple', 'single-product' ] )
        ->and( StorefrontTemplates::chain( 'category', $category ) )->toBe( [ 'product-category-gifts', 'product-category', 'product-archive' ] )
        ->and( StorefrontTemplates::chain( 'tag', $tag ) )->toBe( [ 'product-tag-sale', 'product-tag', 'product-archive' ] )
        ->and( StorefrontTemplates::chain( 'catalog' ) )->toBe( [ 'product-archive' ] )
        ->and( StorefrontTemplates::chain( 'cart' ) )->toBe( [ 'cart' ] )
        ->and( StorefrontTemplates::chain( 'search' ) )->toBe( [ 'search-results' ] )
        ->and( StorefrontTemplates::chain( 'unknown' ) )->toBe( [] );
} );

it( 'picks the most specific saved template, or none', function (): void {
    $product = makeProduct( 1000, [ 'slug' => 'linen-shirt' ] );

    installTemplates( [ 'single-product', 'single-product-simple' ] );
    expect( StorefrontTemplates::for( 'product', $product ) )->toBe( 'single-product-simple' );

    installTemplates( [ 'single-product-linen-shirt', 'single-product' ] );
    expect( StorefrontTemplates::for( 'product', $product ) )->toBe( 'single-product-linen-shirt' );

    installTemplates( [] );
    expect( StorefrontTemplates::for( 'product', $product ) )->toBeNull();

    installTemplates( [ 'single-product' ], false );
    expect( StorefrontTemplates::for( 'product', $product ) )->toBeNull();
} );

it( 'sends no template prop until a template is saved, or when the lookup fails', function (): void {
    makeProduct( 1000, [ 'name' => 'Linen shirt', 'slug' => 'linen-shirt' ] );

    expect( storefrontPage( 'product', [], [ 'product' => 'linen-shirt' ] )[ StorefrontTemplates::PROP ] )->toBeNull();

    installTemplates();
    expect( storefrontPage( 'product', [], [ 'product' => 'linen-shirt' ] )[ StorefrontTemplates::PROP ] )->toBeNull();

    installTemplates( [ 'single-product' ] );
    TemplateResolver::$fails = true;
    expect( storefrontPage( 'product', [], [ 'product' => 'linen-shirt' ] )[ StorefrontTemplates::PROP ] )->toBeNull();
} );

it( 'sends a page\'s saved template with each commerce block\'s props', function (): void {
    makeProduct( 1000, [ 'name' => 'Linen shirt', 'slug' => 'linen-shirt' ] );
    installTemplates( [ 'single-product' ], true, [ 'single-product' => [
        [ 'name' => 'core/group', 'attributes' => [], 'innerBlocks' => [
            [ 'name' => 'core/heading', 'attributes' => [ 'content' => 'Hi' ], 'innerBlocks' => [] ],
            [ 'name' => 'artisanpack-commerce/product-price', 'attributes' => [], 'innerBlocks' => [] ],
            [ 'clientId' => 'mine', 'name' => 'artisanpack-commerce/add-to-cart', 'attributes' => [ 'buttonText' => 'Buy' ], 'innerBlocks' => [] ],
            [ 'name' => 'artisanpack-commerce/unknown', 'attributes' => [], 'innerBlocks' => [] ],
        ] ],
    ] ] );

    $this->get( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => 'linen-shirt' ] ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page
            ->component( 'EcommerceStorefront/Product/Show' )
            ->where( StorefrontTemplates::PROP . '.slug', 'single-product' )
            ->where( StorefrontTemplates::PROP . '.theme', 'acme' )
            ->where( StorefrontTemplates::PROP . '.blocks.0.innerBlocks.1.clientId', 'ec-block-1' )
            ->where( StorefrontTemplates::PROP . '.blocks.0.innerBlocks.2.clientId', 'mine' )
            ->where( StorefrontTemplates::PROP . '.blockProps.ec-block-1.name', 'artisanpack-commerce/product-price' )
            ->where( StorefrontTemplates::PROP . '.blockProps.ec-block-1.props.price.amount', '$10.00' )
            ->where( StorefrontTemplates::PROP . '.blockProps.mine.props.buttonText', 'Buy' )
            ->where( StorefrontTemplates::PROP . '.blockProps.ec-block-3', null )
            ->missing( StorefrontTemplates::PROP . '.blocks.0.innerBlocks.0.clientId' )
            ->where( 'product.name', 'Linen shirt' ),
        );
} );

it( 'gives a category its own template, falling back to the shop template', function (): void {
    ProductCategory::factory()->create( [ 'name' => 'Gifts', 'slug' => 'gifts' ] );
    ProductCategory::factory()->create( [ 'name' => 'Lamps', 'slug' => 'lamps' ] );
    CategoryTree::flush();
    installTemplates( [ 'product-category-gifts', 'product-archive' ] );

    expect( storefrontPage( 'category', [], [ 'path' => 'gifts' ] )[ StorefrontTemplates::PROP ]['slug'] )->toBe( 'product-category-gifts' )
        ->and( storefrontPage( 'category', [], [ 'path' => 'lamps' ] )[ StorefrontTemplates::PROP ]['slug'] )->toBe( 'product-archive' );
} );

it( 'sends the catalog, search, and cart pages\' saved templates', function ( string $route, array $query, string $slug ): void {
    installTemplates( [ $slug ] );

    expect( storefrontPage( $route, $query )[ StorefrontTemplates::PROP ]['slug'] )->toBe( $slug );
} )->with( [
    'catalog' => [ 'catalog', [], 'product-archive' ],
    'search'  => [ 'search', [ 'q' => 'linen' ], 'search-results' ],
    'cart'    => [ 'cart', [], 'cart' ],
] );

it( 'sends no template for pages without one, such as the account', function (): void {
    installTemplates( StorefrontTemplates::TEMPLATES );

    $order = placedOrder();

    expect( storefrontPage( 'order-view', [], [ 'token' => ArtisanPackUI\Ecommerce\Support\OrderViewToken::for( $order ) ] )[ StorefrontTemplates::PROP ] )->toBeNull();
} );

it( 'steps the category or tag title down to h2 when the page falls back to the shop template', function (): void {
    $kitchen = ProductCategory::factory()->create( [ 'name' => 'Kitchen', 'slug' => 'kitchen' ] );
    $gift    = ProductTag::factory()->create( [ 'name' => 'Gift', 'slug' => 'gift' ] );
    CategoryTree::flush();
    installTemplates( [ 'product-archive' ] );

    $block   = app( ProductCatalogBlock::class );
    $context = app( StorefrontContext::class );

    expect( StorefrontTemplates::for( 'category', $kitchen ) )->toBe( 'product-archive' );
    $context->setPage( 'category' )->setCategory( $kitchen );
    expect( $block->present( [] )['props']['headingLevel'] )->toBe( 2 );

    expect( StorefrontTemplates::for( 'tag', $gift ) )->toBe( 'product-archive' );
    $context->setPage( 'tag' )->setCategory( null )->setTag( $gift );
    expect( $block->present( [] )['props']['headingLevel'] )->toBe( 2 );

    installTemplates( [ 'product-category', 'product-archive' ] );
    expect( StorefrontTemplates::for( 'category', $kitchen ) )->toBe( 'product-category' );
    $context->setPage( 'category' )->setTag( null )->setCategory( $kitchen );
    expect( $block->present( [] )['props']['headingLevel'] )->toBe( 1 );
} );
