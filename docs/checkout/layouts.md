---
title: Layouts
menu_order: 10
meta_description: The multi-step and single-page checkout layouts, the store settings that choose them, the terms checkbox, and adding a checkout step.
---

# Layouts

The checkout comes in two layouts, drawn by the React and Vue packages from the same props. Each step is a card: a finished step collapses to what it chose with "Edit", the open step shows its form, and the steps still to come have muted titles. The order summary (the lines with thumbnails and quantities, then the totals) sits beside the steps on wide screens, and is a "Show order summary" bar on phones.

| Layout | Value | What the shopper sees |
| --- | --- | --- |
| Multi-step | `multi_step` (default) | A progress bar ("Step 2 of 5 · Address" on phones), then every step: finished, open, or still to come. |
| Single page | `single_page` | Every section at once. Sections after an unfinished step are disabled and say why. |

The page's `layout` prop says which one to draw, and `progress` is the open step's number for the progress bar.

## The steps

| Step | What it holds |
| --- | --- |
| Contact | For a guest, "Have an account? Sign in for faster checkout." with a "Sign in" button (or, when the store needs an account to pay, "Sign in" and "Create an account"). Then the email ("We'll send your receipt and shipping updates here.") and "Email me news and offers", unchecked. |
| Address | "Ship to" and the address form, then "Billing address is the same as shipping" (checked; unchecked shows "Bill to" and a second form). A cart that doesn't ship asks for the billing address only. A signed-in shopper with saved addresses picks one, or "Use a new address", and can save a new one to their address book. |
| Shipping | "Shipping to" the address on one line, with "Change address". Then the rates as radio cards: the name and delivery estimate, with the price (or "Free") at the end. A chosen rate is applied at once (`checkout.shipping-rate`), so the summary's totals follow it. |
| Review | The optional order note with a character count, "Create an account with this email" for guests when the store offers it (see [Account creation](account-creation.md)), the terms checkbox, and "Continue to payment". Once done, its summary reads, for example, "Terms accepted · Account will be created". |
| Payment | The gateways as radio cards; the chosen card opens around the gateway's payment driver (see [Payment drivers](payment-drivers.md#the-gateway-cards)). A free order, or one whose payment is already confirmed, is placed with "Place order". |

Every "Continue" is its step's one primary button. A failed step lists its problems in an error summary above the steps, each linked to its field, with names from the `errorLabels` prop, and each field shows its own error.

The address form follows the chosen country's format: its fields, their order and labels, the regions to pick from and the postcode pattern. The page has the forms for the countries already chosen, and asks the JSON `address-format` route (`?country=FR`) when the shopper picks another.

## Choosing the layout

`Support\CheckoutLayout::current()` reads the engine setting `storefront.checkout_layout`. When no value is stored, it falls back to this package's config `checkout.layout`:

```php
// config/artisanpack/ecommerce-storefront-inertia.php
'checkout' => [
	'layout'    => 'single_page',
	'terms_url' => null,
],
```

The storefront adds `storefront.checkout_layout` to the engine's "Checkout" settings group, so store owners can change it on the admin's settings screen ("Checkout layout"). Any value other than `single_page` means multi-step.

### The Checkout Steps block

With `artisanpack-ui/visual-editor` installed, the `artisanpack-commerce/checkout-steps` block renders the checkout. Its **Layout** setting is "Store setting" (follow `storefront.checkout_layout`), "Multi-step" or "Single page". A layout chosen on the block wins over the store setting for that block: the block's props carry the resolved `layout` and the `layoutOverride` (`CheckoutLayout::resolve( $override )`), and on the checkout page the client draws the checkout in that layout. See [Blocks](../visual-editor/blocks.md).

## Terms and conditions

Set a terms page and the review step shows a required "I accept the terms and conditions" checkbox, with "terms and conditions" linking to the page in a new tab (`review.termsUrl`). It is checked when the shopper presses "Continue to payment", before they pay. Without it, the review step stays open with "Accept the terms and conditions to place your order." on `accept_terms`.

The page comes from the engine setting `storefront.terms_url` ("Terms and conditions page" in the admin's Checkout settings), falling back to the config `checkout.terms_url`. It must be an `http(s)` URL or a path on this site (`/terms`). Anything else, including `//host`, is ignored, and no checkbox is shown. `null` or blank shows no checkbox.

## Adding a step

A step has two halves that share one key, like the other extension points:

- **The server half** is an entry in the `ap.ecommerceStorefrontInertia.checkout.steps` filter, with an optional check that the step is done.
- **The client half** is a React or Vue component, registered under the entry's `component` key in the `checkoutSteps` client registry. It draws the step's form.

### The server entry

The filter receives the steps (key => definition) and the cart:

```php
use App\Support\AgeChecks;
use ArtisanPackUI\Ecommerce\Models\Cart;

addFilter( 'ap.ecommerceStorefrontInertia.checkout.steps', function ( array $steps, Cart $cart ): array {
	$steps['age-check'] = [
		'label'     => __( 'Date of birth' ),
		'component' => 'age-check',
		'before'    => 'review',
		'complete'  => fn ( Cart $cart ): bool => AgeChecks::passed( $cart ),
	];

	return $steps;
} );
```

| Key | Meaning |
| --- | --- |
| Array key | The step key. Lower-case letters, numbers, `-` and `_`, up to 64 characters, starting with a letter or number. It is also the `?step=` value. |
| `label` | The step's heading. Required. |
| `component` | The `checkoutSteps` client registry key. Required. |
| `before` | `address`, `shipping`, `review` (default) or `payment`. When the cart doesn't ship, `shipping` means review. |
| `complete` | Optional. A callable that takes the cart and returns whether the step is done, checked on the server. |

Rules:

- The core steps are `contact`, `address`, `shipping` (only for carts that ship), `review` and `payment`, in that order. They can't be removed, relabeled or reordered. Changes to them are ignored.
- Added steps before the same core step keep the order they were added in.
- An entry without a label or component, with an invalid key, or with a `complete` that isn't callable, is ignored.

### Done, checked on the server

There are two ways a step counts as done:

- **With a `complete` callable,** the checkout asks the callable, on the server, whether the step is done. Save what the step collects through a route of your own, and the step is done as soon as the callable agrees.
- **Without one,** the client reports the step done by posting to the step's `completeUrl` (route `checkout.step`). The checkout ignores that for a step the shopper can't reach yet. That post comes from the browser, so use it only for steps that don't need to hold the shopper back.

Just before the order is placed, every added step is checked again: one that isn't done stops the order with "Finish the steps above before placing your order."

A route of your own that saves the answer on the cart's `meta`, then sends the shopper back to the checkout. With no `step` in the URL, the checkout opens the first step still to do, which is the next one now that `complete` agrees:

```php
// app/Http/Controllers/AgeCheckController.php
namespace App\Http\Controllers;

use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AgeCheckController
{
	public function __invoke( Request $request, StorefrontCart $carts ): RedirectResponse
	{
		$request->validate( [
			'date_of_birth' => [ 'required', 'date', 'before_or_equal:' . now()->subYears( 18 )->toDateString() ],
		], [
			'date_of_birth.before_or_equal' => __( 'You must be 18 or older to buy these products.' ),
		] );

		$cart = $carts->current();

		if ( null !== $cart ) {
			$cart->meta = [ ...(array) ( $cart->meta ?? [] ), 'age_verified_at' => Carbon::now()->toIso8601String() ];
			$cart->save();
		}

		return redirect()->to( StorefrontRoutes::url( 'checkout' ) );
	}
}
```

Register the route with the storefront's middleware, so it shares the shopper's session and cart:

```php
// routes/web.php
use App\Http\Controllers\AgeCheckController;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontRoutes;
use Illuminate\Support\Facades\Route;

Route::post( 'shop/checkout/age-check', AgeCheckController::class )
	->middleware( StorefrontRoutes::middleware() )
	->name( 'age-check' );
```

The step's `complete` callable reads the same meta:

```php
'complete' => fn ( Cart $cart ): bool => ! empty( ( (array) ( $cart->meta ?? [] ) )['age_verified_at'] ),
```

### The client component

Register the component under the step's `component` key when the storefront boots. The component gets the step (`StorefrontCheckoutStep` in `-core`), with its `key`, `label` and `completeUrl`:

```tsx
import type { ComponentType } from 'react';
import { addAction } from '@artisanpack-ui/hooks-js';
import { HOOKS, type EcommerceStorefrontRegistries } from '@artisanpack-ui/ecommerce-storefront-core';
import { AgeCheckStep } from './AgeCheckStep';

addAction(HOOKS.register, (registries: EcommerceStorefrontRegistries<ComponentType<any>>) => {
  registries.checkoutSteps.register('age-check', AgeCheckStep);
});
```

The age check's form posts `date_of_birth` to your route. A step with no `complete` callable posts to `completeUrl` instead:

```ts
import { router } from '@inertiajs/react'; // or '@inertiajs/vue3'

router.post(step.completeUrl, {}, { preserveScroll: true });
```

Either way the checkout redirects back on the next step. See [Extending](../extending.md) for the client hooks and the props each registry's components receive.

To hold back orders placed outside this checkout too (through the REST API, say), also refuse the engine's checkout states through `ap.ecommerce.checkout.canTransitionTo`. The checkout shows that refusal as an error. The engine's checkout states are described in its [documentation](https://docs.artisanpackui.dev/ecommerce/home).
