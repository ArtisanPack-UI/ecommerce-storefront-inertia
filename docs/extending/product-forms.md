---
title: Product Forms
menu_order: 30
meta_description: Add the purchase form for your own product type, with a PHP form class for props and cart lines and a React or Vue component.
---

# Product Forms

The product page shows a purchase form: the quantity, any choices the product needs and "Add to cart". Which form a product gets depends on its product type. A form has two halves that share one key, the product type key:

- **The server half** is a `ArtisanPackUI\EcommerceStorefrontInertia\Forms\PurchaseForm` subclass, registered in `ArtisanPackUI\EcommerceStorefrontInertia\Registries\ProductFormRegistry`. It builds the props the form draws and turns a submission into cart lines.
- **The client half** is a React or Vue component, registered under the same key in the `productForms` client registry.

The product page sends the form as `form: { component, props }` (`StorefrontPurchaseForm` in `-core`), where `component` is the key. A product with no form gets `form: null`, and the page says "This product can't be purchased online".

## Core forms

| Key | Class | For |
| --- | --- | --- |
| `simple` | `SimpleForm` | Simple products: a quantity and the button |
| `variable` | `VariableForm` | Variable products: the variation choices |
| `grouped` | `GroupedForm` | Grouped products: a quantity per child product |
| `bundled` | `BundledForm` | Bundles |
| `digital` | `DigitalForm` | Digital products |
| `options` | `OptionsForm` | Any product type with storefront options and no form of its own |

The classes are in `ArtisanPackUI\EcommerceStorefrontInertia\Forms`, and the list is `EcommerceStorefrontInertiaServiceProvider::PRODUCT_FORMS`. A product type that implements the engine's `ProvidesStorefrontOptions` and has no form of its own falls back to `options` (`ProductFormRegistry::OPTIONS_FORM`). A product of an installed type with no form (and no storefront options) gets `form: null`. A product whose type package is uninstalled never reaches the form: `ProductPagePresenter::find()` rejects it, so its product page returns 404.

## Server registry

```php
public function register( string $typeKey, string $form ): void
public function has( string $typeKey ): bool
public function all(): array
public function keyFor( Product $product ): ?string
public function for( Product $product ): ?PurchaseForm
```

`register()` throws `InvalidArgumentException` for an empty key or a class that doesn't extend `PurchaseForm`. Registering a key again replaces the form. The storefront registers the core forms only for keys nobody registered first, so a satellite's registration wins whether its provider boots before or after the storefront's.

## Writing a form class

Extend `PurchaseForm` and implement `props()`. Everything else has a working default:

| Method | Default | Override to |
| --- | --- | --- |
| `props( array $state ): array` | (abstract) | Return the form's own props, merged over the shared ones |
| `prepare( array $input ): array` | The input as sent | Fill in what a submission left out before it's validated |
| `rules( array $input ): array` | `quantity` is a whole number from 1 to the line limit | Add your fields' rules |
| `messages( array $input ): array` | The quantity messages | Add your messages |
| `attributes( array $input ): array` | None | Name your fields in messages |
| `readyToAdd( array $input ): void` | Nothing | Check what only the form can check; call `$this->fail( $field, $message )` to refuse |
| `lineVariantId( array $input ): ?int` | `null` | Return the variant a line is for |
| `lineOptions( array $input ): array` | `[]` | Return the line's options |
| `lines( array $input ): array` | One line for the product | Add several lines (a grouped form) |
| `blockedReason( array $state ): ?string` | Sold out, or no price | Say why the product can't be added now |
| `unitPrice( array $state ): ?Money` | The product's price | Price one unit, for the button's line price |
| `addedDetails( array $items ): ?string` | The variant's name | Text after the product name in the "Added" toast |
| `notifyVariant( array $state ): ?ProductVariant` | `null` | The sold-out variant a "Notify me" signup is for |

Inside the class, `$this->product()` is the product, `$this->key()` the registry key, and `$this->displayProduct()` a copy with what pricing and stock need already loaded.

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Forms\PurchaseForm;

class SubscriptionForm extends PurchaseForm
{
	public function props( array $state = [] ): array
	{
		return [
			'plans' => app( Plans::class )->forProduct( $this->product() ),
		];
	}

	public function rules( array $input = [] ): array
	{
		return [
			...parent::rules( $input ),
			'plan' => [ 'required', 'string', 'max:40' ],
		];
	}

	public function messages( array $input = [] ): array
	{
		return [
			...parent::messages( $input ),
			'plan.required' => __( 'Choose how often to receive it.' ),
		];
	}

	protected function readyToAdd( array $input ): void
	{
		if ( ! app( Plans::class )->offers( $this->product(), $input['plan'] ) ) {
			$this->fail( 'plan', __( 'That plan isn\'t available.' ) );
		}
	}

	protected function lineOptions( array $input ): array
	{
		return [ 'plan' => $input['plan'] ];
	}
}
```

Register it in your service provider's `boot()`:

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Registries\ProductFormRegistry;

public function boot(): void
{
	app( ProductFormRegistry::class )->register( 'subscription', SubscriptionForm::class );
}
```

## The props every form gets

`present()` builds the props: the shared ones below, then the form's own `props()` on top. They are typed as `StorefrontPurchaseFormBase` in `-core`; extend it for your own form's props.

| Prop | Meaning |
| --- | --- |
| `productId` | The product's id |
| `addUrl` | Where the form posts its fields (`product.add`) |
| `optionsUrl` | Where the form posts its state to redraw (`product.options`) |
| `showQuantity` | Whether to show the quantity field |
| `quantity`, `maxQuantity` | The starting quantity and the most one line may hold |
| `canAdd`, `blockedReason` | Whether the button works, and why not |
| `unitPrice` | One unit's price (`StorefrontMoney`), or `null` to hide the line price |
| `actions` | Client component keys for buttons beside "Add to cart". See [Product page](product-page.md#buttons-beside-add-to-cart). |
| `backInStock` | The "Notify me" signup that replaces the button on a sold-out product, or `null` |

`$state` is the page state from the query string: `variant` on the product page.

## Submitting and redrawing

**Adding to the cart.** The component posts its fields to `addUrl` with an Inertia visit. `AddToCartRequest` prepares and validates them with the form's `prepare()`, `rules()`, `messages()` and `attributes()`, then `lines()` turns them into cart lines. The response redirects back. On success the storefront follows `cart.after_add`: it opens the cart drawer (`drawer`, the default), queues an "Added to your cart" toast with the product name and `addedDetails()` (`toast`), or does neither (`none`). Errors come back in the page's `errors` prop: validation errors under their field, and a line the cart refused under that line's `field`. A hidden product, or one without a form, is a 404.

**Redrawing.** A form whose choices change what it shows (the options and variable forms) posts its state to `optionsUrl`. The answer is JSON in the same `{ component, props }` shape, built from `present( $state )`. The route accepts `options`, `selected`, `variant_id` and `changed`, and nothing else reaches `$state`.

## Registering the client half

Register the component before the storefront boots, in the entry that starts your Inertia app or in a module it imports first:

```tsx
import type { ComponentType } from 'react';
import { addAction } from '@artisanpack-ui/hooks-js';
import { HOOKS, type EcommerceStorefrontRegistries } from '@artisanpack-ui/ecommerce-storefront-core';
import { SubscriptionForm } from './SubscriptionForm';

addAction(HOOKS.register, (registries: EcommerceStorefrontRegistries<ComponentType<any>>) => {
  registries.productForms.register('subscription', SubscriptionForm);
});
```

The component receives the form's props. To replace the drawing of a core form, register your component under its key (`simple`, `variable`, …) and keep the server half.

## Related

- [Product page](product-page.md): the rest of the product page.
- [Client hooks](client-hooks.md): `HOOKS.register` and the other client registries.
- [PHP API reference](../reference/php-api.md)
