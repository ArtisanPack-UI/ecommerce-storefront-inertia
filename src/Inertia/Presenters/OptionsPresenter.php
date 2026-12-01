<?php

/**
 * Choice option presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters;

use ArtisanPackUI\EcommerceStorefrontInertia\Support\ProductImages;

/**
 * Normalizes the options of ecommerce-storefront-livewire's choice
 * components, so the React and Vue versions get the same, safe data:
 *
 * - {@see self::swatches()} for `<x-artisanpack-ec-swatches>` (variation
 *   values and catalog filters), as `StorefrontSwatchOption`s: a `swatch`
 *   that is a hex color becomes `color`, any other a safe image URL.
 * - {@see self::choiceCards()} for `<x-artisanpack-ec-choice-cards>`
 *   (shipping methods, bundle items), as `StorefrontChoiceCardOption`s.
 * - {@see self::selectOptions()} for `<x-artisanpack-ec-field>`'s select
 *   control, as `StorefrontSelectOption`s.
 *
 * Options that aren't arrays are dropped.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class OptionsPresenter
{
    /**
     * Swatch options.
     *
     * @since 1.0.0
     *
     * @param  array<int, mixed>  $options  The options: `value`, `label`, `swatch`, `count`, `meta`, `selected`, `disabled`, `soldOut`, `reason`.
     *
     * @return array<int, array{value: string, label: string, color: string|null, image: string|null, count: int|null, meta: string|null, selected: bool, disabled: bool, soldOut: bool, reason: string|null}>
     */
    public static function swatches( array $options ): array
    {
        $items = [];

        foreach ( array_filter( $options, 'is_array' ) as $option ) {
            $swatch = self::swatch( $option['swatch'] ?? null );

            $items[] = [
                'value'    => (string) ( $option['value'] ?? '' ),
                'label'    => (string) ( $option['label'] ?? $option['value'] ?? '' ),
                'color'    => $swatch['color'],
                'image'    => $swatch['image'],
                'count'    => is_int( $option['count'] ?? null ) ? $option['count'] : null,
                'meta'     => self::text( $option, 'meta' ),
                'selected' => (bool) ( $option['selected'] ?? false ),
                'disabled' => (bool) ( $option['disabled'] ?? false ),
                'soldOut'  => (bool) ( $option['soldOut'] ?? false ),
                'reason'   => self::text( $option, 'reason' ),
            ];
        }

        return $items;
    }

    /**
     * A stored swatch made safe for the client: a hex colour (`#rgb` or
     * `#rrggbb`), or else an image URL that passes
     * {@see ProductImages::safeUrl()}, as Livewire's `Swatches` component
     * allowed. Anything else (CSS, `javascript:` or `data:` URLs) is dropped.
     *
     * @since 1.0.0
     *
     * @param  mixed  $swatch  The stored swatch.
     *
     * @return array{color: string|null, image: string|null}
     */
    public static function swatch( mixed $swatch ): array
    {
        $swatch = is_string( $swatch ) ? trim( $swatch ) : '';
        $color  = 1 === preg_match( '/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $swatch ) ? $swatch : null;

        return [
            'color' => $color,
            'image' => null === $color && '' !== $swatch ? ProductImages::safeUrl( $swatch ) : null,
        ];
    }

    /**
     * The label of the selected swatch ("Colour: Sand"), or null.
     *
     * @since 1.0.0
     *
     * @param  array<int, array{label: string, selected: bool}>  $swatches  Options from {@see self::swatches()}.
     *
     * @return string|null
     */
    public static function chosenLabel( array $swatches ): ?string
    {
        foreach ( $swatches as $swatch ) {
            if ( $swatch['selected'] ) {
                return $swatch['label'];
            }
        }

        return null;
    }

    /**
     * Choice card options.
     *
     * @since 1.0.0
     *
     * @param  array<int, mixed>  $options  The options: `value`, `label`, `hint`, `meta`, `image` (`url`, `srcset`, `alt`), `selected`, `disabled`, `reason`.
     *
     * @return array<int, array{value: string, label: string, hint: string|null, meta: string|null, image: array{url: string, srcset: string|null, alt: string}|null, selected: bool, disabled: bool, reason: string|null}>
     */
    public static function choiceCards( array $options ): array
    {
        $items = [];

        foreach ( array_filter( $options, 'is_array' ) as $option ) {
            $image = null;
            $url   = is_array( $option['image'] ?? null ) ? ProductImages::safeUrl( $option['image']['url'] ?? null ) : null;

            if ( null !== $url ) {
                $image = [
                    'url'    => $url,
                    'srcset' => ProductImages::safeSrcset( $option['image']['srcset'] ?? null ),
                    'alt'    => is_string( $option['image']['alt'] ?? null ) ? $option['image']['alt'] : '',
                ];
            }

            $items[] = [
                'value'    => (string) ( $option['value'] ?? '' ),
                'label'    => (string) ( $option['label'] ?? $option['value'] ?? '' ),
                'hint'     => self::text( $option, 'hint' ),
                'meta'     => self::text( $option, 'meta' ),
                'image'    => $image,
                'selected' => (bool) ( $option['selected'] ?? false ),
                'disabled' => (bool) ( $option['disabled'] ?? false ),
                'reason'   => self::text( $option, 'reason' ),
            ];
        }

        return $items;
    }

    /**
     * Select options: `value` and `label` read from the given keys, and
     * `disabled` when set.
     *
     * @since 1.0.0
     *
     * @param  array<int, mixed>  $options      The options.
     * @param  string             $valueKey     The key holding the value.
     * @param  string             $labelKey     The key holding the label (the value when missing).
     *
     * @return array<int, array{value: string, label: string, disabled?: true}>
     */
    public static function selectOptions( array $options, string $valueKey = 'id', string $labelKey = 'name' ): array
    {
        $items = [];

        foreach ( $options as $option ) {
            if ( ! is_array( $option ) || ! array_key_exists( $valueKey, $option ) ) {
                continue;
            }

            $item = [
                'value' => (string) $option[ $valueKey ],
                'label' => (string) ( $option[ $labelKey ] ?? $option[ $valueKey ] ),
            ];

            if ( ! empty( $option['disabled'] ) ) {
                $item['disabled'] = true;
            }

            $items[] = $item;
        }

        return $items;
    }

    /**
     * A non-blank string field of an option, or null.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $option  The option.
     * @param  string                $key     The field.
     *
     * @return string|null
     */
    private static function text( array $option, string $key ): ?string
    {
        return is_string( $option[ $key ] ?? null ) && '' !== trim( $option[ $key ] ) ? $option[ $key ] : null;
    }
}
