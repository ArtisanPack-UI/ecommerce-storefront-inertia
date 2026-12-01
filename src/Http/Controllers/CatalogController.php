<?php

/**
 * Catalog, category and tag pages.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\Ecommerce\Models\ProductTag;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\Catalog\CatalogListing;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\Catalog\CatalogPagePresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CategoryPaths;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontContext;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontSeo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Renders the catalog (all products), category and tag pages.
 *
 * Each page's `listing` prop is a {@see CatalogListing}: the sort, page
 * size, page and filters come from the query string, as the Livewire
 * catalog's `#[Url]` properties did, so a listing can be shared and
 * back/forward restores it. Malformed values fall back to the defaults.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class CatalogController extends Controller
{
    /**
     * The catalog: every storefront-visible product.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function index( Request $request ): Response
    {
        app( StorefrontContext::class )->setPage( 'catalog' );
        app( StorefrontSeo::class )->catalog( $request );

        return Inertia::render( Pages::CATALOG_INDEX, [
            'header'  => CatalogPagePresenter::catalog(),
            'listing' => ( new CatalogListing( [], $request->query() ) )->props(),
        ] );
    }

    /**
     * A category page, found by the last slug of its chain
     * (`clothing/shirts`). A chain that isn't the category's canonical one
     * (`shirts`, `shirts/clothing`) redirects there permanently, keeping
     * the query string; an unknown slug is a 404.
     *
     * @since 1.0.0
     *
     * @param  Request        $request  The request.
     * @param  CategoryPaths  $paths    Category paths.
     * @param  string         $path     The slug chain.
     *
     * @return RedirectResponse|Response
     */
    public function category( Request $request, CategoryPaths $paths, string $path ): Response|RedirectResponse
    {
        $segments = explode( '/', trim( $path, '/' ) );
        $node     = $paths->bySlug( (string) end( $segments ) );
        $category = null === $node ? null : ProductCategory::query()->find( $node['id'] );

        abort_if( null === $category, 404 );

        $canonical = (string) $paths->path( (int) $category->id );

        if ( $canonical !== implode( '/', $segments ) ) {
            return redirect()->to( StorefrontRoutes::url( 'category', [ ...$request->query(), 'path' => $canonical ] ), 301 );
        }

        app( StorefrontContext::class )->setPage( 'category' )->setCategory( $category );
        app( StorefrontSeo::class )->category( $category, $request );

        return Inertia::render( Pages::CATALOG_CATEGORY_SHOW, [
            'category' => CatalogPagePresenter::category( $category ),
            'listing'  => ( new CatalogListing( [ 'category' => (int) $category->id ], $request->query() ) )->props(),
        ] );
    }

    /**
     * A tag page; an unknown slug is a 404.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  string   $tag      The tag slug.
     *
     * @return Response
     */
    public function tag( Request $request, string $tag ): Response
    {
        $model = ProductTag::query()->where( 'slug', $tag )->first();

        abort_if( null === $model, 404 );

        app( StorefrontContext::class )->setPage( 'tag' )->setTag( $model );
        app( StorefrontSeo::class )->tag( $model, $request );

        return Inertia::render( Pages::CATALOG_TAG_SHOW, [
            'tag'     => CatalogPagePresenter::tag( $model ),
            'listing' => ( new CatalogListing( [ 'tag' => (int) $model->id ], $request->query() ) )->props(),
        ] );
    }
}
