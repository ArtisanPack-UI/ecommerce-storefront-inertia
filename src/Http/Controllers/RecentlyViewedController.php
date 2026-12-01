<?php

/**
 * Recently viewed products controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\RecentlyViewedPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * JSON: the shopper's recently viewed products, for the client's
 * "Recently viewed" row (the Livewire component loads lazily; this route
 * is what the React and Vue rows fetch). Query: `product` (the id of the
 * product being viewed, left out), `limit` (1–12), `columns` and `heading`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class RecentlyViewedController extends Controller
{
    /**
     * The recently viewed products.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return JsonResponse
     */
    public function show( Request $request ): JsonResponse
    {
        $productId = filter_var( $request->query( 'product' ), FILTER_VALIDATE_INT );
        $limit     = filter_var( $request->query( 'limit' ), FILTER_VALIDATE_INT );
        $columns   = filter_var( $request->query( 'columns' ), FILTER_VALIDATE_INT );
        $heading   = $request->query( 'heading' );
        $product   = is_int( $productId ) && $productId > 0 ? Product::query()->storefrontVisible()->find( $productId ) : null;
        $product   = null !== $product && ! $product->typeIsMissing() ? $product : null;

        return response()->json( RecentlyViewedPresenter::present(
            $product,
            is_int( $limit ) ? $limit : 4,
            is_int( $columns ) ? $columns : 4,
            is_string( $heading ) ? mb_substr( $heading, 0, 120 ) : null,
        ) );
    }
}
