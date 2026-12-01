<?php

/**
 * Price range presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters;

use ArtisanPackUI\EcommerceStorefrontInertia\Support\CurrencyNames;
use Money\Currencies\ISOCurrencies;
use Money\Currency;
use Throwable;

/**
 * The data ecommerce-storefront-livewire's `<x-artisanpack-ec-price-range>`
 * (the catalog's price filter) draws, as a `StorefrontPriceRange` prop: the
 * bounds and step in minor units, the chosen `from` / `to` clamped into
 * them, and how to show them (the currency's decimals, its minor-unit
 * divisor and its symbol in the app locale).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class PriceRangePresenter
{
    /**
     * A price range.
     *
     * @since 1.0.0
     *
     * @param  int       $min       The lowest price, in minor units.
     * @param  int       $max       The highest price, in minor units.
     * @param  string    $currency  The ISO 4217 code.
     * @param  int       $step      The slider step, in minor units.
     * @param  int|null  $from      The chosen lower bound.
     * @param  int|null  $to        The chosen upper bound.
     *
     * @return array{min: int, max: int, step: int, from: int|null, to: int|null, currency: string, decimals: int, divisor: int, symbol: string}
     */
    public static function present( int $min, int $max, string $currency, int $step = 100, ?int $from = null, ?int $to = null ): array
    {
        $currency = strtoupper( $currency );
        $max      = max( $min, $max );
        $from     = null === $from ? null : max( $min, min( $max, $from ) );
        $to       = null === $to ? null : max( $from ?? $min, min( $max, $to ) );

        try {
            $decimals = ( new ISOCurrencies() )->subunitFor( new Currency( $currency ) );
        } catch ( Throwable ) {
            $decimals = 2;
        }

        return [
            'min'      => $min,
            'max'      => $max,
            'step'     => max( 1, $step ),
            'from'     => $from,
            'to'       => $to,
            'currency' => $currency,
            'decimals' => $decimals,
            'divisor'  => 10 ** $decimals,
            'symbol'   => CurrencyNames::symbol( $currency ) ?? $currency,
        ];
    }
}
