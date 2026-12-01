<?php

declare( strict_types=1 );

use ArtisanPackUI\EcommerceStorefrontInertia\Http\Middleware\HandleStorefrontInertiaRequests;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\DisablesStorefrontRoutes;

uses( DisablesStorefrontRoutes::class );

it( 'registers no storefront routes when routes_enabled is false', function (): void {
    expect( Route::has( 'artisanpack.ecommerce.storefront.catalog' ) )->toBeFalse();
} );

it( 'still registers the Inertia middleware alias, so a host can route the storefront itself', function (): void {
    expect( app( 'router' )->getMiddleware() )->toHaveKey( HandleStorefrontInertiaRequests::ALIAS );
} );
