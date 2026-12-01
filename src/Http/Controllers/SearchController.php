<?php

/**
 * Search page and header search suggestions.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers;

use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\Catalog\HeaderSearchPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\Catalog\SearchListing;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontContext;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontSeo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders the search page and answers the header search box.
 *
 * Results pages are `noindex, follow` (spec §12): they are endless and
 * duplicate the catalog.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class SearchController extends Controller
{
    /**
     * The `X-Robots-Tag` search pages send.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const NOINDEX_FOLLOW = StorefrontSeo::NOINDEX_FOLLOW;

    /**
     * The search page.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function index( Request $request ): Response
    {
        $term = $request->query( 'q' );
        $term = is_string( $term ) ? mb_substr( SearchListing::normalizeTerm( $term ), 0, SearchListing::MAX_TERM_LENGTH ) : '';

        app( StorefrontContext::class )->setPage( 'search' );
        app( StorefrontSeo::class )->search( $term );

        $response = Inertia::render( Pages::SEARCH_INDEX, [
            'listing' => ( new SearchListing( [], $request->query() ) )->props(),
        ] )->toResponse( $request );

        $response->headers->set( 'X-Robots-Tag', self::NOINDEX_FOLLOW );

        return $response;
    }

    /**
     * The header search box's suggestions for `?q=` (JSON).
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return JsonResponse
     */
    public function suggest( Request $request ): JsonResponse
    {
        $response = response()->json( HeaderSearchPresenter::present( $request->query( 'q' ) ) );

        $response->headers->set( 'X-Robots-Tag', 'noindex' );
        $response->headers->set( 'Cache-Control', 'no-store, private' );

        return $response;
    }
}
