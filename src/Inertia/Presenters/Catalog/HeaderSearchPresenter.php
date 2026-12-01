<?php

/**
 * Header search suggestions.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\Catalog;

use ArtisanPackUI\Ecommerce\Exceptions\RateLimitExceededException;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Pricing\PriceDisplayResolver;
use ArtisanPackUI\Ecommerce\RateLimiting\EcommerceRateLimiter;
use ArtisanPackUI\Ecommerce\Registries\SearchProviderRegistry;
use ArtisanPackUI\Ecommerce\Search\SearchQuery;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\PricePresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\ProductCardPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CategoryPaths;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ProductImages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use Throwable;

/**
 * The Inertia port of ecommerce-storefront-livewire's `Search\HeaderSearch`.
 *
 * The header search box (spec §7.7) asks the storefront's `search.suggest`
 * JSON route as the shopper types (debounced): the top five products
 * (image, name with the match marked, category, price) from the engine's
 * active `SearchProvider`, up to five matching categories, and the "See all
 * N results" link. A term under two characters looks nothing up.
 *
 * Every lookup counts against the engine's `ecommerce.catalog.read` rate
 * limit, as the search page and the REST API do; over it the state is
 * `throttled`. A provider that fails gives the state `failed` instead of an
 * error.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class HeaderSearchPresenter
{
    /**
     * The shortest term that looks anything up.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MIN_LENGTH = 2;

    /**
     * The most products, and the most categories, a lookup returns.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const LIMIT = 5;

    /**
     * The suggestions for a term (`StorefrontHeaderSearchResults` in
     * `@artisanpack-ui/ecommerce-storefront-core`).
     *
     * @since 1.0.0
     *
     * @param  mixed  $term  The raw term (anything the query string held).
     *
     * @return array{term: string, state: string, error: string|null, products: array<int, array<string, mixed>>, categories: array<int, array<string, mixed>>, total: int, searchUrl: string|null, allUrl: string|null}
     */
    public static function present( mixed $term ): array
    {
        $term       = SearchListing::normalizeTerm( is_string( $term ) || is_int( $term ) || is_float( $term ) ? (string) $term : '' );
        $searchUrl  = StorefrontRoutes::has( 'search' ) ? StorefrontRoutes::url( 'search' ) : null;
        $tooLong    = mb_strlen( $term ) > SearchListing::MAX_TERM_LENGTH;
        $lookup     = mb_strlen( $term ) >= self::MIN_LENGTH && ! $tooLong;
        $state      = 'idle';
        $products   = [];
        $categories = [];
        $total      = 0;

        if ( $lookup ) {
            try {
                [ $products, $categories, $total ] = app( EcommerceRateLimiter::class )->attempt(
                    'ecommerce.catalog.read',
                    app( StorefrontCart::class )->subject(),
                    static function () use ( $term ): array {
                        [ $products, $total ] = self::products( $term );

                        return [ $products, self::categories( $term ), $total ];
                    },
                );

                $state = 'results';
            } catch ( RateLimitExceededException ) {
                $state = 'throttled';
            } catch ( Throwable $exception ) {
                report( $exception );

                $state = 'failed';
            }
        }

        return [
            'term'       => $term,
            'state'      => $state,
            'error'      => $tooLong ? __( 'Search for at most :max characters.', [ 'max' => SearchListing::MAX_TERM_LENGTH ] ) : null,
            'products'   => $products,
            'categories' => $categories,
            'total'      => max( $total, count( $products ) ),
            'searchUrl'  => $searchUrl,
            'allUrl'     => null === $searchUrl || 'results' !== $state || [] === [ ...$products, ...$categories ] ? null : $searchUrl . '?' . http_build_query( [ 'q' => $term ] ),
        ];
    }

    /**
     * Splits text into the pieces that match a term's words and those that
     * don't, so the front end can mark the matches without trusting HTML.
     *
     * @since 1.0.0
     *
     * @param  string  $text  The text, such as a product name.
     * @param  string  $term  The search term.
     *
     * @return array<int, array{text: string, match: bool}>
     */
    public static function highlight( string $text, string $term ): array
    {
        $words = array_values( array_filter( preg_split( '/\s+/u', trim( $term ) ) ?: [], static fn ( string $word ): bool => '' !== $word ) );

        if ( '' === $text || [] === $words ) {
            return [ [ 'text' => $text, 'match' => false ] ];
        }

        usort( $words, static fn ( string $a, string $b ): int => mb_strlen( $b ) <=> mb_strlen( $a ) );

        $pattern = '/(' . implode( '|', array_map( static fn ( string $word ): string => preg_quote( $word, '/' ), $words ) ) . ')/iu';
        $pieces  = preg_split( $pattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE );

        if ( false === $pieces ) {
            return [ [ 'text' => $text, 'match' => false ] ];
        }

        $parts = [];

        foreach ( $pieces as $index => $piece ) {
            if ( '' !== $piece ) {
                $parts[] = [ 'text' => $piece, 'match' => 1 === $index % 2 ];
            }
        }

        return $parts;
    }

    /**
     * The matching products and the provider's total.
     *
     * @since 1.0.0
     *
     * @param  string  $term  The term.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: int}
     */
    private static function products( string $term ): array
    {
        $carts    = app( StorefrontCart::class );
        $currency = $carts->currency();
        $customer = $carts->customer();
        $prices   = app( PriceDisplayResolver::class );
        $hasRoute = StorefrontRoutes::has( 'product' );

        $result = app( SearchProviderRegistry::class )->active()->search( new SearchQuery( $term, [], 'relevance', 1, self::LIMIT, $currency, ProductCardPresenter::relations() ) );

        // A provider's index may still hold products whose type package is
        // uninstalled; their pages 404.
        $products = $result->items
            ->filter( static fn ( mixed $product ): bool => $product instanceof Product && ! $product->typeIsMissing() )
            ->take( self::LIMIT );

        ProductImages::preloadCards( $products );

        return [
            $products
                ->map( static fn ( Product $product ): array => [
                    'id'       => (int) $product->id,
                    'name'     => (string) $product->name,
                    'parts'    => self::highlight( (string) $product->name, $term ),
                    'category' => $product->relationLoaded( 'categories' ) ? $product->categories->first()?->name : null,
                    'url'      => $hasRoute ? StorefrontRoutes::url( 'product', [ 'product' => $product->slug ] ) : null,
                    'image'    => self::image( ProductImages::card( $product ) ),
                    'price'    => PricePresenter::present( $prices->for( $product, $currency, null, $customer ), false ),
                ] )
                ->values()
                ->all(),
            (int) $result->total,
        ];
    }

    /**
     * The categories whose name contains the term.
     *
     * @since 1.0.0
     *
     * @param  string  $term  The term.
     *
     * @return array<int, array{id: int, name: string, parts: array<int, array{text: string, match: bool}>, url: string|null}>
     */
    private static function categories( string $term ): array
    {
        $paths      = app( CategoryPaths::class );
        $categories = [];

        foreach ( $paths->nodes() as $node ) {
            if ( false !== mb_stripos( $node['name'], $term ) ) {
                $categories[] = [ 'id' => $node['id'], 'name' => $node['name'], 'parts' => self::highlight( $node['name'], $term ), 'url' => $paths->url( $node['id'] ) ];
            }

            if ( count( $categories ) >= self::LIMIT ) {
                break;
            }
        }

        return $categories;
    }

    /**
     * A thumbnail as `{ url, srcset, alt }`, or null.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>|null  $image  The card image.
     *
     * @return array{url: string, srcset: string|null, alt: string}|null
     */
    private static function image( ?array $image ): ?array
    {
        return null === $image ? null : [
            'url'    => (string) $image['url'],
            'srcset' => isset( $image['srcset'] ) ? (string) $image['srcset'] : null,
            'alt'    => (string) ( $image['alt'] ?? '' ),
        ];
    }
}
