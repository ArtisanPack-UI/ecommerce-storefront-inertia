<?php

/**
 * Checkout state kept in the shopper's session.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Support;

use ArtisanPackUI\Ecommerce\Models\Cart;
use Illuminate\Contracts\Encryption\DecryptException;

/**
 * What the checkout remembers between requests that the cart itself
 * doesn't hold.
 *
 * Livewire's checkout component kept these in locked component state for
 * the life of the page; each Inertia request is a fresh controller call,
 * so they live in the session instead, each tied to one cart:
 *
 * - the cart the checkout started with ({@see self::rememberCart()}), so an
 *   order the provider's webhook placed from it can be found;
 * - what the shopper reviewed ({@see self::rememberReview()}): the note,
 *   the terms, and the account password (encrypted, never sent back to
 *   the browser);
 * - the payment the driver (or the return route) confirmed
 *   ({@see self::confirm()}), so the checkout locks once the shopper paid;
 * - a payment the return route found confirmed, for the next page load to
 *   place the order with ({@see self::returned()});
 * - satellite steps the shopper completed, and gateways hidden because
 *   their payment UI can't be shown.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class CheckoutSession
{
    /**
     * The cart the checkout started with.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CART_KEY = 'ecommerce-storefront.checkout.cart';

    /**
     * What the shopper reviewed, for one cart: `cart`, `at` (when), `note`,
     * `terms`, `account`, `password` (encrypted, or null), and `email` (the
     * cart's email when reviewed).
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const REVIEW_KEY = 'ecommerce-storefront.checkout.review';

    /**
     * The payment the driver confirmed: `cart`, `reference`, and `total`
     * (the cart total it was for).
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CONFIRMED_KEY = 'ecommerce-storefront.checkout.confirmed';

    /**
     * Where the return route leaves a payment it found confirmed, for the
     * checkout to pick up: `reference` and `total`.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const RETURNED_KEY = 'ecommerce-storefront.checkout.confirmed-payment';

    /**
     * Satellite steps the shopper completed: `cart` and `steps`.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const STEPS_KEY = 'ecommerce-storefront.checkout.completed-steps';

    /**
     * Gateways hidden because their payment UI can't be shown: `cart` and
     * `gateways`.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const HIDDEN_KEY = 'ecommerce-storefront.checkout.hidden-gateways';

    /**
     * Remembers the cart the checkout started with.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return void
     */
    public static function rememberCart( Cart $cart ): void
    {
        if ( app()->bound( 'session' ) ) {
            session()->put( self::CART_KEY, (int) $cart->id );
        }
    }

    /**
     * The cart the checkout started with, or the one the shopper reviewed.
     *
     * @since 1.0.0
     *
     * @return int|null
     */
    public static function cartId(): ?int
    {
        $id = app()->bound( 'session' ) ? session()->get( self::CART_KEY ) : null;

        return is_int( $id ) ? $id : ( self::storedReview()['cart'] ?? null );
    }

    /**
     * Keeps what the shopper reviewed for `$cart`.
     *
     * @since 1.0.0
     *
     * @param  Cart         $cart      The cart.
     * @param  string       $note      The sanitized note.
     * @param  bool         $terms     Whether the terms were accepted.
     * @param  string|null  $password  The validated password, when the shopper asked for an account.
     *
     * @return void
     */
    public static function rememberReview( Cart $cart, string $note, bool $terms, ?string $password ): void
    {
        if ( ! app()->bound( 'session' ) ) {
            return;
        }

        session()->put( self::REVIEW_KEY, [
            'cart'     => (int) $cart->id,
            'at'       => now()->getTimestamp(),
            'note'     => $note,
            'terms'    => $terms,
            'account'  => null !== $password,
            'password' => null === $password ? null : encrypt( $password ),
            'email'    => mb_strtolower( trim( (string) $cart->email ) ),
        ] );
    }

    /**
     * What the shopper reviewed for `$cart`, with the password decrypted;
     * null when they haven't reviewed this cart.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return array{cart: int, at: int, note: string, terms: bool, account: bool, password: string|null, email: string}|null
     */
    public static function reviewed( Cart $cart ): ?array
    {
        $review = self::storedReview();

        return null !== $review && $review['cart'] === (int) $cart->id ? $review : null;
    }

    /**
     * The review kept in the session, with the password decrypted; null
     * when there is none, or it is older than an action token lives.
     *
     * @since 1.0.0
     *
     * @return array{cart: int, at: int, note: string, terms: bool, account: bool, password: string|null, email: string}|null
     */
    public static function storedReview(): ?array
    {
        $review = app()->bound( 'session' ) ? session()->get( self::REVIEW_KEY ) : null;

        if ( ! is_array( $review ) || ! is_int( $review['cart'] ?? null ) || ! is_int( $review['at'] ?? null ) || now()->getTimestamp() - $review['at'] > ActionTokens::TTL_SECONDS ) {
            return null;
        }

        try {
            $password = is_string( $review['password'] ?? null ) ? decrypt( $review['password'] ) : null;
        } catch ( DecryptException ) {
            $password = null;
        }

        return [
            'cart'     => $review['cart'],
            'at'       => $review['at'],
            'note'     => is_string( $review['note'] ?? null ) ? $review['note'] : '',
            'terms'    => true === ( $review['terms'] ?? false ),
            'account'  => true === ( $review['account'] ?? false ) && is_string( $password ),
            'password' => is_string( $password ) ? $password : null,
            'email'    => is_string( $review['email'] ?? null ) ? $review['email'] : '',
        ];
    }

    /**
     * Forgets the review.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function forgetReview(): void
    {
        if ( app()->bound( 'session' ) ) {
            session()->forget( self::REVIEW_KEY );
        }
    }

    /**
     * Records that the driver confirmed `$reference` for the cart's
     * current total.
     *
     * @since 1.0.0
     *
     * @param  Cart    $cart       The cart.
     * @param  string  $reference  The confirmed session.
     *
     * @return void
     */
    public static function confirm( Cart $cart, string $reference ): void
    {
        if ( app()->bound( 'session' ) ) {
            session()->put( self::CONFIRMED_KEY, [ 'cart' => (int) $cart->id, 'reference' => $reference, 'total' => (int) $cart->total_amount ] );
        }
    }

    /**
     * The payment confirmed for `$cart`: `reference` and `total`.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return array{reference: string, total: int}|null
     */
    public static function confirmed( Cart $cart ): ?array
    {
        $confirmed = app()->bound( 'session' ) ? session()->get( self::CONFIRMED_KEY ) : null;

        if ( ! is_array( $confirmed ) || (int) ( $confirmed['cart'] ?? 0 ) !== (int) $cart->id || ! is_string( $confirmed['reference'] ?? null ) || ! is_int( $confirmed['total'] ?? null ) ) {
            return null;
        }

        return [ 'reference' => $confirmed['reference'], 'total' => $confirmed['total'] ];
    }

    /**
     * Drops the confirmed payment.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function forgetConfirmed(): void
    {
        if ( app()->bound( 'session' ) ) {
            session()->forget( self::CONFIRMED_KEY );
        }
    }

    /**
     * Leaves a payment the return route found confirmed for the checkout.
     *
     * @since 1.0.0
     *
     * @param  string  $reference  The session.
     * @param  int     $total      The total it was for.
     *
     * @return void
     */
    public static function returnConfirmed( string $reference, int $total ): void
    {
        if ( app()->bound( 'session' ) ) {
            session()->put( self::RETURNED_KEY, [ 'reference' => $reference, 'total' => $total ] );
        }
    }

    /**
     * Takes the payment the return route left, once.
     *
     * @since 1.0.0
     *
     * @return array{reference: string, total: int}|null
     */
    public static function returned(): ?array
    {
        $returned = app()->bound( 'session' ) ? session()->pull( self::RETURNED_KEY ) : null;

        if ( ! is_array( $returned ) || ! is_string( $returned['reference'] ?? null ) ) {
            return null;
        }

        return [ 'reference' => $returned['reference'], 'total' => (int) ( $returned['total'] ?? -1 ) ];
    }

    /**
     * Records a satellite step the shopper completed.
     *
     * @since 1.0.0
     *
     * @param  Cart    $cart  The cart.
     * @param  string  $step  The step key.
     *
     * @return void
     */
    public static function completeStep( Cart $cart, string $step ): void
    {
        if ( ! app()->bound( 'session' ) ) {
            return;
        }

        $steps = self::completedSteps( $cart );

        if ( ! in_array( $step, $steps, true ) ) {
            $steps[] = $step;
        }

        session()->put( self::STEPS_KEY, [ 'cart' => (int) $cart->id, 'steps' => array_slice( $steps, -20 ) ] );
    }

    /**
     * The satellite steps the shopper completed for `$cart`.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return array<int, string>
     */
    public static function completedSteps( Cart $cart ): array
    {
        return self::listFor( self::STEPS_KEY, 'steps', $cart );
    }

    /**
     * Hides a gateway whose payment UI can't be shown, for `$cart`.
     *
     * @since 1.0.0
     *
     * @param  Cart    $cart  The cart.
     * @param  string  $key   The gateway key.
     *
     * @return void
     */
    public static function hideGateway( Cart $cart, string $key ): void
    {
        if ( ! app()->bound( 'session' ) ) {
            return;
        }

        $hidden = self::hiddenGateways( $cart );

        if ( ! in_array( $key, $hidden, true ) ) {
            $hidden[] = $key;
        }

        session()->put( self::HIDDEN_KEY, [ 'cart' => (int) $cart->id, 'gateways' => array_slice( $hidden, -20 ) ] );
    }

    /**
     * The gateways hidden for `$cart`.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return array<int, string>
     */
    public static function hiddenGateways( Cart $cart ): array
    {
        return self::listFor( self::HIDDEN_KEY, 'gateways', $cart );
    }

    /**
     * Forgets what the shopper reviewed and paid once the order is placed
     * (or blocked). The cart id stays, so a repeated confirmation from the
     * same page finds the order it became.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function forget(): void
    {
        if ( app()->bound( 'session' ) ) {
            session()->forget( [ self::REVIEW_KEY, self::CONFIRMED_KEY, self::STEPS_KEY, self::HIDDEN_KEY ] );
        }
    }

    /**
     * A list of strings kept for one cart.
     *
     * @since 1.0.0
     *
     * @param  string  $key    The session key.
     * @param  string  $field  The list's field.
     * @param  Cart    $cart   The cart.
     *
     * @return array<int, string>
     */
    private static function listFor( string $key, string $field, Cart $cart ): array
    {
        $stored = app()->bound( 'session' ) ? session()->get( $key ) : null;

        if ( ! is_array( $stored ) || (int) ( $stored['cart'] ?? 0 ) !== (int) $cart->id || ! is_array( $stored[ $field ] ?? null ) ) {
            return [];
        }

        return array_values( array_filter( $stored[ $field ], 'is_string' ) );
    }
}
