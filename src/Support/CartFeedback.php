<?php

/**
 * Cart change feedback.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Support;

/**
 * Carries what a cart change did to the page it redirects back to, and the
 * line "Undo" can restore.
 *
 * The Inertia port of the state ecommerce-storefront-livewire's
 * `ManagesCartLines` keeps on the component: the live-region
 * `announcement` ("Cart updated. Total: $30.00."), the removed line's
 * notice, and the line an undo brought back (for focus) are flashed for
 * the next page; the removed line itself stays in the session (never in
 * the browser, so it can't be forged) until it is restored or another
 * line is removed, so "Undo" only ever restores the line removed last.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class CartFeedback
{
    /**
     * The session key of the line "Undo" restores.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const REMOVED_LINE = 'ecommerce-storefront-inertia.cart.removed-line';

    /**
     * The flash key of the feedback for the next page.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const FLASH = 'ecommerce-storefront-inertia.cart.feedback';

    /**
     * The id every line-removed toast shares, so a new removal replaces
     * the last one's toast (and its Undo).
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const REMOVED_TOAST_ID = 'ecommerce-cart-line-removed';

    /**
     * Flashes the live-region announcement.
     *
     * @since 1.0.0
     *
     * @param  string  $announcement  What changed.
     *
     * @return void
     */
    public static function announce( string $announcement ): void
    {
        self::flash( [ 'announcement' => $announcement ] );
    }

    /**
     * Keeps a removed line for "Undo" and flashes its notice.
     *
     * @since 1.0.0
     *
     * @param  array{product_id: int, variant_id: int|null, quantity: int, options: array<string, mixed>, name: string}|null  $line  The line, or null when it can't be added back.
     * @param  string                                                                                                       $name  The product name.
     *
     * @return void
     */
    public static function removed( ?array $line, string $name ): void
    {
        $session = self::session();

        if ( null === $session ) {
            return;
        }

        null === $line ? $session->forget( self::REMOVED_LINE ) : $session->put( self::REMOVED_LINE, $line );

        self::flash( [ 'removed' => [ 'name' => $name, 'undoable' => null !== $line ] ] );
    }

    /**
     * Takes the line "Undo" restores out of the session.
     *
     * @since 1.0.0
     *
     * @return array{product_id: int, variant_id: int|null, quantity: int, options: array<string, mixed>, name: string}|null
     */
    public static function pullRemoved(): ?array
    {
        $line = self::session()?->pull( self::REMOVED_LINE );

        if ( ! is_array( $line ) || ! is_int( $line['product_id'] ?? null ) || ! is_int( $line['quantity'] ?? null ) ) {
            return null;
        }

        return [
            'product_id' => $line['product_id'],
            'variant_id' => is_int( $line['variant_id'] ?? null ) ? $line['variant_id'] : null,
            'quantity'   => $line['quantity'],
            'options'    => is_array( $line['options'] ?? null ) ? $line['options'] : [],
            'name'       => is_string( $line['name'] ?? null ) ? $line['name'] : __( 'Item' ),
        ];
    }

    /**
     * Puts a line back for "Undo" (after a throttled restore).
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $line  The line.
     *
     * @return void
     */
    public static function keepRemoved( array $line ): void
    {
        self::session()?->put( self::REMOVED_LINE, $line );
    }

    /**
     * Flashes the id of the line an undo restored, so focus can move to it.
     *
     * @since 1.0.0
     *
     * @param  int  $lineId  The line.
     *
     * @return void
     */
    public static function restored( int $lineId ): void
    {
        self::flash( [ 'restoredLineId' => $lineId ] );
    }

    /**
     * The feedback flashed by the previous request.
     *
     * @since 1.0.0
     *
     * @return array{announcement: string|null, removedLine: array{name: string, undoable: bool}|null, restoredLineId: int|null}
     */
    public static function current(): array
    {
        $flashed = self::session()?->get( self::FLASH );
        $flashed = is_array( $flashed ) ? $flashed : [];
        $removed = $flashed['removed'] ?? null;

        return [
            'announcement'   => is_string( $flashed['announcement'] ?? null ) ? $flashed['announcement'] : null,
            'removedLine'    => is_array( $removed ) && is_string( $removed['name'] ?? null ) ? [ 'name' => $removed['name'], 'undoable' => true === ( $removed['undoable'] ?? false ) ] : null,
            'restoredLineId' => is_int( $flashed['restoredLineId'] ?? null ) ? $flashed['restoredLineId'] : null,
        ];
    }

    /**
     * Merges `$values` into the flashed feedback.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $values  Values.
     *
     * @return void
     */
    private static function flash( array $values ): void
    {
        $session = self::session();

        if ( null === $session ) {
            return;
        }

        $current = $session->get( self::FLASH );

        $session->flash( self::FLASH, [ ...( is_array( $current ) ? $current : [] ), ...$values ] );
    }

    /**
     * The session, when there is one.
     *
     * @since 1.0.0
     *
     * @return \Illuminate\Contracts\Session\Session|null
     */
    private static function session(): ?\Illuminate\Contracts\Session\Session
    {
        return app()->bound( 'session' ) ? app( 'session' )->driver() : null;
    }
}
