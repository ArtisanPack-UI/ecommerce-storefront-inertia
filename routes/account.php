<?php

/**
 * Customer account routes.
 *
 * Paths sit under `account.route_prefix` and names under
 * `account.route_name_prefix` (`artisanpack.ecommerce.account.` by
 * default, the names ecommerce-storefront-livewire uses). Every route runs
 * `account.middleware` (`web`, `auth` by default), then the storefront's
 * Inertia middleware. Writes are form posts that redirect back with a
 * toast.
 *
 * The two download routes stay plain server responses and need a valid
 * signature (the temporary signed links the downloads page renders), so a
 * cross-site GET or a prefetcher can't spend a download. An expired or
 * altered file link sends the shopper back to the downloads page with a
 * toast (`RedirectInvalidDownloadSignature`); the stream link answers 403,
 * since a media player can't follow a redirect to a page.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\Account\AddressController;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\Account\ClaimController;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\Account\DashboardController;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\Account\DownloadController;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\Account\OrderController;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\Account\ProfileController;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Middleware\RedirectInvalidDownloadSignature;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use Illuminate\Routing\Middleware\ValidateSignature;
use Illuminate\Support\Facades\Route;

Route::prefix( StorefrontRoutes::pathPrefix( StorefrontRoutes::ACCOUNT ) )
    ->middleware( StorefrontRoutes::middleware( StorefrontRoutes::ACCOUNT ) )
    ->name( StorefrontRoutes::prefix( StorefrontRoutes::ACCOUNT ) )
    ->group( static function (): void {
        Route::get( '/', [ DashboardController::class, 'show' ] )->name( 'dashboard' );

        // Order history, one order, and "Buy again".
        Route::get( 'orders', [ OrderController::class, 'index' ] )->name( 'orders.index' );
        Route::get( 'orders/{order}', [ OrderController::class, 'show' ] )->where( 'order', '[A-Za-z0-9_\-]+' )->name( 'orders.show' );
        Route::post( 'orders/{order}/buy-again', [ OrderController::class, 'buyAgain' ] )->where( 'order', '[A-Za-z0-9_\-]+' )->name( 'orders.buy-again' );

        // The address book.
        Route::get( 'addresses', [ AddressController::class, 'index' ] )->name( 'addresses' );
        Route::post( 'addresses', [ AddressController::class, 'store' ] )->name( 'addresses.store' );
        Route::patch( 'addresses/{address}', [ AddressController::class, 'update' ] )->whereNumber( 'address' )->name( 'addresses.update' );
        Route::delete( 'addresses/{address}', [ AddressController::class, 'destroy' ] )->whereNumber( 'address' )->name( 'addresses.destroy' );
        Route::post( 'addresses/{address}/default', [ AddressController::class, 'makeDefault' ] )->whereNumber( 'address' )->name( 'addresses.default' );

        // Downloads and license keys; `link` signs a fresh download link.
        Route::get( 'downloads', [ DownloadController::class, 'index' ] )->name( 'downloads' );
        Route::post( 'downloads/{download}/link', [ DownloadController::class, 'link' ] )->whereNumber( 'download' )->name( 'downloads.link' );
        Route::get( 'downloads/{download}', [ DownloadController::class, 'file' ] )->whereNumber( 'download' )->middleware( RedirectInvalidDownloadSignature::class )->name( 'downloads.file' );
        Route::get( 'downloads/{download}/stream', [ DownloadController::class, 'stream' ] )->whereNumber( 'download' )->middleware( ValidateSignature::class )->name( 'downloads.stream' );

        // Profile and notification preferences.
        Route::get( 'profile', [ ProfileController::class, 'show' ] )->name( 'profile' );
        Route::patch( 'profile', [ ProfileController::class, 'update' ] )->name( 'profile.update' );
        Route::patch( 'profile/preferences', [ ProfileController::class, 'preferences' ] )->name( 'profile.preferences' );

        // Claiming guest orders.
        Route::get( 'claim', [ ClaimController::class, 'show' ] )->name( 'claim' );
        Route::post( 'claim', [ ClaimController::class, 'store' ] )->name( 'claim.store' );
    } );
