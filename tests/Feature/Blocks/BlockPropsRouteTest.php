<?php

declare( strict_types=1 );

use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontSeo;

require_once dirname( __DIR__, 2 ) . '/Fixtures/VisualEditor/helpers.php';

/**
 * The `blocks.props` URL for a block.
 *
 * @param  array<string, mixed>  $query  Query string.
 *
 * @return string
 */
function blockPropsUrl( array $query ): string
{
    return StorefrontRoutes::url( 'blocks.props', [], false ) . '?' . http_build_query( $query );
}

it( 'answers 404 while the blocks are off', function (): void {
    $this->getJson( blockPropsUrl( [ 'name' => 'artisanpack-commerce/product-grid' ] ) )->assertNotFound();

    installVisualEditor();
    config( [ 'artisanpack.ecommerce-storefront-inertia.visual_editor.blocks' => false ] );

    $this->getJson( blockPropsUrl( [ 'name' => 'artisanpack-commerce/product-grid' ] ) )->assertNotFound();
} );

it( 'answers 404 for an unknown, malformed, or unavailable block', function ( string $name ): void {
    installVisualEditor();

    $this->getJson( blockPropsUrl( [ 'name' => $name ] ) )->assertNotFound();
} )->with( [
    'unknown'     => [ 'artisanpack-commerce/nope' ],
    'other space' => [ 'core/paragraph' ],
    'malformed'   => [ 'artisanpack-commerce/../x' ],
    'unavailable' => [ 'artisanpack-commerce/recently-viewed' ],
] );

it( 'presents a block for guests, clamping its JSON attributes', function (): void {
    installVisualEditor();
    makeProduct( 1000, [ 'name' => 'Mug' ] );
    makeProduct( 2000, [ 'name' => 'Lamp' ] );

    $this->getJson( blockPropsUrl( [ 'name' => 'artisanpack-commerce/product-grid', 'attributes' => json_encode( [ 'limit' => 1, 'heading' => 'New', 'bogus' => 1 ] ) ] ) )
        ->assertOk()
        ->assertJsonPath( 'block.name', 'artisanpack-commerce/product-grid' )
        ->assertJsonPath( 'block.attributes.limit', 1 )
        ->assertJsonMissingPath( 'block.attributes.bogus' )
        ->assertJsonPath( 'block.props.heading', 'New' )
        ->assertJsonCount( 1, 'block.props.products' );
} );

it( 'keeps the answer out of shared caches, since blocks like the cart contents are the shopper\'s own', function (): void {
    installVisualEditor();

    $response = $this->getJson( blockPropsUrl( [ 'name' => 'artisanpack-commerce/cart-contents' ] ) )
        ->assertOk()
        ->assertHeader( 'X-Robots-Tag', StorefrontSeo::NOINDEX );

    expect( (string) $response->headers->get( 'Cache-Control' ) )->toContain( 'no-store' )->toContain( 'private' );
} );

it( 'ignores attributes that aren\'t a JSON object', function ( string $attributes ): void {
    installVisualEditor();

    $this->getJson( blockPropsUrl( [ 'name' => 'artisanpack-commerce/checkout-steps', 'attributes' => $attributes ] ) )
        ->assertOk()
        ->assertJsonPath( 'block.attributes.layout', 'store' );
} )->with( [
    'list'     => [ '["single_page"]' ],
    'invalid'  => [ '{nope' ],
    'too long' => [ json_encode( [ 'layout' => 'single_page', 'pad' => str_repeat( 'x', 5000 ) ] ) ],
] );

it( 'reads a product block\'s product from the page\'s product, visible ones only', function (): void {
    installVisualEditor();
    $lamp  = makeProduct( 2500, [ 'name' => 'Lamp' ] );
    $draft = ArtisanPackUI\Ecommerce\Models\Product::factory()->draft()->create();

    $this->getJson( blockPropsUrl( [ 'name' => 'artisanpack-commerce/product-price', 'product' => $lamp->id ] ) )
        ->assertOk()
        ->assertJsonPath( 'block.props.price.amount', '$25.00' );

    // A new request starts with an empty page context.
    app()->forgetScopedInstances();

    $this->getJson( blockPropsUrl( [ 'name' => 'artisanpack-commerce/product-price', 'product' => $draft->id ] ) )
        ->assertOk()
        ->assertJsonPath( 'block', null );
} );
