---
title: PHP API
menu_order: 50
meta_description: Every public registry, base class, contract, action and support class the Inertia storefront offers your app or satellite's PHP code.
---

# PHP API

The PHP classes your app or satellite package can call, implement or extend. Everything sits under the `ArtisanPackUI\EcommerceStorefrontInertia\` namespace. The guides in [Extending](../extending.md), [Checkout](../checkout.md) and [Frontend](../frontend.md) show each one in context; this page is the lookup.

The server half of every extension point lives here. The client half (the React or Vue component you register under the same key) is in [TypeScript](typescript.md). The filters and actions the storefront fires are in [Hooks](hooks.md).

Every entry is **Since:** 1.0.0. Examples include the `use` statements they need.

- [Registries](#registries): singletons you resolve from the container and register with.
- [Purchase forms](#purchase-forms): the base class for a product page purchase form, and the built-in forms.
- [Customer accounts](#customer-accounts): the contract and action behind "Create an account" at checkout.
- [Blocks](#blocks): the base classes, registrar and templates behind the visual-editor commerce blocks.
- [Support classes](#support-classes): static helpers and request-scoped services for routes, toasts, shared props, translations, private pages, SEO, SSR, carts, addresses, order access, idempotent writes and more.
- [Inertia](#inertia): page names, prop presenters and middleware.
- [Service provider](#service-provider): public constants and the satellite descriptor.
- [Testing](#testing): the demo store seeder.
- [Screen helpers](#screen-helpers): the remaining public classes the built-in pages use.

Controllers (`Http\Controllers\*`), form requests (`Http\Requests\*`), most presenters (`Inertia\Presenters\*`) and the Artisan command are not meant to be called or extended by apps. The routes the controllers serve are listed in [Routes](routes.md) and the command in [Commands](commands.md).

## Registries

Each registry is bound as a singleton. Resolve it with `app()` and register from your service provider's `boot()`. The storefront registers its own entries only when a key is still free, so a satellite that registers first keeps its entry, and one that registers later replaces the built-in one:

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Registries\PaymentDriverRegistry;

public function boot(): void
{
	if ( class_exists( PaymentDriverRegistry::class ) ) {
		app( PaymentDriverRegistry::class )->register( 'paypal-buttons', 'paypal-buttons' );
	}
}
```

A registry entry is the server half only: it names a client component key, and your React or Vue package registers the component under that key in the matching client registry (`paymentDrivers`, `productForms`) from `@artisanpack-ui/ecommerce-storefront-core`. See [TypeScript](typescript.md).

## PaymentDriverRegistry

`ArtisanPackUI\EcommerceStorefrontInertia\Registries\PaymentDriverRegistry` maps a payment driver to the client component that renders its payment UI in the checkout's payment step. The driver is the `driver` value a gateway's client config gives (the engine's `RendersClientPayment::clientConfig()`). The PHP side turns that config into the component's props; the React and Vue storefronts look the component up in the `paymentDrivers` client registry under the same name. A gateway whose driver isn't registered is hidden from the payment step with "This payment method isn't available". Guide: [Payment drivers](../checkout/payment-drivers.md).

The storefront registers `redirect` and `stripe-payment-element` (props from [`PaymentDriverProps`](#paymentdriverprops)), then every `driver => component` pair in the `payments.drivers` config. See [Configuration](configuration.md).

### `PaymentDriverRegistry::register()`

```php
public function register( string $driver, string $component, ?callable $props = null ): void
```

Registers a driver, replacing one with the same name.

| Parameter | Type | Description |
| --- | --- | --- |
| `$driver` | `string` | The driver name a gateway's client config gives. |
| `$component` | `string` | The client component key in the `paymentDrivers` registry. |
| `$props` | `callable\|null` | `( array $config, Cart $cart, PaymentSession $session ): array`. Turns the gateway's client config into the component's props. Without one the component gets the client config as it is. |

**Returns:** `void`. Throws `InvalidArgumentException` for an empty driver or component.

**Since:** 1.0.0

```php
use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\ValueObjects\PaymentSession;
use ArtisanPackUI\EcommerceStorefrontInertia\Registries\PaymentDriverRegistry;

app( PaymentDriverRegistry::class )->register(
	'paypal-buttons',
	'paypal-buttons',
	static fn ( array $config, Cart $cart, PaymentSession $session ): array => [
		'clientId' => $config['client_id'] ?? null,
		'orderId'  => $session->reference,
	],
);
```

### `PaymentDriverRegistry::has()`

```php
public function has( string $driver ): bool
```

Whether a driver is registered.

| Parameter | Type | Description |
| --- | --- | --- |
| `$driver` | `string` | The driver. |

**Returns:** `bool`

**Since:** 1.0.0

### `PaymentDriverRegistry::component()`

```php
public function component( string $driver ): ?string
```

The client component key for a driver.

| Parameter | Type | Description |
| --- | --- | --- |
| `$driver` | `string` | The driver. |

**Returns:** `string|null`, or `null` for an unknown driver.

**Since:** 1.0.0

### `PaymentDriverRegistry::props()`

```php
public function props( string $driver, array $config, Cart $cart, PaymentSession $session ): array
```

The props a driver's component gets for a payment session: the props callable's result, or the config as it is when the driver has none. A callable that returns something other than an array gives `[]`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$driver` | `string` | The driver. |
| `$config` | `array<string, mixed>` | The gateway's client config. |
| `$cart` | `Cart` | The cart, or the placed order's converted cart. |
| `$session` | `PaymentSession` | The session being paid. |

**Returns:** `array<string, mixed>`

**Since:** 1.0.0

### `PaymentDriverRegistry::all()`

```php
public function all(): array
```

Every registered driver.

**Returns:** `array<string, string>`, driver => client component key.

**Since:** 1.0.0

## ProductFormRegistry

`ArtisanPackUI\EcommerceStorefrontInertia\Registries\ProductFormRegistry` maps a product type to the purchase form the product page shows. Each entry is the server half of a form, a [`PurchaseForm`](#purchaseform) subclass that builds the form's props and turns a submission into cart lines. The client half is the React or Vue component registered under the same key in the `productForms` client registry; the product page's `form.component` prop names that key. Guide: [Extending](../extending.md).

The storefront registers `simple`, `variable`, `grouped`, `bundled`, `digital` and `options` (see [`PRODUCT_FORMS`](#service-provider-constants)). A product type with no form of its own whose type implements the engine's `ProvidesStorefrontOptions` falls back to the `options` form.

| Constant | Value | Meaning |
| --- | --- | --- |
| `OPTIONS_FORM` | `options` | The key of the fallback form for product types with storefront options |

### `ProductFormRegistry::register()`

```php
public function register( string $typeKey, string $form ): void
```

Registers the form for a product type, replacing an earlier one.

| Parameter | Type | Description |
| --- | --- | --- |
| `$typeKey` | `string` | The product type key, also the client component key. |
| `$form` | `class-string<PurchaseForm>` | The form class. |

**Returns:** `void`. Throws `InvalidArgumentException` for an empty key or a class that isn't a `PurchaseForm`.

**Since:** 1.0.0

```php
use App\Storefront\GiftCardForm;
use ArtisanPackUI\EcommerceStorefrontInertia\Registries\ProductFormRegistry;

app( ProductFormRegistry::class )->register( 'gift-card', GiftCardForm::class );
```

### `ProductFormRegistry::has()`

```php
public function has( string $typeKey ): bool
```

Whether a product type has a form.

| Parameter | Type | Description |
| --- | --- | --- |
| `$typeKey` | `string` | The product type key. |

**Returns:** `bool`

**Since:** 1.0.0

### `ProductFormRegistry::all()`

```php
public function all(): array
```

Every registered form.

**Returns:** `array<string, class-string<PurchaseForm>>`

**Since:** 1.0.0

### `ProductFormRegistry::keyFor()`

```php
public function keyFor( Product $product ): ?string
```

The key of the form a product uses: its type's key, else `options` when its type provides storefront options, else `null`. A product whose type package is uninstalled has no form.

| Parameter | Type | Description |
| --- | --- | --- |
| `$product` | `Product` | The product. |

**Returns:** `string|null`

**Since:** 1.0.0

### `ProductFormRegistry::for()`

```php
public function for( Product $product ): ?PurchaseForm
```

A new instance of the form a product uses, built with the product and its key.

| Parameter | Type | Description |
| --- | --- | --- |
| `$product` | `Product` | The product. |

**Returns:** `PurchaseForm|null`, or `null` when the product has no form.

**Since:** 1.0.0

## Purchase forms

The server half of the product page's "Add to cart" form. Each form builds the props its React or Vue component renders (typed as `StorefrontPurchaseFormProps` in `-core`) and turns a validated submission into cart lines. The `product.add` route validates the submission against the form's rules, adds the lines through [`CartAdditions`](#cartadditions) and redirects back with the feedback.

## PurchaseForm

`ArtisanPackUI\EcommerceStorefrontInertia\Forms\PurchaseForm` is the abstract base. Extend it for your product type and register it with [`ProductFormRegistry`](#productformregistry). Only `props()` is abstract; override the other methods to add fields, rules and lines.

```php
namespace App\Storefront;

use ArtisanPackUI\EcommerceStorefrontInertia\Forms\PurchaseForm;

class GiftCardForm extends PurchaseForm
{
	public function props( array $state = [] ): array
	{
		return [ 'amounts' => [ 2500, 5000, 10000 ] ];
	}

	public function rules( array $input = [] ): array
	{
		return [
			...parent::rules( $input ),
			'amount' => [ 'required', 'integer', 'in:2500,5000,10000' ],
		];
	}

	protected function lineOptions( array $input ): array
	{
		return [ 'amount' => (int) $input['amount'] ];
	}
}
```

### `PurchaseForm::__construct()`

```php
public function __construct( Product $product, string $key = '' )
```

Creates the form for a product. [`ProductFormRegistry::for()`](#productformregistryfor) does this for you.

| Parameter | Type | Description |
| --- | --- | --- |
| `$product` | `Product` | The product. |
| `$key` | `string` | The registry key (the client component key). |

**Since:** 1.0.0

### `PurchaseForm::props()`

```php
abstract public function props( array $state = [] ): array
```

The form's own props, merged over the shared ones from `present()`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$state` | `array<string, mixed>` | Page state from the query string (`variant`). |

**Returns:** `array<string, mixed>`

**Since:** 1.0.0

### `PurchaseForm::present()`

```php
public function present( array $state = [] ): array
```

Every prop the form's component receives: `productId`, `addUrl` (the `product.add` route), `optionsUrl` (the `product.options` route), `showQuantity` (`true`), `quantity` (`1`), `maxQuantity` (the engine's line limit), `canAdd`, `blockedReason`, `unitPrice` (a `StorefrontMoney`, or `null` while blocked), `actions` (from `addToCartActions()`) and `backInStock` (the "Notify me" signup, or `null`), followed by `props()`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$state` | `array<string, mixed>` | Page state from the query string. |

**Returns:** `array<string, mixed>`

**Since:** 1.0.0

### `PurchaseForm::product()`

```php
public function product(): Product
```

The product.

**Returns:** `Product`

**Since:** 1.0.0

### `PurchaseForm::key()`

```php
public function key(): string
```

The registry key the form was resolved under.

**Returns:** `string`

**Since:** 1.0.0

### `PurchaseForm::prepare()`

```php
public function prepare( array $input ): array
```

The submitted fields as the form validates them. The base returns them unchanged; the options form fills in its defaults.

| Parameter | Type | Description |
| --- | --- | --- |
| `$input` | `array<string, mixed>` | The submitted fields. |

**Returns:** `array<string, mixed>`

**Since:** 1.0.0

### `PurchaseForm::rules()`

```php
public function rules( array $input = [] ): array
```

The submission's validation rules. The base requires a `quantity` from 1 to the engine's line limit.

| Parameter | Type | Description |
| --- | --- | --- |
| `$input` | `array<string, mixed>` | The submitted fields. |

**Returns:** `array<string, array<int, mixed>>`

**Since:** 1.0.0

### `PurchaseForm::messages()`

```php
public function messages( array $input = [] ): array
```

The submission's validation messages.

| Parameter | Type | Description |
| --- | --- | --- |
| `$input` | `array<string, mixed>` | The submitted fields. |

**Returns:** `array<string, string>`

**Since:** 1.0.0

### `PurchaseForm::attributes()`

```php
public function attributes( array $input = [] ): array
```

The submission's attribute names.

| Parameter | Type | Description |
| --- | --- | --- |
| `$input` | `array<string, mixed>` | The submitted fields. |

**Returns:** `array<string, string>`

**Since:** 1.0.0

### `PurchaseForm::lines()`

```php
public function lines( array $input ): array
```

The cart lines a validated submission adds. The base calls `readyToAdd()`, then returns one line for the product with the submitted quantity, the variant from `lineVariantId()` and the options from `lineOptions()`. A line's `field` is where a refusal from the engine is shown.

| Parameter | Type | Description |
| --- | --- | --- |
| `$input` | `array<string, mixed>` | The validated fields. |

**Returns:** `array<int, array{product_id: int, variant_id: int|null, quantity: int, options: array<string, mixed>, field: string}>`. Throws `ValidationException` when the product can't be added as chosen.

**Since:** 1.0.0

### `PurchaseForm::blockedReason()`

```php
public function blockedReason( array $state = [] ): ?string
```

Why the product can't be added right now ("This product is out of stock.", "This product isn't available to buy right now."), or `null` when it can.

| Parameter | Type | Description |
| --- | --- | --- |
| `$state` | `array<string, mixed>` | Page state or submitted fields. |

**Returns:** `string|null`

**Since:** 1.0.0

### `PurchaseForm::outOfStock()`

```php
public function outOfStock( array $state = [] ): bool
```

Whether the product is out of stock but priced, so it would sell if it were in stock.

| Parameter | Type | Description |
| --- | --- | --- |
| `$state` | `array<string, mixed>` | Page state or submitted fields. |

**Returns:** `bool`

**Since:** 1.0.0

### `PurchaseForm::offersBackInStock()`

```php
public function offersBackInStock( array $state = [] ): bool
```

Whether the form offers the "Notify me" signup in place of the button: the signup is enabled (`backInStockEnabled()`), the product is blocked, and it is out of stock.

| Parameter | Type | Description |
| --- | --- | --- |
| `$state` | `array<string, mixed>` | Page state or submitted fields. |

**Returns:** `bool`

**Since:** 1.0.0

### `PurchaseForm::notifyVariant()`

```php
public function notifyVariant( array $state = [] ): ?ProductVariant
```

The sold-out variant a signup is for. The base returns `null` (the product).

| Parameter | Type | Description |
| --- | --- | --- |
| `$state` | `array<string, mixed>` | Page state or submitted fields. |

**Returns:** `ProductVariant|null`

**Since:** 1.0.0

### `PurchaseForm::addToCartActions()`

```php
public function addToCartActions(): array
```

The extra buttons beside "Add to cart", as client component keys in the `addToCartActions` registry, after the `ap.ecommerceStorefrontInertia.product.addToCartActions` filter.

**Returns:** `array<int, string>`

**Since:** 1.0.0

### `PurchaseForm::addedDetails()`

```php
public function addedDetails( array $items ): ?string
```

The details shown after the product name in the "Added" toast, such as the variant.

| Parameter | Type | Description |
| --- | --- | --- |
| `$items` | `array<int, CartItem>` | The added items. |

**Returns:** `string|null`

**Since:** 1.0.0

### `PurchaseForm::backInStockEnabled()`

```php
public static function backInStockEnabled( Product $product ): bool
```

Whether a sold-out product offers the back-in-stock signup: the engine supports it (1.4 or later) and the `product.backInStockEnabled` filter allows it.

| Parameter | Type | Description |
| --- | --- | --- |
| `$product` | `Product` | The product. |

**Returns:** `bool`

**Since:** 1.0.0

### `PurchaseForm::money()`

```php
public static function money( ?Money $money ): ?array
```

A `Money\Money` amount as a `StorefrontMoney` prop.

| Parameter | Type | Description |
| --- | --- | --- |
| `$money` | `Money\|null` | The amount. |

**Returns:** `array<string, mixed>|null`

**Since:** 1.0.0

### Protected methods

Subclasses can override or call these.

| Method | Description |
| --- | --- |
| `readyToAdd( array $input ): void` | Checks what only the form can check before `lines()` builds a line. Throw a `ValidationException` (or call `fail()`) when the product can't be added. The base does nothing. |
| `unitPrice( array $state = [] ): ?Money` | The price of one unit, for the button's line price. |
| `lineVariantId( array $input ): ?int` | The variant a line is for. The base returns `null`. |
| `lineOptions( array $input ): array` | The line's options. The base returns `[]`. |
| `signedInEmail(): ?string` | The signed-in shopper's email, or `null`. |
| `displayProduct(): Product` | A copy of the product with what pricing and stock read already loaded, loaded once per form ([`DisplayData`](#addresses-money-display-and-formatting)). |
| `fail( string $field, string $message ): never` | Throws a validation error on one field. |

## Built-in forms

Each is a `PurchaseForm` under `Forms\`, ported from the ecommerce-storefront-livewire form of the same name. Besides `props()`, they override the methods listed.

| Key | Class | What it shows | Overrides |
| --- | --- | --- | --- |
| `simple` | `SimpleForm` | A quantity and "Add to cart". | None |
| `variable` | `VariableForm` | One choice group per variation attribute, then a quantity and "Add to cart" for the matching variant. | `rules()`, `blockedReason()`, `outOfStock()`, `notifyVariant()` |
| `grouped` | `GroupedForm` | A table of the group's products, each with its own quantity. | `rules()`, `messages()`, `lines()`, `outOfStock()` (never as a whole), `addedDetails()` (none) |
| `bundled` | `BundledForm` | What the bundle includes, its price and saving, then "Add set to cart". | None |
| `digital` | `DigitalForm` | Notes on delivery, downloads and licenses, and a license choice when there are several. | `rules()` (adds `license_type`) |
| `options` | `OptionsForm` | The fields a product type declares through `ProvidesStorefrontOptions`, then a quantity. | `prepare()`, `rules()`, `messages()`, `attributes()`, `lines()`, `blockedReason()` |

Their extra public members:

| Member | Description |
| --- | --- |
| `VariableForm::normalizedVariant( mixed $value ): ?int` | A variant id from the query string or a submission, or `null` when it isn't a positive whole number. Static. |
| `VariableForm::cascade( array $selected, int $attributeId ): array` | Clears the later choices a change to group `$attributeId` rules out. Returns `[ selection, notice\|null ]`. |
| `VariableForm::resolve( array $state ): array` | The selection and the variant it matches, from `variant`, `variant_id` or `selected`. Groups with one value are chosen for the shopper. Returns `[ selection, variant id\|null ]`. |
| `VariableForm::CAPITALIZED_NOUN_LANGUAGES` | `[ 'de', 'lb' ]`, languages whose attribute names keep their capital inside a sentence. |
| `OptionsForm::TEXT_MAX_LENGTH` | `1000`, the most characters a text field takes. |

## Customer accounts

When a guest asks for an account at checkout, the class named by the `auth.create_account_action` config creates it. Guide: [Account creation](../checkout/account-creation.md).

## CreatesCustomerAccounts

`ArtisanPackUI\EcommerceStorefrontInertia\Contracts\CreatesCustomerAccounts` is the contract that class implements. The checkout checks `passwordRules()` and `emailIsAvailable()` before the order is placed, so a shopper isn't told about a problem only after paying, then calls `create()` once the order is paid. Implement it when registration needs more (a username, extra consent, another user model) and point `auth.create_account_action` at your class.

### `CreatesCustomerAccounts::passwordRules()`

```php
public function passwordRules(): array
```

The validation rules for the password the shopper chose.

**Returns:** `array<int, mixed>`

**Since:** 1.0.0

### `CreatesCustomerAccounts::emailIsAvailable()`

```php
public function emailIsAvailable( string $email ): bool
```

Whether an account can be created for an email (no user has it yet).

| Parameter | Type | Description |
| --- | --- | --- |
| `$email` | `string` | The order's email. |

**Returns:** `bool`

**Since:** 1.0.0

### `CreatesCustomerAccounts::create()`

```php
public function create( Order $order, string $password ): Authenticatable
```

Creates the user for the order's email, links the engine customer and the order to them, and signs them in.

| Parameter | Type | Description |
| --- | --- | --- |
| `$order` | `Order` | The order just placed. |
| `$password` | `string` | The password the shopper chose. |

**Returns:** `Authenticatable`, the new user.

**Since:** 1.0.0

```php
namespace App\Actions;

use App\Models\User;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Services\CustomerService;
use ArtisanPackUI\Ecommerce\Services\CustomerStatsService;
use ArtisanPackUI\EcommerceStorefrontInertia\Contracts\CreatesCustomerAccounts;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class CreateShopperAccount implements CreatesCustomerAccounts
{
	public function __construct(
		protected CustomerService $customers,
		protected CustomerStatsService $stats,
	) {
	}

	public function passwordRules(): array
	{
		return [ 'required', 'string', 'max:255', Password::min( 12 ) ];
	}

	public function emailIsAvailable( string $email ): bool
	{
		return ! User::query()->whereRaw( 'LOWER(email) = ?', [ mb_strtolower( trim( $email ) ) ] )->exists();
	}

	public function create( Order $order, string $password ): Authenticatable
	{
		[ $user, $customer, $attached ] = DB::transaction( function () use ( $order, $password ): array {
			$user = User::query()->create( [
				'name'     => (string) $order->email,
				'email'    => (string) $order->email,
				'password' => Hash::make( $password ),
			] );

			// Creates a customer when none has the email; hands over an existing one only once the email is verified.
			$customer = $this->customers->customerForUser( $user, true );
			$attached = null !== $customer && 1 === Order::query()
				->whereKey( $order->getKey() )
				->whereNull( 'customer_id' )
				->update( [ 'customer_id' => $customer->id, 'is_claimed' => true ] );

			return [ $user, $customer, $attached ];
		} );

		if ( $attached ) {
			doAction( 'ap.ecommerce.customer.orderClaimed', $customer, $order->refresh() );
			$this->stats->recalculate( $customer );
		}

		event( new Registered( $user ) );

		Auth::login( $user );
		session()->regenerate();

		return $user;
	}
}
```

## CreateCustomerAccount

`ArtisanPackUI\EcommerceStorefrontInertia\Actions\CreateCustomerAccount` is the default implementation. It creates an instance of `auth.providers.users.model` with a `name` (from the order's address, else the email), the `email` and the hashed password, signs the user in and fires `Registered`, so a host that verifies email sends its message. The checkout email isn't verified, so the user only gets a customer record the engine's `CustomerService::customerForUser( $user, true )` allows: a new one when no customer has the email, or the existing one once the user's email is verified. An existing customer record is never handed to an unverified account, except one this order's own marketing consent just created. The order just placed is attached to the customer; earlier guest orders need the claim flow.

### `CreateCustomerAccount::__construct()`

```php
public function __construct( CustomerService $customers, CustomerStatsService $stats )
```

Resolved from the container.

| Parameter | Type | Description |
| --- | --- | --- |
| `$customers` | `CustomerService` | The engine's customers. |
| `$stats` | `CustomerStatsService` | Customer order stats. |

**Since:** 1.0.0

### `CreateCustomerAccount::passwordRules()`

```php
public function passwordRules(): array
```

`required`, `string`, `max:255` and the application's default password rule (`Password::default()`).

**Returns:** `array<int, mixed>`

**Since:** 1.0.0

### `CreateCustomerAccount::emailIsAvailable()`

```php
public function emailIsAvailable( string $email ): bool
```

Whether no user has the email yet, compared case-insensitively.

| Parameter | Type | Description |
| --- | --- | --- |
| `$email` | `string` | The order's email. |

**Returns:** `bool`

**Since:** 1.0.0

### `CreateCustomerAccount::create()`

```php
public function create( Order $order, string $password ): Authenticatable
```

Creates and signs in the user, and links the customer and order to them.

| Parameter | Type | Description |
| --- | --- | --- |
| `$order` | `Order` | The order just placed. |
| `$password` | `string` | The password the shopper chose. |

**Returns:** `Authenticatable`. Throws `RuntimeException` when a user already has the order's email.

**Since:** 1.0.0

## Blocks

The commerce blocks the storefront registers with visual-editor, and the templates and patterns built from them. visual-editor is optional; nothing here runs without it. Guides: [Blocks](../visual-editor/blocks.md) and [Templates](../visual-editor/templates.md).

## StorefrontBlock

`ArtisanPackUI\EcommerceStorefrontInertia\Blocks\StorefrontBlock` is the abstract base of every commerce block. A block describes itself (title, icon, attributes with `apControl` inspector hints), so visual-editor builds its inspector without a JavaScript build, and presents the props its React or Vue component needs. The props reach the client as an island (`render()` prints a `data-ec-block` element with the props as JSON around a plain-HTML fallback, which the storefront hydrates), through a template's `ecommerceStorefrontTemplate` prop, or through the `blocks.props` JSON route.

Every block clamps its attributes against its schema, escapes its output, lets any signed-in user preview it, and never breaks the page: when the engine throws, the error is reported and the block presents nothing (a notice in the editor). Add your own block by extending this class and adding it to the `ap.ecommerceStorefrontInertia.blocks` filter.

| Constant | Value | Meaning |
| --- | --- | --- |
| `NAMESPACE` | `artisanpack-commerce` | The block name namespace |
| `CATEGORY` | `widgets` | The inserter category |
| `PRODUCT_RESOURCE` | `products` | The visual-editor resource key products are mapped under |
| `PREVIEW_ROUTE` | `visual-editor.api.blocks.preview` | The visual-editor block preview route |
| `MAX_STRING_LENGTH` | `200` | The longest string attribute, in characters |
| `NOTICE_ICONS` | dashicon => Lucide icon | The icon an editor notice shows for each inserter dashicon (`archive`, `backup`, `cart`, `category`, `format-gallery`, `grid-view`, `money-alt`, `networking`, `products`, `star-filled`); others show `shopping-bag` |

```php
namespace App\Blocks;

use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\StorefrontBlock;

class GiftCardBalanceBlock extends StorefrontBlock
{
	public function slug(): string
	{
		return 'gift-card-balance';
	}

	public function title(): string
	{
		return __( 'Gift card balance' );
	}

	public function description(): string
	{
		return __( 'Lets shoppers check a gift card balance.' );
	}

	public function interactive(): bool
	{
		return true;
	}

	public function attributes(): array
	{
		return [
			'heading' => [ 'type' => 'string', 'default' => '', 'apControl' => [ 'control' => 'text', 'label' => __( 'Heading' ) ] ],
		];
	}

	protected function props( array $attrs ): ?array
	{
		return [ 'heading' => '' === $attrs['heading'] ? null : $attrs['heading'] ];
	}
}
```

### `StorefrontBlock::slug()`

```php
abstract public function slug(): string
```

The block's name after the namespace, such as `product-grid`.

**Returns:** `string`

**Since:** 1.0.0

### `StorefrontBlock::title()`

```php
abstract public function title(): string
```

The inserter title.

**Returns:** `string`

**Since:** 1.0.0

### `StorefrontBlock::description()`

```php
abstract public function description(): string
```

The inserter description.

**Returns:** `string`

**Since:** 1.0.0

### `StorefrontBlock::attributes()`

```php
abstract public function attributes(): array
```

The block.json `attributes`, each with a `type`, a `default` and `apControl` inspector hints (`control`, `label`; `min` and `max` bound a `number`). A string attribute's `enum` lists its allowed values.

**Returns:** `array<string, array<string, mixed>>`

**Since:** 1.0.0

### `StorefrontBlock::name()`

```php
public function name(): string
```

The full block name, such as `artisanpack-commerce/product-grid`.

**Returns:** `string`

**Since:** 1.0.0

### `StorefrontBlock::available()`

```php
public function available(): bool
```

Whether the block should be registered, such as only when its satellite is installed. The base returns `true`.

**Returns:** `bool`

**Since:** 1.0.0

### `StorefrontBlock::interactive()`

```php
public function interactive(): bool
```

Whether the block is hydrated as an island with its component, rather than display-only. The base returns `false`.

**Returns:** `bool`

**Since:** 1.0.0

### `StorefrontBlock::metadata()`

```php
public function metadata(): array
```

The block.json-shaped metadata visual-editor registers.

**Returns:** `array<string, mixed>`

**Since:** 1.0.0

### `StorefrontBlock::validateAttrs()`

```php
public function validateAttrs( array $attrs ): array
```

Clamps the attributes against `attributes()`: booleans, integers within `apControl.min` and `max`, enums, and strings of at most 200 characters without control characters. Unknown attributes are dropped and invalid ones fall back to their default.

| Parameter | Type | Description |
| --- | --- | --- |
| `$attrs` | `array<string, mixed>` | Attributes from the editor or saved content. |

**Returns:** `array<string, mixed>`

**Since:** 1.0.0

### `StorefrontBlock::authorize()`

```php
public function authorize( ?Authenticatable $user, array $attrs ): bool
```

Whether a user may preview the block in the editor: any signed-in user.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user` | `Authenticatable\|null` | The user. |
| `$attrs` | `array<string, mixed>` | Clamped attributes. |

**Returns:** `bool`

**Since:** 1.0.0

### `StorefrontBlock::present()`

```php
public function present( array $attrs ): ?array
```

The block's presentation for clamped attributes: its name, the attributes, whether it fell back to a sample product, whether it is an island, and its component's props (lazy Inertia props resolved). `null` when there is nothing to show, or when the engine failed (the error is reported).

| Parameter | Type | Description |
| --- | --- | --- |
| `$attrs` | `array<string, mixed>` | Clamped attributes. |

**Returns:** `array{name: string, attributes: array<string, mixed>, sample: bool, interactive: bool, props: array<string, mixed>}|null`

**Since:** 1.0.0

### `StorefrontBlock::render()`

```php
public function render( array $attrs ): string
```

Renders the block for visual-editor: the island (its props as JSON around a plain-HTML fallback, with a "sample product" notice in previews that fell back to one), a notice in an editor preview when there is nothing to show, or an empty string on the site.

| Parameter | Type | Description |
| --- | --- | --- |
| `$attrs` | `array<string, mixed>` | Clamped attributes. |

**Returns:** `string`

**Since:** 1.0.0

### `StorefrontBlock::previewing()`

```php
public static function previewing(): bool
```

Whether this request is a visual-editor block preview.

**Returns:** `bool`

**Since:** 1.0.0

### `StorefrontBlock::resolveProps()`

```php
public static function resolveProps( array $props ): array
```

Resolves any lazy Inertia prop (deferred, optional, always) or closure left in presented props, recursively, so a block's props are plain data wherever they are sent.

| Parameter | Type | Description |
| --- | --- | --- |
| `$props` | `array<array-key, mixed>` | Props. |

**Returns:** `array<array-key, mixed>`

**Since:** 1.0.0

### Protected methods

| Method | Description |
| --- | --- |
| `props( array $attrs ): ?array` | Abstract. The props the block's component receives, or `null` when there is nothing to show. |
| `fallback( array $props ): array` | The island's plain-HTML fallback, `{ heading, items: [ { label, url, detail } ] }`. By default the props' `products` as name and price links. |
| `icon(): string` | The inserter icon (a dashicon name). The base returns `cart`. |
| `keywords(): array` | Extra inserter keywords. |
| `emptyMessage(): string` | What an editor preview says when there is nothing to show. |
| `product( array $attrs ): ?Product` | The product a product block shows: the `productId` attribute's (when storefront-visible), else the page's from [`StorefrontContext`](#storefrontcontext), else in an editor preview the product being edited or the newest one as a labeled sample. |
| `notice( string $message, bool $error = false ): string` | A notice for editor previews, in a dashed frame (an error one when the block failed). |
| `productItems( array $products ): array` | Static. Product card props as fallback items. |
| `priceText( mixed $price ): ?string` | Static. A presented price's display text. |
| `productIdAttribute(): array` | Static. The `productId` attribute's schema. |
| `options( array $labels ): array` | Static. Select options (`{ label, value }`) for an enum attribute, from value => label. |
| `visibleProduct( int $id ): ?Product` | Static. A storefront-visible product of a type that is still installed. |
| `previewedProduct(): ?Product` | Static. The product a preview request is about, when it is visible. |
| `booleanValue( mixed $value, bool $default ): bool` | Static. A boolean attribute value. |
| `integerValue( mixed $value, int $default, ?int $min, ?int $max ): int` | Static. An integer attribute value, within bounds. |
| `stringValue( mixed $value, string $default, ?array $enum ): string` | Static. A string attribute value: one of `$enum`, else trimmed, without control characters, at most `MAX_STRING_LENGTH` characters. |

## ProductBlock

`ArtisanPackUI\EcommerceStorefrontInertia\Blocks\ProductBlock` extends `StorefrontBlock` for blocks about one product: it adds the `productId` attribute and finds the product with `product()`.

### `ProductBlock::attributes()`

```php
public function attributes(): array
```

The block's attributes: `productId`, then those from `productAttributes()`.

**Returns:** `array<string, array<string, mixed>>`

**Since:** 1.0.0

### Protected methods

| Method | Description |
| --- | --- |
| `productAttributes(): array` | Abstract. The block's own attributes. |
| `productProps( Product $product, array $attrs ): ?array` | Abstract. The props for the product, or `null` when there is nothing to show. |
| `props( array $attrs ): ?array` | The props for the block's product (`productProps()` of `product()`), or `null` without a product. |
| `keywords(): array` | Adds `product`. |
| `emptyMessage(): string` | What an editor preview says when there is no product. |
| `productFallback( array $props, ?string $detail = null ): array` | Static. A product's name and link, as the fallback's one item. |

## Built-in blocks

Each is under `Blocks\` and named `artisanpack-commerce/{slug}`. Interactive blocks are hydrated with their component; the others are display-only.

| Slug | Class | Interactive | Props |
| --- | --- | --- | --- |
| `product-grid` | `ProductGridBlock` | Yes | `ProductGridPresenter::present()` |
| `category-grid` | `CategoryGridBlock` | No | `CategoryGridPresenter::present()` |
| `related-products` | `RelatedProductsBlock` | No | `RelatedProductsPresenter::present()` or `forCart()` |
| `recently-viewed` | `RecentlyViewedBlock` | No | `RecentlyViewedPresenter::present()`. `available()` only with the ecommerce-recently-viewed satellite installed and active. |
| `single-product` | `SingleProductBlock` | Yes | `ProductPagePresenter::present()`, with the related products resolved |
| `product-gallery` | `ProductGalleryBlock` | No | `GalleryPresenter::present()` |
| `product-price` | `ProductPriceBlock` | No | `{ price, size }` |
| `add-to-cart` | `AddToCartBlock` | Yes | `{ product, form: { component, props } \| null, showQuantity, buttonText }`. `validateAttrs()` also cuts the button text to `MAX_BUTTON_TEXT` (60) characters. |
| `product-reviews` | `ProductReviewsBlock` | Yes | `{ product, reviews, showForm }` |
| `product-catalog` | `ProductCatalogBlock` | Yes | `{ page, headingLevel, header, listing }`. On a listing page (`LISTING_PAGES`: `catalog`, `category`, `tag`, `search`) `header` and `listing` are `null` and the page's own props are used. |
| `cart-contents` | `CartContentsBlock` | Yes | The cart page's props plus `preview`. A preview shows `SAMPLE_LINES` (2) sample lines. |
| `checkout-steps` | `CheckoutStepsBlock` | Yes | `{ layout, layoutOverride, steps }`. `STORE_LAYOUT` (`store`) is the `layout` attribute value that follows the store's setting. |

Each overrides `slug()`, `title()`, `description()` and (where it has attributes of its own) `attributes()`.

## StorefrontBlocks

`ArtisanPackUI\EcommerceStorefrontInertia\Blocks\StorefrontBlocks` registers the commerce blocks with visual-editor. Nothing happens unless visual-editor 1.8 or later is installed and `visual_editor.blocks` is on. Then, once every provider has booted, each available block from the `ap.ecommerceStorefrontInertia.blocks` filter is registered with `VisualEditor::registerServerBlock()`, its name is added to visual-editor's `enabled_blocks` allow-list when the host uses one, and `products` is mapped in visual-editor's resources.

| Constant | Value | Meaning |
| --- | --- | --- |
| `EDITOR` | `ArtisanPackUI\VisualEditor\VisualEditor` | visual-editor's main service |
| `BLOCKS` | The twelve built-in block classes | The core blocks, in inserter order |

### `StorefrontBlocks::available()`

```php
public static function available( Application $app ): bool
```

Whether blocks can be registered: visual-editor 1.8 or later is installed and `visual_editor.blocks` is on.

| Parameter | Type | Description |
| --- | --- | --- |
| `$app` | `Application` | The application. |

**Returns:** `bool`

**Since:** 1.0.0

### `StorefrontBlocks::boot()`

```php
public static function boot( Application $app ): void
```

Wires the blocks when visual-editor is available: the resource map now, the blocks, templates and patterns once everything has booted. The service provider calls it.

| Parameter | Type | Description |
| --- | --- | --- |
| `$app` | `Application` | The application. |

**Returns:** `void`

**Since:** 1.0.0

### `StorefrontBlocks::register()`

```php
public static function register( Application $app ): array
```

Registers the available blocks and allows them in the editor.

| Parameter | Type | Description |
| --- | --- | --- |
| `$app` | `Application` | The application. |

**Returns:** `array<int, string>`, the registered block names.

**Since:** 1.0.0

### `StorefrontBlocks::blocks()`

```php
public static function blocks( Application $app ): array
```

The block instances, from the `ap.ecommerceStorefrontInertia.blocks` filter (a list of `StorefrontBlock` class names; add one, or remove a core block).

| Parameter | Type | Description |
| --- | --- | --- |
| `$app` | `Application` | The application. |

**Returns:** `array<int, StorefrontBlock>`

**Since:** 1.0.0

### `StorefrontBlocks::allow()`

```php
public static function allow( array $names ): void
```

Adds names to visual-editor's `enabled_blocks` allow-list when the host uses one (an empty list already allows every block).

| Parameter | Type | Description |
| --- | --- | --- |
| `$names` | `array<int, string>` | Block names. |

**Returns:** `void`

**Since:** 1.0.0

### `StorefrontBlocks::find()`

```php
public static function find( string $name ): ?StorefrontBlock
```

The registered, available block with a name.

| Parameter | Type | Description |
| --- | --- | --- |
| `$name` | `string` | A block name, such as `artisanpack-commerce/product-grid`. |

**Returns:** `StorefrontBlock|null`

**Since:** 1.0.0

### `StorefrontBlocks::present()`

```php
public static function present( string $name, mixed $attrs ): ?array
```

A block's presentation for raw attributes, after clamping them (see [`StorefrontBlock::present()`](#storefrontblockpresent)). Templates and the `blocks.props` JSON route use it.

| Parameter | Type | Description |
| --- | --- | --- |
| `$name` | `string` | A block name. |
| `$attrs` | `mixed` | Its attributes, as saved. |

**Returns:** `array{name: string, attributes: array<string, mixed>, sample: bool, interactive: bool, props: array<string, mixed>}|null`, or `null` for an unknown or unavailable block, or one with nothing to show.

**Since:** 1.0.0

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Blocks\StorefrontBlocks;

$grid = StorefrontBlocks::present( 'artisanpack-commerce/product-grid', [ 'source' => 'featured', 'limit' => 4 ] );
```

### `StorefrontBlocks::mapResources()`

```php
public static function mapResources( mixed $resources ): array
```

Maps `products` to the engine's product model in visual-editor's resources (`ap.visualEditor.resources`), unless the host mapped the key itself.

| Parameter | Type | Description |
| --- | --- | --- |
| `$resources` | `mixed` | Slug => model class. |

**Returns:** `array<string, string>`

**Since:** 1.0.0

## StorefrontTemplates

`ArtisanPackUI\EcommerceStorefrontInertia\Blocks\StorefrontTemplates` holds the default visual-editor templates and block patterns. The templates are offered to the site editor when `visual_editor.templates` is on; the patterns ("Featured products", "Shop by category", "Sale banner + grid") whenever the blocks are registered. A page renders through a template only when one along its chain has been saved, and then gets it as the shared `ecommerceStorefrontTemplate` prop. Templates are looked up through cms-framework's template resolver. Guide: [Templates](../visual-editor/templates.md).

| Constant | Value | Meaning |
| --- | --- | --- |
| `RESOLVER` | `ArtisanPackUI\CMSFramework\Modules\SiteEditor\Resolution\TemplateResolver` | cms-framework's template resolver |
| `THEME_MANAGER` | `ArtisanPackUI\CMSFramework\Modules\Themes\Managers\ThemeManager` | cms-framework's theme manager, for the active theme's slug |
| `PROP` | `ecommerceStorefrontTemplate` | The shared prop a templated page's template is sent in |
| `MAX_PRESENTED_BLOCKS` | `50` | The most commerce blocks a template's prop presents; the client asks `blocks.props` for the rest |
| `ARROW_ICON` | An inline SVG | The arrow the "Shop all" pattern link ends with |
| `FALLBACK_THEME` | `storefront` | The theme slug template entries carry when no theme is active |
| `PATTERN_CATEGORY` | `commerce` | The pattern category |
| `PATTERN_CLASS` | `ec-pattern` | The class on a pattern's outer group |
| `PATTERN_HEADER_CLASS` | `ec-pattern__header` | The class on a pattern's heading row |
| `PATTERN_TITLE_CLASS` | `ec-pattern__title` | The class on a pattern's heading |
| `PATTERN_LINK_CLASS` | `ec-pattern__link` | The class on a pattern's standalone link paragraph |
| `SALE_BANNER_CLASS` | `ec-sale-banner` | The class on the sale banner's group (parts `__copy`, `__badge`, `__title`, `__text`, `__action`, `__media`) |
| `TEMPLATE_CLASS` | `ec-template` | The class on a default template's group |
| `TEMPLATE_TITLE_CLASS` | `ec-template__title` | The class on a default template's page heading |
| `TEMPLATES` | `[ 'single-product', 'product-archive', 'product-category', 'product-tag', 'cart', 'checkout', 'search-results' ]` | The default template slugs |
| `PAGES` | `product`, `catalog`, `category`, `tag`, `cart`, `checkout`, `search` => template slug | The pages that can render through a template, and the template each falls back to |

### `StorefrontTemplates::boot()`

```php
public static function boot( Application $app ): void
```

Wires the patterns (and, with `visual_editor.templates` on, the templates) into visual-editor's site editor.

| Parameter | Type | Description |
| --- | --- | --- |
| `$app` | `Application` | The application. |

**Returns:** `void`

**Since:** 1.0.0

### `StorefrontTemplates::templatesOn()`

```php
public static function templatesOn(): bool
```

Whether `visual_editor.templates` is on.

**Returns:** `bool`

**Since:** 1.0.0

### `StorefrontTemplates::enabled()`

```php
public static function enabled(): bool
```

Whether pages can render through templates: `visual_editor.templates` is on, the blocks are registered, and cms-framework's resolver is installed.

**Returns:** `bool`

**Since:** 1.0.0

### `StorefrontTemplates::for()`

```php
public static function for( string $page, ?Model $subject = null ): ?string
```

The template a page renders through: the most specific saved template along its chain, or `null` to render the page as usual (templates off, nothing saved, or the lookup failed).

| Parameter | Type | Description |
| --- | --- | --- |
| `$page` | `string` | A key of `PAGES`. |
| `$subject` | `Model\|null` | The product, category or tag. |

**Returns:** `string|null`, the template slug.

**Since:** 1.0.0

### `StorefrontTemplates::prop()`

```php
public static function prop(): ?array
```

The shared `ecommerceStorefrontTemplate` prop for the page in [`StorefrontContext`](#storefrontcontext): `{ slug, theme, blocks, blockProps }`, where `blocks` is the template's block tree (each commerce block given a `clientId`) and `blockProps` maps those ids to the blocks' presentations. `null` for a page without a saved template.

**Returns:** `array{slug: string, theme: string, blocks: array<int, array<string, mixed>>, blockProps: array<string, array<string, mixed>|null>}|null`

**Since:** 1.0.0

### `StorefrontTemplates::resolved()`

```php
public static function resolved( string $page, ?Model $subject = null ): ?string
```

The template `for()` last picked for this page and subject, or `null` when it picked none or was asked about another page. Blocks use it to fit the template they render in.

| Parameter | Type | Description |
| --- | --- | --- |
| `$page` | `string` | A key of `PAGES`. |
| `$subject` | `Model\|null` | The product, category or tag. |

**Returns:** `string|null`

**Since:** 1.0.0

### `StorefrontTemplates::chain()`

```php
public static function chain( string $page, ?Model $subject = null ): array
```

The template slugs a page looks for, most specific first, such as `single-product-{slug}`, `single-product-{type}`, `single-product`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$page` | `string` | A key of `PAGES`. |
| `$subject` | `Model\|null` | The product, category or tag. |

**Returns:** `array<int, string>`

**Since:** 1.0.0

### `StorefrontTemplates::templates()`

```php
public static function templates(): array
```

The default templates, after the `ap.ecommerceStorefrontInertia.templates` filter.

**Returns:** `array<string, array{title: string, description: string, content: string}>`, slug => template; `content` is serialized block markup.

**Since:** 1.0.0

### `StorefrontTemplates::patterns()`

```php
public static function patterns(): array
```

The block patterns, after the `ap.ecommerceStorefrontInertia.patterns` filter.

**Returns:** `array<string, array{title: string, description: string, content: string}>`

**Since:** 1.0.0

### `StorefrontTemplates::contributeTemplates()`

```php
public static function contributeTemplates( mixed $templates ): array
```

Adds the default templates to visual-editor's (`ap.visualEditor.templates`), as theme templates of the active theme. A template the host or theme already provides is kept.

| Parameter | Type | Description |
| --- | --- | --- |
| `$templates` | `mixed` | Slug => template entry. |

**Returns:** `array<string, array<string, mixed>>`

**Since:** 1.0.0

### `StorefrontTemplates::contributePatterns()`

```php
public static function contributePatterns( mixed $patterns ): array
```

Adds the patterns to visual-editor's (`ap.visualEditor.patterns`). A pattern the host already provides is kept.

| Parameter | Type | Description |
| --- | --- | --- |
| `$patterns` | `mixed` | Slug => pattern entry. |

**Returns:** `array<string, array<string, mixed>>`

**Since:** 1.0.0

### `StorefrontTemplates::block()`

```php
public static function block( string $slug, array $attrs = [] ): string
```

A commerce block's serialized markup, for building your own templates and patterns.

| Parameter | Type | Description |
| --- | --- | --- |
| `$slug` | `string` | The block's name after the namespace. |
| `$attrs` | `array<string, mixed>` | Attributes. |

**Returns:** `string`

**Since:** 1.0.0

## Support classes

Helpers under `ArtisanPackUI\EcommerceStorefrontInertia\Support\`. Most are final classes with static methods; `StorefrontCart`, `StorefrontContext` and `StorefrontSeo` are request-scoped services you resolve with `app()`.

## StorefrontRoutes

`Support\StorefrontRoutes` builds the storefront's route names and paths from the config. There are two route groups: `storefront` (catalog, product, cart, checkout, orders) and `account` (the customer account pages). Each takes its names from `{group}.route_name_prefix` and its paths from `{group}.route_prefix`. Name storefront routes through it, so they still resolve when an app running both storefronts gives this one other prefixes (see [Running beside the Livewire storefront](../installation/beside-livewire.md)).

| Constant | Value | Meaning |
| --- | --- | --- |
| `STOREFRONT` | `storefront` | The storefront route group |
| `ACCOUNT` | `account` | The customer account route group |
| `DEFAULT_NAME_PREFIXES` | `storefront` => `artisanpack.ecommerce.storefront.`, `account` => `artisanpack.ecommerce.account.` | Each group's default route-name prefix, shared with ecommerce-storefront-livewire |
| `DEFAULT_PATH_PREFIXES` | `storefront` => `shop`, `account` => `account` | Each group's default path prefix |

### `StorefrontRoutes::prefix()`

```php
public static function prefix( string $group = self::STOREFRONT ): string
```

A group's configured route-name prefix, always ending in a dot.

| Parameter | Type | Description |
| --- | --- | --- |
| `$group` | `string` | `storefront` (default) or `account`. |

**Returns:** `string`, such as `artisanpack.ecommerce.storefront.`

**Since:** 1.0.0

### `StorefrontRoutes::name()`

```php
public static function name( string $name, string $group = self::STOREFRONT ): string
```

The full name of a route.

| Parameter | Type | Description |
| --- | --- | --- |
| `$name` | `string` | The name after the prefix, such as `product`. |
| `$group` | `string` | `storefront` (default) or `account`. |

**Returns:** `string`

**Since:** 1.0.0

### `StorefrontRoutes::has()`

```php
public static function has( string $name, string $group = self::STOREFRONT ): bool
```

Whether a route is registered.

| Parameter | Type | Description |
| --- | --- | --- |
| `$name` | `string` | The name after the prefix. |
| `$group` | `string` | `storefront` (default) or `account`. |

**Returns:** `bool`

**Since:** 1.0.0

### `StorefrontRoutes::url()`

```php
public static function url( string $name, array $parameters = [], bool $absolute = true, string $group = self::STOREFRONT ): string
```

The URL of a route.

| Parameter | Type | Description |
| --- | --- | --- |
| `$name` | `string` | The name after the prefix. |
| `$parameters` | `array<string, mixed>` | The route parameters. |
| `$absolute` | `bool` | Whether to return an absolute URL (default `true`). |
| `$group` | `string` | `storefront` (default) or `account`. |

**Returns:** `string`

**Since:** 1.0.0

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;

$cart    = StorefrontRoutes::url( 'cart' );
$product = StorefrontRoutes::url( 'product', [ 'product' => 'linen-shirt' ], false );
$orders  = StorefrontRoutes::url( 'orders.index', [], true, StorefrontRoutes::ACCOUNT );
```

### `StorefrontRoutes::pathPrefix()`

```php
public static function pathPrefix( string $group = self::STOREFRONT ): string
```

The URI prefix a group's paths sit under.

| Parameter | Type | Description |
| --- | --- | --- |
| `$group` | `string` | `storefront` (default) or `account`. |

**Returns:** `string`, without surrounding slashes, such as `shop`.

**Since:** 1.0.0

### `StorefrontRoutes::middleware()`

```php
public static function middleware( string $group = self::STOREFRONT ): array
```

The middleware a group's routes run: `{group}.middleware` (`[ 'web' ]` for the storefront, `[ 'web', 'auth' ]` for the account by default), then [`HandleStorefrontInertiaRequests`](#middleware) last, so it runs after any Inertia middleware the host has in its `web` group.

| Parameter | Type | Description |
| --- | --- | --- |
| `$group` | `string` | `storefront` (default) or `account`. |

**Returns:** `array<int, mixed>`

**Since:** 1.0.0

## Toasts

`Support\Toasts` queues toasts for the next storefront page the user sees. A controller action queues a toast and redirects; the next page receives it in the `ecommerceStorefront.toasts` shared prop, which the React and Vue layouts hand to the toaster. Toasts are flashed to the session, so each one shows once. Guide: [Toasts](../frontend/toasts.md).

| Constant | Value | Meaning |
| --- | --- | --- |
| `SESSION_KEY` | `ecommerce-storefront-inertia.toasts` | The session key the queued toasts are flashed under |

### `Toasts::success()`

```php
public static function success( string $title, ?string $description = null, array $options = [] ): void
```

Queues a success toast.

| Parameter | Type | Description |
| --- | --- | --- |
| `$title` | `string` | The toast title. |
| `$description` | `string\|null` | Optional detail below the title. |
| `$options` | `array<string, mixed>` | The `variant`, `id`, `icon` and `action` (see [`ToastPayload::make()`](#toastpayloadmake)). |

**Returns:** `void`

**Since:** 1.0.0

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts;

Toasts::success( __( 'Added to your wishlist.' ), null, [
	'action' => [ 'label' => __( 'View wishlist' ), 'url' => url( '/wishlist' ) ],
] );

return back( 303 );
```

### `Toasts::warning()`

```php
public static function warning( string $title, ?string $description = null, array $options = [] ): void
```

Queues a warning toast.

| Parameter | Type | Description |
| --- | --- | --- |
| `$title` | `string` | The toast title. |
| `$description` | `string\|null` | Optional detail below the title. |
| `$options` | `array<string, mixed>` | The `variant`, `id`, `icon` and `action`. |

**Returns:** `void`

**Since:** 1.0.0

### `Toasts::error()`

```php
public static function error( string $title, ?string $description = null, array $options = [] ): void
```

Queues an error toast.

| Parameter | Type | Description |
| --- | --- | --- |
| `$title` | `string` | The toast title. |
| `$description` | `string\|null` | Optional detail below the title. |
| `$options` | `array<string, mixed>` | The `variant`, `id`, `icon` and `action`. |

**Returns:** `void`

**Since:** 1.0.0

### `Toasts::push()`

```php
public static function push( string $color, string $title, ?string $description = null, array $options = [] ): void
```

Queues a toast of any color.

| Parameter | Type | Description |
| --- | --- | --- |
| `$color` | `string` | `success`, `warning`, `error` or `info`. |
| `$title` | `string` | The toast title. |
| `$description` | `string\|null` | Optional detail below the title. |
| `$options` | `array<string, mixed>` | The `variant`, `id`, `icon` and `action`. |

**Returns:** `void`

**Since:** 1.0.0

### `Toasts::pull()`

```php
public static function pull(): array
```

The toasts queued for this request, removed from the session. The shared props call it; you rarely need to.

**Returns:** `array<int, array<string, mixed>>`

**Since:** 1.0.0

## ToastPayload

`Support\ToastPayload` builds one toast (typed as `StorefrontToast` in `-core`), the same toast ecommerce-storefront-livewire's `ToastPayload::make()` builds. The toasters print the title and description as text, never as markup. A Livewire toast's action can call a method on the component that sent it; an Inertia page has no such component, so only `url` actions are kept, and an Undo is a `method: 'post'` action the toaster sends as an Inertia POST visit.

| Constant | Value | Meaning |
| --- | --- | --- |
| `COLORS` | `[ 'success', 'warning', 'error', 'info' ]` | The toast colors |
| `VARIANTS` | `[ 'default', 'inverse' ]` | The toast variants; `inverse` is the dark toast used for a removal with Undo |

### `ToastPayload::make()`

```php
public static function make( string $type, string $title, ?string $description = null, array $options = [] ): array
```

A toast. Any color other than the four becomes `info`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$type` | `string` | The toast color. |
| `$title` | `string` | The title. |
| `$description` | `string\|null` | The description. |
| `$options` | `array` | `variant` (`inverse`, else dropped); `id` (letters, digits, `-`, `_`, `:` and `.`; a toast with the id of one still showing replaces it); `icon` (an icon name in place of the color's status icon); `action` (`[ 'label' => …, 'url' => … ]` that opens an http(s) or root-relative URL, or with `'method' => 'post'` posts to a root-relative URL). A toast with an action stays until dismissed. |

**Returns:** `array{title: string, description: string|null, color: string, variant?: string, id?: string, icon?: string, action?: array{label: string, url: string, method?: 'post'}}`

**Since:** 1.0.0

### `ToastPayload::isValid()`

```php
public static function isValid( mixed $toast ): bool
```

Whether a value is a toast `make()` could have built.

| Parameter | Type | Description |
| --- | --- | --- |
| `$toast` | `mixed` | The value. |

**Returns:** `bool`

**Since:** 1.0.0

## SharedProps

`Support\SharedProps` builds the `ecommerceStorefront` shared prop (typed as `EcommerceStorefrontSharedProps` in `-core`): the locale and direction, routes, toasts, the page's SEO tags, the locale's translations on a full page load SSR may render, and the layout's keys from `LayoutPresenter` (the store, navigation, header actions, account and auth links, search, the cart count, the cart merge prompt and the currency switcher). Satellites and hosts add keys with the `ap.ecommerceStorefrontInertia.sharedProps` filter. Guide: [Shared props](../frontend/shared-props.md).

| Constant | Value | Meaning |
| --- | --- | --- |
| `KEY` | `ecommerceStorefront` | The shared prop's key |
| `FILTER` | `ap.ecommerceStorefrontInertia.sharedProps` | The filter that can change the shared props |

### `SharedProps::resolve()`

```php
public static function resolve( Request $request ): array
```

The shared props for a request, after the filter.

| Parameter | Type | Description |
| --- | --- | --- |
| `$request` | `Request` | The request. |

**Returns:** `array<string, mixed>`

**Since:** 1.0.0

## Translations

`Support\Translations` builds the translation catalogue the React and Vue pages read. The root view embeds the current locale's catalogue once per full page load (Inertia visits don't resend it), and `__()` and `trans_choice()` from `-core` look strings up in it. The catalogue holds only the storefront's own keys with the values the translator resolves, so a host's overrides in `lang/vendor/ecommerce-storefront` or `lang/{locale}.json` apply. Keys whose value is the key itself are left out. Guide: [Localization](../localization.md).

### `Translations::catalogue()`

```php
public static function catalogue( ?string $locale = null ): array
```

The storefront's translated strings for a locale.

| Parameter | Type | Description |
| --- | --- | --- |
| `$locale` | `string\|null` | The locale; the app locale when `null`. |

**Returns:** `array<string, string>`, key => translated string.

**Since:** 1.0.0

### `Translations::json()`

```php
public static function json( ?string $locale = null ): string
```

The catalogue as JSON, safe to embed in a `<script>` element.

| Parameter | Type | Description |
| --- | --- | --- |
| `$locale` | `string\|null` | The locale; the app locale when `null`. |

**Returns:** `string`

**Since:** 1.0.0

### `Translations::direction()`

```php
public static function direction( ?string $locale = null ): string
```

The text direction of a locale, from `storefront.rtl_locales`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$locale` | `string\|null` | The locale; the app locale when `null`. |

**Returns:** `string`, `rtl` or `ltr`.

**Since:** 1.0.0

### `Translations::htmlLang()`

```php
public static function htmlLang( ?string $locale = null ): string
```

The locale as an HTML `lang` value (`pt_BR` becomes `pt-BR`).

| Parameter | Type | Description |
| --- | --- | --- |
| `$locale` | `string\|null` | The locale; the app locale when `null`. |

**Returns:** `string`

**Since:** 1.0.0

### `Translations::flush()`

```php
public static function flush(): void
```

Forgets the catalogues built so far, for tests and long-running workers.

**Returns:** `void`

**Since:** 1.0.0

## TextDirection

`Support\TextDirection` says whether a locale is written right to left, from the `storefront.rtl_locales` config. The root view uses it for `<html dir>`; a host root view can do the same.

| Constant | Value | Meaning |
| --- | --- | --- |
| `DEFAULT_RTL_LOCALES` | `[ 'ar', 'he', 'fa', 'ur' ]` | The right-to-left languages used when the config sets none |

### `TextDirection::for()`

```php
public static function for( ?string $locale = null ): string
```

`rtl` or `ltr` for a locale. Only the language part counts, so `ar_EG` and `ar-EG` follow `ar`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$locale` | `string\|null` | The locale, such as `ar` or `en_US`; the app locale when `null`. |

**Returns:** `string`

**Since:** 1.0.0

```blade
<html lang="{{ str_replace( '_', '-', app()->getLocale() ) }}" dir="{{ \ArtisanPackUI\EcommerceStorefrontInertia\Support\TextDirection::for() }}">
```

## PrivatePages

`Support\PrivatePages` renders the shopper's own pages (cart, checkout, order confirmation, order lookup and view, account): never indexed, never cached, and not leaking their URL to other sites. Use it for any page of yours that shows a shopper's data. Guide: [Pages](../frontend/pages.md).

### `PrivatePages::render()`

```php
public static function render( Request $request, string $component, array $props, string $page, ?string $title = null ): Response
```

Renders an Inertia page as private: marks it `noindex` in [`StorefrontSeo`](#storefrontseo), sends the private headers (`keep()`), and keeps the page encrypted in the browser's history, so Back and Forward can't bring a guest's order back for the next person on a shared computer. Hosts clear that history on logout with `Inertia::clearHistory()`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$request` | `Request` | The request. |
| `$component` | `string` | The page name (see [`Pages`](#pages)). |
| `$props` | `array<string, mixed>` | The page's props. |
| `$page` | `string` | The page, for `StorefrontSeo` and its filters (`cart`, `checkout`, ...). |
| `$title` | `string\|null` | The page title, for the first page load's `<title>`. |

**Returns:** `Symfony\Component\HttpFoundation\Response`

**Since:** 1.0.0

```php
use App\Wishlist\WishlistPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\PrivatePages;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

public function show( Request $request ): Response
{
	return PrivatePages::render( $request, 'Wishlist/Index', WishlistPresenter::present( $request->user() ), 'wishlist', __( 'Wishlist' ) );
}
```

### `PrivatePages::keep()`

```php
public static function keep( Response $response ): Response
```

Marks a response private: not stored by any cache, not indexed, and not sending its URL (which can carry a guest's signed order-view token) to other sites in the `Referer`. Use it on redirects from private pages.

| Parameter | Type | Description |
| --- | --- | --- |
| `$response` | `Response` | The response. |

**Returns:** `Response`, the same response.

**Since:** 1.0.0

## AccountPages

`Support\AccountPages` holds what every customer account page shares. `render()` renders a private page with the account shell as its `shell` prop. The other helpers look up the signed-in shopper's customer record (never creating one under an email the user hasn't verified) and who the account's writes are rate limited against. Guide: [Customer account](../usage/customer-account.md).

| Constant | Value | Meaning |
| --- | --- | --- |
| `PAGE` | `account` | The storefront-context page every account page reports |

### `AccountPages::render()`

```php
public static function render( Request $request, string $component, array $props, string $title ): Response
```

Renders an account page with its shell, as a private page.

| Parameter | Type | Description |
| --- | --- | --- |
| `$request` | `Request` | The request. |
| `$component` | `string` | The page name. |
| `$props` | `array<string, mixed>` | The page's own props. |
| `$title` | `string` | The page title (its one h1). |

**Returns:** `Symfony\Component\HttpFoundation\Response`

**Since:** 1.0.0

### `AccountPages::customer()`

```php
public static function customer( ?Authenticatable $user, bool $create = false ): ?Customer
```

The signed-in shopper's customer record. With `$create`, one is created when the user has none, unless the user's model verifies email and this user hasn't. An engine failure is reported and counts as no record.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user` | `Authenticatable\|null` | The signed-in user. |
| `$create` | `bool` | Create the record when there is none. |

**Returns:** `Customer|null`

**Since:** 1.0.0

### `AccountPages::subject()`

```php
public static function subject( Request $request ): RateLimitSubject
```

Who an account write counts against: the signed-in shopper (and their IP), else the IP.

| Parameter | Type | Description |
| --- | --- | --- |
| `$request` | `Request` | The request. |

**Returns:** `RateLimitSubject`

**Since:** 1.0.0

### `AccountPages::hostRoute()`

```php
public static function hostRoute( string $key ): ?string
```

The URL of a host route named in the `auth` config (`profile_route`, `logout_route`, ...), or `null` when it isn't set or registered.

| Parameter | Type | Description |
| --- | --- | --- |
| `$key` | `string` | The `auth` config key. |

**Returns:** `string|null`

**Since:** 1.0.0

### `AccountPages::url()`

```php
public static function url( string $name, array $parameters = [] ): ?string
```

The URL of an account route, or `null` when it isn't registered.

| Parameter | Type | Description |
| --- | --- | --- |
| `$name` | `string` | The route name after the account prefix. |
| `$parameters` | `array<string, mixed>` | The route parameters. |

**Returns:** `string|null`

**Since:** 1.0.0

### `AccountPages::catalogUrl()`

```php
public static function catalogUrl(): ?string
```

The catalog's URL, or `null` when it isn't registered.

**Returns:** `string|null`

**Since:** 1.0.0

## StorefrontSeo

`Support\StorefrontSeo` is the current page's search-engine metadata: title, description, canonical URL, robots directive, social image and JSON-LD. It is bound per request; resolve it with `app( StorefrontSeo::class )`. The page controller describes the page, then the root view prints the tags in `<head>` on a full page load and the `ecommerceStorefront.seo` shared prop carries them on every visit. When `artisanpack-ui/seo` is installed, the JSON-LD goes to its schema collector instead. The tags run through `ap.ecommerceStorefrontInertia.seo.meta` and the JSON-LD through `ap.ecommerceStorefrontInertia.seo.schema`. Guide: [SEO](../seo.md).

| Constant | Value | Meaning |
| --- | --- | --- |
| `SCHEMA_COLLECTOR` | `ArtisanPackUI\SEO\Support\SchemaCollector` | The SEO package's request-scoped schema collector |
| `DESCRIPTION_LENGTH` | `160` | The longest description, in characters |
| `NOINDEX` | `noindex, nofollow` | The robots directive for pages that are never indexed |
| `NOINDEX_FOLLOW` | `noindex, follow` | The robots directive for search results |
| `CANONICAL_PARAMETERS` | `[ 'category', 'page' ]` | Query parameters a canonical listing URL keeps |

### `StorefrontSeo::product()`

```php
public function product( Product $product, string $currency ): static
```

Describes a product page: its name and short description, the product URL as canonical, its image, and `Product` and `BreadcrumbList` JSON-LD.

| Parameter | Type | Description |
| --- | --- | --- |
| `$product` | `Product` | The product. |
| `$currency` | `string` | The shopper's currency. |

**Returns:** `static`

**Since:** 1.0.0

### `StorefrontSeo::category()`

```php
public function category( ProductCategory $category, Request $request ): static
```

Describes a category page: its name and description, the category URL (plus the page number) as canonical, and `BreadcrumbList` JSON-LD.

| Parameter | Type | Description |
| --- | --- | --- |
| `$category` | `ProductCategory` | The category. |
| `$request` | `Request` | The request. |

**Returns:** `static`

**Since:** 1.0.0

### `StorefrontSeo::tag()`

```php
public function tag( ProductTag $tag, Request $request ): static
```

Describes a tag page.

| Parameter | Type | Description |
| --- | --- | --- |
| `$tag` | `ProductTag` | The tag. |
| `$request` | `Request` | The request. |

**Returns:** `static`

**Since:** 1.0.0

### `StorefrontSeo::catalog()`

```php
public function catalog( Request $request ): static
```

Describes the catalog. Its canonical URL keeps the page number and drops every filter and the sort; a known category filter points to that category's own page.

| Parameter | Type | Description |
| --- | --- | --- |
| `$request` | `Request` | The request. |

**Returns:** `static`

**Since:** 1.0.0

### `StorefrontSeo::search()`

```php
public function search( string $term ): static
```

Describes the search page: not indexed, links followed.

| Parameter | Type | Description |
| --- | --- | --- |
| `$term` | `string` | The search term. |

**Returns:** `static`

**Since:** 1.0.0

### `StorefrontSeo::noindex()`

```php
public function noindex( string $page, ?string $title = null ): static
```

Describes a page that is never indexed. [`PrivatePages::render()`](#privatepagesrender) calls it.

| Parameter | Type | Description |
| --- | --- | --- |
| `$page` | `string` | The page. |
| `$title` | `string\|null` | Its title. |

**Returns:** `static`

**Since:** 1.0.0

### `StorefrontSeo::page()`

```php
public function page(): ?string
```

The page being described.

**Returns:** `string|null`

**Since:** 1.0.0

### `StorefrontSeo::meta()`

```php
public function meta(): array
```

The filtered tags.

**Returns:** `array{title: string|null, description: string|null, canonical: string|null, robots: string|null, image: string|null, type: string}`

**Since:** 1.0.0

### `StorefrontSeo::title()`

```php
public function title( string $fallback ): string
```

The page title, or the fallback.

| Parameter | Type | Description |
| --- | --- | --- |
| `$fallback` | `string` | The page's own title. |

**Returns:** `string`

**Since:** 1.0.0

### `StorefrontSeo::documentTitle()`

```php
public function documentTitle( ?string $fallback = null ): string
```

The document title: the page's title (or the fallback), then the store name, as `Linen shirt · Acme`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$fallback` | `string\|null` | The title when the page has none; "Shop" when `null`. |

**Returns:** `string`

**Since:** 1.0.0

### `StorefrontSeo::props()`

```php
public function props(): array
```

The `ecommerceStorefront.seo` shared prop: the filtered tags, the store name, whether the Open Graph tags apply, and the JSON-LD the page renders itself.

**Returns:** `array{title: string|null, description: string|null, canonical: string|null, robots: string|null, image: string|null, type: string, siteName: string, openGraph: bool, schemas: array<int, array<string, mixed>>}`

**Since:** 1.0.0

### `StorefrontSeo::schemas()`

```php
public function schemas(): array
```

The filtered JSON-LD entries.

**Returns:** `array<int, array<string, mixed>>`

**Since:** 1.0.0

### `StorefrontSeo::inlineSchemas()`

```php
public function inlineSchemas(): array
```

The JSON-LD the page renders itself: none when the SEO package is installed (each entry goes to its schema collector, once), else `schemas()`.

**Returns:** `array<int, array<string, mixed>>`

**Since:** 1.0.0

### `StorefrontSeo::showsOpenGraph()`

```php
public static function showsOpenGraph( array $meta ): bool
```

Whether the Open Graph tags are printed: only for a page that has a title and may be indexed.

| Parameter | Type | Description |
| --- | --- | --- |
| `$meta` | `array{title: string\|null, robots: string\|null}` | The filtered tags. |

**Returns:** `bool`

**Since:** 1.0.0

### `StorefrontSeo::siteName()`

```php
public static function siteName(): string
```

The store name (`app.name`).

**Returns:** `string`

**Since:** 1.0.0

### `StorefrontSeo::seoPackageInstalled()`

```php
public static function seoPackageInstalled(): bool
```

Whether `artisanpack-ui/seo` is installed (its schema collector is bound).

**Returns:** `bool`

**Since:** 1.0.0

### `StorefrontSeo::json()`

```php
public static function json( array $schema ): string
```

JSON for a `<script type="application/ld+json">` block, with tags and ampersands escaped so it can't close the script.

| Parameter | Type | Description |
| --- | --- | --- |
| `$schema` | `array<string, mixed>` | A JSON-LD entry. |

**Returns:** `string`

**Since:** 1.0.0

## StorefrontSsr

`Support\StorefrontSsr` says whether storefront pages are rendered on the server. The storefront follows Inertia's `inertia.ssr.enabled` unless the storefront config's `inertia.ssr` is `false`, which keeps storefront pages client-rendered while the host's own pages keep SSR. Guide: [Server-side rendering](../installation/server-side-rendering.md).

### `StorefrontSsr::optedOut()`

```php
public static function optedOut(): bool
```

Whether the storefront config turns SSR off for storefront pages.

**Returns:** `bool`

**Since:** 1.0.0

### `StorefrontSsr::enabled()`

```php
public static function enabled(): bool
```

Whether storefront pages may be rendered on the server: Inertia's `inertia.ssr.enabled` is on and the storefront hasn't opted out. Rendering still falls back to the client when the SSR server is down or its bundle is missing.

**Returns:** `bool`

**Since:** 1.0.0

### `StorefrontSsr::mayRender()`

```php
public static function mayRender( Request $request ): bool
```

Whether a response may be rendered on the server: a full page load (not an Inertia visit) while SSR is enabled and there is something to render with (the SSR bundle is built, or Vite runs hot). Such a page carries the locale's translations in its props.

| Parameter | Type | Description |
| --- | --- | --- |
| `$request` | `Request` | The request. |

**Returns:** `bool`

**Since:** 1.0.0

## StorefrontContext

`Support\StorefrontContext` records what the current page is (`catalog`, `product`, `category`, `tag`, `search`, `cart`, `checkout`, ...) and what it is about. It is bound per request. Visual-editor blocks only receive their attributes, so a block on a product template reads the product from here. Hosts that route storefront pages themselves set it the same way before rendering a template. Each setter returns the context, so calls chain.

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontContext;

app( StorefrontContext::class )->setPage( 'product' )->setProduct( $product );

$product = app( StorefrontContext::class )->product();
```

| Method | Returns | Description |
| --- | --- | --- |
| `setPage( ?string $page )` | `static` | Sets the storefront page being rendered. |
| `page()` | `string\|null` | The storefront page being rendered, or `null` outside one. |
| `setProduct( ?Product $product )` | `static` | Sets the product being viewed. |
| `product()` | `Product\|null` | The product being viewed. |
| `setCategory( ?ProductCategory $category )` | `static` | Sets the category being viewed. |
| `category()` | `ProductCategory\|null` | The category being viewed. |
| `setTag( ?ProductTag $tag )` | `static` | Sets the tag being viewed. |
| `tag()` | `ProductTag\|null` | The tag being viewed. |
| `setOrder( ?Order $order )` | `static` | Sets the order being viewed. Only set it after the order has been authorized. |
| `order()` | `Order\|null` | The order being viewed. |

All methods are **Since:** 1.0.0.

## StorefrontCart

`Support\StorefrontCart` knows which cart belongs to the shopper. The storefront's controllers call engine services in-process, so nothing reads the REST API's `X-Cart-Token` header: this class resolves the cart from the guest-cart cookie or the signed-in customer through the engine's `CurrentCart`, and queues the cookie whenever a guest cart is created or its token changes. It is bound per request, so a cart created during a request is found again before its cookie reaches the browser.

| Constant | Value | Meaning |
| --- | --- | --- |
| `CURRENCY_COOKIE_MINUTES` | `525600` | How long the currency cookie lasts, in minutes (a year) |

### `StorefrontCart::__construct()`

```php
public function __construct( CurrentCart $currentCart, CurrencyResolver $currencies )
```

Resolved from the container; use `app( StorefrontCart::class )`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$currentCart` | `CurrentCart` | The engine's cart resolver. |
| `$currencies` | `CurrencyResolver` | The shopper's display currency. |

**Since:** 1.0.0

### `StorefrontCart::current()`

```php
public function current( bool $create = false ): ?Cart
```

The shopper's cart. With `$create`, a cart is created in the shopper's currency when none exists, and a guest's token is queued as a cookie.

| Parameter | Type | Description |
| --- | --- | --- |
| `$create` | `bool` | Create a cart when the shopper has none. |

**Returns:** `Cart|null`

**Since:** 1.0.0

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;

$cart = app( StorefrontCart::class )->current( create: true );
```

### `StorefrontCart::remember()`

```php
public function remember( ?Cart $cart ): ?Cart
```

Replaces the cart for the rest of the request and keeps the cookie in step: a guest cart's token is queued (merges rotate tokens), and the cookie is cleared once the cart belongs to an account.

| Parameter | Type | Description |
| --- | --- | --- |
| `$cart` | `Cart\|null` | The shopper's cart now. |

**Returns:** `Cart|null`, the cart given.

**Since:** 1.0.0

### `StorefrontCart::refresh()`

```php
public function refresh(): void
```

Forgets the resolved cart, so the next call looks it up again.

**Returns:** `void`

**Since:** 1.0.0

### `StorefrontCart::count()`

```php
public function count(): int
```

How many units the cart holds.

**Returns:** `int`

**Since:** 1.0.0

### `StorefrontCart::customer()`

```php
public function customer(): ?Customer
```

The signed-in shopper's engine customer, or `null` for a guest or a user with no customer record. Looked up once per request, for prices that depend on who is buying.

**Returns:** `Customer|null`

**Since:** 1.0.0

### `StorefrontCart::subject()`

```php
public function subject(): RateLimitSubject
```

Who a rate-limited call counts against: the cart when the shopper has one, else the signed-in shopper, else the client IP.

**Returns:** `RateLimitSubject`

**Since:** 1.0.0

### `StorefrontCart::currency()`

```php
public function currency(): string
```

The shopper's display currency: the open cart's currency when it is an enabled one, else the engine's `CurrencyResolver`.

**Returns:** `string`

**Since:** 1.0.0

### `StorefrontCart::rememberCurrency()`

```php
public function rememberCurrency( string $code ): bool
```

Stores a currency as the shopper's display currency, through the resolver and in the engine's `currency.cookie` cookie.

| Parameter | Type | Description |
| --- | --- | --- |
| `$code` | `string` | An ISO 4217 currency code. |

**Returns:** `bool`, whether the resolver now resolves to `$code`.

**Since:** 1.0.0

## CartAdditions

`Support\CartAdditions` adds lines to the shopper's cart and queues the feedback. Every add runs under the engine's `ecommerce.cart.mutate` limiter. A line the engine refuses keeps its reason under the line's `field`, and the rest are still added. After a successful add, the `cart.after_add` config decides the feedback: `drawer` opens the cart drawer on the next page, `toast` queues "Added to your cart" with a "View cart" link, and `none` updates only the cart count. Guide: [Cart](../usage/cart.md).

| Constant | Value | Meaning |
| --- | --- | --- |
| `OPEN_DRAWER` | `ecommerce-storefront-inertia.cart.open` | The flash key asking the next page to open the cart drawer |
| `ANNOUNCEMENT` | `ecommerce-storefront-inertia.cart.announcement` | The flash key carrying the "Added to your cart." announcement |

### `CartAdditions::add()`

```php
public static function add( array $lines ): array
```

Adds lines to the cart, creating the cart when needed.

| Parameter | Type | Description |
| --- | --- | --- |
| `$lines` | `array<int, array{product_id: int, variant_id: int\|null, quantity: int, options: array<string, mixed>, field: string}>` | The lines, as [`PurchaseForm::lines()`](#purchaseformlines) returns them. |

**Returns:** `array{items: array<int, CartItem>, errors: array<string, string>, throttled: bool}`

**Since:** 1.0.0

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Support\CartAdditions;

$result = CartAdditions::add( [
	[ 'product_id' => $product->id, 'variant_id' => null, 'quantity' => 1, 'options' => [], 'field' => 'quantity' ],
] );

if ( [] === $result['errors'] && ! $result['throttled'] ) {
	CartAdditions::feedback( $product->name );
}

return back( 303 )->withErrors( $result['errors'] );
```

### `CartAdditions::feedback()`

```php
public static function feedback( ?string $productName, ?string $details = null ): void
```

Queues the feedback for a successful add, following `cart.after_add`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$productName` | `string\|null` | The product added. |
| `$details` | `string\|null` | The variant or other detail, when one line was added. |

**Returns:** `void`

**Since:** 1.0.0

### `CartAdditions::pull()`

```php
public static function pull(): array
```

Reads and forgets the feedback the previous request queued.

**Returns:** `array{openCart: bool, announcement: string|null}`

**Since:** 1.0.0

## StorefrontRateLimits

`Support\StorefrontRateLimits` runs storefront actions through the engine's rate-limit policies, in the same buckets the REST API and the Livewire storefront use. Policies include `ecommerce.cart.mutate`, `ecommerce.coupon.attempt`, `ecommerce.review.submit`, `ecommerce.lookup.attempt`, `ecommerce.claim.attempt` and `ecommerce.checkout.finalize`.

### `StorefrontRateLimits::attempt()`

```php
public static function attempt( string $policy, callable $callback, ?RateLimitSubject $subject = null, ?int &$retryAfter = null ): mixed
```

Runs a callback within a policy. Over the limit, the callback doesn't run, `$retryAfter` holds the seconds to wait, and a "Slow down" toast is queued for the next page.

| Parameter | Type | Description |
| --- | --- | --- |
| `$policy` | `string` | The engine policy name. |
| `$callback` | `callable(): mixed` | The action. |
| `$subject` | `RateLimitSubject\|null` | Who it counts against; the shopper's cart (see [`StorefrontCart::subject()`](#storefrontcartsubject)) when `null`. |
| `$retryAfter` | `int\|null` | By reference: the seconds to wait when throttled, else `null`. |

**Returns:** `mixed`, the callback's result, or `null` when throttled. Check `$retryAfter` when the action may return `null` itself.

**Since:** 1.0.0

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRateLimits;

$cart = StorefrontRateLimits::attempt(
	'ecommerce.cart.mutate',
	fn () => $carts->changeCurrency( $cart, $code ),
	retryAfter: $retryAfter,
);

if ( null !== $retryAfter ) {
	return back( 303 );
}
```

## AddressInput

`Support\AddressInput` validates and converts the fields of an address form, so the checkout and the address book accept the same addresses: a known country, a name, a street and city, the country's region when it has a list, and a postcode in the country's format. Form requests call `errors()` from `after()` hooks, and controllers turn the validated fields into the engine's address with `toAddress()`.

### `AddressInput::errors()`

```php
public static function errors( mixed $address, string $prefix ): array
```

The address errors for a form, keyed by field (such as `shipping.city`).

| Parameter | Type | Description |
| --- | --- | --- |
| `$address` | `mixed` | The form's fields; anything that isn't an array counts as empty. |
| `$prefix` | `string` | The key the fields sit under (`shipping`, `billing`); empty for top-level fields. |

**Returns:** `array<string, string>`

**Since:** 1.0.0

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Support\AddressInput;
use Illuminate\Validation\Validator;

public function after(): array
{
	return [
		function ( Validator $validator ): void {
			foreach ( AddressInput::errors( $this->input( 'shipping', [] ), 'shipping' ) as $field => $message ) {
				$validator->errors()->add( $field, $message );
			}
		},
	];
}
```

### `AddressInput::toAddress()`

```php
public static function toAddress( mixed $address ): Address
```

A form's fields as the engine's `Address` value object. A country with a region list stores the region's name beside its code; any other country drops a stray `region_code`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$address` | `mixed` | The form's fields. |

**Returns:** `ArtisanPackUI\Ecommerce\ValueObjects\Address`

**Since:** 1.0.0

### `AddressInput::blank()`

```php
public static function blank(): array
```

An empty form, in the store's country.

**Returns:** `array<string, string>`

**Since:** 1.0.0

### `AddressInput::fromStored()`

```php
public static function fromStored( array $address ): array
```

A stored address as the form's fields: every field present, as text.

| Parameter | Type | Description |
| --- | --- | --- |
| `$address` | `array<string, mixed>` | The stored address. |

**Returns:** `array<string, string>`

**Since:** 1.0.0

## OrderAccess

`Support\OrderAccess` finds an order a shopper may see: their own, authorized by the engine's order policy, or one a signed order-view link names. Anything else is `null`, so callers answer 404 rather than 403 and don't give an order's existence away. Orders are referenced by id in storefront URLs. Guide: [Orders](../usage/orders.md).

### `OrderAccess::owned()`

```php
public static function owned( string $reference ): ?Order
```

The signed-in shopper's order, or `null` when it isn't theirs or they have no customer record.

| Parameter | Type | Description |
| --- | --- | --- |
| `$reference` | `string` | The order id. |

**Returns:** `Order|null`

**Since:** 1.0.0

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Support\OrderAccess;

$order = OrderAccess::owned( (string) $request->route( 'order' ) ) ?? abort( 404 );
```

### `OrderAccess::signed()`

```php
public static function signed( string $reference, string $token ): ?Order
```

The order, when the token is a valid order-view token for it.

| Parameter | Type | Description |
| --- | --- | --- |
| `$reference` | `string` | The order id. |
| `$token` | `string` | The signed order-view token. |

**Returns:** `Order|null`

**Since:** 1.0.0

### `OrderAccess::canClaim()`

```php
public static function canClaim( ?Authenticatable $user ): bool
```

Whether a user may claim guest orders placed with their email. With `account.claim_requires_verified_email` (the default) the user model must implement `MustVerifyEmail` and be verified; without it, only an unverified `MustVerifyEmail` user is refused.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user` | `Authenticatable\|null` | The signed-in user. |

**Returns:** `bool`

**Since:** 1.0.0

### `OrderAccess::claimEmail()`

```php
public static function claimEmail( ?Authenticatable $user, ?Customer $customer ): ?string
```

The email whose guest orders the user may claim, or `null` when they may claim none: allowed only when `canClaim()` passes and the customer record's email is the user's current, verified email (or the user's own email when there is no record yet). Lowercased and trimmed.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user` | `Authenticatable\|null` | The signed-in user. |
| `$customer` | `Customer\|null` | The user's customer record, if any. |

**Returns:** `string|null`

**Since:** 1.0.0

## ActionGuard

`Support\ActionGuard` makes a money-moving write (placing an order) safe to repeat. The page carries a token minted when it rendered (`issue()`), and the write runs through `run()` under it. The engine's `IdempotentAction` runs the write once per token and replays its result for a repeat (a double click, or the payment driver reporting the same confirmation twice), so the shopper gets one order. A token is bound to the shopper, the context, the action and the subject, so it can't be used for another cart or by another shopper. The write's result must be serializable, since it is stored for the replay.

### `ActionGuard::issue()`

```php
public static function issue( string $context, string $action, mixed $subject = null ): string
```

Mints a token for an action.

| Parameter | Type | Description |
| --- | --- | --- |
| `$context` | `string` | The screen, such as `checkout`. |
| `$action` | `string` | The action, such as `place-order`. |
| `$subject` | `mixed` | The model or id it acts on. |

**Returns:** `string`

**Since:** 1.0.0

### `ActionGuard::run()`

```php
public static function run( string $token, string $context, string $action, callable $write, mixed $subject = null ): mixed
```

Runs a write once per token, replaying its result for a repeat. An invalid or expired token runs nothing and toasts "This page has expired."; a repeat that arrives while the first is still running toasts "Still working on it.". Both return `null`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$token` | `string` | The token the page carried. |
| `$context` | `string` | The screen it was issued for. |
| `$action` | `string` | The action it was issued for. |
| `$write` | `callable(): mixed` | The write. |
| `$subject` | `mixed` | The subject it was issued for. |

**Returns:** `mixed`, the write's (or the replayed) result, or `null` when the token was refused.

**Since:** 1.0.0

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Support\ActionGuard;

$token   = ActionGuard::issue( 'gift-cards', 'redeem', $cart );
$outcome = ActionGuard::run( (string) $request->input( 'token' ), 'gift-cards', 'redeem', fn (): array => $giftCards->redeem( $cart, $code ), $cart );
```

### `ActionGuard::scope()`

```php
public static function scope( string $context, string $action, mixed $subject = null ): string
```

What a token is bound to.

| Parameter | Type | Description |
| --- | --- | --- |
| `$context` | `string` | The screen. |
| `$action` | `string` | The action. |
| `$subject` | `mixed` | The model or id. |

**Returns:** `string`

**Since:** 1.0.0

## ActionTokens

`Support\ActionTokens` mints and checks the tokens behind [`ActionGuard`](#actionguard). A token is a nonce and an issue time, signed with the app key over the shopper (the user id, or the session id for guests), the scope and the nonce, so it can't be forged or replayed by another shopper. Prefer `ActionGuard`, which also runs the write once.

| Constant | Value | Meaning |
| --- | --- | --- |
| `TTL_SECONDS` | `43200` | How long a minted token stays usable (12 hours) |

### `ActionTokens::mint()`

```php
public static function mint( string $scope ): string
```

Mints a token for the current shopper and a scope.

| Parameter | Type | Description |
| --- | --- | --- |
| `$scope` | `string` | What it authorizes, such as `place-order\|cart:12`. |

**Returns:** `string`

**Since:** 1.0.0

### `ActionTokens::isValid()`

```php
public static function isValid( string $scope, string $token ): bool
```

Whether a token was minted for the current shopper and scope and has not expired. Says nothing about whether it has been used.

| Parameter | Type | Description |
| --- | --- | --- |
| `$scope` | `string` | The scope. |
| `$token` | `string` | The submitted token. |

**Returns:** `bool`

**Since:** 1.0.0

## CheckoutLayout

`Support\CheckoutLayout` reads the store owner's checkout choices: the layout (multi-step or single page) and the terms page shoppers must accept. Both are engine settings under "Checkout", so the admin's settings screen changes them; without a stored value they fall back to the `checkout.layout` and `checkout.terms_url` config. Guide: [Checkout layouts](../checkout/layouts.md).

| Constant | Value | Meaning |
| --- | --- | --- |
| `MULTI_STEP` | `multi_step` | One step at a time |
| `SINGLE_PAGE` | `single_page` | Every section on one page |
| `LAYOUT_SETTING` | `storefront.checkout_layout` | The layout setting's key |
| `TERMS_SETTING` | `storefront.terms_url` | The terms page setting's key |
| `TERMS_URL_PATTERN` | `#^(https?://\S+\|/(?![/\\])\S*)$#i` | What a terms page may be: an http(s) URL or a path on this site (`//host` and `/\host` are refused) |

### `CheckoutLayout::resolve()`

```php
public static function resolve( ?string $override ): string
```

The override when it is a layout, else the store's choice.

| Parameter | Type | Description |
| --- | --- | --- |
| `$override` | `string\|null` | `multi_step`, `single_page` or empty. |

**Returns:** `string`, `MULTI_STEP` or `SINGLE_PAGE`.

**Since:** 1.0.0

### `CheckoutLayout::current()`

```php
public static function current(): string
```

The layout to show.

**Returns:** `string`, `MULTI_STEP` or `SINGLE_PAGE`.

**Since:** 1.0.0

### `CheckoutLayout::termsUrl()`

```php
public static function termsUrl(): ?string
```

The terms page shoppers accept before placing an order, or `null` when none is set (no checkbox is shown). Only an http(s) URL or a path on this site is used.

**Returns:** `string|null`

**Since:** 1.0.0

### `CheckoutLayout::registerSettings()`

```php
public static function registerSettings( SettingsRegistry $settings ): void
```

Adds the two settings to the engine's "Checkout" group. The service provider calls it.

| Parameter | Type | Description |
| --- | --- | --- |
| `$settings` | `SettingsRegistry` | The engine's settings. |

**Returns:** `void`

**Since:** 1.0.0

## CheckoutSteps

`Support\CheckoutSteps` lists the checkout's steps in order. The core steps are `contact`, `address`, `shipping` (only for carts that ship), `review` and `payment`. A satellite adds a step through the `ap.ecommerceStorefrontInertia.checkout.steps` filter, which receives the steps (key => definition) and the cart. An added step's `component` names a component in the `checkoutSteps` client registry; it posts to the `checkout.step` route when the shopper has completed it. A step that must hold the shopper back gives a `complete` callable, which the checkout asks on the server, again just before the order is placed. Core steps can't be removed, relabeled or reordered. Guide: [Checkout](../checkout.md).

```php
use App\Checkout\AgeChecks;
use ArtisanPackUI\Ecommerce\Models\Cart;

addFilter( 'ap.ecommerceStorefrontInertia.checkout.steps', function ( array $steps, Cart $cart ): array {
	$steps['age-check'] = [
		'label'     => __( 'Date of birth' ),
		'component' => 'age-check',
		'before'    => 'payment',
		'complete'  => fn ( Cart $cart ): bool => AgeChecks::passed( $cart ),
	];

	return $steps;
} );
```

| Constant | Value | Meaning |
| --- | --- | --- |
| `CORE` | `[ 'contact', 'address', 'shipping', 'review', 'payment' ]` | The core steps, in order |
| `INSERTABLE_BEFORE` | `[ 'address', 'shipping', 'review', 'payment' ]` | The core steps an added step may be placed before (`review` by default) |

### `CheckoutSteps::for()`

```php
public static function for( Cart $cart, bool $requiresShipping ): array
```

The steps for a cart, keyed by step key, with the filter applied. An entry without a label or component, with an invalid key, or with a `complete` that isn't callable is ignored.

| Parameter | Type | Description |
| --- | --- | --- |
| `$cart` | `Cart` | The cart. |
| `$requiresShipping` | `bool` | Whether the cart ships; the shipping step is skipped otherwise. |

**Returns:** `array<string, array{key: string, label: string, component: string|null, complete?: callable(Cart): bool}>`

**Since:** 1.0.0

### `CheckoutSteps::core()`

```php
public static function core( bool $requiresShipping ): array
```

The core steps for a cart that does or doesn't ship (also what the Checkout Steps block previews).

| Parameter | Type | Description |
| --- | --- | --- |
| `$requiresShipping` | `bool` | Whether the cart ships. |

**Returns:** `array<string, array{key: string, label: string, component: null}>`

**Since:** 1.0.0

## CheckoutMarketingConsent

`Support\CheckoutMarketingConsent` keeps the marketing consent a shopper gave at checkout once the order is placed. The contact step keeps the choice on the cart until then. On the engine's `ap.ecommerce.checkout.finalized` action (which also fires when the provider's webhook places the order), a "yes" is recorded on the order as an audit trail and on the customer as `accepts_marketing`. A guest checkout never changes the preferences of a customer linked to a user account, nor opts in a customer record that already existed; then the consent is kept on the order with `applied` false and `ap.ecommerceStorefrontInertia.checkout.marketingConsentPending` fires, so the host can ask for confirmation. Unticked, nothing is written. A failure is reported and never holds up the order.

| Constant | Value | Meaning |
| --- | --- | --- |
| `CART_META_KEY` | `storefront_marketing_consent` | The `carts.meta` key holding the consent until the order is placed |
| `ORDER_META_KEY` | `marketing_consent` | The `orders.meta` key the consent is recorded under: `given`, `at`, `source` (`storefront-checkout`), `customer_id`, `customer_created` and `applied` |

### `CheckoutMarketingConsent::boot()`

```php
public static function boot(): void
```

Listens for placed orders. The service provider calls it.

**Returns:** `void`

**Since:** 1.0.0

### `CheckoutMarketingConsent::record()`

```php
public static function record( Order $order, Cart $cart ): void
```

Records the consent given on a cart for the order it became.

| Parameter | Type | Description |
| --- | --- | --- |
| `$order` | `Order` | The order placed. |
| `$cart` | `Cart` | The cart it was placed from. |

**Returns:** `void`

**Since:** 1.0.0

### `CheckoutMarketingConsent::createdCustomerFor()`

```php
public static function createdCustomerFor( Order $order, Customer $customer ): bool
```

Whether the order's consent write created the customer (a guest's record that didn't exist before).

| Parameter | Type | Description |
| --- | --- | --- |
| `$order` | `Order` | The order. |
| `$customer` | `Customer` | The customer. |

**Returns:** `bool`

**Since:** 1.0.0

## PaymentDriverProps

`Support\PaymentDriverProps` turns a gateway's client config into the props of the two drivers the storefront ships. No card data passes through the server. Guide: [Payment drivers](../checkout/payment-drivers.md).

### `PaymentDriverProps::redirect()`

```php
public static function redirect( array $config ): array
```

Props for the `redirect` driver: the provider page to send the shopper to (http or https only; `null` when missing or unsafe, and the component says the method isn't available).

| Parameter | Type | Description |
| --- | --- | --- |
| `$config` | `array<string, mixed>` | The gateway's client config. |

**Returns:** `array{redirectUrl: string|null}`

**Since:** 1.0.0

### `PaymentDriverProps::stripe()`

```php
public static function stripe( array $config ): array
```

Props for the `stripe-payment-element` driver: what Stripe.js needs to mount the Payment Element, and the URL Stripe returns to after a redirecting payment method.

| Parameter | Type | Description |
| --- | --- | --- |
| `$config` | `array<string, mixed>` | The gateway's client config. |

**Returns:** `array{available: bool, publishableKey: string, clientSecret: string, locale: string, appearance: array<string, mixed>, returnUrl: string|null}`

**Since:** 1.0.0

## StorefrontCache

`Support\StorefrontCache` caches what every catalog page recomputes: facet counts, category grid counts, and attribute labels and swatches. Entries are tagged on stores that support tags; on others every key carries a version a flush bumps. The cache is flushed whenever the catalog changes, and entries expire after `performance.cache_ttl` seconds regardless (0 turns the cache off). A host whose `ap.ecommerce.product.listQuery` filter shows shoppers different products should turn the cache off.

| Constant | Value | Meaning |
| --- | --- | --- |
| `TAG` | `ecommerce-storefront` | The cache tag |
| `VERSION_KEY` | `ecommerce-storefront:cache-version` | The key holding the version on stores without tags |
| `FLUSH_ON` | `ap.ecommerce.product.saved`, `.deleted`, `.published`, `.unpublished`, `ap.ecommerce.variant.saved`, `ap.ecommerce.inventory.outOfStock` | The engine hooks after which cached data is stale (plus `ap.ecommerce.inventory.adjusted` from none to some) |
| `FLUSH_ON_MODELS` | `ProductCategory`, `ProductTag`, `ProductPrice`, `ProductAttribute`, `ProductAttributeValue`, `ProductVariant` | The engine models whose saves and deletes make cached data stale |

### `StorefrontCache::boot()`

```php
public static function boot(): void
```

Flushes the cache whenever the catalog changes. The service provider calls it.

**Returns:** `void`

**Since:** 1.0.0

### `StorefrontCache::ttl()`

```php
public static function ttl(): int
```

How long entries live, in seconds; `0` when the cache is off.

**Returns:** `int`

**Since:** 1.0.0

### `StorefrontCache::remember()`

```php
public static function remember( string $key, Closure $callback ): mixed
```

The cached value of a key, computed by the callback when missing (or every time with the cache off). On stores with locks, one request computes a missing entry while the others wait. A cache failure is reported and falls back to computing the value; an exception from the callback is thrown to the caller.

| Parameter | Type | Description |
| --- | --- | --- |
| `$key` | `string` | The key, unique within the storefront. |
| `$callback` | `Closure(): mixed` | Computes the value. |

**Returns:** `mixed`, the value.

**Since:** 1.0.0

### `StorefrontCache::flush()`

```php
public static function flush(): void
```

Drops every cached entry.

**Returns:** `void`

**Since:** 1.0.0

### `StorefrontCache::key()`

```php
public static function key( string $prefix, mixed $parts ): string
```

A stable key for what a value depends on.

| Parameter | Type | Description |
| --- | --- | --- |
| `$prefix` | `string` | What is cached, such as `facets`. |
| `$parts` | `mixed` | What the value depends on. |

**Returns:** `string`

**Since:** 1.0.0

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCache;

$counts = StorefrontCache::remember(
	StorefrontCache::key( 'brand-counts', [ 'category' => $categoryId ] ),
	fn (): array => $brands->countsFor( $categoryId ),
);
```

## StorefrontNavigation

`Support\StorefrontNavigation` builds the links the storefront layout shows. The header's store navigation is "Shop all", then the first `storefront.nav_categories` top-level categories, changed with the `ap.ecommerceStorefrontInertia.layout.navigation` filter. The footer has `shop`, `help` and `account` columns, changed with `ap.ecommerceStorefrontInertia.layout.footerLinks`. Links whose route isn't registered, links without a label or URL, links with an unsafe URL, and columns with no links are left out.

### `StorefrontNavigation::header()`

```php
public static function header(): array
```

The header's store navigation; the link for the page the shopper is on is `current`.

**Returns:** `array<int, array{label: string, url: string, current: bool}>`

**Since:** 1.0.0

### `StorefrontNavigation::footer()`

```php
public static function footer(): array
```

The footer's link columns.

**Returns:** `array<string, array{title: string, links: array<int, array{label: string, url: string}>}>`

**Since:** 1.0.0

### `StorefrontNavigation::mark()`

```php
public static function mark( string $name ): string
```

The store's mark: the first letters of the first two words of its name that start with a letter or number ("Field & Kiln" is "FK").

| Parameter | Type | Description |
| --- | --- | --- |
| `$name` | `string` | The store name. |

**Returns:** `string`

**Since:** 1.0.0

## Inertia

Page names, the presenters that build props typed in `-core`, and the storefront's middleware.

## Pages

`ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Pages` holds the stack-neutral names of the storefront's Inertia pages. Every name is `EcommerceStorefront/` followed by the screen's path, mirroring the ecommerce-storefront-livewire component it ports (`Livewire\Catalog\Index` becomes `EcommerceStorefront/Catalog/Index`). The names carry no file extension or stack, so one controller serves both the React and Vue packages, each of which resolves them to its own components. Guide: [Pages](../frontend/pages.md).

| Constant | Value | Screen |
| --- | --- | --- |
| `PREFIX` | `EcommerceStorefront/` | The prefix every storefront page name starts with |
| `CATALOG_INDEX` | `EcommerceStorefront/Catalog/Index` | The catalog (all products) |
| `CATALOG_CATEGORY_SHOW` | `EcommerceStorefront/Catalog/CategoryShow` | A category page |
| `CATALOG_TAG_SHOW` | `EcommerceStorefront/Catalog/TagShow` | A tag page |
| `SEARCH_INDEX` | `EcommerceStorefront/Search/Index` | The search page |
| `PRODUCT_SHOW` | `EcommerceStorefront/Product/Show` | A product's page |
| `CART_INDEX` | `EcommerceStorefront/Cart/Index` | The cart page |
| `CHECKOUT_INDEX` | `EcommerceStorefront/Checkout/Index` | The checkout (both layouts) |
| `ORDER_CONFIRMATION` | `EcommerceStorefront/Order/Confirmation` | The order confirmation page |
| `ORDER_LOOKUP` | `EcommerceStorefront/Order/Lookup` | The guest order lookup |
| `ACCOUNT_ORDER_SHOW` | `EcommerceStorefront/Account/OrderShow` | One order's details: the account order page, and the read-only guest order view a signed link opens |
| `ACCOUNT_DASHBOARD` | `EcommerceStorefront/Account/Dashboard` | The account dashboard |
| `ACCOUNT_ORDERS` | `EcommerceStorefront/Account/Orders` | The shopper's order history |
| `ACCOUNT_ADDRESSES` | `EcommerceStorefront/Account/Addresses` | The shopper's address book |
| `ACCOUNT_DOWNLOADS` | `EcommerceStorefront/Account/Downloads` | The shopper's downloads and license keys |
| `ACCOUNT_PROFILE` | `EcommerceStorefront/Account/Profile` | The shopper's profile and notification preferences |
| `ACCOUNT_CLAIM` | `EcommerceStorefront/Account/Claim` | Claiming guest orders |

### `Pages::isStorefrontPage()`

```php
public static function isStorefrontPage( string $name ): bool
```

Whether a page name belongs to the storefront.

| Parameter | Type | Description |
| --- | --- | --- |
| `$name` | `string` | The page name. |

**Returns:** `bool`

**Since:** 1.0.0

## Prop presenters

These presenters under `Inertia\Presenters\` build the props of the storefront's shared components (money, prices, product cards, stock, ratings and addresses), matching their `-core` types. A satellite page or section can send the same data the built-in pages do, and the React and Vue components render it the same way. They are final classes with static methods. The package's other presenters build the built-in pages' props; they are listed under [Screen helpers](#screen-helpers).

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\MoneyPresenter;
use ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\ProductCardPresenter;

$props = [
	'balance'  => MoneyPresenter::present( 2500, 'USD' ),
	'products' => $products->map( fn ( $product ): array => ProductCardPresenter::present( $product ) )->all(),
];
```

### `MoneyPresenter::present()`

```php
public static function present( ?int $amount, ?string $currency = null, ?string $locale = null, ?int $equivalent = null, ?string $equivalentCurrency = null ): array
```

An amount as a `StorefrontMoney` prop, formatted with the engine's `MoneyFormatter`. A negative amount is split into its sign and `magnitude`, so the page can print a true minus sign (`MoneyPresenter::MINUS`, U+2212). A missing amount has every field `null` except `currency`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$amount` | `int\|null` | The amount in minor units; `null` for "no amount". |
| `$currency` | `string\|null` | The ISO 4217 code; the store's base currency when `null`. |
| `$locale` | `string\|null` | The display locale; the app locale when `null`. |
| `$equivalent` | `int\|null` | The same amount in `$equivalentCurrency`, in its minor units, shown as "≈ $28.00". |
| `$equivalentCurrency` | `string\|null` | The equivalent's currency; the store's base currency when `null`. |

**Returns:** `array{amount: int|null, currency: string, formatted: string|null, magnitude: string|null, negative: bool, equivalent: string|null}`

**Since:** 1.0.0

### `PricePresenter::present()`

```php
public static function present( ?DisplayPrice $price, bool $showTax = true, ?string $locale = null ): array
```

The engine's `DisplayPrice` as a `StorefrontPrice` prop. `kind` is `unavailable`, `range` (a variable product's `min` to `max`), `sale` (`amount` with the struck-through `was` and `percentOff`), `free` or `regular`. `taxNote` is "incl. VAT" or "excl. VAT" when the price has a tax label.

| Parameter | Type | Description |
| --- | --- | --- |
| `$price` | `DisplayPrice\|null` | The display price; `null` when unavailable. |
| `$showTax` | `bool` | Whether to add the tax note. |
| `$locale` | `string\|null` | The display locale; the app locale when `null`. |

**Returns:** `array{kind: string, amount: string|null, was: string|null, min: string|null, max: string|null, onSale: bool, percentOff: int|null, taxNote: string|null, currency: string|null}`

**Since:** 1.0.0

### `PricePresenter::percentOff()`

```php
public static function percentOff( DisplayPrice $price ): ?int
```

The whole-percent discount of a sale price, or `null` when it rounds to zero or there is no compare-at price above it.

| Parameter | Type | Description |
| --- | --- | --- |
| `$price` | `DisplayPrice` | The price. |

**Returns:** `int|null`

**Since:** 1.0.0

### `PricePresenter::taxNote()`

```php
public static function taxNote( DisplayPrice $price ): ?string
```

"incl. :label" or "excl. :label", or `null` without a tax label.

| Parameter | Type | Description |
| --- | --- | --- |
| `$price` | `DisplayPrice` | The price. |

**Returns:** `string|null`

**Since:** 1.0.0

### `ProductCardPresenter::present()`

```php
public static function present( Product $product, ?string $currency = null, ?DisplayPrice $price = null, ?StockStatus $stock = null, bool $quickAdd = true, int $headingLevel = 3 ): array
```

A product tile for listings, grids and related products, as a `StorefrontProductCard` prop. The fields go through the `ap.ecommerceStorefrontInertia.catalog.productCard` filter (`ProductCardPresenter::FILTER`) first, then the price, stock, rating, image size and call to action (`add`, `options`, `sold_out` or `null`) are presented. `IMAGE_SIZE` (600) is the size a card reserves for an image with no intrinsic size.

| Parameter | Type | Description |
| --- | --- | --- |
| `$product` | `Product` | The product. |
| `$currency` | `string\|null` | The display currency; the shopper's when `null`. |
| `$price` | `DisplayPrice\|null` | A price already resolved (listings resolve them in bulk). |
| `$stock` | `StockStatus\|null` | A stock status already resolved. |
| `$quickAdd` | `bool` | Offer quick add, "Choose options" or "Sold out". |
| `$headingLevel` | `int` | The name's heading level, 2 to 6. |

**Returns:** `array<string, mixed>`, a `StorefrontProductCard`.

**Since:** 1.0.0

### `ProductCardPresenter::fields()`

```php
public static function fields( Product $product, ?string $currency = null, ?DisplayPrice $price = null, ?StockStatus $stock = null, bool $quickAdd = true, int $headingLevel = 3 ): array
```

The card's filtered fields, in the Livewire card's shape (`id`, `name`, `url`, `image`, `category`, `price`, `stock`, `rating`, `reviews`, `reviews_url`, `quick_add`, `badges`, `actions`, `heading_level`). Parameters as for `present()`.

**Returns:** `array<string, mixed>`

**Since:** 1.0.0

### `ProductCardPresenter::relations()`

```php
public static function relations(): array
```

The relations a listing should eager load for its cards. Load them, and preload the images with `ProductImages::preloadCards()`, to avoid N+1 queries.

**Returns:** `array<int, string>`

**Since:** 1.0.0

### `ProductCardPresenter::quickAddable()`

```php
public static function quickAddable( Product $product ): bool
```

Whether the product can be added straight from a card: a simple product whose type package is installed.

| Parameter | Type | Description |
| --- | --- | --- |
| `$product` | `Product` | The product. |

**Returns:** `bool`

**Since:** 1.0.0

### `StockStatusPresenter::present()`

```php
public static function present( StockStatus|Product|ProductVariant|null $stock, ?bool $showCount = null ): array
```

Stock as a `StorefrontStockStatus` prop: the engine status, its label ("In stock", "Low stock" or "Only 3 left", "Available on backorder", "Out of stock"), the icon and color from `STATES`, and whether it can be added to the cart.

| Parameter | Type | Description |
| --- | --- | --- |
| `$stock` | `StockStatus\|Product\|ProductVariant\|null` | The status, or what to read it from; `null` is in stock. |
| `$showCount` | `bool\|null` | Say "Only 3 left"; `catalog.show_stock_count` when `null`. |

**Returns:** `array{status: string, quantity: int|null, label: string, icon: string, color: string, purchasable: bool}`

**Since:** 1.0.0

### `StockStatusPresenter::status()`

```php
public static function status( StockStatus|Product|ProductVariant|null $stock ): StockStatus
```

The engine status for a product, a variant or a status.

| Parameter | Type | Description |
| --- | --- | --- |
| `$stock` | `StockStatus\|Product\|ProductVariant\|null` | The status, or what to read it from. |

**Returns:** `StockStatus`

**Since:** 1.0.0

### `StockStatusPresenter::label()`

```php
public static function label( StockStatus $status, bool $showCount ): string
```

The status's label.

| Parameter | Type | Description |
| --- | --- | --- |
| `$status` | `StockStatus` | The status. |
| `$showCount` | `bool` | Say "Only 3 left" when the quantity is known. |

**Returns:** `string`

**Since:** 1.0.0

### `RatingSummaryPresenter::present()`

```php
public static function present( int|float|null $rating, ?int $count, ?string $href = null ): array
```

A rating as a `StorefrontRatingSummary` prop: the average (clamped to 0 to 5), the stars to fill, the review count and its text, the spoken label ("Rated 4.5 out of 5, 12 reviews") and a safe link to the reviews.

| Parameter | Type | Description |
| --- | --- | --- |
| `$rating` | `float\|int\|null` | The average rating, 0 to 5. |
| `$count` | `int\|null` | The number of reviews. |
| `$href` | `string\|null` | Where the summary links, when safe. |

**Returns:** `array{rating: float, formatted: string, stars: int, starValue: float, count: int, countText: string, compactCount: string, spokenLabel: string, href: string|null}`

**Since:** 1.0.0

### `RatingSummaryPresenter::format()`

```php
public static function format( float $rating ): string
```

The rating to one decimal in the app locale ("4.5", "4,5", "4").

| Parameter | Type | Description |
| --- | --- | --- |
| `$rating` | `float` | The rating. |

**Returns:** `string`

**Since:** 1.0.0

### `AddressPresenter::present()`

```php
public static function present( mixed $address, bool $showPhone = true ): array
```

An address as a `StorefrontAddress` prop: display lines (name, company, street lines, "City, Region Postcode", the country's localized name) and the phone number. Takes an engine address model, an `Arrayable` or `JsonSerializable`, or an array; blank lines are left out.

| Parameter | Type | Description |
| --- | --- | --- |
| `$address` | `mixed` | The address. |
| `$showPhone` | `bool` | Include the phone number. |

**Returns:** `array{lines: array<int, string>, phone: string|null}`

**Since:** 1.0.0

### `AddressFormPresenter::present()`

```php
public static function present( ?string $country = null, bool $withName = true, bool $requireName = false ): array
```

An address form as a `StorefrontAddressForm` prop: the country list, the fields, and the country-specific parts from `format()`. The React and Vue forms fetch `format()` for a new country from the `address-format` JSON route. `AddressFormPresenter::FIELDS` lists the fields in order.

| Parameter | Type | Description |
| --- | --- | --- |
| `$country` | `string\|null` | The selected country (ISO 3166-1 alpha-2). |
| `$withName` | `bool` | Include the name, company and phone fields. |
| `$requireName` | `bool` | Require the first and last name. |

**Returns:** `array{countries: array<int, array{value: string, label: string}>, fields: array<int, array{name: string, label: string, autocomplete: string, required: bool, wide: bool}>, format: array<string, mixed>}`

**Since:** 1.0.0

### `AddressFormPresenter::fields()`

```php
public static function fields( bool $withName = true, bool $requireName = false ): array
```

The fields every country shares.

| Parameter | Type | Description |
| --- | --- | --- |
| `$withName` | `bool` | Include the name, company and phone fields. |
| `$requireName` | `bool` | Require the first and last name. |

**Returns:** `array<int, array{name: string, label: string, autocomplete: string, required: bool, wide: bool}>`

**Since:** 1.0.0

### `AddressFormPresenter::format()`

```php
public static function format( ?string $country ): array
```

The country-specific parts: the regions to pick from (empty means a free-text, optional field), the region and postcode labels, whether a postcode is required, and its hint.

| Parameter | Type | Description |
| --- | --- | --- |
| `$country` | `string\|null` | ISO 3166-1 alpha-2 code. |

**Returns:** `array{country: string|null, regions: array<int, array{value: string, label: string}>, regionLabel: string, postcodeLabel: string, postcodeRequired: bool, postcodeHint: string|null}`

**Since:** 1.0.0

## Middleware

Every storefront and account route runs its group's middleware and then `HandleStorefrontInertiaRequests` (see [`StorefrontRoutes::middleware()`](#storefrontroutesmiddleware)). Add it to your own storefront routes to render into the storefront's root view with its shared props. The package registers it under an alias, but its own routes name it by class; do the same. See [Routes](routes.md) for where each middleware runs.

| Class | Alias constant | Alias | What it does |
| --- | --- | --- | --- |
| `Http\Middleware\HandleStorefrontInertiaRequests` | `ALIAS` | `ecommerce-storefront.inertia` | Extends Inertia's middleware: renders storefront pages into the storefront's root view (`inertia.root_view`), shares the `ecommerceStorefront` prop, the optional `ecommerceStorefrontCart` prop and the `ecommerceStorefrontTemplate` prop, and switches Inertia SSR off for the request when the storefront opts out. |
| `Http\Middleware\RedirectInvalidDownloadSignature` | None | None | Checks a download link's signature like Laravel's `ValidateSignature`, but sends a shopper whose link expired or was altered back to the downloads page with a toast. When the downloads page isn't registered, it answers 403. |

Public methods:

| Method | Description |
| --- | --- |
| `HandleStorefrontInertiaRequests::handle( Request $request, Closure $next ): mixed` | Handles the request; with `inertia.ssr` off in the storefront config, Inertia's `inertia.ssr.enabled` is switched off while the page renders and put back afterwards. |
| `HandleStorefrontInertiaRequests::rootView( Request $request ): string` | The root view storefront pages render into. |
| `HandleStorefrontInertiaRequests::share( Request $request ): array` | The props shared with every storefront page: the host's, plus `ecommerceStorefront` from [`SharedProps::resolve()`](#sharedpropsresolve), `ecommerceStorefrontCart` from `CartDrawerPresenter::prop()` and `ecommerceStorefrontTemplate` from [`StorefrontTemplates::prop()`](#storefronttemplatesprop). |
| `RedirectInvalidDownloadSignature::handle( Request $request, Closure $next, mixed ...$args ): Response` | Handles the request. `$args` are `relative` and ignored parameters, as `ValidateSignature` takes them. Throws `InvalidSignatureException` when the downloads page isn't registered. |

```php
use App\Http\Controllers\WishlistController;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use Illuminate\Support\Facades\Route;

Route::middleware( StorefrontRoutes::middleware() )
	->prefix( StorefrontRoutes::pathPrefix() )
	->get( 'wishlist', [ WishlistController::class, 'show' ] )
	->name( 'wishlist' );
```

## Service provider

`ArtisanPackUI\EcommerceStorefrontInertia\EcommerceStorefrontInertiaServiceProvider` registers the package with the engine's `SatelliteRegistry` first. When the satellite has been uninstalled, nothing else is wired: no views, routes, commands or hooks. `register()` merges the config, binds `StorefrontCart`, `CategoryPaths`, `StorefrontContext` and `StorefrontSeo` per request and the two registries as singletons, and loads the JSON translations. `boot()` registers the publish tags, views, command, routes (unless cached or `storefront.routes_enabled` is false), cache invalidation, the listing filter that hides products of uninstalled types, the purchase forms, the payment drivers, the checkout settings, the marketing consent listener, the guest order link (`checkout.order_view_url`, unless the host set one) and the visual-editor blocks.

## Service provider constants

| Constant | Value | Meaning |
| --- | --- | --- |
| `VERSION` | `1.0.0` | The version reported to the engine. The Composer package and the `-core`, `-react` and `-vue` npm packages share it. |
| `PACKAGE_NAME` | `artisanpack-ui/ecommerce-storefront-inertia` | The Composer package name |
| `CONFIG_KEY` | `artisanpack.ecommerce-storefront-inertia` | The config key (see [Configuration](configuration.md)) |
| `VIEW_NAMESPACE` | `ecommerce-storefront-inertia` | The view namespace |
| `LANG_NAMESPACE` | `ecommerce-storefront` | The folder under `lang/vendor` a host's translation overrides live in. Shared with ecommerce-storefront-livewire, so one set of overrides serves both storefronts. |
| `PRODUCT_FORMS` | See below | The built-in purchase forms, as `type => form class` |

Built-in purchase forms:

| Type | Form class |
| --- | --- |
| `simple` | `SimpleForm` |
| `variable` | `VariableForm` |
| `grouped` | `GroupedForm` |
| `bundled` | `BundledForm` |
| `digital` | `DigitalForm` |
| `options` | `OptionsForm` |

### `EcommerceStorefrontInertiaServiceProvider::satelliteDescriptor()`

```php
public static function satelliteDescriptor(): array
```

The descriptor this package registers with the engine's `SatelliteRegistry`. The storefront owns no tables, columns, migrations, meta namespaces or product types, so it ships no uninstaller.

**Returns:** `array<string, mixed>`: `package_name`, `version`, `label` ("Storefront (Inertia)"), `migration_paths` (empty), `config_keys` (`[ 'artisanpack.ecommerce-storefront-inertia' ]`), `meta_namespaces`, `tables`, `columns` and `product_types` (all empty).

**Since:** 1.0.0

## Testing

A helper for your own feature tests and stories.

## DemoStore

`ArtisanPackUI\EcommerceStorefrontInertia\Testing\DemoStore` seeds the same small demo store every time: it runs the engine's `ecommerce:seed-demo` with a fixed size and random seed, the store ecommerce-storefront-livewire's browser suite uses. The package's feature tests, the React and Vue stories and the cross-stack parity checks all seed it, so a page shows the same products in every stack.

| Constant | Value | Meaning |
| --- | --- | --- |
| `OPTIONS` | `[ '--products' => 12, '--orders' => 5, '--seed' => 44, '--force' => true ]` | The `ecommerce:seed-demo` options |

### `DemoStore::seed()`

```php
public static function seed( bool $fresh = false ): void
```

Seeds the demo store into an empty store.

| Parameter | Type | Description |
| --- | --- | --- |
| `$fresh` | `bool` | Empty the engine's tables first. |

**Returns:** `void`. Throws `RuntimeException` when the seeder fails.

**Since:** 1.0.0

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Testing\DemoStore;

beforeEach( function (): void {
	DemoStore::seed( fresh: true );
} );
```

## Screen helpers

These public classes hold the logic of particular built-in pages. They are public and stable, but most apps never call them; they're listed so nothing public goes undocumented. Every method is static unless marked "instance", and every entry is **Since:** 1.0.0.

### Layout and navigation presenters

| Method | Description |
| --- | --- |
| `LayoutPresenter::present( ?Authenticatable $user ): array` | The layout keys of the `ecommerceStorefront` shared prop: `store`, `navigation`, `footer`, `headerActions`, `account`, `auth`, `search`, `cart`, `cartMerge` and `currency`. |
| `LayoutPresenter::headerActions(): array` | The header actions as `{ key, component }`, after the `ap.ecommerceStorefrontInertia.header.actions` filter (`LayoutPresenter::HEADER_ACTIONS_FILTER`). `HEADER_ACTIONS` is the default, `currency`, `account` and `cart`; each component is a `headerActions` client registry key. |
| `LayoutPresenter::account( ?Authenticatable $user ): ?array` | The header's account link `{ url, label, signedIn }`: the account dashboard, else the host's sign-in route; `null` when that isn't registered. |
| `LayoutPresenter::auth(): array` | The host's `login`, `register`, `logout`, `profile` and `password` URLs from `auth.*`, `null` for any not registered. |
| `CurrencySwitcherPresenter::present(): array` | The currency switcher: `current`, `show` (only with more than one currency), `items` and the `currency` route `url`. |
| `CartMergePresenter::present( ?Authenticatable $user ): ?array` | The cart merge prompt (`guestCurrency`, `accountCurrency`, `url`, `choices`) while a signed-in shopper's carts in different currencies wait to be combined, else `null`. |
| `AccountShellPresenter::present( string $title, ?Authenticatable $user ): array` | The account shell: `title`, `shopper`, `entries` and `signOutUrl`. |
| `AccountShellPresenter::entries( ?Authenticatable $user ): array` | The account navigation: the registered core pages (`CORE_ENTRIES`: `dashboard`, `orders.index`, `addresses`, `downloads`, `profile`, `claim`, at positions 10 to 60) plus the engine's `AccountMenuRegistry` entries, sorted by position. Engine entries for pages the storefront provides (`ENGINE_CORE_ENTRIES`) are left out. |
| `AccountShellPresenter::shopper( ?Authenticatable $user ): ?array` | Who is signed in: `name`, `email` and up to two `initials`. |

### Catalog and search

| Method | Description |
| --- | --- |
| `Catalog\CatalogListing::__construct( array $scope = [], array $query = [] )` | Instance. Builds a product listing from a scope (`category`, `tag`, `featured`, `ids`, `heading`, `filterable`) and the request's query string, normalizing anything malformed to the defaults. Its query-string state is in public properties (`$sort`, `$perPage`, `$categoryFilter`, `$tagFilter`, `$priceMin`, `$priceMax`, `$priceCurrency`, `$attributeFilters`, `$inStock`, `$onSale`, `$minRating`, `$extraFilters`). Constants: `MAX_ATTRIBUTE_FILTERS` (20), `MAX_ATTRIBUTE_VALUES` (50). |
| `CatalogListing::props(): array` | Instance. The `listing` prop (`StorefrontCatalogListing`): the products, sorts, filters with facet counts, active filters and pagination. Sorts run through `ap.ecommerceStorefrontInertia.catalog.sorts` and filter groups through `ap.ecommerceStorefrontInertia.catalog.filters`. |
| `CatalogListing::state(): array` | Instance. The normalized query-string state, defaults left out. |
| `CatalogListing::pagination( LengthAwarePaginator $paginator ): array` | Pagination meta: `currentPage`, `lastPage`, `perPage`, `total`, `from`, `to`, `prevUrl`, `nextUrl`. |
| `Catalog\SearchListing::__construct( array $scope = [], array $query = [] )` | Instance. A `CatalogListing` for the search page, with the term in `$q`. Constants: `MAX_TERM_LENGTH` (200), `MAX_RESULTS` (10000). |
| `SearchListing::props(): array` | Instance. The search page's props (`StorefrontSearchListing`): the listing's plus the term, the "Did you mean" links, the results label, the empty state and the term's validation error. |
| `SearchListing::state(): array` | Instance. The term, then the catalog's state. |
| `SearchListing::normalizeTerm( string $term ): string` | Trims a term and drops control characters. |
| `Catalog\CatalogPagePresenter::catalog(): array` | The catalog page's header: `title`, `description`, `breadcrumbs`. |
| `CatalogPagePresenter::category( ProductCategory $category ): array` | A category page's header, with its cleaned description, image and sub-categories. |
| `CatalogPagePresenter::tag( ProductTag $tag ): array` | A tag page's header: `id`, `name`, `breadcrumbs`. |
| `Catalog\HeaderSearchPresenter::present( mixed $term ): array` | The header search suggestions for a term: `state`, `products`, `categories`, `total` and the search links. `MIN_LENGTH` (2) is the shortest term looked up, `LIMIT` (5) the most products and categories. |
| `HeaderSearchPresenter::highlight( string $text, string $term ): array` | Text split into `{ text, match }` pieces, so the client can mark matches without HTML. |
| `Catalog\ProductGridPresenter::present( array $options = [] ): array` | A fixed grid of product cards for blocks and patterns. Options: `source` (one of `SOURCES`: `newest`, `featured`, `on_sale`, `category`, `tag`, `hand_picked`), `category`, `tag`, `ids`, `sort` (one of `SORTS`: `newest`, `price`, `-price`, `popularity`, `rating`, `name`), `limit` (default 8, at most `MAX_LIMIT`, 24), `columns` (default 4), `showPrice`, `showRating`, `showAddToCart` and `heading`. |
| `CategoryGridPresenter::present( string\|int\|null $parent = null, int $limit = 6, int $columns = 3, bool $showCounts = true, bool $showImages = true, ?string $heading = null ): array` | A category grid's tiles with URL, image and product count. `MAX_LIMIT` is 24. |
| `PriceRangePresenter::present( int $min, int $max, string $currency, int $step = 100, ?int $from = null, ?int $to = null ): array` | The price filter's bounds, step, chosen range and how to show them (`decimals`, `divisor`, `symbol`). |
| `OptionsPresenter::swatches( array $options ): array` | Swatch options (`StorefrontSwatchOption`), with each swatch made safe. |
| `OptionsPresenter::swatch( mixed $swatch ): array` | A stored swatch as `{ color, image }`: a hex color or a safe image URL; anything else is dropped. |
| `OptionsPresenter::chosenLabel( array $swatches ): ?string` | The label of the selected swatch, or `null`. |
| `OptionsPresenter::choiceCards( array $options ): array` | Choice card options (`StorefrontChoiceCardOption`). |
| `OptionsPresenter::selectOptions( array $options, string $valueKey = 'id', string $labelKey = 'name' ): array` | Select options (`StorefrontSelectOption`). |

### Product page

| Method | Description |
| --- | --- |
| `ProductPagePresenter::present( Product $product, Request $request ): array` | The product page's props (`ProductShowPageProps`). |
| `ProductPagePresenter::defaultSections(): array` | The default sections below the summary, by key: `component`, `position` and `params`. |
| `ProductPagePresenter::sections( Product $product, Request $request ): array` | The sections after the `product.sections` filter, as `{ key, component, props }` in position order. Constants: `REVIEWS_SECTION` (`reviews`), `RELATED_SECTION` (`related-products`), both `productSections` client registry keys. |
| `ProductPagePresenter::related( Product $product, array $sections ): array` | The related-products sections' suggestions, by section key (the deferred `relatedProducts` prop). |
| `ProductPagePresenter::soldOut( Product $product, ?ProductVariant $variant, ?PurchaseForm $form, array $state = [] ): ?array` | The sold-out notice's client component (`product.soldOut` filter; `SOLD_OUT` is `sold-out`), or `null`. The default is left out while the form offers its "Notify me" signup for `$state`. |
| `ProductPagePresenter::showsReviews( Product $product ): bool` | Whether the page shows the reviews section, the only place shoppers can file a review. |
| `ProductPagePresenter::find( string $slug ): ?Product` | The visible product for a slug, or `null`. |
| `ProductPagePresenter::variant( Product $product, mixed $value ): ?ProductVariant` | A variant of the product from the query string, or `null`. |
| `GalleryPresenter::present( array $images, string $name, int $active = 0, string $thumbnails = 'bottom', bool $zoom = true ): array` | A product gallery (`StorefrontGallery`). `THUMBNAIL_POSITIONS` is `bottom`, `start`, `end`, `none`. |
| `ReviewsPresenter::present( Product $product, Request $request, ?int $perPage = null ): array` | The reviews section: the histogram, one page of approved reviews and whether the shopper may write one. Constants: `PAGE_NAME` (`reviews-page`), `RATING_PARAMETER` (`review-rating`), `CUSTOMER_UNAVAILABLE` (`customer-unavailable`). |
| `ReviewsPresenter::eligibility( Product $product ): ReviewEligibility` | Whether the shopper may review the product, and why not. |
| `ReviewsPresenter::reasonMessage( string $reason ): string` | The message for an eligibility reason. |
| `ReviewsPresenter::normalizedRating( mixed $value ): ?int` | A rating of 1 to 5 from the query string, or `null`. |
| `ReviewsPresenter::perPage(): int` | Reviews per page (`reviews.per_page`, 1 to 50). |
| `RelatedProductsPresenter::present( Product $product, string $type = ProductRelation::RELATED, ?int $limit = null, ?string $heading = null, int $columns = 4 ): array` | One kind of suggestion (related, upsell, cross-sell) as product cards. |
| `RelatedProductsPresenter::forCart( ?Cart $cart, ?int $limit = null, ?string $heading = null, int $columns = 4 ): array` | The cart's cross-sells ("Complete your order"). |
| `RelatedProductsPresenter::heading( string $type ): string` | The default heading of a kind of suggestion. |
| `RecentlyViewedPresenter::present( ?Product $product = null, int $limit = 4, int $columns = 4, ?string $heading = null ): array` | The shopper's recently viewed products, from the `ap.ecommerceStorefrontInertia.recentlyViewed.productIds` filter the ecommerce-recently-viewed satellite (`SATELLITE`) answers. `MAX_IDS` is 50. |

### Cart

| Method | Description |
| --- | --- |
| `CartPresenter::summary( ?Cart $cart ): array` | Everything the cart screens show: `lines`, `count`, `totals`, `coupon`, `requiresShipping` and `checkoutBlocked` (`short`, `unsellable` or `null`). |
| `CartPresenter::lines( Cart $cart ): array` | The cart's lines, oldest first, each with `unsellable` and `short`. |
| `CartPresenter::totals( Cart $cart ): array` | The subtotal, discounts, shipping, tax and total, as `StorefrontMoney`. |
| `CartPresenter::freeShipping( Cart $cart ): ?array` | The drawer's free-shipping meter (`unlocked`, `remaining`, `percent`), or `null`. |
| `CartPresenter::chosenRate( ?Cart $cart ): ?array` | The shipping rate chosen for the cart, with its `destination`. |
| `CartPresenter::appliedCoupon( Cart $cart ): ?string` | The applied coupon code. |
| `CartPresenter::requiresShipping( Cart $cart ): bool` | Whether anything in the cart ships; a failing check counts as shipping. |
| `CartPresenter::availability( CartItem $item, array $visible, ?Cart $cart = null ): array` | Why a line can't be bought (`reason`), and whether it only asks for more than the stock left (`short`). |
| `CartPagePresenter::present( ?Cart $cart, array $options = [] ): array` | The cart page's props (`CartIndexProps`). Options: `showCrossSells`, `showCoupon`, `showTitle`. |
| `CartPagePresenter::estimate( ?Cart $cart ): array` | The shipping estimate's starting state. |
| `CartPagePresenter::sections( ?Cart $cart, bool $showCrossSells = true ): array` | The sections below the cart after the `ap.ecommerceStorefrontInertia.cart.sections` filter (`SECTIONS_FILTER`), as `{ key, component, props }`. `RELATED_SECTION` is the `related-products` `cartSections` key. |
| `CartPagePresenter::related( ?Cart $cart, array $sections ): array` | The related-products sections' suggestions, by section key. |
| `CartDrawerPresenter::prop(): mixed` | The optional `ecommerceStorefrontCart` shared prop (`CartDrawerPresenter::PROP`): loaded with the page when the drawer is about to open, else only on a partial reload that asks for it. |
| `CartDrawerPresenter::present(): array` | The drawer's contents: the cart summary, the free-shipping meter, footer links and the feedback of the last change. |

### Checkout

| Method | Description |
| --- | --- |
| `CheckoutFlow::__construct( StorefrontCart $carts )` | Instance. The checkout on the engine's `CheckoutService`; one instance serves one request. Resolve it from the container. |
| `CheckoutFlow::mount( mixed $requested ): void` | Instance. Opens the checkout at the requested `step` (or the furthest reachable one). |
| `CheckoutFlow::saveContact( string $email, bool $consent ): void` | Instance. Saves the contact step. |
| `CheckoutFlow::saveAddress( array $input ): void` | Instance. Saves the address step (`shipping`, `billing`, `billing_same_as_shipping`, `saved_shipping`, `saved_billing`, `save_to_address_book`). |
| `CheckoutFlow::chooseRate( string $rate ): void` | Instance. Chooses a quoted shipping rate as soon as the shopper picks it. |
| `CheckoutFlow::saveShipping( string $rate ): void` | Instance. Saves the shipping step. |
| `CheckoutFlow::stepCompleted( string $step ): void` | Instance. Moves on once a satellite step reports it is done (and its `complete` callable agrees). |
| `CheckoutFlow::saveReview( array $input ): void` | Instance. Saves the review step (`note`, `accept_terms`, `create_account`, `password`). |
| `CheckoutFlow::chooseGateway( string $gateway ): void` | Instance. Sets up the payment with a gateway. |
| `CheckoutFlow::paymentConfirmed( string $reference, string $token ): void` | Instance. Places the order once the driver reports the payment confirmed and the gateway agrees. |
| `CheckoutFlow::paymentFailed(): void` | Instance. Handles a failed payment the driver reported. |
| `CheckoutFlow::placeOrder( string $token ): void` | Instance. Places an order that needs no payment, or whose payment is already confirmed. |
| `CheckoutFlow::stillPayable( string $reference ): ?bool` | Instance. Whether a payment session still pays for the order being placed; `null` when throttled. |
| `CheckoutFlow::step(): string` | Instance. The step to show. |
| `CheckoutFlow::errors(): array` | Instance. Problems, keyed by field. |
| `CheckoutFlow::redirect(): ?string` | Instance. Where to send the shopper instead of the checkout. |
| `CheckoutFlow::wasThrottled(): bool` | Instance. Whether the last rate-limited call was throttled. |
| `CheckoutFlow::flashAnnouncement(): void` | Instance. Keeps the live-region message for the next page. |
| `CheckoutFlow::state(): array` | Instance. What the page shows. |
| `CheckoutPagePresenter::present( CheckoutFlow $flow ): array` | The checkout page's props from a mounted flow: `layout`, `step`, `steps`, `status`, `forms`, `address`, `shipping`, `review`, `payment`, `summary`, `problems`, `errorLabels` and `urls`. |
| `CheckoutPagePresenter::paymentMethods( array $gateways ): array` | The payment step's cards, with the description and icon from `ap.ecommerceStorefrontInertia.checkout.paymentMethod`. |
| `CheckoutPagePresenter::errorLabels(): array` | Readable names for the error summary's fields. |
| `CheckoutPagePresenter::urls(): array` | Where the checkout posts, and the pages it links to. |
| `CheckoutSession::rememberCart( Cart $cart ): void` | Remembers the cart the checkout started with. |
| `CheckoutSession::cartId(): ?int` | The cart the checkout started with, or the one reviewed. |
| `CheckoutSession::rememberReview( Cart $cart, string $note, bool $terms, ?string $password ): void` | Keeps what the shopper reviewed (the password encrypted). |
| `CheckoutSession::reviewed( Cart $cart ): ?array` | The review for a cart, password decrypted. |
| `CheckoutSession::storedReview(): ?array` | The review in the session, unless older than an action token lives. |
| `CheckoutSession::forgetReview(): void` | Forgets the review. |
| `CheckoutSession::confirm( Cart $cart, string $reference ): void` | Records a confirmed payment for the cart's current total. |
| `CheckoutSession::confirmed( Cart $cart ): ?array` | The confirmed payment (`reference`, `total`). |
| `CheckoutSession::forgetConfirmed(): void` | Drops the confirmed payment. |
| `CheckoutSession::returnConfirmed( string $reference, int $total ): void` | Leaves a payment the return route found confirmed. |
| `CheckoutSession::returned(): ?array` | Takes that payment, once. |
| `CheckoutSession::completeStep( Cart $cart, string $step ): void` | Records a completed satellite step. |
| `CheckoutSession::completedSteps( Cart $cart ): array` | The satellite steps completed for a cart. |
| `CheckoutSession::hideGateway( Cart $cart, string $key ): void` | Hides a gateway whose payment UI can't be shown. |
| `CheckoutSession::hiddenGateways( Cart $cart ): array` | The gateways hidden for a cart. |
| `CheckoutSession::forget(): void` | Forgets the review and payment once the order is placed; the cart id stays. |
| `CheckoutPlacement::remember( Cart $cart, Order $order ): void` | Remembers an order placed whose payment isn't finished. |
| `CheckoutPlacement::current(): ?array` | The remembered `cart` and `order`, while the cart still became that order. |
| `CheckoutPlacement::forget(): void` | Forgets the remembered order. |
| `CheckoutPlacement::isPaid( Order $order ): bool` | Whether the order no longer needs paying. |
| `CheckoutPlacement::isHeld( Order $order ): bool` | Whether the order is held for the store's review (a confirmed fraud `challenge`, or `meta.payment_mismatch`). |
| `CheckoutPlacement::confirmationUrl( Order $order ): ?string` | The order's confirmation page, signed when needed; `null` when the routes are off. |
| `StrandedPayments::isStranded( ?PaymentSession $session, Cart $cart ): bool` | Whether a confirmed session doesn't pay for the cart as it is now. |
| `StrandedPayments::retrieve( string $gatewayKey, string $reference ): ?PaymentSession` | Asks the gateway for a session; `null` when unknown or unreachable. |
| `StrandedPayments::record( Cart $cart, string $gatewayKey, PaymentSession $session ): void` | Records a stranded payment: reports it, fires `ap.ecommerceStorefrontInertia.checkout.paymentMismatch`, and keeps it in the session. |
| `StrandedPayments::for( Cart $cart ): ?string` | The stranded payment's reference kept for a cart. |
| `StrandedPayments::remember( Cart $cart, string $gatewayKey, string $reference ): void` | Remembers a payment session the checkout showed (the last `SHOWN_LIMIT`, 10). |
| `StrandedPayments::shownGateway( Cart $cart, string $reference ): ?string` | The gateway of a session the checkout showed. |
| `StrandedPayments::title(): string` | What the shopper is told about a stranded payment. |
| `StrandedPayments::message(): string` | What the shopper is told to do about it. |
| `PaymentSessions::confirmedFor( PaymentSession $session, Cart $cart ): bool` | Whether a session is confirmed and for the cart's current total and currency. |

`CheckoutFlow` constants: `NOTE_MAX_LENGTH` (2000), `TOKEN_CONTEXT` (`checkout`), and the flash keys `PROBLEM_FLASH`, `PLACED_FLASH`, `ANNOUNCEMENT_FLASH` and `SHIPPING_NOTICE_FLASH`. `CheckoutSession` session keys: `CART_KEY`, `REVIEW_KEY`, `CONFIRMED_KEY`, `RETURNED_KEY`, `STEPS_KEY`, `HIDDEN_KEY`. `CheckoutPlacement`: `SESSION_KEY`, `PAYMENT_MISMATCH_META_KEY` (`payment_mismatch`). `StrandedPayments`: `SESSION_KEY`, `SHOWN_SESSION_KEY`.

### Orders

| Method | Description |
| --- | --- |
| `OrderPresenter::details( Order $order ): array` | What the shared order-details block draws: `id`, `number`, `date`, `status`, `email`, `customerNote`, `lines`, `itemCount`, `downloads`, the addresses, `paymentMethod` and `totals`. |
| `OrderPresenter::row( Order $order ): array` | An order as a list row: `id`, `number`, `date`, `status`, `color`, `total`, `items`, `url`. |
| `OrderPresenter::status( Order $order ): array` | The status badge: `key`, `label`, `color`, `icon`. |
| `OrderPresenter::statusLabel( Order $order ): string` | The status a shopper sees, after `ap.ecommerceStorefrontInertia.order.statusLabel`. |
| `OrderPresenter::statusColor( Order $order ): string` | The badge color: `info`, `success`, `warning`, `error` or `neutral`. |
| `OrderPresenter::statusIcon( Order $order ): string` | The badge icon. |
| `OrderPresenter::lines( Order $order ): array` | The order's lines, with their configuration summary and image. |
| `OrderPresenter::itemCount( Order $order ): int` | How many units the order holds. |
| `OrderPresenter::totals( Order $order ): array` | The order's totals, as `StorefrontMoney`. |
| `OrderPresenter::paymentMethod( Order $order ): ?string` | The name of the gateway that took the payment. |
| `OrderPresenter::date( Order $order ): string` | When the order was placed, in the shopper's locale. |
| `OrderPresenter::downloads( Order $order ): array` | The downloads the order unlocked: `id`, `name`, `remaining`, `expires`. |
| `OrderPresenter::shipments( Order $order ): array` | The order's shipments, with tracking links and steps. |
| `OrderPresenter::shipmentSteps( Order $order, Shipment $shipment ): array` | A shipment's four steps (Placed, Shipped, In transit, Delivered), each `complete`, `current`, `upcoming` or `error`. |
| `OrderPresenter::shipmentStatusLabel( string $status ): string` | A shipment status as the shopper reads it. |
| `OrderPresenter::refunds( Order $order ): array` | Refunds that went through or are pending. |
| `OrderPresenter::notes( Order $order ): array` | The notes the store shared with the shopper. |
| `OrderPresenter::accountOrderUrl( Order $order ): ?string` | The order's page in the account, when the routes are registered. |
| `OrderShowPresenter::present( Order $order, bool $readOnly ): array` | The `Account/OrderShow` page's props; read only for a signed guest link. |

### Addresses, money, display and formatting

| Method | Description |
| --- | --- |
| `AddressFormats::regions( ?string $country ): array` | The region options (`{ id, name }`) for a country, or `[]` when the region is typed freely. Runs through `ap.ecommerceStorefrontInertia.address.regions`. `REGIONS` holds the built-in lists. |
| `AddressFormats::regionName( ?string $country, string $code ): string` | A region code's name, or the code. |
| `AddressFormats::postcodeLabel( ?string $country ): string` | The postcode field's label. |
| `AddressFormats::postcodeHint( ?string $country ): ?string` | The postcode hint, from `POSTCODE_EXAMPLES` through `ap.ecommerceStorefrontInertia.address.postcodeExamples`. |
| `AddressFormats::postcodePattern( ?string $country ): ?string` | The PCRE postcode format from `POSTCODE_PATTERNS`, or `null`. |
| `AddressFormats::postcodeIsValid( ?string $country, string $postcode ): bool` | Whether a postcode is in the country's format. |
| `Countries::name( string $code, ?string $locale = null ): string` | A country's localized name, or the code. `Countries::CODES` lists the ISO 3166-1 alpha-2 codes. |
| `Countries::options( ?string $locale = null ): array` | Country options (`{ id, name }`) sorted by localized name. |
| `CurrencyNames::name( string $code, ?string $locale = null ): string` | A currency's localized name ("Euro"). |
| `CurrencyNames::symbol( string $code, ?string $locale = null ): ?string` | Its symbol ("€"), or `null` when it is just the code. |
| `CurrencyNames::label( string $code, ?string $locale = null ): string` | The switcher label: "Euro (EUR, €)". |
| `DisplayData::for( Product $product ): Product` | A copy of a product with its display relations loaded, so pricing many variants runs few queries. |
| `GridColumns::clamp( int $columns ): int` | A column count clamped to `MIN` (1) to `MAX` (6). |
| `LineSummaries::engineDescribes(): bool` | Whether the engine can describe line options (engine 1.4). |
| `LineSummaries::forCartItem( CartItem $item ): array` | A cart line's "Label: Value" summary. |
| `LineSummaries::forOrderItem( OrderItem $item ): array` | An order line's summary, from what was recorded when it was placed. |
| `SafeHtml::clean( ?string $html ): ?string` | Cleans store-owner HTML with `kses()` and the explicit `SafeHtml::CONFIG`, or `null` when nothing is left. |
| `SafeHtml::tag( string $element, array\|int $attributes = 0 ): string` | htmLawed's `hook_tag`: drops Alpine and Livewire directives and `is`, and adds `noopener` to targeted links. |
| `SafeUrl::href( ?string $url ): ?string` | The URL when it is safe for an `href` (relative, or one of `LINK_SCHEMES`: `http`, `https`, `mailto`, `tel`, `sms`), else `null`. |

### Images, categories and cart feedback

| Method | Description |
| --- | --- |
| `ProductImages::libraryInstalled(): bool` | Whether `artisanpack-ui/media-library` is installed. |
| `ProductImages::fake( ?bool $installed, ?Closure $lookup = null ): void` | Forces detection on or off for tests (`null` restores it), and optionally how media items are looked up. |
| `ProductImages::preload( iterable $mediaIds ): void` | Looks media items up in one query for the rest of the request. |
| `ProductImages::preloadCards( iterable $products ): void` | Preloads the media every card of the products may show. |
| `ProductImages::card( Product $product ): ?array` | The image a card shows: `url`, `srcset`, `alt`. Sizes: `CARD_SIZES`. |
| `ProductImages::gallery( Product $product ): array` | Every image the product page gallery shows, featured first. Sizes: `DETAIL_SIZES`. |
| `ProductImages::withVariants( Product $product ): array` | The gallery plus any variant images not already in it. |
| `ProductImages::media( ?int $mediaId, string $alt ): ?array` | One media-library image at product-page sizes. |
| `ProductImages::dimensions( ?array $image, int $width, int $height ): array` | The `width` and `height` an image reserves. |
| `ProductImages::safeUrl( mixed $url ): ?string` | An http(s) URL or same-origin root-relative path, or `null`. |
| `ProductImages::safeSrcset( mixed $srcset ): ?string` | A `srcset` whose every candidate is a safe URL, or `null`. |
| `CategoryPaths::__construct( CategoryTree $tree )` | Instance, bound per request; use `app( CategoryPaths::class )`. Reads the engine's cached category tree. |
| `CategoryPaths::nodes(): array` | Instance. Every category as a flat node, keyed by id, in tree order. |
| `CategoryPaths::node( int $id ): ?array` | Instance. One category's node. |
| `CategoryPaths::bySlug( string $slug ): ?array` | Instance. The category with a slug. |
| `CategoryPaths::ancestry( int $id ): array` | Instance. The category and its ancestors, root first. |
| `CategoryPaths::path( int $id ): ?string` | Instance. The canonical slug chain (`clothing/shirts`). |
| `CategoryPaths::url( int $id ): ?string` | Instance. The category page URL, when the routes are on. |
| `CategoryPaths::children( ?int $id ): array` | Instance. The direct sub-categories (the roots for `null`). |
| `CategoryPaths::descendants( ?int $id ): array` | Instance. Every category under one, with `depth` relative to it. |
| `CategoryPaths::subtreeTotals( array $counts ): array` | Instance. Each category's count plus those of every category under it. |
| `CartFeedback::announce( string $announcement ): void` | Flashes the cart's live-region announcement. |
| `CartFeedback::removed( ?array $line, string $name ): void` | Keeps a removed line for "Undo" and flashes its notice. |
| `CartFeedback::pullRemoved(): ?array` | Takes the line "Undo" restores out of the session. |
| `CartFeedback::keepRemoved( array $line ): void` | Puts a line back for "Undo" after a throttled restore. |
| `CartFeedback::restored( int $lineId ): void` | Flashes the id of the restored line, so focus can move to it. |
| `CartFeedback::current(): array` | The feedback the previous request flashed: `announcement`, `removedLine`, `restoredLineId`. |
| `ProductViewGuard::skipNext(): void` | Leaves the next product page load (a write's redirect back) out of `ap.ecommerce.product.viewed`. |
| `ProductViewGuard::shouldRecord( Request $request ): bool` | Whether a product page request records a view; partial reloads, prefetches, redirects back from writes and query-only visits don't. |
| `ProductViewGuard::isPrefetch( Request $request ): bool` | Whether the request is a browser prefetch (`Purpose` or `Sec-Purpose` contains `prefetch`). Prefetches record no product view and spend no download. |

`CartFeedback` constants: `REMOVED_LINE`, `FLASH`, `REMOVED_TOAST_ID` (`ecommerce-cart-line-removed`). `ProductViewGuard::SESSION_KEY` is `ecommerce-storefront-inertia.skip-product-view`.
