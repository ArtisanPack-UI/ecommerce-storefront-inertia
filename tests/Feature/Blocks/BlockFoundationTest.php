<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Catalog\CategoryTree;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\AddToCartBlock;
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\ProductGridBlock;
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\ProductPriceBlock;
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\StorefrontBlock;
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\StorefrontBlocks;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontContext;

require_once dirname( __DIR__, 2 ) . '/Fixtures/VisualEditor/helpers.php';

it( 'holds the page\'s product and category per request', function (): void {
    $product  = makeProduct( 1000, [ 'name' => 'Lamp', 'slug' => 'lamp' ] );
    $category = ProductCategory::factory()->create( [ 'slug' => 'lighting' ] );
    CategoryTree::flush();

    $this->get( route( 'artisanpack.ecommerce.storefront.product', [ 'product' => 'lamp' ] ) )->assertOk();

    expect( app( StorefrontContext::class )->product()?->is( $product ) )->toBeTrue();

    $this->get( route( 'artisanpack.ecommerce.storefront.category', [ 'path' => 'lighting' ] ) )->assertOk();

    expect( app( StorefrontContext::class )->category()?->is( $category ) )->toBeTrue();
} );

it( 'clamps attributes to their schema and drops unknown ones', function (): void {
    $grid = new ProductGridBlock();

    expect( $grid->validateAttrs( [
        'source'    => 'everything',
        'limit'     => 500,
        'columns'   => '0',
        'showPrice' => 'no',
        'heading'   => "  Hello\x00 there  ",
        'evil'      => '<script>',
    ] ) )->toMatchArray( [
        'source'    => 'newest',
        'limit'     => 24,
        'columns'   => 1,
        'showPrice' => false,
        'heading'   => 'Hello  there',
    ] )->not->toHaveKey( 'evil' );
} );

it( 'clamps strings, numbers, and the button text', function (): void {
    $attrs = ( new AddToCartBlock() )->validateAttrs( [ 'buttonText' => str_repeat( 'x', 300 ), 'productId' => 4.5, 'showQuantity' => [ 'x' ] ] );

    expect( mb_strlen( $attrs['buttonText'] ) )->toBe( AddToCartBlock::MAX_BUTTON_TEXT )
        ->and( $attrs['productId'] )->toBe( 0 )
        ->and( $attrs['showQuantity'] )->toBeTrue();
} );

it( 'lets signed-in editors preview and nobody else', function (): void {
    $block = new ProductPriceBlock();

    expect( $block->authorize( null, [] ) )->toBeFalse()
        ->and( $block->authorize( makeUser(), [] ) )->toBeTrue();

    fakePreviewRoute( $block );

    $this->postJson( '_test/blocks/preview', [ 'attributes' => [] ] )->assertForbidden();
} );

it( 'escapes attribute output in the island and its props', function (): void {
    makeProduct( 1000, [ 'name' => 'Lamp' ] );

    $block = new ProductGridBlock();
    $html  = $block->render( $block->validateAttrs( [ 'heading' => '<script>alert(1)</script>' ] ) );

    expect( $html )->not->toContain( '<script>alert(1)</script>' )
        ->toContain( '&lt;script&gt;alert(1)&lt;/script&gt;' )
        ->and( islandProps( $html )['heading'] )->toBe( '<script>alert(1)</script>' );
} );

it( 'renders an island with the block name, attributes and props around a fallback', function (): void {
    makeProduct( 1000, [ 'name' => 'Lamp', 'slug' => 'lamp' ] );

    $block = new ProductGridBlock();
    $html  = $block->render( $block->validateAttrs( [ 'heading' => 'New in' ] ) );

    expect( $html )->toContain( 'data-ec-block="artisanpack-commerce/product-grid"' )
        ->toContain( 'data-ec-block-interactive' )
        ->toContain( 'data-ec-block-attributes=' )
        ->toContain( 'data-ec-block-fallback' )
        ->toContain( '<h2 class="ec-commerce-block__heading">New in</h2>' )
        ->toContain( '>Lamp</a>' )
        ->toContain( '$10.00' )
        ->and( islandProps( $html ) )->toHaveKeys( [ 'products', 'columns', 'heading' ] );
} );

it( 'reads the product from the page context', function (): void {
    $lamp = makeProduct( 2500, [ 'name' => 'Lamp' ] );
    makeProduct( 900, [ 'name' => 'Newer mug' ] );

    app( StorefrontContext::class )->setProduct( $lamp );

    expect( ( new ProductPriceBlock() )->render( [ 'productId' => 0 ] ) )->toContain( '$25.00' )->not->toContain( 'data-commerce-sample' );
} );

it( 'prefers a chosen, storefront-visible productId', function (): void {
    $lamp  = makeProduct( 2500, [ 'name' => 'Lamp' ] );
    $mug   = makeProduct( 900, [ 'name' => 'Mug' ] );
    $draft = Product::factory()->draft()->create();

    app( StorefrontContext::class )->setProduct( $lamp );

    expect( ( new ProductPriceBlock() )->render( [ 'productId' => $mug->id ] ) )->toContain( '$9.00' )
        ->and( ( new ProductPriceBlock() )->render( [ 'productId' => $draft->id ] ) )->toContain( '$25.00' );
} );

it( 'renders and presents nothing on the site without a product', function (): void {
    makeProduct( 900, [ 'name' => 'Mug' ] );

    expect( ( new ProductPriceBlock() )->render( [ 'productId' => 0 ] ) )->toBe( '' )
        ->and( ( new ProductPriceBlock() )->present( [ 'productId' => 0 ] ) )->toBeNull();
} );

it( 'previews the newest product as a labelled sample', function (): void {
    $this->travel( -1 )->days();
    makeProduct( 2500, [ 'name' => 'Old lamp' ] );
    $this->travelBack();
    makeProduct( 900, [ 'name' => 'New mug' ] );

    fakePreviewRoute( new ProductPriceBlock() );

    $this->actingAs( makeUser() )
        ->postJson( '_test/blocks/preview', [ 'attributes' => [] ] )
        ->assertOk()
        ->assertSee( 'data-commerce-sample', false )
        ->assertSee( 'Sample product' )
        ->assertSee( '$9.00' );
} );

it( 'previews the product a preview request names through the products resource', function (): void {
    $lamp = makeProduct( 2500, [ 'name' => 'Lamp' ] );
    makeProduct( 900, [ 'name' => 'Newer mug' ] );

    fakePreviewRoute( new ProductPriceBlock() );

    $this->actingAs( makeUser() )
        ->postJson( '_test/blocks/preview', [ 'attributes' => [], 'context' => [ 'resource' => 'products', 'id' => $lamp->id ] ] )
        ->assertOk()
        ->assertSee( '$25.00' )
        ->assertDontSee( 'data-commerce-sample', false );
} );

it( 'shows editors a notice when there is nothing to preview', function (): void {
    fakePreviewRoute( new ProductPriceBlock() );

    $this->actingAs( makeUser() )
        ->postJson( '_test/blocks/preview', [ 'attributes' => [] ] )
        ->assertOk()
        ->assertSee( 'data-commerce-block-notice', false )
        ->assertSee( 'data-icon="wallet"', false )
        ->assertSee( 'There are no products to show yet.' );
} );

it( 'gives each block\'s notice a Lucide icon for its inserter icon', function ( string $class ): void {
    $icon = ( fn (): string => $this->icon() )->call( new $class() );

    expect( StorefrontBlock::NOTICE_ICONS )->toHaveKey( $icon );
} )->with( StorefrontBlocks::BLOCKS );

it( 'reports an engine failure and renders nothing on the site, a notice in the editor', function (): void {
    $block = new class() extends ProductPriceBlock {
        protected function props( array $attrs ): ?array
        {
            throw new RuntimeException( 'Engine down' );
        }
    };

    $reported = [];
    app( Illuminate\Contracts\Debug\ExceptionHandler::class )->reportable( function ( RuntimeException $exception ) use ( &$reported ): void {
        $reported[] = $exception->getMessage();
    } );

    expect( $block->render( [] ) )->toBe( '' )
        ->and( $block->present( [] ) )->toBeNull();

    fakePreviewRoute( $block );

    $this->actingAs( makeUser() )
        ->postJson( '_test/blocks/preview', [ 'attributes' => [] ] )
        ->assertOk()
        ->assertSee( 'data-error', false )
        ->assertSee( 'This block couldn' );

    expect( $reported )->toContain( 'Engine down' );
} );

it( 'names every block under the commerce namespace with a description and icon', function ( string $class ): void {
    $block    = new $class();
    $metadata = $block->metadata();

    expect( $block->name() )->toStartWith( StorefrontBlock::NAMESPACE . '/' )
        ->and( $metadata['title'] )->not->toBeEmpty()
        ->and( $metadata['description'] )->not->toBeEmpty()
        ->and( $metadata['icon'] )->not->toBeEmpty()
        ->and( $metadata['supports'] )->toBe( [ 'html' => false ] );
} )->with( StorefrontBlocks::BLOCKS );

it( 'marks the blocks that take input as islands', function (): void {
    $interactive = array_values( array_map(
        static fn ( string $class ): string => ( new $class() )->slug(),
        array_filter( StorefrontBlocks::BLOCKS, static fn ( string $class ): bool => ( new $class() )->interactive() ),
    ) );

    expect( $interactive )->toBe( [ 'product-grid', 'single-product', 'add-to-cart', 'product-reviews', 'product-catalog', 'cart-contents', 'checkout-steps' ] );
} );
