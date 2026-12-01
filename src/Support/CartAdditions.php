<?php

/**
 * Adding lines to the shopper's cart.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Support;

use ArtisanPackUI\Ecommerce\Exceptions\CartOperationException;
use ArtisanPackUI\Ecommerce\Models\CartItem;
use ArtisanPackUI\Ecommerce\Services\StorefrontCartService;

/**
 * Adds lines to the shopper's cart and queues the feedback.
 *
 * The Inertia counterpart of ecommerce-storefront-livewire's `AddsToCart`,
 * `PurchaseForm::addLines()` and `InteractsWithStorefrontCart::afterAddToCart()`.
 * Every add runs under the engine's `ecommerce.cart.mutate` limiter. A line
 * the engine refuses keeps its reason under the line's field, and the rest
 * are still added.
 *
 * After a successful add, `cart.after_add` decides the feedback: `drawer`
 * flashes {@see self::OPEN_DRAWER} (read back by {@see self::pull()} into the
 * product page's `feedback.openCart` and the layout's `cart.open`), `toast`
 * queues an "Added to your cart" toast with a "View cart" link, and `none`
 * does nothing beyond the cart count.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class CartAdditions
{
    /**
     * The flash key asking the next page to open the cart drawer.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const OPEN_DRAWER = 'ecommerce-storefront-inertia.cart.open';

    /**
     * The flash key carrying the "Added to your cart." announcement.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ANNOUNCEMENT = 'ecommerce-storefront-inertia.cart.announcement';

    /**
     * Adds lines to the cart, creating the cart when needed.
     *
     * @since 1.0.0
     *
     * @param  array<int, array{product_id: int, variant_id: int|null, quantity: int, options: array<string, mixed>, field: string}>  $lines  The lines.
     *
     * @return array{items: array<int, CartItem>, errors: array<string, string>, throttled: bool}
     */
    public static function add( array $lines ): array
    {
        $errors = [];

        $items = StorefrontRateLimits::attempt( 'ecommerce.cart.mutate', static function () use ( $lines, &$errors ): array {
            $carts   = app( StorefrontCart::class );
            $cart    = $carts->current( true );
            $service = app( StorefrontCartService::class );
            $added   = [];

            foreach ( $lines as $line ) {
                try {
                    $added[] = $service->addItem( $cart, (int) $line['product_id'], $line['variant_id'], (int) $line['quantity'], $line['options'] );
                } catch ( CartOperationException $exception ) {
                    $errors[ $line['field'] ] = $exception->getMessage();
                }
            }

            return $added;
        } );

        if ( ! is_array( $items ) ) {
            return [ 'items' => [], 'errors' => [], 'throttled' => true ];
        }

        if ( [] !== $items ) {
            $last = end( $items );
            // Loaded explicitly so hosts that prevent lazy loading don't throw.
            $last->loadMissing( [ 'cart' ] );
            app( StorefrontCart::class )->remember( $last->cart->fresh() ?? $last->cart );
        }

        return [ 'items' => array_values( $items ), 'errors' => $errors, 'throttled' => false ];
    }

    /**
     * Queues the feedback for a successful add (`cart.after_add`).
     *
     * @since 1.0.0
     *
     * @param  string|null  $productName  The product added.
     * @param  string|null  $details      The variant or other detail, when one line was added.
     *
     * @return void
     */
    public static function feedback( ?string $productName, ?string $details = null ): void
    {
        $session = app()->bound( 'session' ) ? app( 'session' ) : null;

        $session?->flash( self::ANNOUNCEMENT, __( 'Added to your cart.' ) );

        match ( (string) config( 'artisanpack.ecommerce-storefront-inertia.cart.after_add', 'drawer' ) ) {
            'toast' => Toasts::success(
                __( 'Added to your cart' ),
                null === $productName ? null : implode( ' · ', array_filter( [ $productName, $details ], static fn ( ?string $part ): bool => null !== $part && '' !== trim( $part ) ) ),
                [
                    'action' => StorefrontRoutes::has( 'cart' )
                        ? [ 'label' => __( 'View cart' ), 'url' => StorefrontRoutes::url( 'cart', [], false ) ]
                        : null,
                ],
            ),
            'none'  => null,
            default => $session?->flash( self::OPEN_DRAWER, true ),
        };
    }

    /**
     * Reads (and forgets) the feedback the previous request queued.
     *
     * @since 1.0.0
     *
     * @return array{openCart: bool, announcement: string|null}
     */
    public static function pull(): array
    {
        if ( ! app()->bound( 'session' ) ) {
            return [ 'openCart' => false, 'announcement' => null ];
        }

        $session      = app( 'session' );
        $announcement = $session->get( self::ANNOUNCEMENT );

        return [
            'openCart'     => true === $session->get( self::OPEN_DRAWER ),
            'announcement' => is_string( $announcement ) ? $announcement : null,
        ];
    }
}
