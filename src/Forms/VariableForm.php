<?php

/**
 * The variable product purchase form.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Forms;

use ArtisanPackUI\Ecommerce\Catalog\VariantResolver;
use ArtisanPackUI\Ecommerce\Models\ProductAttribute;
use ArtisanPackUI\Ecommerce\Models\ProductAttributeValue;
use ArtisanPackUI\Ecommerce\Models\ProductVariant;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use Illuminate\Support\Collection;
use Money\Money;

/**
 * One choice group per variation attribute (swatches, or a select for
 * long lists), then a quantity and "Add to cart" for the matching variant.
 *
 * Ported from ecommerce-storefront-livewire's `VariableForm`. The server
 * sends the groups as they stand for the current selection (from the
 * `variant` query value) and the variant `matrix`, so the client can
 * re-derive which choices are available as the shopper picks, and puts the
 * matched variant in the URL (`?variant=`). The client may instead post
 * `selected` and the `changed` group to the form route (`product.options`)
 * and redraw from the props it returns, which clear any later choice the
 * change rules out and say so in `selectionNotice`. A submission sends `selected`
 * (attribute id => value id) and `variant_id`; a missing choice fails on
 * `selected.{attribute id}`, a blocked variant on `variant`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class VariableForm extends PurchaseForm
{
    /**
     * Languages that capitalize every noun, so an attribute name keeps its
     * capital inside a sentence.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const CAPITALIZED_NOUN_LANGUAGES = [ 'de', 'lb' ];

    /**
     * The variation groups, loaded once.
     *
     * @since 1.0.0
     *
     * @var Collection<int, ProductAttribute>|null
     */
    protected ?Collection $groupCache = null;

    /**
     * The variant matrix, resolved once.
     *
     * @since 1.0.0
     *
     * @var array<int, array<string, mixed>>|null
     */
    protected ?array $matrixCache = null;

    /**
     * A variant id from the query string or a submission, or null when it
     * isn't a positive whole number.
     *
     * @since 1.0.0
     *
     * @param  mixed  $value  The raw value.
     *
     * @return int|null
     */
    public static function normalizedVariant( mixed $value ): ?int
    {
        $variantId = is_int( $value ) || is_string( $value ) ? filter_var( $value, FILTER_VALIDATE_INT ) : false;

        return is_int( $variantId ) && $variantId > 0 ? $variantId : null;
    }

    /**
     * The form's own props.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  Page state (`variant`).
     *
     * @return array<string, mixed>
     */
    public function props( array $state = [] ): array
    {
        $notice = null;

        if ( is_array( $state['selected'] ?? null ) && is_numeric( $state['changed'] ?? null ) ) {
            [ $cleaned, $notice ] = $this->cascade( $this->cleanSelection( $state['selected'] ), (int) $state['changed'] );
            $state['selected']    = $cleaned;
        }

        [ $selected, $variantId ] = $this->resolve( $state );

        return [
            'selectionNotice'   => $notice,
            'groups'            => $this->groups()->map( fn ( ProductAttribute $group ): array => $this->groupData( $group, $selected ) )->all(),
            'selected'          => (object) $selected,
            'variantId'         => $variantId,
            'matrix'            => array_map( static fn ( array $row ): array => [
                'variantId'         => (int) $row['variant_id'],
                'attributeValueIds' => array_map( 'intval', $row['attribute_value_ids'] ),
                'available'         => (bool) $row['available'],
                'priced'            => null !== $row['price'],
            ], $this->matrix() ),
            'soldOutSelectable' => $this->soldOutSelectable(),
            'missingChoice'     => (object) $this->groups()->mapWithKeys( fn ( ProductAttribute $group ): array => [ (int) $group->id => $this->missingChoiceMessage( $group ) ] )->all(),
        ];
    }

    /**
     * Adds the choices to the quantity rules.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $input  The submitted fields.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules( array $input = [] ): array
    {
        return parent::rules( $input ) + [
            'variant_id' => [ 'nullable' ],
            'selected'   => [ 'nullable', 'array' ],
        ];
    }

    /**
     * Why the chosen variant can't be added, or null.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  Page state or submitted fields.
     *
     * @return string|null
     */
    public function blockedReason( array $state = [] ): ?string
    {
        if ( $this->groups()->isEmpty() || [] === $this->matrix() ) {
            return __( 'This product has no options to buy right now.' );
        }

        [ $selected, $variantId ] = $this->resolve( $state );

        if ( null !== $this->missingGroup( $selected ) ) {
            return null;
        }

        if ( null === $variantId ) {
            return __( 'That combination isn\'t available. Choose different options.' );
        }

        $row = $this->rowFor( $variantId );

        if ( null !== $row && ! $row['available'] && null === $row['price'] ) {
            return __( 'This option isn\'t available to buy right now.' );
        }

        return null === $row || ! $row['available'] ? __( 'This option is out of stock.' ) : null;
    }

    /**
     * Whether the chosen variant is sold out but priced.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  Page state or submitted fields.
     *
     * @return bool
     */
    public function outOfStock( array $state = [] ): bool
    {
        [ $selected, $variantId ] = $this->resolve( $state );

        $row = null === $variantId || null !== $this->missingGroup( $selected ) ? null : $this->rowFor( $variantId );

        return null !== $row && ! $row['available'] && null !== $row['price'];
    }

    /**
     * The chosen variant, for a back-in-stock signup.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  Page state or submitted fields.
     *
     * @return ProductVariant|null
     */
    public function notifyVariant( array $state = [] ): ?ProductVariant
    {
        [ , $variantId ] = $this->resolve( $state );

        return null === $variantId ? null : $this->product->variants()->whereKey( $variantId )->first();
    }

    /**
     * Clears the later choices an earlier change rules out, as the Livewire
     * form does when a choice changes: walking the groups in order, a
     * chosen value after the changed group that no longer combines with the
     * kept ones is dropped, and the notice names what was cleared.
     *
     * @since 1.0.0
     *
     * @param  array<int, int>  $selected     The clean selection.
     * @param  int              $attributeId  The group the shopper changed.
     *
     * @return array{0: array<int, int>, 1: string|null}
     */
    public function cascade( array $selected, int $attributeId ): array
    {
        $group  = $this->groups()->firstWhere( 'id', $attributeId );
        $choice = null === $group || ! isset( $selected[ $attributeId ] ) ? null : $group->values->firstWhere( 'id', $selected[ $attributeId ] );

        if ( null === $choice ) {
            return [ $selected, null ];
        }

        $kept    = [];
        $cleared = [];
        $after   = false;

        foreach ( $this->groups() as $other ) {
            $otherId = (int) $other->id;

            if ( ! isset( $selected[ $otherId ] ) ) {
                $after = $after || $otherId === $attributeId;

                continue;
            }

            if ( $after && ! $this->offered( [ ...$kept, $otherId => $selected[ $otherId ] ], ! $this->soldOutSelectable() ) ) {
                $cleared[] = (string) $other->label;
                unset( $selected[ $otherId ] );

                continue;
            }

            $kept[ $otherId ] = $selected[ $otherId ];
            $after            = $after || $otherId === $attributeId;
        }

        $notice = [] === $cleared ? null : __( ':choices cleared: not available with :value.', [
            'choices' => implode( ', ', $cleared ),
            'value'   => $this->valueLabel( $choice ),
        ] );

        return [ $selected, $notice ];
    }

    /**
     * The selection and the variant it matches, from page state or a
     * submission: `selected` when sent, else the variant's own values.
     * Groups with a single value are chosen for the shopper.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  `variant`, `variant_id` and/or `selected`.
     *
     * @return array{0: array<int, int>, 1: int|null}
     */
    public function resolve( array $state ): array
    {
        if ( is_array( $state['selected'] ?? null ) ) {
            $selected = $this->cleanSelection( $state['selected'] );
        } else {
            $selected = $this->selectionFor( self::normalizedVariant( $state['variant_id'] ?? $state['variant'] ?? null ) );
        }

        foreach ( $this->groups() as $group ) {
            if ( ! isset( $selected[ (int) $group->id ] ) && 1 === $group->values->count() ) {
                $selected[ (int) $group->id ] = (int) $group->values->first()->id;
            }
        }

        $variantId = null;

        if ( [] !== $selected && count( $selected ) === $this->groups()->count() ) {
            $wanted = array_values( $selected );
            sort( $wanted );

            foreach ( $this->matrix() as $row ) {
                $ids = array_map( 'intval', $row['attribute_value_ids'] );
                sort( $ids );

                if ( $wanted === $ids ) {
                    $variantId = (int) $row['variant_id'];

                    break;
                }
            }
        }

        return [ $selected, $variantId ];
    }

    /**
     * Requires every choice and an available variant.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $input  The validated fields.
     *
     * @return void
     */
    protected function readyToAdd( array $input ): void
    {
        [ $selected ] = $this->resolve( $input );

        $missing = $this->missingGroup( $selected );

        if ( null !== $missing ) {
            $this->fail( 'selected.' . $missing->id, $this->missingChoiceMessage( $missing ) );
        }

        $reason = $this->blockedReason( $input );

        if ( null !== $reason ) {
            $this->fail( 'variant', $reason );
        }
    }

    /**
     * The matched variant.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $input  The validated fields.
     *
     * @return int|null
     */
    protected function lineVariantId( array $input ): ?int
    {
        return $this->resolve( $input )[1];
    }

    /**
     * No line price on the button: the page's price follows the variant.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  Page state.
     *
     * @return Money|null
     */
    protected function unitPrice( array $state = [] ): ?Money
    {
        return null;
    }

    /**
     * The first group without a choice.
     *
     * @since 1.0.0
     *
     * @param  array<int, int>  $selected  The selection.
     *
     * @return ProductAttribute|null
     */
    protected function missingGroup( array $selected ): ?ProductAttribute
    {
        return $this->groups()->first( static fn ( ProductAttribute $group ): bool => ! isset( $selected[ (int) $group->id ] ) );
    }

    /**
     * "Choose a size to add this to your cart."
     *
     * @since 1.0.0
     *
     * @param  ProductAttribute  $group  The group.
     *
     * @return string
     */
    protected function missingChoiceMessage( ProductAttribute $group ): string
    {
        return __( 'Choose a :name to add this to your cart.', [ 'name' => self::inSentence( (string) $group->label ) ] );
    }

    /**
     * An attribute name as it reads inside a sentence.
     *
     * @since 1.0.0
     *
     * @param  string  $label  The name.
     *
     * @return string
     */
    protected static function inSentence( string $label ): string
    {
        $language = strtolower( preg_split( '/[-_]/', (string) app()->getLocale() )[0] ?? '' );

        return in_array( $language, self::CAPITALIZED_NOUN_LANGUAGES, true ) ? $label : mb_strtolower( $label );
    }

    /**
     * Whether a sold-out choice stays selectable (to reach "Notify me").
     *
     * @since 1.0.0
     *
     * @return bool
     */
    protected function soldOutSelectable(): bool
    {
        return self::backInStockEnabled( $this->product );
    }

    /**
     * The values a variant of this product is made of.
     *
     * @since 1.0.0
     *
     * @param  int|null  $variantId  The variant.
     *
     * @return array<int, int>
     */
    protected function selectionFor( ?int $variantId ): array
    {
        $row = null === $variantId ? null : $this->rowFor( $variantId );

        if ( null === $row ) {
            return [];
        }

        $selected = [];

        foreach ( $this->groups() as $group ) {
            foreach ( $group->values as $value ) {
                if ( in_array( (int) $value->id, array_map( 'intval', $row['attribute_value_ids'] ), true ) ) {
                    $selected[ (int) $group->id ] = (int) $value->id;
                }
            }
        }

        return $selected;
    }

    /**
     * The groups with values.
     *
     * @since 1.0.0
     *
     * @return Collection<int, ProductAttribute>
     */
    protected function groups(): Collection
    {
        return $this->groupCache ??= $this->product->productAttributes()
            ->where( 'is_variation', true )
            ->with( [ 'values' => static fn ( $query ) => $query->orderBy( 'position' )->orderBy( 'id' ) ] )
            ->orderBy( 'position' )
            ->orderBy( 'id' )
            ->get()
            ->filter( static fn ( ProductAttribute $group ): bool => $group->values->isNotEmpty() )
            ->values();
    }

    /**
     * The variant matrix in the cart's currency.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function matrix(): array
    {
        return $this->matrixCache ??= app( VariantResolver::class )->matrix( $this->product, app( StorefrontCart::class )->currency() );
    }

    /**
     * A variant's matrix row.
     *
     * @since 1.0.0
     *
     * @param  int  $variantId  The variant.
     *
     * @return array<string, mixed>|null
     */
    protected function rowFor( int $variantId ): ?array
    {
        foreach ( $this->matrix() as $row ) {
            if ( $variantId === (int) $row['variant_id'] ) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Whether some variant has every chosen value.
     *
     * @since 1.0.0
     *
     * @param  array<int, mixed>  $choices    Attribute id => value id.
     * @param  bool               $available  Only variants that can be bought.
     *
     * @return bool
     */
    protected function offered( array $choices, bool $available ): bool
    {
        $wanted = array_map( 'intval', array_values( array_filter( $choices, static fn ( mixed $value ): bool => null !== $value && '' !== $value ) ) );

        foreach ( $this->matrix() as $row ) {
            if ( ( ! $available || $row['available'] ) && [] === array_diff( $wanted, array_map( 'intval', $row['attribute_value_ids'] ) ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether some priced variant has every chosen value.
     *
     * @since 1.0.0
     *
     * @param  array<int, mixed>  $choices  Attribute id => value id.
     *
     * @return bool
     */
    protected function offeredPriced( array $choices ): bool
    {
        $wanted = array_map( 'intval', array_values( array_filter( $choices, static fn ( mixed $value ): bool => null !== $value && '' !== $value ) ) );

        foreach ( $this->matrix() as $row ) {
            if ( null !== $row['price'] && [] === array_diff( $wanted, array_map( 'intval', $row['attribute_value_ids'] ) ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * The selection with only real choices of this product's groups.
     *
     * @since 1.0.0
     *
     * @param  array<int|string, mixed>  $selected  The raw selection.
     *
     * @return array<int, int>
     */
    protected function cleanSelection( array $selected ): array
    {
        $clean = [];

        foreach ( $this->groups() as $group ) {
            $value = $selected[ (int) $group->id ] ?? $selected[ (string) $group->id ] ?? null;

            if ( is_scalar( $value ) && '' !== $value && null !== $group->values->firstWhere( 'id', (int) $value ) ) {
                $clean[ (int) $group->id ] = (int) $value;
            }
        }

        return $clean;
    }

    /**
     * One group as the client draws it, for the current selection.
     *
     * @since 1.0.0
     *
     * @param  ProductAttribute  $group     The group.
     * @param  array<int, int>   $selected  The selection.
     *
     * @return array<string, mixed>
     */
    protected function groupData( ProductAttribute $group, array $selected ): array
    {
        $before = [];

        foreach ( $this->groups() as $earlier ) {
            if ( (int) $earlier->id === (int) $group->id ) {
                break;
            }

            if ( isset( $selected[ (int) $earlier->id ] ) ) {
                $before[ (int) $earlier->id ] = $selected[ (int) $earlier->id ];
            }
        }

        $options           = [];
        $soldOutSelectable = $this->soldOutSelectable();

        foreach ( $group->values as $value ) {
            $choice    = [ ...$before, (int) $group->id => (int) $value->id ];
            $available = $this->offered( $choice, true );
            $exists    = ! $available && $this->offered( $choice, false );
            $soldOut   = $exists && $this->offeredPriced( $choice );
            $reason    = null;

            if ( ! $available ) {
                $reason = match ( true ) {
                    $soldOut => __( 'Out of stock' ),
                    $exists  => __( 'Not available to buy right now' ),
                    default  => __( 'Not available with your other choices' ),
                };
            }

            $options[] = [
                'value'    => (string) $value->id,
                'label'    => $this->valueLabel( $value ),
                'swatch'   => $value->swatch,
                'selected' => ( $selected[ (int) $group->id ] ?? null ) === (int) $value->id,
                'disabled' => ! $available && ! ( $soldOut && $soldOutSelectable ),
                'soldOut'  => $soldOut,
                'reason'   => $reason,
            ];
        }

        $selectAfter = (int) config( 'artisanpack.ecommerce-storefront-inertia.product.variation_select_after', 8 );

        return [
            'id'          => (int) $group->id,
            'label'       => (string) $group->label,
            'options'     => $options,
            'control'     => $selectAfter > 0 && count( $options ) > $selectAfter ? 'select' : 'swatches',
            'placeholder' => __( 'Select a :name', [ 'name' => self::inSentence( (string) $group->label ) ] ),
        ];
    }

    /**
     * A value's label, falling back to its value.
     *
     * @since 1.0.0
     *
     * @param  ProductAttributeValue  $value  The value.
     *
     * @return string
     */
    protected function valueLabel( ProductAttributeValue $value ): string
    {
        return '' !== trim( (string) $value->label ) ? (string) $value->label : (string) $value->value;
    }
}
