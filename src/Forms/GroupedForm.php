<?php

/**
 * The grouped product purchase form.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Forms;

use ArtisanPackUI\Ecommerce\Inventory\StockStatus;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductChild;
use ArtisanPackUI\Ecommerce\Pricing\PriceDisplayResolver;
use ArtisanPackUI\Ecommerce\Services\StorefrontCartService;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\PricePresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\StockStatusPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * A table of the group's products, each with its price, stock and a
 * quantity, then "Add to cart" for every quantity filled in.
 *
 * Ported from ecommerce-storefront-livewire's `GroupedForm`. Each chosen
 * product is its own cart line; a line the engine refuses keeps its reason
 * under `quantities.{row id}` and the others are still added. The client
 * keeps the running count and total from each row's `unitPrice`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class GroupedForm extends PurchaseForm
{
    /**
     * The visible children, loaded once.
     *
     * @since 1.0.0
     *
     * @var Collection<int, ProductChild>|null
     */
    protected ?Collection $childCache = null;

    /**
     * The form's own props: one row per visible product.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  Page state.
     *
     * @return array{showQuantity: false, canAdd: bool, blockedReason: null, rows: array<int, array<string, mixed>>}
     */
    public function props( array $state = [] ): array
    {
        $cart     = app( StorefrontCart::class );
        $currency = $cart->currency();
        $customer = $cart->customer();
        $prices   = app( PriceDisplayResolver::class );

        $rows = $this->children()->map( static function ( ProductChild $child ) use ( $currency, $customer, $prices ): array {
            $subject = $child->variant ?? $child->product;
            $stock   = StockStatus::for( $subject );
            $price   = $prices->for( $subject, $currency, null, $customer );

            return [
                'id'        => (int) $child->id,
                'name'      => null !== $child->variant?->name ? $child->product->name . ' — ' . $child->variant->name : (string) $child->product->name,
                'price'     => PricePresenter::present( $price ),
                'unitPrice' => null === $price || $price->isRange() ? null : self::money( $price->price ),
                'stock'     => StockStatusPresenter::present( $stock ),
                'buyable'   => $stock->purchasable() && null !== $price,
            ];
        } )->values()->all();

        return [
            'showQuantity'  => false,
            'canAdd'        => [] !== array_filter( $rows, static fn ( array $row ): bool => $row['buyable'] ),
            'blockedReason' => null,
            'unitPrice'     => null,
            'rows'          => $rows,
        ];
    }

    /**
     * A quantity per row instead of one quantity.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $input  The submitted fields.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules( array $input = [] ): array
    {
        return [
            'quantities'   => [ 'nullable', 'array' ],
            'quantities.*' => [ 'nullable', 'integer', 'min:0', 'max:' . StorefrontCartService::MAX_LINE_QUANTITY ],
        ];
    }

    /**
     * The quantity messages.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $input  The submitted fields.
     *
     * @return array<string, string>
     */
    public function messages( array $input = [] ): array
    {
        return [
            'quantities.*.integer' => __( 'Enter a whole number.' ),
            'quantities.*.min'     => __( 'Enter 0 or more.' ),
            'quantities.*.max'     => __( 'You can add at most :max at once.', [ 'max' => StorefrontCartService::MAX_LINE_QUANTITY ] ),
        ];
    }

    /**
     * One line per row with a quantity, ignoring ids not in the group.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $input  The validated fields.
     *
     * @throws ValidationException When no quantity was chosen.
     *
     * @return array<int, array{product_id: int, variant_id: int|null, quantity: int, options: array<string, mixed>, field: string}>
     */
    public function lines( array $input ): array
    {
        $children = $this->children()->keyBy( 'id' );
        $lines    = [];

        foreach ( (array) ( $input['quantities'] ?? [] ) as $childId => $quantity ) {
            $child = $children->get( (int) $childId );

            if ( null === $child || (int) $quantity < 1 ) {
                continue;
            }

            $lines[] = [
                'product_id' => (int) $child->child_product_id,
                'variant_id' => null === $child->child_variant_id ? null : (int) $child->child_variant_id,
                'quantity'   => (int) $quantity,
                'options'    => [],
                'field'      => 'quantities.' . $child->id,
            ];
        }

        if ( [] === $lines ) {
            $this->fail( 'quantities', __( 'Choose a quantity for at least one product.' ) );
        }

        return $lines;
    }

    /**
     * A grouped product is never out of stock as a whole.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  Page state.
     *
     * @return bool
     */
    public function outOfStock( array $state = [] ): bool
    {
        return false;
    }

    /**
     * The details in the "Added" toast: none, several products were added.
     *
     * @since 1.0.0
     *
     * @param  array<int, \ArtisanPackUI\Ecommerce\Models\CartItem>  $items  The added items.
     *
     * @return string|null
     */
    public function addedDetails( array $items ): ?string
    {
        return 1 === count( $items ) ? parent::addedDetails( $items ) : null;
    }

    /**
     * The visible children with their product and variant.
     *
     * @since 1.0.0
     *
     * @return Collection<int, ProductChild>
     */
    protected function children(): Collection
    {
        return $this->childCache ??= $this->product->children()
            ->with( [ 'product' => static fn ( $query ) => $query->storefrontVisible(), 'variant' ] )
            ->get()
            ->filter( static fn ( ProductChild $child ): bool => $child->product instanceof Product && ! $child->product->typeIsMissing() )
            ->each( static fn ( ProductChild $child ) => $child->variant?->setRelation( 'product', $child->product ) )
            ->values();
    }
}
