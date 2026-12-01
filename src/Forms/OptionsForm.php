<?php

/**
 * The storefront-options purchase form.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceStorefrontInertia\Forms;

use ArtisanPackUI\Ecommerce\Contracts\ProvidesStorefrontOptions;
use ArtisanPackUI\Ecommerce\Services\PriceQuoteService;
use ArtisanPackUI\Ecommerce\Services\StorefrontCartService;
use ArtisanPackUI\Ecommerce\Support\MoneyFormatter;
use ArtisanPackUI\Ecommerce\ValueObjects\PriceQuote;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ProductImages;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Money\Money;
use Throwable;

/**
 * The fields a product type declares through `ProvidesStorefrontOptions`,
 * then a quantity and "Add to cart" with the values as line options.
 *
 * Ported from ecommerce-storefront-livewire's `OptionsForm`: the fallback
 * form for a product type with storefront options and no form of its own.
 * Fields show only while their `visible_when` conditions hold, a choice can
 * disable choices in other fields (`meta.disables`), and the engine quotes
 * the price of the chosen options. When the form is `reactive`, the client
 * posts the values to `optionsUrl` and redraws from the props it returns.
 * Fields with `meta.add_separately` add their own lines instead.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
class OptionsForm extends PurchaseForm
{
    /**
     * The most characters a text field takes.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const TEXT_MAX_LENGTH = 1000;

    /**
     * The normalized schema, built once.
     *
     * @since 1.0.0
     *
     * @var array<int, array<string, mixed>>|null
     */
    protected ?array $fieldCache = null;

    /**
     * The form's own props for the given values (the defaults when none).
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  Page state, or `options` posted to the options route.
     *
     * @return array<string, mixed>
     */
    public function props( array $state = [] ): array
    {
        $values = $this->values( $state );
        $fields = $this->visibleFields( $values );
        $values = $this->withoutDisabled( $values, $fields );
        $canAdd = null === $this->blockedReason( $state );
        $quote  = $canAdd ? $this->quote( $values ) : null;

        return [
            'fields'      => array_map( static fn ( array $field ): array => array_diff_key( $field, [ 'rules' => true ] ), $fields ),
            'values'      => (object) $values,
            'separately'  => $this->separately( $fields ),
            'reactive'    => $this->reactive(),
            'showsQuote'  => $canAdd && $this->quotesPrices() && $this->hasPricedChoices(),
            'quotedPrice' => null === $quote ? null : MoneyFormatter::formatMoney( $quote->unitPrice() ),
            'unitPrice'   => self::money( $quote?->unitPrice() ),
        ];
    }

    /**
     * Fills in the defaults of fields the submission left out.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $input  The submitted fields.
     *
     * @return array<string, mixed>
     */
    public function prepare( array $input ): array
    {
        return [ ...$input, 'options' => $this->values( $input ) ];
    }

    /**
     * The visible fields' rules, with the quantity unless every field adds
     * separately.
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
            ...( $this->separately( $this->visibleFields( $this->values( $input ) ) ) ? [] : parent::rules( $input ) ),
            'options' => [ 'nullable', 'array' ],
            ...$this->validation( $input )[0],
        ];
    }

    /**
     * The quantity and field messages.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $input  The submitted fields.
     *
     * @return array<string, string>
     */
    public function messages( array $input = [] ): array
    {
        return [ ...parent::messages( $input ), ...$this->validation( $input )[1] ];
    }

    /**
     * The fields' labels as attribute names.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $input  The submitted fields.
     *
     * @return array<string, string>
     */
    public function attributes( array $input = [] ): array
    {
        return $this->validation( $input )[2];
    }

    /**
     * One line with the values as options, or one line per separately-added
     * field with a quantity.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $input  The validated fields.
     *
     * @return array<int, array{product_id: int, variant_id: int|null, quantity: int, options: array<string, mixed>, field: string}>
     */
    public function lines( array $input ): array
    {
        $values = $this->values( $input );
        $fields = $this->visibleFields( $values );

        if ( ! $this->separately( $fields ) ) {
            return [ [
                'product_id' => (int) $this->product->id,
                'variant_id' => null,
                'quantity'   => (int) ( $input['quantity'] ?? 1 ),
                'options'    => $this->lineOptionsFor( $values, $fields ),
                'field'      => 'quantity',
            ] ];
        }

        $lines = [];

        foreach ( $fields as $field ) {
            if ( ! ( $field['meta']['add_separately'] ?? false ) ) {
                continue;
            }

            $quantity = (int) data_get( $values, $field['name'] );

            if ( $quantity > 0 && is_numeric( $field['meta']['product_id'] ?? null ) ) {
                $lines[] = [
                    'product_id' => (int) $field['meta']['product_id'],
                    'variant_id' => is_numeric( $field['meta']['variant_id'] ?? null ) ? (int) $field['meta']['variant_id'] : null,
                    'quantity'   => $quantity,
                    'options'    => [],
                    'field'      => 'options.' . $field['name'],
                ];
            }
        }

        if ( [] === $lines ) {
            $this->fail( 'options', __( 'Choose a quantity for at least one product.' ) );
        }

        return $lines;
    }

    /**
     * Separately-added fields are never blocked as a whole.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  Page state or submitted fields.
     *
     * @return string|null
     */
    public function blockedReason( array $state = [] ): ?string
    {
        return $this->separately() ? null : parent::blockedReason( $state );
    }

    /**
     * The quoted price of one unit with the chosen options.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  Page state or submitted fields.
     *
     * @return Money|null
     */
    protected function unitPrice( array $state = [] ): ?Money
    {
        return $this->quote( $this->values( $state ) )?->unitPrice();
    }

    /**
     * The values to work from: the posted `options` over the defaults.
     *
     * Only the fields' own names are read from the posted options, so
     * anything else the client sends is dropped rather than echoed back.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  Page state or submitted fields.
     *
     * @return array<string, mixed>
     */
    protected function values( array $state ): array
    {
        $posted = is_array( $state['options'] ?? null ) ? $state['options'] : [];
        $values = [];

        foreach ( $this->fields() as $field ) {
            if ( 'info' === $field['type'] ) {
                continue;
            }

            $default = $field['default'] ?? ( 'checkbox' === $field['type'] ? false : null );

            data_set( $values, $field['name'], Arr::has( $posted, $field['name'] ) ? Arr::get( $posted, $field['name'] ) : $default );
        }

        return $values;
    }

    /**
     * The values with any choice another choice disables cleared.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>              $values  The values.
     * @param  array<int, array<string, mixed>>  $fields  The visible fields.
     *
     * @return array<string, mixed>
     */
    protected function withoutDisabled( array $values, array $fields ): array
    {
        foreach ( $fields as $field ) {
            $value = data_get( $values, $field['name'] );

            if ( ! is_scalar( $value ) || '' === $value || [] === $field['options'] ) {
                continue;
            }

            $option = collect( $field['options'] )->firstWhere( 'value', (string) $value );

            if ( null !== $option && $option['disabled'] ) {
                data_set( $values, $field['name'], null );
            }
        }

        return $values;
    }

    /**
     * Whether the fields add their own lines instead of one line for the
     * product. Adding to the cart looks at the visible fields only, as the
     * Livewire form did, so a hidden separately-added field doesn't stop
     * the product itself from being added.
     *
     * @since 1.0.0
     *
     * @param  array<int, array<string, mixed>>|null  $fields  The fields to check; every field when null.
     *
     * @return bool
     */
    protected function separately( ?array $fields = null ): bool
    {
        return [] !== array_filter( $fields ?? $this->fields(), static fn ( array $field ): bool => (bool) ( $field['meta']['add_separately'] ?? false ) );
    }

    /**
     * The engine's quote for the values, or null.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $values  The values.
     *
     * @return PriceQuote|null
     */
    protected function quote( array $values ): ?PriceQuote
    {
        if ( ! $this->quotesPrices() ) {
            return null;
        }

        try {
            $quote = app( PriceQuoteService::class )->quote( $this->product, $this->lineOptionsFor( $values, $this->visibleFields( $values ) ), 1, app( StorefrontCart::class )->currency() );
        } catch ( Throwable $exception ) {
            report( $exception );

            return null;
        }

        return $quote->isValid() ? $quote : null;
    }

    /**
     * Whether the engine quotes option prices (and nothing adds separately).
     *
     * @since 1.0.0
     *
     * @return bool
     */
    protected function quotesPrices(): bool
    {
        return class_exists( PriceQuoteService::class ) && ! $this->separately();
    }

    /**
     * Whether any choice changes the price.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    protected function hasPricedChoices(): bool
    {
        foreach ( $this->fields() as $field ) {
            foreach ( $field['options'] as $option ) {
                if ( null !== $option['delta'] ) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Whether a change needs the server: a live quote, a condition or a
     * disabling choice.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    protected function reactive(): bool
    {
        if ( $this->quotesPrices() ) {
            return true;
        }

        foreach ( $this->fields() as $field ) {
            if ( [] !== $field['visibleWhen'] || [] !== $field['disables'] ) {
                return true;
            }
        }

        return false;
    }

    /**
     * The visible fields' values, as line options.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>              $values  The values.
     * @param  array<int, array<string, mixed>>  $fields  The visible fields.
     *
     * @return array<string, mixed>
     */
    protected function lineOptionsFor( array $values, array $fields ): array
    {
        $options = [];

        foreach ( $fields as $field ) {
            if ( 'info' === $field['type'] ) {
                continue;
            }

            $value = data_get( $values, $field['name'] );

            if ( null !== $value && '' !== $value ) {
                data_set( $options, $field['name'], $value );
            }
        }

        return $options;
    }

    /**
     * The visible fields' rules, messages and attribute names.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $input  The submitted fields.
     *
     * @return array{0: array<string, array<int, mixed>>, 1: array<string, string>, 2: array<string, string>}
     */
    protected function validation( array $input ): array
    {
        $rules      = [];
        $messages   = [];
        $attributes = [];

        foreach ( $this->visibleFields( $this->values( $input ) ) as $field ) {
            if ( 'info' === $field['type'] ) {
                continue;
            }

            $key     = 'options.' . $field['name'];
            $own     = is_string( $field['rules'] ?? null ) ? explode( '|', $field['rules'] ) : (array) ( $field['rules'] ?? [] );
            $own     = array_values( array_filter( $own, static fn ( mixed $rule ): bool => is_string( $rule ) && '' !== $rule ) );
            $enabled = array_column( array_filter( $field['options'], static fn ( array $option ): bool => ! $option['disabled'] ), 'value' );
            $types   = match ( $field['type'] ) {
                'number'                    => [ 'numeric' ],
                'quantity'                  => [ 'integer', 'min:0', 'max:' . StorefrontCartService::MAX_LINE_QUANTITY ],
                'checkbox'                  => [ 'boolean' ],
                'select', 'radio', 'swatch' => [ Rule::in( $enabled ) ],
                default                     => [ 'string', 'max:' . self::TEXT_MAX_LENGTH ],
            };

            $rules[ $key ]      = [ ( $field['required'] ?? false ) ? ( 'checkbox' === $field['type'] ? 'accepted' : 'required' ) : 'nullable', ...$types, ...$own ];
            $attributes[ $key ] = $field['label'];

            if ( in_array( $field['type'], [ 'select', 'radio', 'swatch' ], true ) ) {
                $messages[ $key . '.in' ] = __( 'Choose an available :attribute.', [ 'attribute' => $field['label'] ] );
            }
        }

        return [ $rules, $messages, $attributes ];
    }

    /**
     * The fields whose conditions hold, with choices other choices rule
     * out disabled and their reason.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $values  The values.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function visibleFields( array $values ): array
    {
        $visible = array_values( array_filter( $this->fields(), static fn ( array $field ): bool => self::conditionsHold( $field, $values ) ) );
        $blocked = [];

        foreach ( $visible as $field ) {
            $value = self::conditionValue( data_get( $values, $field['name'] ) );

            if ( null === $value || ! isset( $field['disables'][ $value ] ) ) {
                continue;
            }

            $chosen = collect( $field['options'] )->firstWhere( 'value', $value )['label'] ?? ( 'checkbox' === $field['type'] ? $field['label'] : $value );

            foreach ( $field['disables'][ $value ] as $target => $disabledValues ) {
                foreach ( $disabledValues as $disabled ) {
                    $blocked[ $target ][ $disabled ] ??= __( 'Not available with :choice', [ 'choice' => $chosen ] );
                }
            }
        }

        foreach ( $visible as $index => $field ) {
            foreach ( $field['options'] as $optionIndex => $option ) {
                $reason = $blocked[ $field['name'] ][ $option['value'] ] ?? null;

                if ( null !== $reason && ! $option['disabled'] ) {
                    $visible[ $index ]['options'][ $optionIndex ]['disabled'] = true;
                    $visible[ $index ]['options'][ $optionIndex ]['reason']   = $reason;
                }
            }
        }

        return $visible;
    }

    /**
     * Whether a field's `visible_when` conditions hold.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $field   The field.
     * @param  array<string, mixed>  $values  The values.
     *
     * @return bool
     */
    protected static function conditionsHold( array $field, array $values ): bool
    {
        foreach ( $field['visibleWhen'] as $condition ) {
            $value = self::conditionValue( data_get( $values, $condition['field'] ) );
            $value = match ( $value ) {
                null    => [],
                '1'     => [ '1', 'true' ],
                '0'     => [ '0', 'false' ],
                default => [ $value ],
            };

            if ( [] === array_intersect( $value, $condition['in'] ) ) {
                return false;
            }
        }

        return true;
    }

    /**
     * A value as conditions compare it.
     *
     * @since 1.0.0
     *
     * @param  mixed  $value  The value.
     *
     * @return string|null
     */
    protected static function conditionValue( mixed $value ): ?string
    {
        return match ( true ) {
            true === $value                               => '1',
            false === $value                              => '0',
            is_scalar( $value ) && '' !== (string) $value => (string) $value,
            default                                       => null,
        };
    }

    /**
     * The product type's option schema, normalized.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function fields(): array
    {
        if ( null !== $this->fieldCache ) {
            return $this->fieldCache;
        }

        $type     = $this->product->typeIsMissing() ? null : $this->product->productType();
        $schema   = $type instanceof ProvidesStorefrontOptions ? $type->storefrontOptions( $this->product ) : [];
        $currency = app( StorefrontCart::class )->currency();
        $fields   = [];

        foreach ( $schema as $field ) {
            if ( ! is_array( $field ) || ! in_array( $field['type'] ?? null, [ 'text', 'textarea', 'number', 'quantity', 'select', 'radio', 'swatch', 'checkbox', 'info' ], true ) ) {
                continue;
            }

            $name = self::fieldName( $field['name'] ?? null );

            if ( null === $name ) {
                continue;
            }

            $options = [];

            foreach ( (array) ( $field['options'] ?? [] ) as $option ) {
                if ( is_array( $option ) && is_scalar( $option['value'] ?? null ) ) {
                    $options[] = self::normalizedOption( $option, $currency );
                }
            }

            $meta = is_array( $field['meta'] ?? null ) ? $field['meta'] : [];

            $fields[] = [
                'type'        => $field['type'],
                'name'        => $name,
                'id'          => 'ec-product-' . $this->product->id . '-option-' . str_replace( '.', '-', $name ),
                'label'       => (string) ( $field['label'] ?? $name ),
                'options'     => $options,
                'rules'       => $field['rules'] ?? [],
                'required'    => (bool) ( $field['required'] ?? false ),
                'default'     => $field['default'] ?? null,
                'help'        => is_string( $field['help'] ?? null ) ? $field['help'] : null,
                'meta'        => $meta,
                'maxLength'   => in_array( $field['type'], [ 'text', 'textarea' ], true ) ? self::maxLength( $field['rules'] ?? [] ) : null,
                'visibleWhen' => self::conditions( $field['visible_when'] ?? null ),
                'disables'    => self::disables( $meta['disables'] ?? null ),
                'cards'       => 'radio' === $field['type'] && 'cards' === ( $meta['display'] ?? null ),
            ];
        }

        return $this->fieldCache = $fields;
    }

    /**
     * A field name in dot notation, or null when it isn't safe.
     *
     * @since 1.0.0
     *
     * @param  mixed  $name  The declared name.
     *
     * @return string|null
     */
    protected static function fieldName( mixed $name ): ?string
    {
        $name = str_replace( [ '[', ']' ], [ '.', '' ], is_scalar( $name ) ? (string) $name : '' );

        return 1 === preg_match( '/^[A-Za-z0-9_-]+(\.[A-Za-z0-9_-]+)*$/', $name ) ? $name : null;
    }

    /**
     * A choice with its price difference (in the shopper's currency only),
     * a safe image and a safe swatch.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $option    The declared choice.
     * @param  string                $currency  The shopper's currency.
     *
     * @return array<string, mixed>
     */
    protected static function normalizedOption( array $option, string $currency ): array
    {
        $delta = null;

        if ( is_array( $option['price_delta'] ?? null ) && is_numeric( $option['price_delta']['amount'] ?? null ) && $currency === ( $option['price_delta']['currency'] ?? null ) && 0 !== (int) $option['price_delta']['amount'] ) {
            $amount = (int) $option['price_delta']['amount'];
            $money  = MoneyFormatter::format( abs( $amount ), $currency );
            $delta  = $amount > 0 ? __( '+:amount', [ 'amount' => $money ] ) : __( '−:amount', [ 'amount' => $money ] );
        }

        $image = null;

        if ( is_array( $option['image'] ?? null ) && is_string( $option['image']['url'] ?? null ) ) {
            $url = ProductImages::safeUrl( $option['image']['url'] );

            if ( null !== $url ) {
                $image = [
                    'url'    => $url,
                    'srcset' => ProductImages::safeSrcset( $option['image']['srcset'] ?? null ),
                    'alt'    => is_string( $option['image']['alt'] ?? null ) ? $option['image']['alt'] : '',
                ];
            }
        }

        $swatch = null;

        if ( is_array( $option['swatch'] ?? null ) ) {
            $hex    = is_string( $option['swatch']['hex'] ?? null ) && 1 === preg_match( '/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $option['swatch']['hex'] ) ? $option['swatch']['hex'] : null;
            $swatch = $hex ?? ( is_string( $option['swatch']['image_url'] ?? null ) ? ProductImages::safeUrl( $option['swatch']['image_url'] ) : null );
        }

        return [
            'value'    => (string) $option['value'],
            'label'    => (string) ( $option['label'] ?? $option['value'] ),
            'hint'     => is_string( $option['hint'] ?? null ) && '' !== trim( $option['hint'] ) ? $option['hint'] : null,
            'delta'    => $delta,
            'image'    => $image,
            'swatch'   => $swatch,
            'disabled' => true === ( $option['disabled'] ?? false ),
            'reason'   => null,
        ];
    }

    /**
     * The `visible_when` conditions, normalized.
     *
     * @since 1.0.0
     *
     * @param  mixed  $conditions  The declared conditions.
     *
     * @return array<int, array{field: string, in: array<int, string>}>
     */
    protected static function conditions( mixed $conditions ): array
    {
        $normalized = [];

        foreach ( is_array( $conditions ) ? $conditions : [] as $condition ) {
            $field = is_array( $condition ) ? self::fieldName( $condition['field'] ?? null ) : null;

            if ( null === $field || ! is_array( $condition['in'] ?? null ) ) {
                continue;
            }

            $values = array_map(
                static fn ( mixed $value ): string => is_bool( $value ) ? ( $value ? '1' : '0' ) : (string) $value,
                array_values( array_filter( $condition['in'], 'is_scalar' ) ),
            );

            $normalized[] = [ 'field' => $field, 'in' => $values ];
        }

        return $normalized;
    }

    /**
     * The `meta.disables` map, normalized: chosen value => field => values.
     *
     * @since 1.0.0
     *
     * @param  mixed  $disables  The declared map.
     *
     * @return array<string, array<string, array<int, string>>>
     */
    protected static function disables( mixed $disables ): array
    {
        $normalized = [];

        foreach ( is_array( $disables ) ? $disables : [] as $value => $targets ) {
            foreach ( is_array( $targets ) ? $targets : [] as $target => $values ) {
                $target = self::fieldName( $target );

                if ( null !== $target && is_array( $values ) ) {
                    $normalized[ (string) $value ][ $target ] = array_map( 'strval', array_values( array_filter( $values, 'is_scalar' ) ) );
                }
            }
        }

        return $normalized;
    }

    /**
     * The tightest `max:` rule of a text field, capped at the form's limit.
     *
     * @since 1.0.0
     *
     * @param  mixed  $rules  The field's rules.
     *
     * @return int|null
     */
    protected static function maxLength( mixed $rules ): ?int
    {
        $rules = is_string( $rules ) ? explode( '|', $rules ) : (array) $rules;
        $max   = null;

        foreach ( $rules as $rule ) {
            if ( is_string( $rule ) && 1 === preg_match( '/^max:(\d+)$/', trim( $rule ), $matches ) ) {
                $max = null === $max ? (int) $matches[1] : min( $max, (int) $matches[1] );
            }
        }

        return null !== $max && $max > 0 ? min( $max, self::TEXT_MAX_LENGTH ) : null;
    }
}
