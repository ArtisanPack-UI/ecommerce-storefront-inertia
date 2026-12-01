<?php

/**
 * One-time action tokens for storefront writes.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Support;

use ArtisanPackUI\Ecommerce\Exceptions\IdempotencyConflictException;
use ArtisanPackUI\Ecommerce\Support\IdempotentAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Makes a money-moving write (placing an order) safe to repeat: the page
 * carries a token minted when it rendered ({@see self::issue()}), and the
 * write runs through {@see self::run()} under it. The engine's
 * `IdempotentAction` runs the write once per token and replays its result
 * for a repeat — a double click, or the payment driver reporting the same
 * confirmation twice — so the shopper gets one order. The Inertia port of
 * ecommerce-storefront-livewire's `WithActionToken` concern.
 *
 * ```php
 * $token   = ActionGuard::issue( 'checkout', 'place-order', $cart );
 * $outcome = ActionGuard::run( $token, 'checkout', 'place-order', fn () => $placeIt(), $cart );
 * ```
 *
 * A token is bound to the shopper, the context, the action and the subject
 * ({@see ActionTokens}), so it can't be used for another cart or by another
 * shopper. The write's result must be serializable (it is stored for the
 * replay).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class ActionGuard
{
    /**
     * Mints a token for an action.
     *
     * @since 1.0.0
     *
     * @param  string  $context  The screen (`checkout`).
     * @param  string  $action   The action (`place-order`).
     * @param  mixed   $subject  The model or id it acts on.
     *
     * @return string
     */
    public static function issue( string $context, string $action, mixed $subject = null ): string
    {
        return ActionTokens::mint( self::scope( $context, $action, $subject ) );
    }

    /**
     * Runs `$write` once per token, replaying its result for a repeat.
     *
     * An invalid or expired token runs nothing and toasts "This page has
     * expired."; a repeat that arrives while the first is still running
     * toasts "Still working on it.". Both return null.
     *
     * @since 1.0.0
     *
     * @template T
     *
     * @param  string           $token    The token the page carried.
     * @param  string           $context  The screen.
     * @param  string           $action   The action.
     * @param  callable(): T    $write    The write.
     * @param  mixed            $subject  The model or id it acts on.
     *
     * @return T|null
     */
    public static function run( string $token, string $context, string $action, callable $write, mixed $subject = null ): mixed
    {
        if ( ! ActionTokens::isValid( self::scope( $context, $action, $subject ), $token ) ) {
            Toasts::warning( __( 'This page has expired.' ), __( 'Reload the page and try again.' ) );

            return null;
        }

        try {
            return app( IdempotentAction::class )->run(
                Str::limit( 'ecommerce-storefront.' . $action . ':' . self::subjectKey( $subject ), 191, '' ),
                hash( 'sha256', $token ),
                $write,
            );
        } catch ( IdempotencyConflictException ) {
            Toasts::warning(
                __( 'Still working on it.' ),
                __( 'Your earlier request is still being processed. Wait a moment before trying again.' ),
            );

            return null;
        }
    }

    /**
     * What a token is bound to.
     *
     * @since 1.0.0
     *
     * @param  string  $context  The screen.
     * @param  string  $action   The action.
     * @param  mixed   $subject  The model or id.
     *
     * @return string
     */
    public static function scope( string $context, string $action, mixed $subject = null ): string
    {
        return 'storefront.' . $context . '|' . $action . '|' . self::subjectKey( $subject );
    }

    /**
     * A subject as text: `Cart:12` for a model, the value for a scalar.
     *
     * @since 1.0.0
     *
     * @param  mixed  $subject  The subject.
     *
     * @return string
     */
    private static function subjectKey( mixed $subject ): string
    {
        return match ( true ) {
            $subject instanceof Model => class_basename( $subject ) . ':' . $subject->getKey(),
            is_scalar( $subject )     => (string) $subject,
            default                   => '',
        };
    }
}
