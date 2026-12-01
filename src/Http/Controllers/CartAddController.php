<?php

/**
 * Add-to-cart controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests\AddToCartRequest;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Requests\QuickAddRequest;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\ProductCardPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CartAdditions;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ProductViewGuard;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;

/**
 * Adds products to the shopper's cart, then goes back.
 *
 * `add` takes a product page purchase form's submission; `quickAdd` a
 * product card's "Add to cart" (the Inertia port of Livewire's
 * `AddsToCart::quickAdd()`). Both run under `ecommerce.cart.mutate`. A
 * line the engine refuses keeps its reason on its field; any line added
 * gives the `cart.after_add` feedback ({@see CartAdditions}).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class CartAddController extends Controller
{
    /**
     * Adds what a purchase form chose.
     *
     * @since 1.0.0
     *
     * @param  AddToCartRequest  $request  The validated submission.
     *
     * @throws ValidationException When nothing could be added.
     *
     * @return RedirectResponse
     */
    public function add( AddToCartRequest $request ): RedirectResponse
    {
        ProductViewGuard::skipNext();

        $form   = $request->purchaseForm();
        $result = CartAdditions::add( $form->lines( $request->validated() ) );

        if ( $result['throttled'] ) {
            return back();
        }

        if ( [] === $result['items'] ) {
            throw ValidationException::withMessages( $result['errors'] );
        }

        CartAdditions::feedback( (string) $form->product()->name, $form->addedDetails( $result['items'] ) );

        return [] === $result['errors'] ? back() : back()->withErrors( $result['errors'] );
    }

    /**
     * Adds one product from a card.
     *
     * @since 1.0.0
     *
     * @param  QuickAddRequest  $request  The validated request.
     *
     * @return RedirectResponse
     */
    public function quickAdd( QuickAddRequest $request ): RedirectResponse
    {
        ProductViewGuard::skipNext();

        $productId = (int) $request->validated( 'product_id' );
        $product   = Product::query()->storefrontVisible()->find( $productId );

        // A product that isn't visible is left to the engine, which explains why.
        if ( $product instanceof Product && ! ProductCardPresenter::quickAddable( $product ) ) {
            Toasts::error( __( 'Not added to your cart' ), __( 'Choose this product\'s options on its page.' ) );

            return back();
        }

        $result = CartAdditions::add( [ [
            'product_id' => $productId,
            'variant_id' => null,
            'quantity'   => (int) ( $request->validated( 'quantity' ) ?? 1 ),
            'options'    => [],
            'field'      => 'quantity',
        ] ] );

        if ( [] !== $result['errors'] ) {
            Toasts::error( __( 'Not added to your cart' ), (string) reset( $result['errors'] ) );
        }

        if ( [] !== $result['items'] ) {
            $item = $result['items'][0];
            $item->loadMissing( 'product' );

            CartAdditions::feedback( null === $item->product ? null : (string) $item->product->name );
        }

        return back();
    }
}
