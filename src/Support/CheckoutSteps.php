<?php

/**
 * Checkout steps.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Support;

use ArtisanPackUI\Ecommerce\Models\Cart;

/**
 * The checkout's steps, in order (spec §7.4, §8.4).
 *
 * The core steps are `contact`, `address`, `shipping` (only for carts that
 * ship), `review`, and `payment`. Payment comes last, so confirming the
 * payment places the order: the shopper checks the order, leaves a note,
 * accepts the terms, and asks for an account before paying. A satellite
 * adds a step through the `ap.ecommerceStorefrontInertia.checkout.steps`
 * filter, which receives the steps (key => definition) and the cart:
 *
 * ```php
 * addFilter( 'ap.ecommerceStorefrontInertia.checkout.steps', function ( array $steps, Cart $cart ): array {
 *     $steps['age-check'] = [
 *         'label'     => __( 'Date of birth' ),
 *         'component' => 'age-check', // the client `checkoutSteps` registry key
 *         'before'    => 'payment', // optional; `review` by default
 *         'complete'  => fn ( Cart $cart ): bool => AgeChecks::passed( $cart ), // optional
 *     ];
 *
 *     return $steps;
 * } );
 * ```
 *
 * An added step's `component` names a React or Vue component in the
 * client `checkoutSteps` registry (from `@artisanpack-ui/ecommerce-storefront-core`),
 * rendered with the step's key. When the shopper has completed it, it
 * posts to the `checkout.step` route (`checkout/steps/{step}`) and the
 * checkout moves on. That request comes from the browser, so a step that must hold
 * the shopper back (an age check) gives a `complete` callable: the
 * checkout then asks it, on the server, whether the step is done — the
 * request alone no longer counts — and asks again just before the order is
 * placed. A step without one counts as done once it reports done (and
 * only when the shopper could reach it).
 *
 * Core steps can't be removed, relabelled, or reordered. Added steps sit
 * before `before` (`address`, `shipping`, `review`, or `payment`; a
 * skipped `shipping` means the next core step), in the order they were
 * added; an entry without a label or component, with an invalid key, or
 * with a `complete` that isn't callable, is ignored.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class CheckoutSteps
{
    /**
     * The core steps, in order.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const CORE = [ 'contact', 'address', 'shipping', 'review', 'payment' ];

    /**
     * The core steps an added step may be placed before.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const INSERTABLE_BEFORE = [ 'address', 'shipping', 'review', 'payment' ];

    /**
     * The steps for `$cart`, keyed by step key.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart              The cart.
     * @param  bool  $requiresShipping  Whether the cart ships (the shipping step is skipped otherwise).
     *
     * @return array<string, array{key: string, label: string, component: string|null, complete?: callable(Cart): bool}>
     */
    public static function for( Cart $cart, bool $requiresShipping ): array
    {
        $core = self::core( $requiresShipping );

        $filtered = applyFilters(
            'ap.ecommerceStorefrontInertia.checkout.steps',
            array_map( static fn ( array $step ): array => [ 'label' => $step['label'], 'component' => null ], $core ),
            $cart,
        );

        $added = [];

        foreach ( is_array( $filtered ) ? $filtered : [] as $key => $step ) {
            if ( isset( $core[ $key ] ) || in_array( $key, self::CORE, true ) || ! self::isValid( $key, $step ) ) {
                continue;
            }

            $before = is_string( $step['before'] ?? null ) && in_array( $step['before'], self::INSERTABLE_BEFORE, true ) ? $step['before'] : 'review';

            if ( ! isset( $core[ $before ] ) ) {
                $before = 'review';
            }

            $added[ $before ][ $key ] = [ 'key' => $key, 'label' => trim( $step['label'] ), 'component' => trim( $step['component'] ) ];

            if ( isset( $step['complete'] ) ) {
                $added[ $before ][ $key ]['complete'] = $step['complete'];
            }
        }

        $steps = [];

        foreach ( $core as $key => $step ) {
            foreach ( $added[ $key ] ?? [] as $extraKey => $extra ) {
                $steps[ $extraKey ] = $extra;
            }

            $steps[ $key ] = $step;
        }

        return $steps;
    }

    /**
     * The core steps for a cart that does (or doesn't) ship (also what
     * the Checkout Steps block previews).
     *
     * @since 1.0.0
     *
     * @param  bool  $requiresShipping  Whether the cart ships.
     *
     * @return array<string, array{key: string, label: string, component: null}>
     */
    public static function core( bool $requiresShipping ): array
    {
        $labels = [
            'contact'  => __( 'Contact' ),
            'address'  => $requiresShipping ? __( 'Address' ) : __( 'Billing address' ),
            'shipping' => __( 'Shipping' ),
            'review'   => __( 'Review order' ),
            'payment'  => __( 'Payment' ),
        ];

        if ( ! $requiresShipping ) {
            unset( $labels['shipping'] );
        }

        $steps = [];

        foreach ( $labels as $key => $label ) {
            $steps[ $key ] = [ 'key' => $key, 'label' => $label, 'component' => null ];
        }

        return $steps;
    }

    /**
     * Whether an added step's key and definition can be used.
     *
     * @since 1.0.0
     *
     * @param  mixed  $key   Step key.
     * @param  mixed  $step  Step definition.
     *
     * @return bool
     */
    protected static function isValid( mixed $key, mixed $step ): bool
    {
        return is_string( $key )
            && 1 === preg_match( '/^[a-z0-9][a-z0-9_-]{0,63}$/', $key )
            && is_array( $step )
            && is_string( $step['label'] ?? null ) && '' !== trim( $step['label'] )
            && is_string( $step['component'] ?? null ) && '' !== trim( $step['component'] )
            && ( ! isset( $step['complete'] ) || is_callable( $step['complete'] ) );
    }
}
