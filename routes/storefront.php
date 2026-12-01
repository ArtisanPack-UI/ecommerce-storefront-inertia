<?php

/**
 * Storefront routes.
 *
 * Every route is a controller action rendering an Inertia page, so the
 * routes survive `route:cache`. Paths sit under `storefront.route_prefix`
 * and names under `storefront.route_name_prefix`
 * (`artisanpack.ecommerce.storefront.` by default, the names
 * ecommerce-storefront-livewire uses). Every route runs
 * `storefront.middleware`, then the storefront's Inertia middleware.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\AddressFormatController;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\CatalogController;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\CurrencyController;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\SearchController;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use Illuminate\Support\Facades\Route;

Route::prefix( StorefrontRoutes::pathPrefix() )
    ->middleware( StorefrontRoutes::middleware() )
    ->name( StorefrontRoutes::prefix() )
    ->group( static function (): void {
        // Catalog, category, tag and search pages (#4).
        Route::get( '/', [ CatalogController::class, 'index' ] )->name( 'catalog' );

        // `{path}` is the category's slug chain, e.g. `clothing/shirts`.
        Route::get( 'category/{path}', [ CatalogController::class, 'category' ] )
            ->where( 'path', '[A-Za-z0-9_\-]+(/[A-Za-z0-9_\-]+)*' )
            ->name( 'category' );

        Route::get( 'tag/{tag}', [ CatalogController::class, 'tag' ] )->where( 'tag', '[A-Za-z0-9_\-]+' )->name( 'tag' );
        Route::get( 'search', [ SearchController::class, 'index' ] )->name( 'search' );

        // JSON: the header search box's suggestions (Livewire's `Search\HeaderSearch`).
        Route::get( 'search/suggest', [ SearchController::class, 'suggest' ] )->name( 'search.suggest' );

        // The currency switcher (Livewire's `Currency\Switcher`).
        Route::post( 'currency', [ CurrencyController::class, 'update' ] )->name( 'currency' );

        // JSON: a country's address format, for the address form.
        Route::get( 'address-format', [ AddressFormatController::class, 'show' ] )->name( 'address-format' );
    } );
