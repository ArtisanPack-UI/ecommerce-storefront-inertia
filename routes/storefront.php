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
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\BackInStockController;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\BlockPropsController;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\CartAddController;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\CartController;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\CartMergeController;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\CatalogController;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\CheckoutController;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\CheckoutReturnController;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\CurrencyController;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\OrderController;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\OrderLookupController;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\ProductController;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\RecentlyViewedController;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\ReviewController;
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

        // --- Product page (#5) ---------------------------------------------
        // The page (Livewire's `Product\Show`), then its purchase form's
        // submit and live redraw, the back-in-stock signup and reviews.
        Route::get( 'products/{product}', [ ProductController::class, 'show' ] )->where( 'product', '[A-Za-z0-9_\-]+' )->name( 'product' );
        Route::post( 'products/{product}/cart', [ CartAddController::class, 'add' ] )->where( 'product', '[A-Za-z0-9_\-]+' )->name( 'product.add' );
        Route::post( 'products/{product}/options', [ ProductController::class, 'form' ] )->where( 'product', '[A-Za-z0-9_\-]+' )->name( 'product.options' );
        Route::post( 'products/{product}/notify', [ BackInStockController::class, 'store' ] )->where( 'product', '[A-Za-z0-9_\-]+' )->name( 'product.notify' );
        Route::post( 'products/{product}/reviews', [ ReviewController::class, 'store' ] )->where( 'product', '[A-Za-z0-9_\-]+' )->name( 'product.reviews.store' );

        // A product card's quick add (catalog grids, related products).
        Route::post( 'cart/add', [ CartAddController::class, 'quickAdd' ] )->name( 'cart.add' );

        // JSON: the shopper's recently viewed products.
        Route::get( 'recently-viewed', [ RecentlyViewedController::class, 'show' ] )->name( 'recently-viewed' );
        // --- End product page (#5) -----------------------------------------

        // --- Visual-editor blocks (#10) ------------------------------------
        // JSON: a commerce block's props, for a block rendered from saved
        // content without a template's props or a server-rendered island.
        Route::get( 'blocks/props', [ BlockPropsController::class, 'show' ] )->name( 'blocks.props' );
        // --- End visual-editor blocks (#10) --------------------------------

        // --- Cart (#6) -----------------------------------------------------
        // The cart page (Livewire's `Cart\Index`), then the changes made on
        // it and in the cart drawer (`Cart\Drawer`): a line's quantity (0
        // removes it), removing a line and undoing that, the coupon, and the
        // shipping estimate (JSON quotes, then choosing a rate). The drawer's
        // contents are the optional `ecommerceStorefrontCart` shared prop.
        Route::get( 'cart', [ CartController::class, 'index' ] )->name( 'cart' );
        Route::patch( 'cart/lines/{line}', [ CartController::class, 'update' ] )->whereNumber( 'line' )->name( 'cart.lines.update' );
        Route::delete( 'cart/lines/{line}', [ CartController::class, 'remove' ] )->whereNumber( 'line' )->name( 'cart.lines.destroy' );
        Route::post( 'cart/undo', [ CartController::class, 'undo' ] )->name( 'cart.undo' );
        Route::post( 'cart/coupon', [ CartController::class, 'applyCoupon' ] )->name( 'cart.coupon' );
        Route::delete( 'cart/coupon', [ CartController::class, 'removeCoupon' ] )->name( 'cart.coupon.destroy' );
        Route::post( 'cart/shipping-rates', [ CartController::class, 'quoteShipping' ] )->name( 'cart.shipping-rates' );
        Route::post( 'cart/shipping', [ CartController::class, 'selectShipping' ] )->name( 'cart.shipping' );

        // The cart merge prompt's answer (Livewire's `Cart\MergePrompt`).
        Route::post( 'cart/merge', [ CartMergeController::class, 'resolve' ] )->name( 'cart.merge' );
        // --- End cart (#6) -------------------------------------------------

        // --- Checkout (#7) -------------------------------------------------
        // The checkout page (Livewire's `Checkout\Index`), then what its
        // steps submit, each going back to the checkout on the next step:
        // contact, address, the shipping rate (chosen straight away, then
        // the step saved), a satellite's step, review, the payment method,
        // and the payment driver's report (confirmed or failed). Placing a
        // free or already-paid order, the payment session check Stripe's
        // Payment Element makes (JSON), and the provider's return.
        Route::get( 'checkout', [ CheckoutController::class, 'show' ] )->name( 'checkout' );
        Route::get( 'checkout/return', CheckoutReturnController::class )->name( 'checkout.return' );
        Route::post( 'checkout/contact', [ CheckoutController::class, 'contact' ] )->name( 'checkout.contact' );
        Route::post( 'checkout/address', [ CheckoutController::class, 'address' ] )->name( 'checkout.address' );
        Route::post( 'checkout/shipping-rate', [ CheckoutController::class, 'chooseRate' ] )->name( 'checkout.shipping-rate' );
        Route::post( 'checkout/shipping', [ CheckoutController::class, 'shipping' ] )->name( 'checkout.shipping' );
        Route::post( 'checkout/steps/{step}', [ CheckoutController::class, 'stepCompleted' ] )->where( 'step', '[a-z0-9][a-z0-9_\-]{0,63}' )->name( 'checkout.step' );
        Route::post( 'checkout/review', [ CheckoutController::class, 'review' ] )->name( 'checkout.review' );
        Route::post( 'checkout/gateway', [ CheckoutController::class, 'gateway' ] )->name( 'checkout.gateway' );
        Route::post( 'checkout/payment/confirmed', [ CheckoutController::class, 'paymentConfirmed' ] )->name( 'checkout.payment.confirmed' );
        Route::post( 'checkout/payment/failed', [ CheckoutController::class, 'paymentFailed' ] )->name( 'checkout.payment.failed' );
        Route::post( 'checkout/payment/payable', [ CheckoutController::class, 'payable' ] )->name( 'checkout.payment.payable' );
        Route::post( 'checkout/place', [ CheckoutController::class, 'place' ] )->name( 'checkout.place' );
        // --- End checkout (#7) ---------------------------------------------

        // --- Orders (#8) ---------------------------------------------------
        // The confirmation page (a guest brings the signed `token` query),
        // the guest order lookup and its submit, and the order a signed
        // order-view link opens. All private: never cached or indexed.
        Route::get( 'orders/{order}/confirmation', [ OrderController::class, 'confirmation' ] )->where( 'order', '[A-Za-z0-9_\-]+' )->name( 'confirmation' );
        Route::get( 'order-lookup', [ OrderLookupController::class, 'show' ] )->name( 'lookup' );
        Route::post( 'order-lookup', [ OrderLookupController::class, 'find' ] )->name( 'lookup.find' );

        // `{token}` is the engine's signed order-view token (`{id}-{expiry}-{hmac}`).
        Route::get( 'order/{token}', [ OrderController::class, 'view' ] )->where( 'token', '[0-9]+-[0-9]+-[a-f0-9]{64}' )->name( 'order-view' );
        // --- End orders (#8) -----------------------------------------------
    } );
