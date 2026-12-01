<?php

/**
 * Currency switcher presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Services\StoreCurrencies;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CurrencyNames;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;

/**
 * The data ecommerce-storefront-livewire's `Currency\Switcher` draws, as a
 * `StorefrontCurrencySwitcher` prop: the shopper's currency, the store's
 * currencies as the menu's radio items (each named in the shopper's
 * language, with its code as the shortcut, the current one checked), whether
 * to show the switcher at all (only when the store sells in more than one
 * currency) and where to post a choice (`currency` route).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class CurrencySwitcherPresenter
{
    /**
     * The switcher.
     *
     * @since 1.0.0
     *
     * @return array{current: string, show: bool, items: array<int, array{type: string, value: string, label: string, shortcut: string, checked: bool}>, url: string|null}
     */
    public static function present(): array
    {
        $current = app( StorefrontCart::class )->currency();
        $enabled = app( StoreCurrencies::class )->enabled();

        return [
            'current' => $current,
            'show'    => count( $enabled ) > 1,
            'items'   => array_map( static fn ( string $code ): array => [
                'type'     => 'radio',
                'value'    => $code,
                'label'    => CurrencyNames::name( $code ),
                'shortcut' => $code,
                'checked'  => $code === $current,
            ], array_values( $enabled ) ),
            'url'     => StorefrontRoutes::has( 'currency' ) ? StorefrontRoutes::url( 'currency', [], false ) : null,
        ];
    }
}
