<?php

/**
 * The base of every product purchase form.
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
use ArtisanPackUI\Ecommerce\Models\ProductVariant;
use ArtisanPackUI\Ecommerce\Pricing\PriceDisplayResolver;
use ArtisanPackUI\Ecommerce\Services\BackInStockService;
use ArtisanPackUI\Ecommerce\Services\StorefrontCartService;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\MoneyPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use Illuminate\Validation\ValidationException;
use Money\Money;

/**
 * The server half of a product page purchase form.
 *
 * Ported from ecommerce-storefront-livewire's `Product\Forms\PurchaseForm`.
 * A form does two things: {@see self::present()} builds the props its React
 * or Vue component renders (typed as `StorefrontPurchaseFormProps` in -core),
 * and {@see self::lines()} turns a validated submission into cart lines.
 * The submission is validated against {@see self::rules()} by
 * `Http\Requests\AddToCartRequest`; anything only the form can check (a
 * missing choice, a blocked product) throws a {@see ValidationException}.
 *
 * Satellites add a form for their product type by extending this class
 * and registering it with `Registries\ProductFormRegistry`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */
abstract class PurchaseForm
{
    /**
     * The product with its display relations, once loaded.
     *
     * @since 1.0.0
     *
     * @var Product|null
     */
    protected ?Product $displayProduct = null;

    /**
     * Creates the form for a product.
     *
     * @since 1.0.0
     *
     * @param  Product  $product  The product.
     * @param  string   $key      The registry key (the client component key).
     */
    public function __construct( protected Product $product, protected string $key = '' )
    {
    }

    /**
     * The form's own props, merged over {@see self::present()}'s shared ones.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  Page state from the query string (`variant`).
     *
     * @return array<string, mixed>
     */
    abstract public function props( array $state = [] ): array;

    /**
     * Whether a sold-out product offers the back-in-stock signup (engine
     * 1.4+, and the `product.backInStockEnabled` filter).
     *
     * @since 1.0.0
     *
     * @param  Product  $product  The product.
     *
     * @return bool
     */
    public static function backInStockEnabled( Product $product ): bool
    {
        return class_exists( BackInStockService::class )
            /**
             * Filters whether a sold-out product offers the "Notify me" signup.
             *
             * @since 1.0.0
             *
             * @hook ap.ecommerceStorefrontInertia.product.backInStockEnabled
             *
             * @param  bool     $enabled  Whether the signup is offered.
             * @param  Product  $product  The product.
             *
             * @return bool
             */
            && true === applyFilters( 'ap.ecommerceStorefrontInertia.product.backInStockEnabled', true, $product );
    }

    /**
     * The product.
     *
     * @since 1.0.0
     *
     * @return Product
     */
    public function product(): Product
    {
        return $this->product;
    }

    /**
     * The registry key the form was resolved under.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function key(): string
    {
        return $this->key;
    }

    /**
     * Every prop the form's component receives.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  Page state from the query string.
     *
     * @return array<string, mixed>
     */
    public function present( array $state = [] ): array
    {
        $blockedReason = $this->blockedReason( $state );
        $unit          = null === $blockedReason ? $this->unitPrice( $state ) : null;
        $email         = $this->signedInEmail();
        $offersSignup  = $this->offersBackInStock( $state );

        return [
            'productId'     => (int) $this->product->id,
            'addUrl'        => StorefrontRoutes::url( 'product.add', [ 'product' => $this->product->slug ], false ),
            'optionsUrl'    => StorefrontRoutes::url( 'product.options', [ 'product' => $this->product->slug ], false ),
            'showQuantity'  => true,
            'quantity'      => 1,
            'maxQuantity'   => StorefrontCartService::MAX_LINE_QUANTITY,
            'canAdd'        => null === $blockedReason,
            'blockedReason' => $blockedReason,
            'unitPrice'     => self::money( $unit ),
            'actions'       => $this->addToCartActions(),
            'backInStock'   => $offersSignup ? [
                'title'       => null === $this->notifyVariant( $state ) ? __( 'This product is sold out' ) : __( 'This option is sold out' ),
                'email'       => $email ?? '',
                'emailLocked' => null !== $email,
                'url'         => StorefrontRoutes::url( 'product.notify', [ 'product' => $this->product->slug ], false ),
                'variantId'   => $this->notifyVariant( $state )?->id,
            ] : null,
            ...$this->props( $state ),
        ];
    }

    /**
     * The submitted fields as the form validates them (the options form
     * fills in its defaults).
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $input  The submitted fields.
     *
     * @return array<string, mixed>
     */
    public function prepare( array $input ): array
    {
        return $input;
    }

    /**
     * The submission's validation rules.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $input  The submitted fields.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules( array $input = [] ): array
    {
        return [ 'quantity' => [ 'required', 'integer', 'min:1', 'max:' . StorefrontCartService::MAX_LINE_QUANTITY ] ];
    }

    /**
     * The submission's validation messages.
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
            'quantity.required' => __( 'Enter a quantity.' ),
            'quantity.integer'  => __( 'Enter a whole number.' ),
            'quantity.min'      => __( 'Add at least 1.' ),
            'quantity.max'      => __( 'You can add at most :max at once.', [ 'max' => StorefrontCartService::MAX_LINE_QUANTITY ] ),
        ];
    }

    /**
     * The submission's attribute names.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $input  The submitted fields.
     *
     * @return array<string, string>
     */
    public function attributes( array $input = [] ): array
    {
        return [];
    }

    /**
     * The cart lines a validated submission adds.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $input  The validated fields.
     *
     * @throws ValidationException When the product can't be added as chosen.
     *
     * @return array<int, array{product_id: int, variant_id: int|null, quantity: int, options: array<string, mixed>, field: string}>
     */
    public function lines( array $input ): array
    {
        $this->readyToAdd( $input );

        return [ [
            'product_id' => (int) $this->product->id,
            'variant_id' => $this->lineVariantId( $input ),
            'quantity'   => (int) ( $input['quantity'] ?? 1 ),
            'options'    => $this->lineOptions( $input ),
            'field'      => 'quantity',
        ] ];
    }

    /**
     * Why the product can't be added right now, or null when it can.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  Page state or submitted fields.
     *
     * @return string|null
     */
    public function blockedReason( array $state = [] ): ?string
    {
        $product = $this->displayProduct();

        if ( ! StockStatus::for( $product )->purchasable() ) {
            return __( 'This product is out of stock.' );
        }

        if ( null === app( PriceDisplayResolver::class )->for( $product, app( StorefrontCart::class )->currency() ) ) {
            return __( 'This product isn\'t available to buy right now.' );
        }

        return null;
    }

    /**
     * Whether the product is out of stock but priced (so it would sell).
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  Page state or submitted fields.
     *
     * @return bool
     */
    public function outOfStock( array $state = [] ): bool
    {
        $product = $this->displayProduct();

        return ! StockStatus::for( $product )->purchasable()
            && null !== app( PriceDisplayResolver::class )->for( $product, app( StorefrontCart::class )->currency() );
    }

    /**
     * Whether the form offers the "Notify me" signup in place of the button.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  Page state or submitted fields.
     *
     * @return bool
     */
    public function offersBackInStock( array $state = [] ): bool
    {
        return self::backInStockEnabled( $this->product )
            && null !== $this->blockedReason( $state )
            && $this->outOfStock( $state );
    }

    /**
     * The sold-out variant a signup is for, or null for the product.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  Page state or submitted fields.
     *
     * @return ProductVariant|null
     */
    public function notifyVariant( array $state = [] ): ?ProductVariant
    {
        return null;
    }

    /**
     * The extra row actions (client component keys) beside the button.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    public function addToCartActions(): array
    {
        /**
         * Filters the extra buttons beside "Add to cart" (a wishlist button,
         * for example): client component keys, rendered from -core's
         * `addToCartActions` registry.
         *
         * @since 1.0.0
         *
         * @hook ap.ecommerceStorefrontInertia.product.addToCartActions
         *
         * @param  array<int|string, string>  $actions  Component keys.
         * @param  Product                    $product  The product.
         *
         * @return array<int|string, string>
         */
        $actions = applyFilters( 'ap.ecommerceStorefrontInertia.product.addToCartActions', [], $this->product );

        if ( ! is_array( $actions ) ) {
            return [];
        }

        return array_values( array_filter(
            $actions,
            static fn ( mixed $action ): bool => is_string( $action ) && 1 === preg_match( '/^[A-Za-z0-9_.:-]+$/', $action ),
        ) );
    }

    /**
     * The details shown after the product name in the "Added" toast.
     *
     * @since 1.0.0
     *
     * @param  array<int, \ArtisanPackUI\Ecommerce\Models\CartItem>  $items  The added items.
     *
     * @return string|null
     */
    public function addedDetails( array $items ): ?string
    {
        if ( 1 !== count( $items ) ) {
            return null;
        }

        $item = $items[0];
        $item->loadMissing( 'variant' );

        return $item->variant?->name;
    }

    /**
     * A money amount as a `StorefrontMoney`, or null.
     *
     * @since 1.0.0
     *
     * @param  Money|null  $money  The amount.
     *
     * @return array<string, mixed>|null
     */
    public static function money( ?Money $money ): ?array
    {
        return null === $money ? null : MoneyPresenter::present( (int) $money->getAmount(), $money->getCurrency()->getCode() );
    }

    /**
     * Checks what only the form can check before adding.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $input  The validated fields.
     *
     * @throws ValidationException When the product can't be added.
     *
     * @return void
     */
    protected function readyToAdd( array $input ): void
    {
    }

    /**
     * The price of one unit, for the button's line price.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  Page state or submitted fields.
     *
     * @return Money|null
     */
    protected function unitPrice( array $state = [] ): ?Money
    {
        $cart  = app( StorefrontCart::class );
        $price = app( PriceDisplayResolver::class )->for( $this->displayProduct(), $cart->currency(), null, $cart->customer() );

        return null === $price || $price->isRange() ? null : $price->price;
    }

    /**
     * The variant a line is for.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $input  The validated fields.
     *
     * @return int|null
     */
    protected function lineVariantId( array $input ): ?int
    {
        return null;
    }

    /**
     * The line's options.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $input  The validated fields.
     *
     * @return array<string, mixed>
     */
    protected function lineOptions( array $input ): array
    {
        return [];
    }

    /**
     * The signed-in shopper's email, or null.
     *
     * @since 1.0.0
     *
     * @return string|null
     */
    protected function signedInEmail(): ?string
    {
        $email = app( StorefrontCart::class )->customer()?->email ?? auth()->user()?->email ?? null;

        return is_string( $email ) && '' !== trim( $email ) ? trim( $email ) : null;
    }

    /**
     * A copy of the product with what pricing and stock read loaded,
     * loaded once per form.
     *
     * @since 1.0.0
     *
     * @return Product
     */
    protected function displayProduct(): Product
    {
        return $this->displayProduct ??= ( clone $this->product )->loadMissing( Product::displayRelations() );
    }

    /**
     * Throws a validation error on one field.
     *
     * @since 1.0.0
     *
     * @param  string  $field    The field.
     * @param  string  $message  The message.
     *
     * @throws ValidationException Always.
     *
     * @return never
     */
    protected function fail( string $field, string $message ): never
    {
        throw ValidationException::withMessages( [ $field => $message ] );
    }
}
