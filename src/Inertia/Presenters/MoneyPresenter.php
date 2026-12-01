<?php

/**
 * Money presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Support\MoneyFormatter;

/**
 * The data ecommerce-storefront-livewire's `<x-artisanpack-ec-money>`
 * draws, as a `StorefrontMoney` prop.
 *
 * Formats an integer minor-unit amount through the engine's
 * `MoneyFormatter` in the app locale (or `$locale`), so the admin and
 * storefront agree. A negative amount (a discount) is split into its sign
 * and `magnitude`, so the page can print a true minus sign "−" with a
 * visually hidden "Minus". With an equivalent in another currency (usually
 * the store currency), `equivalent` holds it, formatted ("≈ $28.00"). A
 * missing amount has every field null except `currency`: the page shows a
 * dash read as "No amount".
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class MoneyPresenter
{
    /**
     * The minus sign a negative amount reads with.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const MINUS = "\u{2212}";

    /**
     * One amount.
     *
     * @since 1.0.0
     *
     * @param  int|null     $amount              The amount in minor units; null for "no amount".
     * @param  string|null  $currency            The ISO 4217 code; defaults to the store's base currency.
     * @param  string|null  $locale              The display locale; defaults to the app locale.
     * @param  int|null     $equivalent          The same amount in `$equivalentCurrency`, in its minor units.
     * @param  string|null  $equivalentCurrency  The equivalent's currency; defaults to the store's base currency.
     *
     * @return array{amount: int|null, currency: string, formatted: string|null, magnitude: string|null, negative: bool, equivalent: string|null}
     */
    public static function present( ?int $amount, ?string $currency = null, ?string $locale = null, ?int $equivalent = null, ?string $equivalentCurrency = null ): array
    {
        $currency           = strtoupper( $currency ?? (string) config( 'artisanpack.ecommerce.base_currency', 'USD' ) );
        $equivalentCurrency = strtoupper( $equivalentCurrency ?? (string) config( 'artisanpack.ecommerce.base_currency', 'USD' ) );

        if ( null === $amount ) {
            return [
                'amount'     => null,
                'currency'   => $currency,
                'formatted'  => null,
                'magnitude'  => null,
                'negative'   => false,
                'equivalent' => null,
            ];
        }

        $magnitude = MoneyFormatter::format( abs( $amount ), $currency, $locale );
        $negative  = $amount < 0;

        return [
            'amount'     => $amount,
            'currency'   => $currency,
            'formatted'  => $negative ? self::MINUS . $magnitude : $magnitude,
            'magnitude'  => $magnitude,
            'negative'   => $negative,
            'equivalent' => self::equivalent( $equivalent, $equivalentCurrency, $currency, $locale ),
        ];
    }

    /**
     * The formatted equivalent, when there is one in another currency.
     *
     * @since 1.0.0
     *
     * @param  int|null     $equivalent          The equivalent amount.
     * @param  string       $equivalentCurrency  Its currency.
     * @param  string       $currency            The amount's currency.
     * @param  string|null  $locale              The display locale.
     *
     * @return string|null
     */
    private static function equivalent( ?int $equivalent, string $equivalentCurrency, string $currency, ?string $locale ): ?string
    {
        if ( null === $equivalent || $equivalentCurrency === $currency ) {
            return null;
        }

        $formatted = MoneyFormatter::format( abs( $equivalent ), $equivalentCurrency, $locale );

        return $equivalent < 0 ? self::MINUS . $formatted : $formatted;
    }
}
