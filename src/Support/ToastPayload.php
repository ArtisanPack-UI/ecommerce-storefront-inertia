<?php

/**
 * Toast payloads.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Support;

/**
 * Builds a storefront toast: a title, an optional description and a
 * design-system color, plus the design's extras (#97). The same toast
 * ecommerce-storefront-livewire's `ToastPayload::make()` sends to its
 * toaster; the React and Vue toasters receive it in the
 * `ecommerceStorefront.toasts` shared prop (typed as `StorefrontToast` in
 * `@artisanpack-ui/ecommerce-storefront-core`).
 *
 * The toasters print the title and description as text, never as markup.
 *
 * A Livewire toast's action can also `call` a method on the component that
 * sent it (Undo). An Inertia page has no such component, so only `url`
 * actions are kept; an Undo is a `method: 'post'` action, which the
 * toaster sends as an Inertia POST visit to the route that undoes the
 * change (a GET must never change anything).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class ToastPayload
{
    /**
     * The toast colors.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const COLORS = [ 'success', 'warning', 'error', 'info' ];

    /**
     * The toast variants: `inverse` is the dark toast the design uses for a
     * removal with Undo.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const VARIANTS = [ 'default', 'inverse' ];

    /**
     * The toast. `$type` is the toaster color: success, warning, error or
     * info (anything else becomes info).
     *
     * `$options` takes the design's extras (#97):
     *
     * - `variant`: `inverse` for the dark toast; anything else is dropped.
     * - `id`: a toast id (letters, digits, `-`, `_`, `:` and `.`). A toast
     *   sent with the id of one still showing replaces it, so only the
     *   latest of a kind stays.
     * - `icon`: an icon name (letters, digits and hyphens) in place of the
     *   color's status icon.
     * - `action`: one button, `[ 'label' => …, 'url' => … ]`, that opens a
     *   page (an http(s) or root-relative URL), or with `'method' => 'post'`
     *   posts to it (a root-relative URL only). A toast with an action
     *   stays until it is dismissed.
     *
     * @since 1.0.0
     *
     * @param  string                                                                   $type         The toast color.
     * @param  string                                                                   $title        The title.
     * @param  string|null                                                              $description  The description.
     * @param  array{id?: string, variant?: string, icon?: string, action?: array<string, string>|null}  $options      The variant, icon and action.
     *
     * @return array{title: string, description: string|null, color: string, variant?: string, id?: string, icon?: string, action?: array{label: string, url: string, method?: 'post'}}
     */
    public static function make( string $type, string $title, ?string $description = null, array $options = [] ): array
    {
        $toast = [
            'title'       => $title,
            'description' => $description,
            'color'       => in_array( $type, self::COLORS, true ) ? $type : 'info',
        ];

        $variant = $options['variant'] ?? null;

        if ( is_string( $variant ) && 'default' !== $variant && in_array( $variant, self::VARIANTS, true ) ) {
            $toast['variant'] = $variant;
        }

        $id = $options['id'] ?? null;

        if ( is_string( $id ) && 1 === preg_match( '/^[a-z0-9][a-z0-9:._-]*$/i', $id ) ) {
            $toast['id'] = $id;
        }

        $icon = $options['icon'] ?? null;

        if ( is_string( $icon ) && 1 === preg_match( '/^[a-z0-9][a-z0-9-]*$/i', $icon ) ) {
            $toast['icon'] = $icon;
        }

        $action = self::action( $options['action'] ?? null );

        if ( null !== $action ) {
            $toast['action'] = $action;
        }

        return $toast;
    }

    /**
     * Whether a value is a toast {@see self::make()} could have built.
     *
     * @since 1.0.0
     *
     * @param  mixed  $toast  The value.
     *
     * @return bool
     */
    public static function isValid( mixed $toast ): bool
    {
        return is_array( $toast )
            && is_string( $toast['title'] ?? null )
            && in_array( $toast['color'] ?? null, self::COLORS, true );
    }

    /**
     * A valid action, or null: a non-empty label and a URL that is http(s)
     * or root-relative. A `post` action must stay on this site, so its URL
     * must be root-relative.
     *
     * @since 1.0.0
     *
     * @param  mixed  $action  The action from the options.
     *
     * @return array{label: string, url: string, method?: 'post'}|null
     */
    private static function action( mixed $action ): ?array
    {
        if ( ! is_array( $action ) || ! is_string( $action['label'] ?? null ) || '' === trim( $action['label'] ) ) {
            return null;
        }

        $url = $action['url'] ?? null;

        if ( 'post' === ( $action['method'] ?? null ) ) {
            return is_string( $url ) && 1 === preg_match( '#^/(?![/\\\\])#', $url )
                ? [ 'label' => $action['label'], 'url' => $url, 'method' => 'post' ]
                : null;
        }

        if ( is_string( $url ) && 1 === preg_match( '#^(https?://|/(?![/\\\\]))#i', $url ) ) {
            return [ 'label' => $action['label'], 'url' => $url ];
        }

        return null;
    }
}
