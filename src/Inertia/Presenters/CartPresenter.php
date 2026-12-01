<?php

/**
 * Cart presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Inventory\StockLevels;
use ArtisanPackUI\Ecommerce\Inventory\StockStatus;
use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\Models\CartItem;
use ArtisanPackUI\Ecommerce\Models\InventoryReservation;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Services\CurrencyConverter;
use ArtisanPackUI\Ecommerce\Services\StorefrontCartService;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\LineSummaries;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ProductImages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use Throwable;

/**
 * Describes a cart for the storefront's screens (typed as `StorefrontCartLine`,
 * `StorefrontCartTotals` and `StorefrontCartSummary` in -core).
 *
 * Ported from ecommerce-storefront-livewire's `DescribesCart` concern and the
 * cart drawer's free-shipping meter. The cart page, the cart drawer, the
 * checkout's order summary and the Cart Contents block all build on
 * {@see self::summary()}:
 *
 * ```php
 * $summary = CartPresenter::summary( app( StorefrontCart::class )->current() );
 * // [ 'lines' => [...], 'count' => 3, 'totals' => [...], 'coupon' => 'SAVE10', ... ]
 * ```
 *
 * Amounts are sent as `MoneyPresenter` arrays, already formatted.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class CartPresenter
{
    /**
     * Everything the cart screens show about a cart: its lines, unit count,
     * totals, the applied coupon and whether it can go to checkout.
     *
     * `checkoutBlocked` is null when the cart can be checked out, `short`
     * when only quantities above the stock left stand in the way ("Lower
     * the quantities marked to check out."), else `unsellable` ("Remove
     * the items that can't be bought to check out.").
     *
     * @since 1.0.0
     *
     * @param  Cart|null  $cart  The cart, or null for none.
     *
     * @return array{lines: array<int, array<string, mixed>>, count: int, totals: array<string, mixed>|null, coupon: string|null, requiresShipping: bool, checkoutBlocked: 'short'|'unsellable'|null}
     */
    public static function summary( ?Cart $cart ): array
    {
        $lines = null === $cart ? [] : self::lines( $cart );

        $unsellable = array_filter( $lines, static fn ( array $line ): bool => null !== $line['unsellable'] );
        $notShort   = array_filter( $unsellable, static fn ( array $line ): bool => ! $line['short'] );

        return [
            'lines'            => $lines,
            'count'            => (int) array_sum( array_column( $lines, 'quantity' ) ),
            'totals'           => null === $cart || [] === $lines ? null : self::totals( $cart ),
            'coupon'           => null === $cart ? null : self::appliedCoupon( $cart ),
            'requiresShipping' => null !== $cart && [] !== $lines && self::requiresShipping( $cart ),
            'checkoutBlocked'  => match ( true ) {
                [] === $unsellable => null,
                [] === $notShort   => 'short',
                default            => 'unsellable',
            },
        ];
    }

    /**
     * The cart's lines, oldest first. A line that can't be bought any more
     * carries the reason in `unsellable`; `short` marks one asking for more
     * than the stock left, which the shopper can lower.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return array<int, array{id: int, name: string, url: string|null, image: array{url: string, srcset: string|null, alt: string}|null, options: array<int, string>, quantity: int, maxQuantity: int, unit: array<string, mixed>, total: array<string, mixed>, free: bool, unsellable: string|null, short: bool}>
     */
    public static function lines( Cart $cart ): array
    {
        $items   = $cart->items()->with( [ 'product.images', 'product.inventoryItems', 'product.variants.inventoryItems', 'variant.inventoryItems' ] )->orderBy( 'id' )->get();
        $visible = Product::query()->storefrontVisible()->whereKey( $items->pluck( 'product_id' )->filter()->unique()->all() )->pluck( 'id' )->map( static fn ( $id ): int => (int) $id )->all();
        $hasUrl  = StorefrontRoutes::has( 'product' );
        $code    = (string) $cart->currency;

        // Stock this cart holds (reserved at checkout) is still its to buy.
        $holder = self::holdsStock( $cart ) ? $cart : null;

        ProductImages::preload( $items->pluck( 'variant.image_media_id' ) );
        ProductImages::preloadCards( $items->pluck( 'product' )->filter() );

        return $items->map( static function ( CartItem $item ) use ( $holder, $visible, $hasUrl, $code ): array {
            $product      = $item->product;
            $name         = null === $product ? __( 'Unavailable product' ) : (string) $product->name;
            $availability = self::availability( $item, $visible, $holder );
            $currency     = (string) ( $item->unit_price_currency ?? $code );

            return [
                'id'          => (int) $item->id,
                'name'        => $name,
                'url'         => null !== $product && $hasUrl && in_array( (int) $product->id, $visible, true ) ? StorefrontRoutes::url( 'product', [ 'product' => $product->slug ] ) : null,
                'image'       => self::image( $item, $name ),
                'options'     => LineSummaries::forCartItem( $item ),
                'quantity'    => (int) $item->quantity,
                'maxQuantity' => StorefrontCartService::MAX_LINE_QUANTITY,
                'unit'        => MoneyPresenter::present( (int) $item->unit_price_amount, $currency ),
                'total'       => MoneyPresenter::present( (int) $item->line_subtotal_amount, $currency ),
                'free'        => $item->isFreeItem(),
                'unsellable'  => $availability['reason'],
                'short'       => $availability['short'],
            ];
        } )->all();
    }

    /**
     * The cart's totals: subtotal, each promotion's discount, shipping (the
     * chosen estimate, free, or "calculated at checkout"; `none` when
     * nothing ships), tax (estimated until the engine knows a destination)
     * and total.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return array{currency: string, subtotal: array<string, mixed>, discounts: array<int, array{label: string, amount: array<string, mixed>, freeShipping: bool}>, discount: array<string, mixed>, shipping: array{state: 'checkout'|'chosen'|'free'|'none', label: string|null, amount: array<string, mixed>}, tax: array{amount: array<string, mixed>, estimated: bool, inclusive: bool}, total: array<string, mixed>}
     */
    public static function totals( Cart $cart ): array
    {
        $meta     = (array) ( $cart->meta ?? [] );
        $rate     = self::chosenRate( $cart );
        $tax      = is_array( $meta[ StorefrontCartService::TAX_META_KEY ] ?? null ) ? $meta[ StorefrontCartService::TAX_META_KEY ] : [];
        $free     = [] !== (array) ( $meta[ StorefrontCartService::FREE_SHIPPING_META_KEY ] ?? [] );
        $currency = (string) $cart->currency;

        $shipping = match ( true ) {
            ! self::requiresShipping( $cart ) => [ 'state' => 'none', 'label' => null, 'amount' => 0 ],
            $free                             => [ 'state' => 'free', 'label' => null, 'amount' => 0 ],
            null !== $rate                    => [ 'state' => 'chosen', 'label' => (string) ( $rate['label'] ?? '' ), 'amount' => (int) $cart->shipping_amount ],
            default                           => [ 'state' => 'checkout', 'label' => null, 'amount' => 0 ],
        };

        return [
            'currency'  => $currency,
            'subtotal'  => MoneyPresenter::present( (int) $cart->subtotal_amount, $currency ),
            'discounts' => array_map(
                static fn ( array $discount ): array => [
                    'label'        => $discount['label'],
                    'amount'       => MoneyPresenter::present( $discount['amount'], $currency ),
                    'freeShipping' => $discount['free_shipping'],
                ],
                self::discounts( $cart ),
            ),
            'discount'  => MoneyPresenter::present( (int) $cart->discount_amount, $currency ),
            'shipping'  => [
                'state'  => $shipping['state'],
                'label'  => $shipping['label'],
                'amount' => MoneyPresenter::present( $shipping['amount'], $currency ),
            ],
            'tax'       => [
                'amount'    => MoneyPresenter::present( (int) $cart->tax_amount, $currency ),
                'estimated' => (bool) ( $tax['estimated'] ?? true ),
                'inclusive' => (bool) ( $tax['prices_include_tax'] ?? false ),
            ],
            'total'     => MoneyPresenter::present( (int) $cart->total_amount, $currency ),
        ];
    }

    /**
     * The cart drawer's free-shipping meter: unlocked once a promotion made
     * shipping free or the cart reaches `cart.free_shipping_threshold`
     * (after discounts), else how much more unlocks it. Null without a
     * threshold (or one with no amount in the cart's currency) and without
     * a free-shipping promotion.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return array{unlocked: bool, remaining: string|null, percent: int}|null
     */
    public static function freeShipping( Cart $cart ): ?array
    {
        $promoted = [] !== (array) ( ( (array) ( $cart->meta ?? [] ) )[ StorefrontCartService::FREE_SHIPPING_META_KEY ] ?? [] );

        if ( $promoted ) {
            return [ 'unlocked' => true, 'remaining' => null, 'percent' => 100 ];
        }

        $configured = config( 'artisanpack.ecommerce-storefront-inertia.cart.free_shipping_threshold' );

        if ( null === $configured ) {
            return null;
        }

        try {
            $threshold = app( CurrencyConverter::class )->fromConfigured( $configured, (string) $cart->currency );
        } catch ( Throwable $exception ) {
            report( $exception );

            return null;
        }

        $target = null === $threshold ? 0 : (int) $threshold->getAmount();

        if ( $target <= 0 ) {
            return null;
        }

        $subtotal = max( 0, (int) $cart->items()->sum( 'line_total_amount' ) - max( 0, (int) $cart->discount_amount ) );

        if ( $subtotal >= $target ) {
            return [ 'unlocked' => true, 'remaining' => null, 'percent' => 100 ];
        }

        return [
            'unlocked'  => false,
            'remaining' => MoneyPresenter::present( $target - $subtotal, (string) $cart->currency )['formatted'],
            'percent'   => (int) floor( $subtotal / $target * 100 ),
        ];
    }

    /**
     * The shipping rate chosen for the cart (with its `destination`), or
     * null.
     *
     * @since 1.0.0
     *
     * @param  Cart|null  $cart  The cart.
     *
     * @return array<string, mixed>|null
     */
    public static function chosenRate( ?Cart $cart ): ?array
    {
        $rate = null === $cart ? null : ( (array) ( $cart->meta ?? [] ) )[ StorefrontCartService::SHIPPING_RATE_META_KEY ] ?? null;

        return is_array( $rate ) ? $rate : null;
    }

    /**
     * The coupon code applied to the cart, if any.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return string|null
     */
    public static function appliedCoupon( Cart $cart ): ?string
    {
        $code = ( (array) ( $cart->meta ?? [] ) )[ StorefrontCartService::COUPON_META_KEY ] ?? null;

        return is_string( $code ) && '' !== $code ? $code : null;
    }

    /**
     * Whether anything in the cart ships. A failing check counts as
     * shipping, so the estimate and shipping line aren't wrongly hidden.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return bool
     */
    public static function requiresShipping( Cart $cart ): bool
    {
        try {
            return app( StorefrontCartService::class )->requiresShipping( $cart );
        } catch ( Throwable $exception ) {
            report( $exception );

            return true;
        }
    }

    /**
     * Why a line can't be bought (null when it can), and whether it only
     * asks for more than the stock left.
     *
     * @since 1.0.0
     *
     * @param  CartItem       $item     The line, with its product and variant loaded.
     * @param  array<int,int> $visible  Ids of the storefront-visible products.
     * @param  Cart|null      $cart     The cart, when it holds reserved stock.
     *
     * @return array{reason: string|null, short: bool}
     */
    public static function availability( CartItem $item, array $visible, ?Cart $cart = null ): array
    {
        $product = $item->product;

        if ( null === $product || ! in_array( (int) $product->id, $visible, true ) ) {
            return [ 'reason' => __( 'This product is no longer available.' ), 'short' => false ];
        }

        if ( $product->typeIsMissing() ) {
            return [ 'reason' => __( 'This product can no longer be bought.' ), 'short' => false ];
        }

        if ( null !== $item->product_variant_id && null === $item->variant ) {
            return [ 'reason' => __( 'This option is no longer available.' ), 'short' => false ];
        }

        if ( $item->isFreeItem() ) {
            return [ 'reason' => null, 'short' => false ];
        }

        $variant   = $item->variant?->setRelation( 'product', $product );
        $available = app( StockLevels::class )->sellable( $product, $variant, $cart, preferLoaded: true );

        if ( null === $available ) {
            return [ 'reason' => StockStatus::for( $variant ?? $product )->purchasable() ? null : __( 'This item is out of stock.' ), 'short' => false ];
        }

        if ( (int) $item->quantity <= $available ) {
            return [ 'reason' => null, 'short' => false ];
        }

        if ( 0 === $available ) {
            return [ 'reason' => __( 'This item is out of stock.' ), 'short' => false ];
        }

        return [
            'reason' => trans_choice( 'Only :count is left in stock.|Only :count are left in stock.', $available, [ 'count' => $available ] ),
            'short'  => true,
        ];
    }

    /**
     * Whether the cart holds reserved stock (it reached checkout).
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return bool
     */
    private static function holdsStock( Cart $cart ): bool
    {
        return InventoryReservation::query()
            ->where( 'reservable_type', $cart->getMorphClass() )
            ->where( 'reservable_id', $cart->getKey() )
            ->exists();
    }

    /**
     * A line's thumbnail: its variant's image, else its product's card image.
     *
     * @since 1.0.0
     *
     * @param  CartItem  $item  The line.
     * @param  string    $name  The product name, for the alt text.
     *
     * @return array{url: string, srcset: string|null, alt: string}|null
     */
    private static function image( CartItem $item, string $name ): ?array
    {
        if ( null !== $item->variant?->image_media_id ) {
            $image = ProductImages::media( (int) $item->variant->image_media_id, $name );

            if ( null !== $image ) {
                return [ 'url' => (string) $image['url'], 'srcset' => is_string( $image['srcset'] ?? null ) ? $image['srcset'] : null, 'alt' => $name ];
            }
        }

        if ( null === $item->product ) {
            return null;
        }

        $card = ProductImages::card( $item->product );

        return null === $card ? null : [ 'url' => (string) $card['url'], 'srcset' => $card['srcset'] ?? null, 'alt' => (string) $card['alt'] ];
    }

    /**
     * Each promotion's discount on the cart, from the engine's promotion
     * result; one "Discount" line when that can't be read.
     *
     * @since 1.0.0
     *
     * @param  Cart  $cart  The cart.
     *
     * @return array<int, array{label: string, amount: int, free_shipping: bool}>
     */
    private static function discounts( Cart $cart ): array
    {
        $fallback = (int) $cart->discount_amount > 0 ? [ [ 'label' => __( 'Discount' ), 'amount' => (int) $cart->discount_amount, 'free_shipping' => false ] ] : [];

        try {
            $promotions = app( StorefrontCartService::class )->promotionResult( $cart )->toArray()['promotions'] ?? [];
        } catch ( Throwable $exception ) {
            report( $exception );

            return $fallback;
        }

        $discounts = [];

        foreach ( (array) $promotions as $promotion ) {
            $amount = (int) ( $promotion['amount'] ?? 0 );
            $label  = trim( (string) ( $promotion['name'] ?? '' ) );
            $free   = (bool) ( $promotion['free_shipping'] ?? false );

            if ( $amount > 0 || $free ) {
                $discounts[] = [ 'label' => '' === $label ? __( 'Discount' ) : $label, 'amount' => $amount, 'free_shipping' => $free ];
            }
        }

        return [] === $discounts ? $fallback : $discounts;
    }
}
