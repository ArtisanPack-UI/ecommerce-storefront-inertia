<?php

/**
 * The bundled product purchase form.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Forms;

use ArtisanPackUI\Ecommerce\Models\ProductChild;
use ArtisanPackUI\Ecommerce\Pricing\PriceDisplayResolver;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use Money\Money;

/**
 * What a bundle includes, its price and the saving against buying its
 * members on their own, then a quantity and "Add set to cart".
 *
 * Ported from ecommerce-storefront-livewire's `BundledForm`. The bundle is
 * one cart line at the bundle's own price. The client multiplies `total`
 * and `saving` (each for one bundle) by the chosen quantity.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class BundledForm extends PurchaseForm
{
    /**
     * The form's own props.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  Page state.
     *
     * @return array{items: array<int, array{id: int, name: string, quantity: int}>, total: array<string, mixed>|null, saving: array<string, mixed>|null}
     */
    public function props( array $state = [] ): array
    {
        $items = $this->product->children()->with( [ 'product', 'variant' ] )->get()
            ->filter( static fn ( ProductChild $child ): bool => null !== $child->product )
            ->map( static fn ( ProductChild $child ): array => [
                'id'       => (int) $child->id,
                'name'     => null !== $child->variant?->name ? $child->product->name . ' — ' . $child->variant->name : (string) $child->product->name,
                'quantity' => max( 1, (int) $child->quantity ),
                'subject'  => $child->variant ?? $child->product,
            ] )
            ->values()
            ->all();

        $unit   = null === $this->blockedReason( $state ) ? $this->unitPrice( $state ) : null;
        $saving = null === $unit ? null : $this->saving( $unit, $items );

        return [
            'items'  => array_map( static fn ( array $item ): array => array_diff_key( $item, [ 'subject' => true ] ), $items ),
            'total'  => self::money( $unit ),
            'saving' => self::money( $saving ),
        ];
    }

    /**
     * What one bundle saves against its members bought on their own, or
     * null when it saves nothing or a member can't be priced.
     *
     * @since 1.0.0
     *
     * @param  Money                              $unit   The bundle's price.
     * @param  array<int, array<string, mixed>>  $items  The members.
     *
     * @return Money|null
     */
    protected function saving( Money $unit, array $items ): ?Money
    {
        if ( [] === $items ) {
            return null;
        }

        $cart    = app( StorefrontCart::class );
        $prices  = app( PriceDisplayResolver::class );
        $members = null;

        foreach ( $items as $item ) {
            $price = $prices->for( $item['subject'], $cart->currency(), null, $cart->customer() );

            if ( null === $price || $price->isRange() || ! $price->price->isSameCurrency( $unit ) ) {
                return null;
            }

            $cost    = $price->price->multiply( (string) $item['quantity'] );
            $members = null === $members ? $cost : $members->add( $cost );
        }

        return null !== $members && $members->greaterThan( $unit ) ? $members->subtract( $unit ) : null;
    }
}
