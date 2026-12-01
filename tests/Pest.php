<?php

/**
 * Pest configuration and shared test helpers.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceStorefrontInertia
 *
 * @since      1.0.0
 */

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductPrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\User;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests boot the package, the engine, and Inertia in Testbench.
| Unit tests run without a Laravel application.
|
*/

pest()->extend( Tests\TestCase::class )
    ->use( RefreshDatabase::class )
    ->in( 'Feature' );

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
*/

if ( ! function_exists( 'makeUser' ) ) {
    /**
     * Creates a user.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $attributes  Attribute overrides.
     *
     * @return User
     */
    function makeUser( array $attributes = [] ): User
    {
        static $sequence = 0;
        $sequence++;

        return User::query()->create( $attributes + [
            'name'     => 'User ' . $sequence,
            'email'    => 'user' . $sequence . '-' . uniqid() . '@example.test',
            'password' => 'secret',
        ] );
    }
}

if ( ! function_exists( 'makeProduct' ) ) {
    /**
     * Creates an active product with a current price.
     *
     * @param  int                   $amount      Price in minor units.
     * @param  array<string, mixed>  $attributes  Product attribute overrides.
     * @param  int|null              $compareAt   Compare-at price in minor units.
     * @param  string                $currency    Price currency.
     */
    function makeProduct( int $amount = 1900, array $attributes = [], ?int $compareAt = null, string $currency = 'USD' ): Product
    {
        $product = Product::factory()->create( $attributes );

        ProductPrice::factory()->forPriceable( $product )->create( [
            'currency'          => $currency,
            'price_amount'      => $amount,
            'compare_at_amount' => $compareAt,
        ] );

        return $product;
    }
}

if ( ! function_exists( 'setStock' ) ) {
    /**
     * Tracks stock for a product or variant.
     *
     * @param  Illuminate\Database\Eloquent\Model  $stockable  Product or variant.
     * @param  int                                  $quantity   Units on hand.
     */
    function setStock( Illuminate\Database\Eloquent\Model $stockable, int $quantity ): void
    {
        ArtisanPackUI\Ecommerce\Models\InventoryItem::factory()->create( [
            'stockable_type'    => $stockable->getMorphClass(),
            'stockable_id'      => $stockable->getKey(),
            'track_inventory'   => true,
            'allow_backorder'   => false,
            'quantity_on_hand'  => $quantity,
            'quantity_reserved' => 0,
        ] );
    }
}

if ( ! function_exists( 'makeVariableProduct' ) ) {
    /**
     * Creates a variable product with colour × size variants.
     *
     * `$variants` maps `colour/size` to the variant's price and, optionally,
     * stock (`[ 'price' => 2000, 'stock' => 0 ]`; no stock key leaves it
     * untracked). Combinations not listed don't exist.
     *
     * @param  array<string, array{price: int, stock?: int, image?: int}>  $variants    Variants.
     * @param  array<string, mixed>                                       $attributes  Product attribute overrides.
     * @param  string                                                     $skuPrefix   Variant SKU prefix (SKUs are unique).
     *
     * @return array{product: Product, groups: array<string, ArtisanPackUI\Ecommerce\Models\ProductAttribute>, values: array<string, ArtisanPackUI\Ecommerce\Models\ProductAttributeValue>, variants: array<string, ArtisanPackUI\Ecommerce\Models\ProductVariant>}
     */
    function makeVariableProduct( array $variants, array $attributes = [], string $skuPrefix = 'SHIRT' ): array
    {
        $product = Product::factory()->variable()->create( $attributes + [ 'name' => 'Linen shirt' ] );

        $colour = ArtisanPackUI\Ecommerce\Models\ProductAttribute::factory()->create( [ 'product_id' => $product->id, 'key' => 'colour', 'label' => 'Colour', 'position' => 0 ] );
        $size   = ArtisanPackUI\Ecommerce\Models\ProductAttribute::factory()->create( [ 'product_id' => $product->id, 'key' => 'size', 'label' => 'Size', 'position' => 1 ] );

        $values = [];

        foreach ( [ 'red' => [ 'Red', '#ff0000' ], 'blue' => [ 'Blue', '#0000ff' ] ] as $value => [ $label, $swatch ] ) {
            $values[ $value ] = ArtisanPackUI\Ecommerce\Models\ProductAttributeValue::factory()->create( [ 'product_attribute_id' => $colour->id, 'value' => $value, 'label' => $label, 'swatch' => $swatch, 'position' => count( $values ) ] );
        }

        foreach ( [ 'm' => 'M', 'l' => 'L', 'xl' => 'XL' ] as $value => $label ) {
            $values[ $value ] = ArtisanPackUI\Ecommerce\Models\ProductAttributeValue::factory()->create( [ 'product_attribute_id' => $size->id, 'value' => $value, 'label' => $label, 'position' => count( $values ) ] );
        }

        $made = [];

        foreach ( $variants as $combination => $spec ) {
            [ $c, $s ] = explode( '/', $combination );

            $variant = ArtisanPackUI\Ecommerce\Models\ProductVariant::factory()->create( [
                'product_id'     => $product->id,
                'name'           => $values[ $c ]->label . ' / ' . $values[ $s ]->label,
                'sku'            => strtoupper( $skuPrefix . '-' . $c . '-' . $s ),
                'image_media_id' => $spec['image'] ?? null,
                'position'       => count( $made ),
            ] );

            ProductPrice::factory()->forPriceable( $variant )->create( [ 'currency' => 'USD', 'price_amount' => $spec['price'], 'compare_at_amount' => null ] );

            foreach ( [ [ $colour, $values[ $c ] ], [ $size, $values[ $s ] ] ] as [ $group, $value ] ) {
                ArtisanPackUI\Ecommerce\Models\ProductVariantOptionValue::query()->create( [
                    'product_variant_id'         => $variant->id,
                    'product_attribute_id'       => $group->id,
                    'product_attribute_value_id' => $value->id,
                ] );
            }

            if ( array_key_exists( 'stock', $spec ) ) {
                setStock( $variant, $spec['stock'] );
            }

            $made[ $combination ] = $variant;
        }

        return [ 'product' => $product, 'groups' => [ 'colour' => $colour, 'size' => $size ], 'values' => $values, 'variants' => $made ];
    }
}

if ( ! function_exists( 'shopper' ) ) {
    /**
     * A signed-in user with a customer record.
     *
     * @param  array<string, mixed>  $customer  Customer attribute overrides.
     *
     * @return array{0: User, 1: ArtisanPackUI\Ecommerce\Models\Customer}
     */
    function shopper( array $customer = [] ): array
    {
        $user = makeUser();

        $record = ArtisanPackUI\Ecommerce\Models\Customer::factory()->create( $customer + [ 'user_id' => $user->id, 'email' => $user->email ] );

        test()->actingAs( $user );

        return [ $user, $record ];
    }
}

/*
|--------------------------------------------------------------------------
| Catalog, category, tag and search pages (#4)
|--------------------------------------------------------------------------
*/

if ( ! function_exists( 'storefrontPage' ) ) {
    /**
     * Visits a storefront route and returns the Inertia page's props.
     *
     * @since 1.0.0
     *
     * @param  string                $name        The route name after the prefix, e.g. `catalog`.
     * @param  array<string, mixed>  $query       The query string.
     * @param  array<string, mixed>  $parameters  The route parameters.
     *
     * @return array<string, mixed>
     */
    function storefrontPage( string $name, array $query = [], array $parameters = [] ): array
    {
        $url = ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes::url( $name, $parameters, false );

        return test()->get( $url . ( [] === $query ? '' : '?' . http_build_query( $query ) ) )
            ->assertOk()
            ->viewData( 'page' )['props'];
    }
}

if ( ! function_exists( 'catalogListing' ) ) {
    /**
     * The catalog page's `listing` prop for a query string.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $query  The query string.
     *
     * @return array<string, mixed>
     */
    function catalogListing( array $query = [] ): array
    {
        return storefrontPage( 'catalog', $query )['listing'];
    }
}

if ( ! function_exists( 'listedNames' ) ) {
    /**
     * The product names a listing shows, in order.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $listing  A `listing` prop.
     *
     * @return array<int, string>
     */
    function listedNames( array $listing ): array
    {
        return array_column( $listing['products'], 'name' );
    }
}

if ( ! function_exists( 'filterGroup' ) ) {
    /**
     * One filter group of a listing, by key.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $listing  A `listing` prop.
     * @param  string                $key      The group key, e.g. `attr.colour`.
     *
     * @return array<string, mixed>|null
     */
    function filterGroup( array $listing, string $key ): ?array
    {
        foreach ( $listing['groups'] as $group ) {
            if ( $key === $group['key'] ) {
                return $group;
            }
        }

        return null;
    }
}

/*
|--------------------------------------------------------------------------
| Product page helpers (#5)
|--------------------------------------------------------------------------
*/

if ( ! function_exists( 'engineHasBackInStock' ) ) {
    /**
     * Whether the installed engine takes back-in-stock signups (1.4+).
     *
     * @since 1.0.0
     *
     * @return bool
     */
    function engineHasBackInStock(): bool
    {
        return class_exists( ArtisanPackUI\Ecommerce\Services\BackInStockService::class );
    }
}

/*
|--------------------------------------------------------------------------
| Order helpers (#8)
|--------------------------------------------------------------------------
*/

if ( ! function_exists( 'checkoutAddress' ) ) {
    /**
     * A US address, as checkout records it on an order.
     *
     * @since 1.0.0
     *
     * @param  array<string, string>  $overrides  Field overrides.
     *
     * @return array<string, string>
     */
    function checkoutAddress( array $overrides = [] ): array
    {
        return $overrides + [
            'first_name'   => 'Ada',
            'last_name'    => 'Lovelace',
            'company'      => '',
            'phone'        => '',
            'country_code' => 'US',
            'address1'     => '1 Main Street',
            'address2'     => '',
            'city'         => 'Springfield',
            'region'       => '',
            'region_code'  => 'IL',
            'postal_code'  => '62701',
        ];
    }
}

if ( ! function_exists( 'placedOrder' ) ) {
    /**
     * A placed, paid order: two of each product (a "Mug" by default) at
     * $20.00, $5.00 shipping, $45.00 in all.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>                          $attributes  Order attribute overrides.
     * @param  ArtisanPackUI\Ecommerce\Models\Customer|null  $customer    The owner; a guest order without one.
     * @param  array<int, Product>                           $products    The products ordered.
     *
     * @return ArtisanPackUI\Ecommerce\Models\Order
     */
    function placedOrder( array $attributes = [], ?ArtisanPackUI\Ecommerce\Models\Customer $customer = null, array $products = [] ): ArtisanPackUI\Ecommerce\Models\Order
    {
        $factory = ArtisanPackUI\Ecommerce\Models\Order::factory();
        $factory = null === $customer ? $factory->guest() : $factory->forCustomer( $customer );

        $order = $factory->create( $attributes + [
            'email'            => $customer?->email ?? 'guest@example.test',
            'system_status'    => 'processing',
            'payment_status'   => 'paid',
            'subtotal_amount'  => 4000,
            'shipping_amount'  => 500,
            'tax_amount'       => 0,
            'total_amount'     => 4500,
            'shipping_address' => checkoutAddress(),
            'billing_address'  => checkoutAddress(),
            'meta'             => [ 'shipping_rate' => [ 'label' => 'Standard' ] ],
        ] );

        foreach ( [] === $products ? [ makeProduct( 2000, [ 'name' => 'Mug' ] ) ] : $products as $product ) {
            ArtisanPackUI\Ecommerce\Models\OrderItem::factory()->create( [
                'order_id'          => $order->id,
                'product_id'        => $product->id,
                'product_snapshot'  => [ 'name' => $product->name, 'sku' => 'SKU-' . $product->id, 'type' => 'simple', 'options' => [] ],
                'quantity'          => 2,
                'unit_price_amount' => 2000,
            ] );
        }

        return $order->refresh();
    }
}

if ( ! function_exists( 'verifiedShopper' ) ) {
    /**
     * A signed-in user whose model verifies emails and who has verified,
     * with a customer record: one that may claim guest orders.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $customer  Customer attribute overrides.
     *
     * @return array{0: Tests\Fixtures\VerifiedUser, 1: ArtisanPackUI\Ecommerce\Models\Customer}
     */
    function verifiedShopper( array $customer = [] ): array
    {
        $user = Tests\Fixtures\VerifiedUser::query()->findOrFail( makeUser( [ 'email_verified_at' => now() ] )->id );

        $record = ArtisanPackUI\Ecommerce\Models\Customer::factory()->create( $customer + [ 'user_id' => $user->id, 'email' => $user->email ] );

        test()->actingAs( $user );

        return [ $user, $record ];
    }
}

if ( ! function_exists( 'accountPage' ) ) {
    /**
     * Visits an account route and returns the Inertia page's props.
     *
     * @since 1.0.0
     *
     * @param  string                $name        The route name after the account prefix, e.g. `orders.index`.
     * @param  array<string, mixed>  $query       The query string.
     * @param  array<string, mixed>  $parameters  The route parameters.
     *
     * @return array<string, mixed>
     */
    function accountPage( string $name, array $query = [], array $parameters = [] ): array
    {
        $url = ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes::url( $name, $parameters, false, ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes::ACCOUNT );

        return test()->get( $url . ( [] === $query ? '' : '?' . http_build_query( $query ) ) )
            ->assertOk()
            ->viewData( 'page' )['props'];
    }
}

/*
|--------------------------------------------------------------------------
| Cart helpers (#6)
|--------------------------------------------------------------------------
*/

if ( ! function_exists( 'shopperCartWith' ) ) {
    /**
     * A guest cart holding `$quantity` of each product, whose cookie the
     * test's next requests (JSON ones too) send.
     *
     * @since 1.0.0
     *
     * @param  array<int, Product>  $products  Products to add.
     * @param  int                  $quantity  Units of each.
     * @param  string               $currency  The cart's currency.
     *
     * @return ArtisanPackUI\Ecommerce\Models\Cart
     */
    function shopperCartWith( array $products, int $quantity = 1, string $currency = 'USD' ): ArtisanPackUI\Ecommerce\Models\Cart
    {
        $service = app( ArtisanPackUI\Ecommerce\Services\StorefrontCartService::class );
        $cart    = $service->create( $currency );

        foreach ( $products as $product ) {
            $service->addItem( $cart, $product->id, null, $quantity );
        }

        // JSON requests send cookies only with credentials, as a browser's fetch would.
        test()->withCredentials()->withCookie( ArtisanPackUI\Ecommerce\Support\GuestCartCookie::name(), (string) $cart->token );

        return $cart->refresh();
    }
}

if ( ! function_exists( 'percentCoupon' ) ) {
    /**
     * A coupon `$code` for `$percent`% off the cart, from a promotion
     * called `$name`.
     *
     * @since 1.0.0
     *
     * @param  string  $code     The code.
     * @param  int     $percent  The discount.
     * @param  string  $name     The promotion's name.
     *
     * @return ArtisanPackUI\Ecommerce\Models\Coupon
     */
    function percentCoupon( string $code, int $percent, string $name = 'Spring sale' ): ArtisanPackUI\Ecommerce\Models\Coupon
    {
        $promotion = ArtisanPackUI\Ecommerce\Models\Promotion::factory()->coupon()->create( [ 'name' => $name ] );
        ArtisanPackUI\Ecommerce\Models\PromotionAction::factory()->create( [ 'promotion_id' => $promotion->id, 'type' => 'percent-off-cart', 'config' => [ 'percent' => $percent ] ] );

        return ArtisanPackUI\Ecommerce\Models\Coupon::factory()->create( [ 'promotion_id' => $promotion->id, 'code' => $code ] );
    }
}

if ( ! function_exists( 'usShipping' ) ) {
    /**
     * A US zone with flat-rate shipping methods, label => amount.
     *
     * @since 1.0.0
     *
     * @param  array<string, int>  $methods  Methods.
     *
     * @return void
     */
    function usShipping( array $methods = [ 'Standard' => 500 ] ): void
    {
        $zone = ArtisanPackUI\Ecommerce\Models\ShippingZone::factory()->create( [ 'name' => 'US', 'country_codes' => [ 'US' ] ] );

        foreach ( array_keys( $methods ) as $position => $label ) {
            ArtisanPackUI\Ecommerce\Models\ShippingMethod::factory()->create( [ 'zone_id' => $zone->id, 'key' => 'flat-rate', 'label' => $label, 'config' => [ 'amount' => $methods[ $label ] ], 'position' => $position ] );
        }
    }
}

if ( ! function_exists( 'cartPage' ) ) {
    /**
     * The cart page's props.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    function cartPage(): array
    {
        return storefrontPage( 'cart' );
    }
}

/*
|--------------------------------------------------------------------------
| Checkout helpers (#7)
|--------------------------------------------------------------------------
*/

if ( ! function_exists( 'checkoutCart' ) ) {
    /**
     * The shopper's cart, holding `$quantity` of each product (a new $19
     * "Mug" when none are given): the signed-in shopper's own cart, or a
     * guest cart whose cookie the test's next requests send.
     *
     * @since 1.0.0
     *
     * @param  array<int, Product>  $products  Products to add.
     * @param  int                  $quantity  Units of each.
     *
     * @return ArtisanPackUI\Ecommerce\Models\Cart
     */
    function checkoutCart( array $products = [], int $quantity = 1 ): ArtisanPackUI\Ecommerce\Models\Cart
    {
        $products = [] === $products ? [ makeProduct( 1900, [ 'name' => 'Mug' ] ) ] : $products;

        if ( ! auth()->check() ) {
            return shopperCartWith( $products, $quantity );
        }

        $cart = app( ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart::class )->current( true );

        foreach ( $products as $product ) {
            app( ArtisanPackUI\Ecommerce\Services\StorefrontCartService::class )->addItem( $cart, $product->id, null, $quantity );
        }

        app()->forgetScopedInstances();

        return $cart->refresh();
    }
}

if ( ! function_exists( 'checkoutShipping' ) ) {
    /**
     * A shipping zone for `$countries` with flat-rate methods, label =>
     * amount (or [ amount, delivery estimate ]).
     *
     * @since 1.0.0
     *
     * @param  array<string, array{0: int, 1: string}|int>  $methods    Methods.
     * @param  array<int, string>                           $countries  Country codes.
     *
     * @return void
     */
    function checkoutShipping( array $methods = [ 'Standard' => 500 ], array $countries = [ 'US', 'CA' ] ): void
    {
        $zone = ArtisanPackUI\Ecommerce\Models\ShippingZone::factory()->create( [ 'name' => implode( '/', $countries ), 'country_codes' => $countries ] );

        foreach ( array_keys( $methods ) as $position => $label ) {
            [ $amount, $estimate ] = is_array( $methods[ $label ] ) ? $methods[ $label ] : [ $methods[ $label ], null ];

            ArtisanPackUI\Ecommerce\Models\ShippingMethod::factory()->create( [
                'zone_id'  => $zone->id,
                'key'      => 'flat-rate',
                'label'    => $label,
                'config'   => array_filter( [ 'amount' => $amount, 'delivery_estimate' => $estimate ], static fn ( mixed $value ): bool => null !== $value ),
                'position' => $position,
            ] );
        }
    }
}

if ( ! function_exists( 'checkoutGateway' ) ) {
    /**
     * Registers a fake gateway whose payment UI is the `fake-driver`
     * driver (client component `fake-driver`).
     *
     * @since 1.0.0
     *
     * @param  string  $key     The gateway key.
     * @param  string  $label   Its name.
     * @param  string  $driver  The driver its client config names.
     *
     * @return Tests\Fixtures\Gateways\FakeClientGateway
     */
    function checkoutGateway( string $key = 'fake', string $label = 'Fake card', string $driver = 'fake-driver' ): Tests\Fixtures\Gateways\FakeClientGateway
    {
        $gateway = new Tests\Fixtures\Gateways\FakeClientGateway( $key, $label, $driver );

        app( ArtisanPackUI\Ecommerce\Registries\PaymentGatewayRegistry::class )->register( $key, $gateway );

        $drivers = app( ArtisanPackUI\EcommerceStorefrontInertia\Registries\PaymentDriverRegistry::class );

        if ( ! $drivers->has( 'fake-driver' ) ) {
            $drivers->register( 'fake-driver', 'fake-driver' );
        }

        return $gateway;
    }
}

if ( ! function_exists( 'keepCheckoutSession' ) ) {
    /**
     * Makes the test's next request look like the browser's next request:
     * fresh request-scoped services, and the same session (its cookie and
     * what the test put in it),
     * so a guest's action tokens — bound to the session id — stay valid.
     *
     * @since 1.0.0
     *
     * @return void
     */
    function keepCheckoutSession(): void
    {
        app()->forgetScopedInstances();

        // What the test itself put in the session reaches the request (the
        // store reloads its handler's copy over nested keys), flash intact.
        $store = session()->driver();
        $store->getHandler()->write( $store->getId(), serialize( $store->all() ) );

        test()->withCookie( (string) config( 'session.cookie' ), $store->getId() );
    }
}

if ( ! function_exists( 'checkoutRoute' ) ) {
    /**
     * A checkout route's path, e.g. `checkout.contact`.
     *
     * @since 1.0.0
     *
     * @param  string                $name        The route name after the prefix.
     * @param  array<string, mixed>  $parameters  The route parameters.
     *
     * @return string
     */
    function checkoutRoute( string $name = 'checkout', array $parameters = [] ): string
    {
        return ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes::url( $name, $parameters, false );
    }
}

if ( ! function_exists( 'checkoutPage' ) ) {
    /**
     * The checkout page's props.
     *
     * @since 1.0.0
     *
     * @param  string|null  $step  The `step` query string.
     *
     * @return array<string, mixed>
     */
    function checkoutPage( ?string $step = null ): array
    {
        keepCheckoutSession();

        return storefrontPage( 'checkout', null === $step ? [] : [ 'step' => $step ] );
    }
}

if ( ! function_exists( 'checkoutPost' ) ) {
    /**
     * Submits a checkout step.
     *
     * @since 1.0.0
     *
     * @param  string                $name  The route name after `checkout.`, e.g. `contact`.
     * @param  array<string, mixed>  $data  The submission.
     *
     * @return Illuminate\Testing\TestResponse
     */
    function checkoutPost( string $name, array $data = [] ): Illuminate\Testing\TestResponse
    {
        keepCheckoutSession();

        return test()->from( checkoutRoute() )->post( checkoutRoute( 'checkout.' . $name ), $data );
    }
}

if ( ! function_exists( 'checkoutStepUrl' ) ) {
    /**
     * The checkout URL a submit redirects to, on `$step`.
     *
     * @since 1.0.0
     *
     * @param  string  $step  The step.
     *
     * @return string
     */
    function checkoutStepUrl( string $step ): string
    {
        return ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes::url( 'checkout', [ 'step' => $step ] );
    }
}

if ( ! function_exists( 'checkoutAtReview' ) ) {
    /**
     * Takes the checkout to the review step: contact, a US address, and the
     * first shipping rate. Needs {@see checkoutShipping()}, a gateway and a
     * cart.
     *
     * @since 1.0.0
     *
     * @param  string  $email  The email.
     *
     * @return array<string, mixed> The review step's props.
     */
    function checkoutAtReview( string $email = 'ada@example.test' ): array
    {
        checkoutPost( 'contact', [ 'email' => $email ] )->assertSessionHasNoErrors();
        checkoutPost( 'address', [ 'shipping' => checkoutAddress(), 'billing_same_as_shipping' => true ] )->assertSessionHasNoErrors();

        $rates = checkoutPage( 'shipping' )['shipping']['rates'];

        checkoutPost( 'shipping', [ 'rate' => $rates[0]['id'] ] )->assertSessionHasNoErrors()->assertRedirect( checkoutStepUrl( 'review' ) );

        return checkoutPage();
    }
}

if ( ! function_exists( 'checkoutAtPaymentStep' ) ) {
    /**
     * Takes the checkout past review to the payment step, with the
     * gateway's session set up.
     *
     * @since 1.0.0
     *
     * @param  string                $email   The email.
     * @param  array<string, mixed>  $review  The review submission.
     *
     * @return array<string, mixed> The payment step's props.
     */
    function checkoutAtPaymentStep( string $email = 'ada@example.test', array $review = [] ): array
    {
        checkoutAtReview( $email );

        checkoutPost( 'review', $review )->assertSessionHasNoErrors()->assertRedirect( checkoutStepUrl( 'payment' ) );

        $page = checkoutPage( 'payment' );

        expect( $page['step'] )->toBe( 'payment' );

        return $page;
    }
}

if ( ! function_exists( 'payAtCheckout' ) ) {
    /**
     * Has the fake gateway confirm the payment step's session and the
     * driver report it, as a real driver would: this places the order.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>                $page     The payment step's props.
     * @param  Tests\Fixtures\Gateways\FakeGateway  $gateway  The gateway.
     * @param  string|null                         $token    The action token (the page's by default).
     *
     * @return Illuminate\Testing\TestResponse
     */
    function payAtCheckout( array $page, Tests\Fixtures\Gateways\FakeGateway $gateway, ?string $token = null ): Illuminate\Testing\TestResponse
    {
        $reference = (string) $page['payment']['setup']['reference'];

        $gateway->setStatus( $reference, ArtisanPackUI\Ecommerce\ValueObjects\PaymentSession::STATUS_AUTHORIZED );

        return checkoutPost( 'payment.confirmed', [ 'reference' => $reference, 'token' => $token ?? $page['payment']['token'] ] );
    }
}

if ( ! function_exists( 'payAtCheckoutThen' ) ) {
    /**
     * Makes the payment the shopper confirms come back as `$status` when
     * the engine places the order, by changing it just before `finalize()`.
     *
     * @since 1.0.0
     *
     * @param  Tests\Fixtures\Gateways\FakeGateway  $gateway  The gateway.
     * @param  string                               $status   The session status.
     *
     * @return void
     */
    function payAtCheckoutThen( Tests\Fixtures\Gateways\FakeGateway $gateway, string $status ): void
    {
        addAction( 'ap.ecommerceStorefrontInertia.checkout.beforePlaceOrder', static function ( ArtisanPackUI\Ecommerce\Models\Cart $cart ) use ( $gateway, $status ): void {
            $gateway->setStatus( (string) $cart->payment_reference, $status );
        } );
    }
}

if ( ! function_exists( 'flashedToasts' ) ) {
    /**
     * The toasts queued for the next page, `title` => `description`.
     *
     * @since 1.0.0
     *
     * @return array<string, string|null>
     */
    function flashedToasts(): array
    {
        $toasts = (array) session( ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts::SESSION_KEY, [] );

        return array_column( $toasts, 'description', 'title' );
    }
}
