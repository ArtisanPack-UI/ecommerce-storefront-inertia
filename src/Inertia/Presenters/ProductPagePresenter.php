<?php

/**
 * Product page presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Inventory\StockStatus;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductAttribute;
use ArtisanPackUI\Ecommerce\Models\ProductRelation;
use ArtisanPackUI\Ecommerce\Models\ProductVariant;
use ArtisanPackUI\Ecommerce\Pricing\PriceDisplayResolver;
use ArtisanPackUI\Ecommerce\Services\CurrencyConverter;
use ArtisanPackUI\Ecommerce\Support\MoneyFormatter;
use ArtisanPackUI\EcommerceStorefrontInertia\Forms\PurchaseForm;
use ArtisanPackUI\EcommerceStorefrontInertia\Forms\VariableForm;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\BackInStockController;
use ArtisanPackUI\EcommerceStorefrontInertia\Http\Controllers\ReviewController;
use ArtisanPackUI\EcommerceStorefrontInertia\Registries\ProductFormRegistry;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CartAdditions;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CategoryPaths;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ProductImages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\SafeHtml;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Throwable;

/**
 * Builds the props of `EcommerceStorefront/Product/Show` (typed as
 * `ProductShowPageProps` in -core).
 *
 * Ported from ecommerce-storefront-livewire's `Product\Show`: the gallery,
 * the summary (price, stock, SKU, rating), the purchase form, the details
 * (description, specifications, shipping and returns), the highlights and
 * the sections below (reviews, upsells and related products by default).
 * The `variant` query value picks a variant of this product; anything else
 * there is ignored. The client reloads the page with `?variant=` as the
 * shopper chooses, so the price, stock and SKU follow the variant.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
final class ProductPagePresenter
{
    /**
     * The client component of the default sold-out notice.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SOLD_OUT = 'sold-out';

    /**
     * The client component of the reviews section.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const REVIEWS_SECTION = 'reviews';

    /**
     * The client component of a related-products section.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const RELATED_SECTION = 'related-products';

    /**
     * The default sections below the summary, by key.
     *
     * @since 1.0.0
     *
     * @return array<string, array{component: string, position: int, params: array<string, mixed>}>
     */
    public static function defaultSections(): array
    {
        return [
            'reviews' => [ 'component' => self::REVIEWS_SECTION, 'position' => 10, 'params' => [] ],
            'upsells' => [ 'component' => self::RELATED_SECTION, 'position' => 20, 'params' => [ 'type' => ProductRelation::UPSELL ] ],
            'related' => [ 'component' => self::RELATED_SECTION, 'position' => 30, 'params' => [ 'type' => ProductRelation::RELATED ] ],
        ];
    }

    /**
     * The page's props.
     *
     * @since 1.0.0
     *
     * @param  Product  $product  The product.
     * @param  Request  $request  The request (`variant`, reviews filter and page).
     *
     * @return array<string, mixed>
     */
    public static function present( Product $product, Request $request ): array
    {
        $variant  = self::variant( $product, $request->query( 'variant' ) );
        $display  = ( clone $product )->loadMissing( Product::displayRelations() );
        $subject  = $variant ?? $display;
        $cart     = app( StorefrontCart::class );
        $currency = $cart->currency();
        $stock    = StockStatus::for( $subject );
        $category = self::category( $product );
        $form     = app( ProductFormRegistry::class )->for( $product );
        $state    = [ 'variant' => $variant?->id ];
        $sections = self::sections( $product, $request );
        $url      = StorefrontRoutes::url( 'product', [ 'product' => $product->slug ] );

        return [
            'product'          => [
                'id'     => (int) $product->id,
                'name'   => (string) $product->name,
                'slug'   => (string) $product->slug,
                'url'    => $url,
                'sku'    => $variant?->sku ?? $product->sku,
                'rating' => RatingSummaryPresenter::present( (float) $product->avg_rating, (int) $product->reviews_count, '#reviews' ),
            ],
            'variantId'        => $variant?->id,
            'gallery'          => GalleryPresenter::present( ProductImages::withVariants( $product ), (string) $product->name, self::activeImage( $product, $variant ) ),
            'price'            => PricePresenter::present( app( PriceDisplayResolver::class )->for( $subject, $currency, null, $cart->customer() ) ),
            'stock'            => StockStatusPresenter::present( $stock ),
            'shortDescription' => SafeHtml::clean( $product->short_description ),
            'description'      => SafeHtml::clean( $product->description ),
            'specifications'   => self::specifications( $product ),
            'shippingReturns'  => self::shippingReturns( $product ),
            'category'         => $category,
            'breadcrumbs'      => self::breadcrumbs( $product, $category ),
            'highlights'       => self::highlights( $product, $currency ),
            'form'             => null === $form ? null : [ 'component' => $form->key(), 'props' => $form->present( $state ) ],
            'soldOut'          => StockStatus::OUT_OF_STOCK === $stock->status ? self::soldOut( $product, $variant, $form, $state ) : null,
            'sections'         => $sections,
            'relatedProducts'  => Inertia::defer( static fn (): array => self::related( $product, $sections ), 'related' ),
            'feedback'         => [
                ...CartAdditions::pull(),
                'notifySubscribed' => true === session( BackInStockController::SUBSCRIBED ),
                'reviewSubmitted'  => self::reviewSubmitted(),
            ],
        ];
    }

    /**
     * The visible product for a slug, or null (hidden, missing, or its
     * type uninstalled).
     *
     * @since 1.0.0
     *
     * @param  string  $slug  The slug.
     *
     * @return Product|null
     */
    public static function find( string $slug ): ?Product
    {
        $product = Product::query()->storefrontVisible()->where( 'slug', $slug )->first();

        return null === $product || $product->typeIsMissing() ? null : $product;
    }

    /**
     * A variant of this product from the query string, or null.
     *
     * @since 1.0.0
     *
     * @param  Product  $product  The product.
     * @param  mixed    $value    The raw `variant` value.
     *
     * @return ProductVariant|null
     */
    public static function variant( Product $product, mixed $value ): ?ProductVariant
    {
        $variantId = VariableForm::normalizedVariant( $value );

        if ( null === $variantId ) {
            return null;
        }

        $variant = ProductVariant::query()->whereKey( $variantId )->where( 'product_id', $product->id )->first();

        return $variant?->setRelation( 'product', $product );
    }

    /**
     * The sections below the summary (`product.sections`), in position
     * order: `[ { key, component, props } ]`. The reviews section carries
     * its props; related-products sections fill from the deferred
     * `relatedProducts` prop under their key.
     *
     * @since 1.0.0
     *
     * @param  Product  $product  The product.
     * @param  Request  $request  The request.
     *
     * @return array<int, array{key: string, component: string, props: array<string, mixed>}>
     */
    public static function sections( Product $product, Request $request ): array
    {
        $sections = self::filteredSections( $product );

        $list = [];

        foreach ( $sections as $key => $section ) {
            $props = $section['params'];

            if ( self::REVIEWS_SECTION === $section['component'] ) {
                $props = [ ...$props, ...ReviewsPresenter::present( $product, $request ) ];
            }

            $list[] = [ 'key' => $key, 'component' => $section['component'], 'props' => $props ];
        }

        return $list;
    }

    /**
     * The related-products sections' suggestions, by section key.
     *
     * @since 1.0.0
     *
     * @param  Product                                $product   The product.
     * @param  array<int, array<string, mixed>>       $sections  The sections.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function related( Product $product, array $sections ): array
    {
        $related = [];

        foreach ( $sections as $section ) {
            if ( self::RELATED_SECTION !== $section['component'] ) {
                continue;
            }

            $props = $section['props'];

            $related[ $section['key'] ] = RelatedProductsPresenter::present(
                $product,
                is_string( $props['type'] ?? null ) ? $props['type'] : ProductRelation::RELATED,
                is_int( $props['limit'] ?? null ) ? $props['limit'] : null,
                is_string( $props['heading'] ?? null ) ? $props['heading'] : null,
                is_int( $props['columns'] ?? null ) ? $props['columns'] : 4,
            );
        }

        return $related;
    }

    /**
     * The sold-out notice's client component (`product.soldOut`), or null.
     *
     * The default notice is left out only while the purchase form offers
     * its "Notify me" signup, which already says the product is sold out.
     *
     * @since 1.0.0
     *
     * @param  Product               $product  The product.
     * @param  ProductVariant|null   $variant  The chosen variant.
     * @param  PurchaseForm|null     $form     The purchase form.
     * @param  array<string, mixed>  $state    The form's page state (`variant`).
     *
     * @return array{component: string}|null
     */
    public static function soldOut( Product $product, ?ProductVariant $variant, ?PurchaseForm $form, array $state = [] ): ?array
    {
        /**
         * Filters the notice a sold-out product shows: a client component key
         * (from -core's `productSections` registry), or null for none.
         *
         * @since 1.0.0
         *
         * @hook ap.ecommerceStorefrontInertia.product.soldOut
         *
         * @param  string|null          $notice   The component key (`sold-out`).
         * @param  Product              $product  The product.
         * @param  ProductVariant|null  $variant  The chosen variant.
         *
         * @return string|null
         */
        $notice = applyFilters( 'ap.ecommerceStorefrontInertia.product.soldOut', self::SOLD_OUT, $product, $variant );

        // The purchase form's "Notify me" alert already says it's sold out.
        if ( self::SOLD_OUT === $notice && null !== $form && $form->offersBackInStock( $state ) ) {
            return null;
        }

        return is_string( $notice ) && 1 === preg_match( '/^[A-Za-z0-9_.:-]+$/', $notice ) ? [ 'component' => $notice ] : null;
    }

    /**
     * Whether the product page shows the reviews section, the only place
     * shoppers can file a review (a host that drops it with the
     * `product.sections` filter turns review submission off too, as
     * removing Livewire's `Reviews` component did).
     *
     * @since 1.0.0
     *
     * @param  Product  $product  The product.
     *
     * @return bool
     */
    public static function showsReviews( Product $product ): bool
    {
        foreach ( self::filteredSections( $product ) as $section ) {
            if ( self::REVIEWS_SECTION === $section['component'] ) {
                return true;
            }
        }

        return false;
    }

    /**
     * The gallery image to open on: the chosen variant's own image.
     *
     * @since 1.0.0
     *
     * @param  Product              $product  The product.
     * @param  ProductVariant|null  $variant  The variant.
     *
     * @return int
     */
    private static function activeImage( Product $product, ?ProductVariant $variant ): int
    {
        if ( null === $variant?->image_media_id ) {
            return 0;
        }

        foreach ( ProductImages::withVariants( $product ) as $index => $image ) {
            if ( (int) ( $image['media_id'] ?? 0 ) === (int) $variant->image_media_id ) {
                return (int) $index;
            }
        }

        return 0;
    }

    /**
     * The product's attributes as label/value rows.
     *
     * @since 1.0.0
     *
     * @param  Product  $product  The product.
     *
     * @return array<int, array{label: string, value: string}>
     */
    private static function specifications( Product $product ): array
    {
        return $product->productAttributes()
            ->with( [ 'values' => static fn ( $query ) => $query->orderBy( 'position' )->orderBy( 'id' ) ] )
            ->orderBy( 'position' )
            ->orderBy( 'id' )
            ->get()
            ->map( static fn ( ProductAttribute $attribute ): array => [
                'label' => (string) $attribute->label,
                'value' => $attribute->values->map( static fn ( $value ): string => '' !== trim( (string) $value->label ) ? (string) $value->label : (string) $value->value )->implode( ', ' ),
            ] )
            ->filter( static fn ( array $row ): bool => '' !== $row['label'] && '' !== $row['value'] )
            ->values()
            ->all();
    }

    /**
     * The shipping and returns content (`product.shippingReturns`), made safe.
     *
     * @since 1.0.0
     *
     * @param  Product  $product  The product.
     *
     * @return string|null
     */
    private static function shippingReturns( Product $product ): ?string
    {
        /**
         * Filters the product page's "Shipping & returns" content (HTML,
         * cleaned before it is sent).
         *
         * @since 1.0.0
         *
         * @hook ap.ecommerceStorefrontInertia.product.shippingReturns
         *
         * @param  string   $content  The HTML.
         * @param  Product  $product  The product.
         *
         * @return string
         */
        $content = applyFilters( 'ap.ecommerceStorefrontInertia.product.shippingReturns', '', $product );

        return is_string( $content ) ? SafeHtml::clean( $content ) : null;
    }

    /**
     * The product's first category, or null.
     *
     * @since 1.0.0
     *
     * @param  Product  $product  The product.
     *
     * @return array{id: int, name: string, url: string|null}|null
     */
    private static function category( Product $product ): ?array
    {
        try {
            $category = $product->categories()->orderBy( 'id' )->first();
        } catch ( Throwable $exception ) {
            report( $exception );

            return null;
        }

        if ( null === $category ) {
            return null;
        }

        return [ 'id' => (int) $category->id, 'name' => (string) $category->name, 'url' => app( CategoryPaths::class )->url( (int) $category->id ) ];
    }

    /**
     * Shop › the category's ancestry › the product.
     *
     * @since 1.0.0
     *
     * @param  Product                                                 $product   The product.
     * @param  array{id: int, name: string, url: string|null}|null  $category  The category.
     *
     * @return array<int, array{label: string, url: string|null}>
     */
    private static function breadcrumbs( Product $product, ?array $category ): array
    {
        $items = StorefrontRoutes::has( 'catalog' )
            ? [ [ 'label' => __( 'Shop' ), 'url' => StorefrontRoutes::url( 'catalog' ) ] ]
            : [];

        if ( null !== $category ) {
            $paths = app( CategoryPaths::class );

            foreach ( $paths->ancestry( $category['id'] ) as $node ) {
                $items[] = [ 'label' => (string) $node['name'], 'url' => $paths->url( (int) $node['id'] ) ];
            }
        }

        $items[] = [ 'label' => (string) $product->name, 'url' => null ];

        return $items;
    }

    /**
     * The highlights under the purchase form (`product.highlights`).
     *
     * @since 1.0.0
     *
     * @param  Product  $product   The product.
     * @param  string   $currency  The shopper's currency.
     *
     * @return array<int, array{icon: string, title: string, description: string|null}>
     */
    private static function highlights( Product $product, string $currency ): array
    {
        $defaults   = [];
        $configured = config( 'artisanpack.ecommerce-storefront-inertia.cart.free_shipping_threshold' );

        if ( null !== $configured ) {
            try {
                $threshold = app( CurrencyConverter::class )->fromConfigured( $configured, $currency );

                if ( null !== $threshold && (int) $threshold->getAmount() > 0 ) {
                    $defaults[] = [ 'icon' => 'truck', 'title' => __( 'Free shipping over :amount', [ 'amount' => MoneyFormatter::format( (int) $threshold->getAmount(), $currency ) ] ), 'description' => null ];
                }
            } catch ( Throwable $exception ) {
                report( $exception );
            }
        }

        $highlights = [];

        /**
         * Filters the highlights under the purchase form: `[ icon, title,
         * description ]` rows (an icon name of lower-case letters, digits and
         * dashes).
         *
         * @since 1.0.0
         *
         * @hook ap.ecommerceStorefrontInertia.product.highlights
         *
         * @param  array<int, array<string, mixed>>  $highlights  The highlights.
         * @param  Product                           $product     The product.
         *
         * @return array<int, array<string, mixed>>
         */
        foreach ( (array) applyFilters( 'ap.ecommerceStorefrontInertia.product.highlights', $defaults, $product ) as $highlight ) {
            if ( ! is_array( $highlight ) || ! is_string( $highlight['title'] ?? null ) || '' === trim( $highlight['title'] ) ) {
                continue;
            }

            $icon = is_string( $highlight['icon'] ?? null ) && 1 === preg_match( '/^[a-z0-9-]+$/', $highlight['icon'] ) ? $highlight['icon'] : 'info';

            $highlights[] = [
                'icon'        => $icon,
                'title'       => $highlight['title'],
                'description' => is_string( $highlight['description'] ?? null ) && '' !== trim( $highlight['description'] ) ? $highlight['description'] : null,
            ];
        }

        return $highlights;
    }

    /**
     * The review the previous request filed, or null.
     *
     * @since 1.0.0
     *
     * @return array{published: bool}|null
     */
    private static function reviewSubmitted(): ?array
    {
        $submitted = session( ReviewController::SUBMITTED );

        return is_array( $submitted ) ? [ 'published' => true === ( $submitted['published'] ?? false ) ] : null;
    }

    /**
     * Section params the client can receive: scalars, null and arrays of them.
     *
     * @since 1.0.0
     *
     * @param  array<array-key, mixed>  $params  The params.
     *
     * @return array<array-key, mixed>
     */
    private static function plain( array $params ): array
    {
        $plain = [];

        foreach ( $params as $key => $value ) {
            if ( is_array( $value ) ) {
                $plain[ $key ] = self::plain( $value );
            } elseif ( null === $value || is_scalar( $value ) ) {
                $plain[ $key ] = $value;
            }
        }

        return $plain;
    }

    /**
     * The sections from the `product.sections` filter, cleaned and sorted by
     * position.
     *
     * @since 1.0.0
     *
     * @param  Product  $product  The product.
     *
     * @return array<string, array{component: string, position: int, params: array<string, mixed>}>
     */
    private static function filteredSections( Product $product ): array
    {
        /**
         * Filters the sections below the product summary: `key => [ component,
         * position, params ]`, where `component` is a client component key
         * (from -core's `productSections` registry) and `params` its props.
         *
         * @since 1.0.0
         *
         * @hook ap.ecommerceStorefrontInertia.product.sections
         *
         * @param  array<string, array<string, mixed>>  $sections  The sections.
         * @param  Product                              $product   The product.
         *
         * @return array<string, array<string, mixed>>
         */
        $filtered = applyFilters( 'ap.ecommerceStorefrontInertia.product.sections', self::defaultSections(), $product );
        $sections = [];

        foreach ( is_array( $filtered ) ? $filtered : [] as $key => $section ) {
            if ( ! is_string( $key ) || ! is_array( $section ) || ! is_string( $section['component'] ?? null ) || '' === $section['component'] ) {
                continue;
            }

            $sections[ $key ] = [
                'component' => $section['component'],
                'position'  => is_int( $section['position'] ?? null ) ? $section['position'] : 100,
                'params'    => self::plain( is_array( $section['params'] ?? null ) ? $section['params'] : [] ),
            ];
        }

        uasort( $sections, static fn ( array $a, array $b ): int => $a['position'] <=> $b['position'] );

        return $sections;
    }
}
