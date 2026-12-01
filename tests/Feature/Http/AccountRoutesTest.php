<?php

declare( strict_types=1 );

use ArtisanPackUI\EcommerceStorefrontInertia\Http\Middleware\HandleStorefrontInertiaRequests;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Middleware\RedirectInvalidDownloadSignature;
use Illuminate\Routing\Middleware\ValidateSignature;
use Illuminate\Support\Facades\Route;

it( 'registers the account routes with the Livewire URIs and names', function ( string $name, string $method, string $uri ): void {
    $route = Route::getRoutes()->getByName( 'artisanpack.ecommerce.account.' . $name );

    expect( $route )->not->toBeNull()
        ->and( $route->uri() )->toBe( $uri )
        ->and( $route->methods() )->toContain( $method )
        ->and( $route->gatherMiddleware() )->toContain( 'web', 'auth', HandleStorefrontInertiaRequests::class );
} )->with( [
    [ 'dashboard', 'GET', 'account' ],
    [ 'orders.index', 'GET', 'account/orders' ],
    [ 'orders.show', 'GET', 'account/orders/{order}' ],
    [ 'orders.buy-again', 'POST', 'account/orders/{order}/buy-again' ],
    [ 'addresses', 'GET', 'account/addresses' ],
    [ 'addresses.store', 'POST', 'account/addresses' ],
    [ 'addresses.update', 'PATCH', 'account/addresses/{address}' ],
    [ 'addresses.destroy', 'DELETE', 'account/addresses/{address}' ],
    [ 'addresses.default', 'POST', 'account/addresses/{address}/default' ],
    [ 'downloads', 'GET', 'account/downloads' ],
    [ 'downloads.link', 'POST', 'account/downloads/{download}/link' ],
    [ 'downloads.file', 'GET', 'account/downloads/{download}' ],
    [ 'downloads.stream', 'GET', 'account/downloads/{download}/stream' ],
    [ 'profile', 'GET', 'account/profile' ],
    [ 'profile.update', 'PATCH', 'account/profile' ],
    [ 'profile.preferences', 'PATCH', 'account/profile/preferences' ],
    [ 'claim', 'GET', 'account/claim' ],
    [ 'claim.store', 'POST', 'account/claim' ],
] );

it( 'needs a signature on the two download routes', function (): void {
    expect( Route::getRoutes()->getByName( 'artisanpack.ecommerce.account.downloads.file' )->gatherMiddleware() )->toContain( RedirectInvalidDownloadSignature::class )
        ->and( Route::getRoutes()->getByName( 'artisanpack.ecommerce.account.downloads.stream' )->gatherMiddleware() )->toContain( ValidateSignature::class );
} );
