<?php

/**
 * Cart contents block block.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Blocks;

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Pricing\PriceDisplayResolver;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\CartPagePresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\MoneyPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\ProductCardPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ProductImages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;

/**
 * The shopper's cart: items, coupon, shipping estimate, totals, and
 * cross-sells. Props: the cart page's (`CartPagePresenter::present()`
 * without its title), plus `preview: null`. An editor preview shows a
 * sample of the newest products instead (`preview: { lines, subtotal }`,
 * `cart: null`), without creating a cart.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class CartContentsBlock extends StorefrontBlock
{
    /**
     * How many lines a preview shows.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const SAMPLE_LINES = 2;

    /**
     * The block's name after the namespace.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function slug(): string
    {
        return 'cart-contents';
    }

    /**
     * The inserter title.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function title(): string
    {
        return __( 'Cart Contents' );
    }

    /**
     * The inserter description.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function description(): string
    {
        return __( 'The shopper\'s cart: items, coupon, shipping estimate, totals, and cross-sells.' );
    }

    /**
     * The cart's controls make the block an island.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function interactive(): bool
    {
        return true;
    }

    /**
     * The block's attributes.
     *
     * @since 1.0.0
     *
     * @return array<string, array<string, mixed>>
     */
    public function attributes(): array
    {
        return [
            'showCrossSells' => [ 'type' => 'boolean', 'default' => true, 'apControl' => [ 'label' => __( 'Show cross-sells' ) ] ],
            'showCoupon'     => [ 'type' => 'boolean', 'default' => true, 'apControl' => [ 'label' => __( 'Show coupon field' ) ] ],
        ];
    }

    /**
     * The inserter icon.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function icon(): string
    {
        return 'cart';
    }

    /**
     * Extra inserter keywords.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    protected function keywords(): array
    {
        return [ __( 'cart' ), __( 'basket' ), __( 'coupon' ) ];
    }

    /**
     * What an editor preview says when the store has no products.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function emptyMessage(): string
    {
        return __( 'Add a product to the store to preview the cart.' );
    }

    /**
     * The shopper's cart, or a sample in an editor preview.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $attrs  Clamped attributes.
     *
     * @return array<string, mixed>|null
     */
    protected function props( array $attrs ): ?array
    {
        if ( self::previewing() ) {
            $preview = $this->preview();

            return null === $preview ? null : [
                'cart'       => null,
                'showTitle'  => false,
                'showCoupon' => $attrs['showCoupon'],
                'preview'    => $preview + [ 'showCrossSells' => $attrs['showCrossSells'] ],
            ];
        }

        return [
            ...CartPagePresenter::present( app( StorefrontCart::class )->current(), [
                'showCrossSells' => $attrs['showCrossSells'],
                'showCoupon'     => $attrs['showCoupon'],
                'showTitle'      => false,
            ] ),
            'preview' => null,
        ];
    }

    /**
     * The cart's lines as text, or the sample's.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $props  The props.
     *
     * @return array{heading: string|null, items: array<int, array{label: string, url: string|null, detail: string|null}>}
     */
    protected function fallback( array $props ): array
    {
        $lines = is_array( $props['preview']['lines'] ?? null ) ? $props['preview']['lines'] : ( is_array( $props['cart']['lines'] ?? null ) ? $props['cart']['lines'] : [] );
        $items = [];

        foreach ( $lines as $line ) {
            $items[] = [
                'label'  => (string) ( $line['name'] ?? '' ),
                'url'    => is_string( $line['url'] ?? null ) ? $line['url'] : null,
                'detail' => is_string( $line['total']['formatted'] ?? null ) ? $line['total']['formatted'] : ( is_string( $line['unit']['formatted'] ?? null ) ? $line['unit']['formatted'] : null ),
            ];
        }

        return [ 'heading' => null, 'items' => $items ];
    }

    /**
     * A sample cart of the newest products, one of each, or null when the
     * store has none with a price.
     *
     * @since 1.0.0
     *
     * @return array{lines: array<int, array{name: string, image: array<string, mixed>|null, unit: array<string, mixed>, total: array<string, mixed>}>, subtotal: array<string, mixed>}|null
     */
    protected function preview(): ?array
    {
        $currency = app( StorefrontCart::class )->currency();
        $prices   = app( PriceDisplayResolver::class );
        $lines    = [];
        $subtotal = 0;
        $products = Product::query()->storefrontVisible()->with( ProductCardPresenter::relations() )->orderByDesc( 'created_at' )->orderByDesc( 'id' )->limit( 10 )->get()
            ->reject( static fn ( Product $product ): bool => $product->typeIsMissing() );

        foreach ( $products as $product ) {
            $price = $prices->for( $product, $currency );

            if ( null === $price ) {
                continue;
            }

            $amount = (int) $price->price->getAmount();
            $subtotal += $amount;
            $lines[] = [
                'name'  => (string) $product->name,
                'image' => ProductImages::card( $product ),
                'unit'  => MoneyPresenter::present( $amount, $currency ),
                'total' => MoneyPresenter::present( $amount, $currency ),
            ];

            if ( count( $lines ) >= self::SAMPLE_LINES ) {
                break;
            }
        }

        return [] === $lines ? null : [ 'lines' => $lines, 'subtotal' => MoneyPresenter::present( $subtotal, $currency ) ];
    }
}
