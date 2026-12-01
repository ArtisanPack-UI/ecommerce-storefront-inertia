<?php

/**
 * Product page controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Catalog\ProductViews;
use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\ProductPagePresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Registries\ProductFormRegistry;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\DisplayData;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ProductViewGuard;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontContext;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontSeo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Renders the product page and answers its purchase form's live redraws.
 *
 * The Inertia port of ecommerce-storefront-livewire's
 * `StorefrontPageController::product()` and `Product\Show`. A hidden
 * product, or one whose type is uninstalled, is a 404. A full visit fires
 * the engine's product-viewed hook once (a listener's failure is reported,
 * not shown); the partial reloads the page makes as the shopper picks a
 * variant, or for its deferred props, don't count as views.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class ProductController extends Controller
{
    /**
     * The most entries the form redraw takes in `options` or `selected`.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_STATE_ENTRIES = 100;

    /**
     * The product page.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  string   $product  The product's slug.
     *
     * @return Response
     */
    public function show( Request $request, string $product ): Response
    {
        $model = ProductPagePresenter::find( $product );

        abort_if( null === $model, 404 );

        app( StorefrontContext::class )->setPage( 'product' )->setProduct( $model );
        app( StorefrontSeo::class )->product( DisplayData::for( $model ), app( StorefrontCart::class )->currency() );

        if ( ProductViewGuard::shouldRecord( $request ) ) {
            try {
                ProductViews::record( $model, Customer::forUser( $request->user() ) );
            } catch ( Throwable $exception ) {
                // A listener's failure mustn't take the product page down.
                report( $exception );
            }
        }

        return Inertia::render( Pages::PRODUCT_SHOW, ProductPagePresenter::present( $model, $request ) );
    }

    /**
     * The purchase form's props for the posted values (the options form
     * redraws from these as the shopper chooses: visible fields, disabled
     * choices and the quoted price).
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request: `options` (options form), or `selected`, `changed` and `variant_id` (variable form).
     * @param  string   $product  The product's slug.
     *
     * @return JsonResponse
     */
    public function form( Request $request, string $product ): JsonResponse
    {
        $model = ProductPagePresenter::find( $product );
        $form  = null === $model ? null : app( ProductFormRegistry::class )->for( $model );

        abort_if( null === $form, 404 );

        $state = $request->validate( [
            'options'    => [ 'nullable', 'array', 'max:' . self::MAX_STATE_ENTRIES ],
            'selected'   => [ 'nullable', 'array', 'max:' . self::MAX_STATE_ENTRIES ],
            'variant_id' => [ 'nullable' ],
            'changed'    => [ 'nullable', 'integer' ],
        ] );

        return response()->json( [ 'component' => $form->key(), 'props' => $form->present( $state ) ] );
    }
}
