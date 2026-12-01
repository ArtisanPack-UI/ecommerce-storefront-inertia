<?php

/**
 * Product card presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Contracts\CurrencyResolver;
use ArtisanPackUI\Ecommerce\Inventory\StockStatus;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Pricing\DisplayPrice;
use ArtisanPackUI\Ecommerce\Pricing\PriceDisplayResolver;
use ArtisanPackUI\Ecommerce\ProductTypes\SimpleProductType;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ProductImages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\SafeUrl;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;

/**
 * The data ecommerce-storefront-livewire's `<x-artisanpack-ec-product-card>`
 * draws, as a `StorefrontProductCard` prop: a product tile for listings,
 * grids, and related products.
 *
 * The card's fields go through the `ap.ecommerceStorefrontInertia.catalog.productCard`
 * filter first, with the Livewire card's shape and keys (`id`, `name`,
 * `url`, `image`, `category`, `price` as a `DisplayPrice`, `stock` as a
 * `StockStatus`, `rating`, `reviews`, `reviews_url`, `quick_add`, `badges`,
 * `actions`, `heading_level`), so a satellite's Livewire filter ports as it
 * is. A value of the wrong type falls back to the default. `badges` are
 * extra labels on the image; `actions` are client component keys (the
 * React or Vue `productCardActions` registry, such as a wishlist button),
 * where the Livewire card takes view names.
 *
 * Then the card is presented: the price ({@see PricePresenter}), the stock
 * ({@see StockStatusPresenter}), the rating ({@see RatingSummaryPresenter}),
 * the image's intrinsic size, and the call to action: `add` (quick add, for
 * an in-stock simple product with a price), `options` (a product page
 * link, "Choose options"), `sold_out`, or null.
 *
 * Load {@see self::relations()} on listings, and preload their images with
 * `ProductImages::preloadCards()`, to avoid N+1 queries.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class ProductCardPresenter
{
    /**
     * The filter that can change a card's fields.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const FILTER = 'ap.ecommerceStorefrontInertia.catalog.productCard';

    /**
     * The image size a card reserves when the image has no intrinsic size.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const IMAGE_SIZE = 600;

    /**
     * The relations a listing should eager load for its cards.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    public static function relations(): array
    {
        return [ 'images', 'categories', ...Product::displayRelations() ];
    }

    /**
     * Whether the product can be added straight from a card: a simple
     * product whose type package is installed.
     *
     * @since 1.0.0
     *
     * @param  Product  $product  The product.
     *
     * @return bool
     */
    public static function quickAddable( Product $product ): bool
    {
        return SimpleProductType::KEY === $product->type && ! $product->typeIsMissing();
    }

    /**
     * One card.
     *
     * @since 1.0.0
     *
     * @param  Product                 $product       The product.
     * @param  string|null             $currency      The display currency; defaults to the shopper's.
     * @param  DisplayPrice|null       $price         A price already resolved (listings resolve them in bulk).
     * @param  StockStatus|null        $stock         A stock status already resolved.
     * @param  bool                    $quickAdd      Offer quick add / "Choose options" / "Sold out".
     * @param  int                     $headingLevel  The name's heading level, 2–6.
     *
     * @return array<string, mixed> A `StorefrontProductCard`.
     */
    public static function present(
        Product $product,
        ?string $currency = null,
        ?DisplayPrice $price = null,
        ?StockStatus $stock = null,
        bool $quickAdd = true,
        int $headingLevel = 3,
    ): array {
        $card = self::fields( $product, $currency, $price, $stock, $quickAdd, $headingLevel );

        /** @var DisplayPrice|null $displayPrice */
        $displayPrice = $card['price'];
        /** @var StockStatus $status */
        $status = $card['stock'];
        $image  = $card['image'];

        if ( null !== $image ) {
            $size  = ProductImages::dimensions( $image, self::IMAGE_SIZE, self::IMAGE_SIZE );
            $image = [
                'url'    => $image['url'],
                'srcset' => $image['srcset'],
                'alt'    => $image['alt'],
                'width'  => $size['width'],
                'height' => $size['height'],
            ];
        }

        return [
            'id'           => $card['id'],
            'name'         => $card['name'],
            'url'          => $card['url'],
            'image'        => $image,
            'category'     => null === $card['category'] || '' === $card['category'] ? null : $card['category'],
            'price'        => PricePresenter::present( $displayPrice, false ),
            'onSale'       => null !== $displayPrice && $displayPrice->onSale(),
            'stock'        => StockStatusPresenter::present( $status ),
            'soldOut'      => ! $status->purchasable(),
            'rating'       => RatingSummaryPresenter::present( $card['rating'], $card['reviews'], $card['reviews_url'] ),
            'cta'          => self::cta( $card, $product, $quickAdd ),
            'badges'       => $card['badges'],
            'actions'      => $card['actions'],
            'headingLevel' => $card['heading_level'],
        ];
    }

    /**
     * The card's filtered fields, in the Livewire card's shape.
     *
     * @since 1.0.0
     *
     * @param  Product            $product       The product.
     * @param  string|null        $currency      The display currency.
     * @param  DisplayPrice|null  $price         A resolved price.
     * @param  StockStatus|null   $stock         A resolved stock status.
     * @param  bool               $quickAdd      Offer quick add.
     * @param  int                $headingLevel  The heading level.
     *
     * @return array<string, mixed>
     */
    public static function fields( Product $product, ?string $currency = null, ?DisplayPrice $price = null, ?StockStatus $stock = null, bool $quickAdd = true, int $headingLevel = 3 ): array
    {
        $currency ??= app( CurrencyResolver::class )->resolve( request() );
        $price ??= app( PriceDisplayResolver::class )->for( $product, $currency, null, app( StorefrontCart::class )->customer() );
        $stock ??= StockStatus::for( $product );
        $url        = StorefrontRoutes::has( 'product' ) ? StorefrontRoutes::url( 'product', [ 'product' => $product->slug ] ) : null;

        $defaults = [
            'id'            => (int) $product->id,
            'name'          => (string) $product->name,
            'url'           => $url,
            'image'         => ProductImages::card( $product ),
            'category'      => $product->relationLoaded( 'categories' ) ? $product->categories->first()?->name : null,
            'price'         => $price,
            'stock'         => $stock,
            'rating'        => (float) $product->avg_rating,
            'reviews'       => (int) $product->reviews_count,
            'reviews_url'   => null === $url ? null : $url . '#reviews',
            'quick_add'     => $quickAdd && self::quickAddable( $product ) && null !== $price && $stock->purchasable(),
            'badges'        => [],
            'actions'       => [],
            'heading_level' => max( 2, min( 6, $headingLevel ) ),
        ];

        /**
         * Filters a product card's fields before it is presented.
         *
         * @since 1.0.0
         *
         * @hook ap.ecommerceStorefrontInertia.catalog.productCard
         *
         * @param  array<string, mixed>  $card     The fields (see the class docblock).
         * @param  Product               $product  The product.
         *
         * @return array<string, mixed>
         */
        $filtered = applyFilters( self::FILTER, $defaults, $product );

        return is_array( $filtered ) ? self::normalize( $filtered, $defaults ) : $defaults;
    }

    /**
     * The card's call to action: `add`, `options`, `sold_out` or null.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $card      The filtered fields.
     * @param  Product               $product   The product.
     * @param  bool                  $quickAdd  Whether the listing offers actions.
     *
     * @return string|null
     */
    private static function cta( array $card, Product $product, bool $quickAdd ): ?string
    {
        if ( $card['quick_add'] ) {
            return 'add';
        }

        if ( ! $quickAdd || null === $card['price'] ) {
            return null;
        }

        if ( ! $card['stock']->purchasable() ) {
            return 'sold_out';
        }

        return null !== $card['url'] && ! self::quickAddable( $product ) ? 'options' : null;
    }

    /**
     * Keeps the filtered fields of the right type, else the defaults.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $filtered  The filter's result.
     * @param  array<string, mixed>  $defaults  The defaults.
     *
     * @return array<string, mixed>
     */
    private static function normalize( array $filtered, array $defaults ): array
    {
        $checks = [
            'id'            => static fn ( mixed $value ): bool => is_int( $value ),
            'name'          => static fn ( mixed $value ): bool => is_string( $value ),
            'url'           => static fn ( mixed $value ): bool => null === $value || ( is_string( $value ) && null !== SafeUrl::href( $value ) ),
            'image'         => static fn ( mixed $value ): bool => null === $value || ( is_array( $value ) && null !== ProductImages::safeUrl( $value['url'] ?? null ) ),
            'category'      => static fn ( mixed $value ): bool => null === $value || is_string( $value ),
            'price'         => static fn ( mixed $value ): bool => null === $value || $value instanceof DisplayPrice,
            'stock'         => static fn ( mixed $value ): bool => $value instanceof StockStatus,
            'rating'        => static fn ( mixed $value ): bool => is_int( $value ) || is_float( $value ),
            'reviews'       => static fn ( mixed $value ): bool => is_int( $value ),
            'reviews_url'   => static fn ( mixed $value ): bool => null === $value || is_string( $value ),
            'quick_add'     => static fn ( mixed $value ): bool => is_bool( $value ),
            'badges'        => static fn ( mixed $value ): bool => is_array( $value ),
            'actions'       => static fn ( mixed $value ): bool => is_array( $value ),
            'heading_level' => static fn ( mixed $value ): bool => is_int( $value ) && $value >= 2 && $value <= 6,
        ];

        $card = $defaults;

        foreach ( $checks as $key => $check ) {
            if ( array_key_exists( $key, $filtered ) && $check( $filtered[ $key ] ) ) {
                $card[ $key ] = $filtered[ $key ];
            }
        }

        $card['image'] = null === $card['image'] ? null : [
            'url'    => (string) ProductImages::safeUrl( $card['image']['url'] ),
            'srcset' => ProductImages::safeSrcset( $card['image']['srcset'] ?? null ),
            'alt'    => is_string( $card['image']['alt'] ?? null ) ? $card['image']['alt'] : $card['name'],
            'width'  => is_int( $card['image']['width'] ?? null ) ? $card['image']['width'] : null,
            'height' => is_int( $card['image']['height'] ?? null ) ? $card['image']['height'] : null,
        ];
        $card['badges']  = array_values( array_filter( $card['badges'], static fn ( mixed $badge ): bool => is_string( $badge ) && '' !== $badge ) );
        $card['actions'] = array_values( array_filter( $card['actions'], static fn ( mixed $action ): bool => is_string( $action ) && 1 === preg_match( '/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $action ) ) );

        return $card;
    }
}
