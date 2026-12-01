<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Catalog\CategoryTree;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\Ecommerce\Models\ProductTag;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    CategoryTree::flush();

    $this->clothing = ProductCategory::factory()->create( [ 'name' => 'Clothing', 'slug' => 'clothing', 'description' => '<p>All our <strong>clothes</strong>.</p><script>alert(1)</script>' ] );
    $this->shirts   = ProductCategory::factory()->create( [ 'name' => 'Shirts', 'slug' => 'shirts', 'parent_id' => $this->clothing->id ] );
    $this->linen    = ProductCategory::factory()->create( [ 'name' => 'Linen', 'slug' => 'linen', 'parent_id' => $this->shirts->id ] );
} );

it( 'renders a category page with its breadcrumbs and sub-categories', function (): void {
    $this->get( route( 'artisanpack.ecommerce.storefront.category', [ 'path' => 'clothing/shirts' ] ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page
            ->component( 'EcommerceStorefront/Catalog/CategoryShow' )
            ->where( 'category.id', $this->shirts->id )
            ->where( 'category.name', 'Shirts' )
            ->where( 'category.url', route( 'artisanpack.ecommerce.storefront.category', [ 'path' => 'clothing/shirts' ] ) )
            ->where( 'category.breadcrumbs', [
                [ 'label' => 'Shop', 'url' => route( 'artisanpack.ecommerce.storefront.catalog' ) ],
                [ 'label' => 'Clothing', 'url' => route( 'artisanpack.ecommerce.storefront.category', [ 'path' => 'clothing' ] ) ],
                [ 'label' => 'Shirts', 'url' => null ],
            ] )
            ->where( 'category.subcategories', [
                [ 'id' => $this->linen->id, 'name' => 'Linen', 'url' => route( 'artisanpack.ecommerce.storefront.category', [ 'path' => 'clothing/shirts/linen' ] ) ],
            ] )
            ->has( 'listing.products' ) );
} );

it( 'cleans the category description through kses', function (): void {
    $description = storefrontPage( 'category', [], [ 'path' => 'clothing' ] )['category']['description'];

    expect( $description )->toContain( '<strong>clothes</strong>' )->not->toContain( '<script>' );
} );

it( 'strips custom elements, Alpine directives and classes from the description', function (): void {
    $this->clothing->update( [ 'description' => '<my-el x-data x-init="alert(1)">hi</my-el><p class="fixed inset-0" @click="alert(2)">x</p>' ] );

    $description = storefrontPage( 'category', [], [ 'path' => 'clothing' ] )['category']['description'];

    expect( $description )->toContain( '<p>x</p>' )
        ->not->toContain( 'x-init' )
        ->not->toContain( '<my-el' )
        ->not->toContain( 'class="fixed' )
        ->not->toContain( 'alert(2)' );
} );

it( 'leaves out empty parts', function (): void {
    $category = storefrontPage( 'category', [], [ 'path' => 'clothing/shirts/linen' ] )['category'];

    expect( $category['subcategories'] )->toBe( [] )
        ->and( $category['description'] )->toBeNull()
        ->and( $category['image'] )->toBeNull();
} );

it( 'lists products from the category and its descendants', function (): void {
    makeProduct( 2000, [ 'name' => 'Linen shirt' ] )->categories()->attach( $this->linen->id );
    makeProduct( 2000, [ 'name' => 'Wool scarf' ] );

    expect( listedNames( storefrontPage( 'category', [], [ 'path' => 'clothing' ] )['listing'] ) )->toBe( [ 'Linen shirt' ] );
} );

it( 'keeps the catalog filters and sorts on a category page', function (): void {
    makeProduct( 2000, [ 'name' => 'Linen shirt' ] )->categories()->attach( $this->linen->id );
    makeProduct( 3000, [ 'name' => 'Oxford shirt' ] )->categories()->attach( $this->shirts->id );

    $listing = storefrontPage( 'category', [ 'category' => 'linen', 'sort' => 'name' ], [ 'path' => 'clothing/shirts' ] )['listing'];

    expect( listedNames( $listing ) )->toBe( [ 'Linen shirt' ] )
        ->and( $listing['urls']['base'] )->toBe( route( 'artisanpack.ecommerce.storefront.category', [ 'path' => 'clothing/shirts' ] ) );
} );

it( 'renders a tag page with the tag name and its products', function (): void {
    $tag = ProductTag::factory()->create( [ 'name' => 'Summer', 'slug' => 'summer' ] );
    makeProduct( 2000, [ 'name' => 'Sun hat' ] )->tags()->attach( $tag->id );
    makeProduct( 2000, [ 'name' => 'Wool scarf' ] );

    $this->get( route( 'artisanpack.ecommerce.storefront.tag', [ 'tag' => 'summer' ] ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page
            ->component( 'EcommerceStorefront/Catalog/TagShow' )
            ->where( 'tag', [
                'id'          => $tag->id,
                'name'        => 'Summer',
                'breadcrumbs' => [
                    [ 'label' => 'Shop', 'url' => route( 'artisanpack.ecommerce.storefront.catalog' ) ],
                    [ 'label' => 'Summer', 'url' => null ],
                ],
            ] )
            ->where( 'listing.products.0.name', 'Sun hat' )
            ->where( 'listing.total', 1 ) );
} );

it( 'sends category and tag names as text for the front end to escape', function (): void {
    ProductCategory::factory()->create( [ 'name' => '<b>Bold</b>', 'slug' => 'bold' ] );
    ProductTag::factory()->create( [ 'name' => '<i>Tilt</i>', 'slug' => 'tilt' ] );
    CategoryTree::flush();

    expect( storefrontPage( 'category', [], [ 'path' => 'bold' ] )['category']['name'] )->toBe( '<b>Bold</b>' )
        ->and( storefrontPage( 'tag', [], [ 'tag' => 'tilt' ] )['tag']['name'] )->toBe( '<i>Tilt</i>' );
} );
