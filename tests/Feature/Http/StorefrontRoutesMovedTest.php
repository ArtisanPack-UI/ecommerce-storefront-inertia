<?php

declare( strict_types=1 );

use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MovesStorefrontRoutes;

uses( MovesStorefrontRoutes::class );

it( 'moves the routes to the configured path and name prefixes', function (): void {
    expect( StorefrontRoutes::prefix() )->toBe( 'shop.inertia.' )
        ->and( StorefrontRoutes::has( 'catalog' ) )->toBeTrue()
        ->and( Route::has( 'artisanpack.ecommerce.storefront.catalog' ) )->toBeFalse()
        ->and( StorefrontRoutes::url( 'catalog', [], false ) )->toBe( '/shop-inertia' );
} );

it( 'serves the catalog at the moved path', function (): void {
    $this->get( '/shop-inertia' )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page
            ->component( 'EcommerceStorefront/Catalog/Index' )
            ->where( 'ecommerceStorefront.routes.storefront.namePrefix', 'shop.inertia.' ) );
} );
