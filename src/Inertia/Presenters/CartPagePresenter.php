<?php

/**
 * Cart page presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\Models\ProductRelation;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CartFeedback;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Countries;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use Inertia\Inertia;

/**
 * Builds the cart page's props (typed as `CartIndexProps` in -core).
 *
 * Ported from ecommerce-storefront-livewire's `Cart\Index`: the lines and
 * totals ({@see CartPresenter::summary()}), the coupon field, the shipping
 * estimate, and the sections below the cart (the cart's cross-sells by
 * default) from `ap.ecommerceStorefrontInertia.cart.sections`. The cross-sell
 * cards are a deferred prop, so they don't hold up the page.
 *
 * The Cart Contents block passes `showCrossSells: false` and
 * `showCoupon: false`; the cart page shows the "Your cart" title.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class CartPagePresenter
{
    /**
     * The filter that lists the sections below the cart.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SECTIONS_FILTER = 'ap.ecommerceStorefrontInertia.cart.sections';

    /**
     * The client component (a `cartSections` registry key) of a
     * related-products section.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const RELATED_SECTION = 'related-products';

    /**
     * The cart page's props.
     *
     * @since 1.0.0
     *
     * @param  Cart|null                                                   $cart     The shopper's cart.
     * @param  array{showCrossSells?: bool, showCoupon?: bool, showTitle?: bool}  $options  What to show.
     *
     * @return array<string, mixed>
     */
    public static function present( ?Cart $cart, array $options = [] ): array
    {
        $showCrossSells = (bool) ( $options['showCrossSells'] ?? true );
        $summary        = CartPresenter::summary( $cart );
        $sections       = self::sections( $cart, $showCrossSells );

        return [
            'cart'            => $summary,
            'showTitle'       => (bool) ( $options['showTitle'] ?? true ),
            'showCoupon'      => (bool) ( $options['showCoupon'] ?? true ),
            'estimate'        => $summary['requiresShipping'] ? self::estimate( $cart ) : null,
            'countries'       => OptionsPresenter::selectOptions( Countries::options() ),
            'urls'            => [
                'catalog'  => StorefrontRoutes::has( 'catalog' ) ? StorefrontRoutes::url( 'catalog' ) : null,
                'checkout' => StorefrontRoutes::has( 'checkout' ) ? StorefrontRoutes::url( 'checkout' ) : null,
            ],
            'sections'        => $sections,
            'relatedProducts' => Inertia::defer( static fn (): array => self::related( $cart, $sections ), 'related' ),
            'feedback'        => CartFeedback::current(),
        ];
    }

    /**
     * The shipping estimate's starting state: the destination and rate of
     * an estimate chosen earlier, and the country's address format.
     * Quotes aren't kept; the shopper asks for them again.
     *
     * @since 1.0.0
     *
     * @param  Cart|null  $cart  The cart.
     *
     * @return array{country: string, region: string, postcode: string, selectedRate: string|null, format: array<string, mixed>}
     */
    public static function estimate( ?Cart $cart ): array
    {
        $rate        = CartPresenter::chosenRate( $cart );
        $destination = is_array( $rate['destination'] ?? null ) ? $rate['destination'] : [];
        $country     = (string) ( $destination['country_code'] ?? '' );

        return [
            'country'      => $country,
            'region'       => (string) ( $destination['region_code'] ?? '' ),
            'postcode'     => (string) ( $destination['postal_code'] ?? '' ),
            'selectedRate' => null === $rate || '' === (string) ( $rate['id'] ?? '' ) ? null : (string) $rate['id'],
            'format'       => AddressFormPresenter::format( '' === $country ? null : $country ),
        ];
    }

    /**
     * The sections below the cart, in position order: `key`, a client
     * component key (from -core's `cartSections` registry) and its props.
     * The default `cross-sells` section is a related-products section of
     * the cart's cross-sells; it is dropped when cross-sells are off.
     *
     * @since 1.0.0
     *
     * @param  Cart|null  $cart            The cart.
     * @param  bool       $showCrossSells  Whether cross-sells are shown.
     *
     * @return array<int, array{key: string, component: string, props: array<string, mixed>}>
     */
    public static function sections( ?Cart $cart, bool $showCrossSells = true ): array
    {
        $defaults = $showCrossSells
            ? [ 'cross-sells' => [ 'component' => self::RELATED_SECTION, 'params' => [ 'type' => ProductRelation::CROSS_SELL ], 'position' => 10 ] ]
            : [];

        /**
         * Filters the sections below the cart: `key => [ component,
         * position, params ]`, where `component` is a client component key
         * (from -core's `cartSections` registry) and `params` its props
         * (plain values only).
         *
         * @since 1.0.0
         *
         * @hook ap.ecommerceStorefrontInertia.cart.sections
         *
         * @param  array<string, array<string, mixed>>  $sections  The sections.
         * @param  Cart|null                            $cart      The shopper's cart.
         *
         * @return array<string, array<string, mixed>>
         */
        $filtered = applyFilters( self::SECTIONS_FILTER, $defaults, $cart );
        $sections = [];

        foreach ( is_array( $filtered ) ? $filtered : [] as $key => $section ) {
            if ( ! is_string( $key ) || ! is_array( $section ) || ! is_string( $section['component'] ?? null ) || '' === $section['component'] ) {
                continue;
            }

            if ( 'cross-sells' === $key && ! $showCrossSells ) {
                continue;
            }

            $sections[ $key ] = [
                'component' => $section['component'],
                'position'  => is_int( $section['position'] ?? null ) ? $section['position'] : 100,
                'params'    => self::plain( is_array( $section['params'] ?? null ) ? $section['params'] : [] ),
            ];
        }

        uasort( $sections, static fn ( array $a, array $b ): int => $a['position'] <=> $b['position'] );

        $list = [];

        foreach ( $sections as $key => $section ) {
            $list[] = [ 'key' => $key, 'component' => $section['component'], 'props' => $section['params'] ];
        }

        return $list;
    }

    /**
     * The related-products sections' suggestions, by section key: the
     * cart's cross-sells for a `cross_sell` section, else nothing.
     *
     * @since 1.0.0
     *
     * @param  Cart|null                                                            $cart      The cart.
     * @param  array<int, array{key: string, component: string, props: array<string, mixed>}>  $sections  The sections.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function related( ?Cart $cart, array $sections ): array
    {
        $related = [];

        foreach ( $sections as $section ) {
            $props = $section['props'];

            if ( self::RELATED_SECTION !== $section['component'] || ProductRelation::CROSS_SELL !== ( $props['type'] ?? ProductRelation::CROSS_SELL ) ) {
                continue;
            }

            $related[ $section['key'] ] = RelatedProductsPresenter::forCart(
                $cart,
                is_int( $props['limit'] ?? null ) ? $props['limit'] : null,
                is_string( $props['heading'] ?? null ) ? $props['heading'] : null,
                is_int( $props['columns'] ?? null ) ? $props['columns'] : 4,
            );
        }

        return $related;
    }

    /**
     * Keeps only plain values (scalars, null, arrays of them) in a
     * section's params, so nothing else reaches the browser.
     *
     * @since 1.0.0
     *
     * @param  array<mixed>  $params  The params.
     *
     * @return array<mixed>
     */
    private static function plain( array $params ): array
    {
        $plain = [];

        foreach ( $params as $key => $value ) {
            if ( is_array( $value ) ) {
                $plain[ $key ] = self::plain( $value );
            } elseif ( null === $value || is_scalar( $value ) ) {
                $plain[ $key ] = $value;
            }
        }

        return $plain;
    }
}
