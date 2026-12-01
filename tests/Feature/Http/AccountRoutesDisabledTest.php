<?php

declare( strict_types=1 );

use Illuminate\Support\Facades\Route;
use Tests\Concerns\DisablesStorefrontRoutes;

uses( DisablesStorefrontRoutes::class );

it( 'registers no account routes when the storefront routes are off', function (): void {
    expect( Route::has( 'artisanpack.ecommerce.account.dashboard' ) )->toBeFalse()
        ->and( Route::has( 'artisanpack.ecommerce.account.downloads.file' ) )->toBeFalse();
} );
