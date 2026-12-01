<?php

/**
 * Storefront toasts.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Support;

/**
 * Queues toasts for the next storefront page the user sees.
 *
 * The Inertia counterpart of ecommerce-storefront-livewire's `SendsToasts`: a
 * controller action queues a toast and redirects, and the page that loads
 * next receives it in the `ecommerceStorefront.toasts` shared prop, which the
 * React and Vue layouts hand to the toaster. Toasts are flashed to the
 * session, so each one is shown once.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class Toasts
{
    /**
     * The session key the queued toasts are flashed under.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SESSION_KEY = 'ecommerce-storefront-inertia.toasts';

    /**
     * Queues a success toast.
     *
     * @since 1.0.0
     *
     * @param  string                $title        The title.
     * @param  string|null           $description  The description.
     * @param  array<string, mixed>  $options      The variant, id, icon and action ({@see ToastPayload::make()}).
     *
     * @return void
     */
    public static function success( string $title, ?string $description = null, array $options = [] ): void
    {
        self::push( 'success', $title, $description, $options );
    }

    /**
     * Queues a warning toast.
     *
     * @since 1.0.0
     *
     * @param  string                $title        The title.
     * @param  string|null           $description  The description.
     * @param  array<string, mixed>  $options      The variant, id, icon and action.
     *
     * @return void
     */
    public static function warning( string $title, ?string $description = null, array $options = [] ): void
    {
        self::push( 'warning', $title, $description, $options );
    }

    /**
     * Queues an error toast.
     *
     * @since 1.0.0
     *
     * @param  string                $title        The title.
     * @param  string|null           $description  The description.
     * @param  array<string, mixed>  $options      The variant, id, icon and action.
     *
     * @return void
     */
    public static function error( string $title, ?string $description = null, array $options = [] ): void
    {
        self::push( 'error', $title, $description, $options );
    }

    /**
     * Queues a toast for the next page.
     *
     * @since 1.0.0
     *
     * @param  string                $color        `success`, `warning`, `error` or `info`.
     * @param  string                $title        The title.
     * @param  string|null           $description  The description.
     * @param  array<string, mixed>  $options      The variant, id, icon and action.
     *
     * @return void
     */
    public static function push( string $color, string $title, ?string $description = null, array $options = [] ): void
    {
        if ( ! app()->bound( 'session' ) ) {
            return;
        }

        $session  = app( 'session' );
        $toasts   = (array) $session->get( self::SESSION_KEY, [] );
        $toasts[] = ToastPayload::make( $color, $title, $description, $options );

        $session->flash( self::SESSION_KEY, $toasts );
    }

    /**
     * Takes the queued toasts, so they are shown once.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    public static function pull(): array
    {
        if ( ! app()->bound( 'session' ) ) {
            return [];
        }

        return array_values( array_filter(
            (array) app( 'session' )->pull( self::SESSION_KEY, [] ),
            ToastPayload::isValid( ... ),
        ) );
    }
}
