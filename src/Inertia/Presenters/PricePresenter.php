<?php

/**
 * Price presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Pricing\DisplayPrice;
use ArtisanPackUI\Ecommerce\Support\MoneyFormatter;
use Money\Money;

/**
 * The data ecommerce-storefront-livewire's `<x-artisanpack-ec-price>` draws,
 * as a `StorefrontPrice` prop, from the engine's `DisplayPrice`.
 *
 * `kind` says which of the component's states applies:
 *
 * - `unavailable`: no price ("Price unavailable"); every amount is null.
 * - `range`: a variable product's `min` – `max` (or "From :price" with
 *   the component's `from` option); `onSale` when any variant is.
 * - `sale`: `amount` with the struck-through `was` and, when it rounds to
 *   at least 1%, `percentOff` (":percent% off").
 * - `free`: a zero price ("Free").
 * - `regular`: `amount`.
 *
 * `taxNote` is "incl. VAT" / "excl. VAT" when the price has a tax label
 * (null with `$showTax` off). Amounts are formatted in the app locale (or
 * `$locale`) through the engine's `MoneyFormatter`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class PricePresenter
{
    /**
     * The price.
     *
     * @since 1.0.0
     *
     * @param  DisplayPrice|null  $price    The engine's display price; null when unavailable.
     * @param  bool               $showTax  Whether to add the tax note.
     * @param  string|null        $locale   The display locale; defaults to the app locale.
     *
     * @return array{kind: string, amount: string|null, was: string|null, min: string|null, max: string|null, onSale: bool, percentOff: int|null, taxNote: string|null, currency: string|null}
     */
    public static function present( ?DisplayPrice $price, bool $showTax = true, ?string $locale = null ): array
    {
        if ( null === $price ) {
            return [
                'kind'       => 'unavailable',
                'amount'     => null,
                'was'        => null,
                'min'        => null,
                'max'        => null,
                'onSale'     => false,
                'percentOff' => null,
                'taxNote'    => null,
                'currency'   => null,
            ];
        }

        $format = static fn ( ?Money $money ): ?string => null === $money ? null : MoneyFormatter::formatMoney( $money, $locale );
        $onSale = $price->onSale();
        $kind   = match ( true ) {
            $price->isRange()       => 'range',
            $onSale                 => 'sale',
            $price->price->isZero() => 'free',
            default                 => 'regular',
        };

        return [
            'kind'       => $kind,
            'amount'     => $format( $price->price ),
            'was'        => 'sale' === $kind ? $format( $price->compareAt ) : null,
            'min'        => 'range' === $kind ? $format( $price->minPrice ) : null,
            'max'        => 'range' === $kind ? $format( $price->maxPrice ) : null,
            'onSale'     => $onSale,
            'percentOff' => 'sale' === $kind ? self::percentOff( $price ) : null,
            'taxNote'    => $showTax ? self::taxNote( $price ) : null,
            'currency'   => $price->price->getCurrency()->getCode(),
        ];
    }

    /**
     * The whole-percent discount of a sale price, or null when it rounds to
     * zero or there is no compare-at price above it.
     *
     * @since 1.0.0
     *
     * @param  DisplayPrice  $price  The price.
     *
     * @return int|null
     */
    public static function percentOff( DisplayPrice $price ): ?int
    {
        if ( ! $price->onSale() || null === $price->compareAt ) {
            return null;
        }

        $was = (int) $price->compareAt->getAmount();
        $now = (int) $price->price->getAmount();

        if ( $was <= 0 || $now >= $was ) {
            return null;
        }

        $percent = (int) round( ( $was - $now ) / $was * 100 );

        return $percent > 0 ? $percent : null;
    }

    /**
     * "incl. :label" or "excl. :label", or null without a tax label.
     *
     * @since 1.0.0
     *
     * @param  DisplayPrice  $price  The price.
     *
     * @return string|null
     */
    public static function taxNote( DisplayPrice $price ): ?string
    {
        if ( null === $price->taxLabel || '' === $price->taxLabel ) {
            return null;
        }

        return $price->pricesIncludeTax
            ? __( 'incl. :label', [ 'label' => $price->taxLabel ] )
            : __( 'excl. :label', [ 'label' => $price->taxLabel ] );
    }
}
