---
title: Cart Sections
menu_order: 50
meta_description: Add, replace or remove the sections below the storefront cart, such as cross-sells or a gift message, with a React or Vue component.
---

# Cart Sections

Below the lines and totals, the cart page shows its sections, in position order. By default that is the cart's cross-sells. A section has two halves that share a component key:

- **The server half** is an entry in the `ap.ecommerceStorefrontInertia.cart.sections` filter: `key => [ 'component', 'position', 'params' ]`.
- **The client half** is a React or Vue component, registered under the component key in the `cartSections` client registry.

The cart page sends them as `sections`, a list of `{ key, component, props }` (`StorefrontCartSection` in `-core`), where `props` are the entry's `params`. `ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\CartPagePresenter` builds them.

## Default section

| Key | Component | Position | Params |
| --- | --- | --- | --- |
| `cross-sells` | `related-products` | 10 | `type: cross_sell` |

A `related-products` section with the `cross_sell` type fills from the deferred `relatedProducts` prop (group `related`), keyed by section key: the cross-sells of the products in the cart. Its `params` may also set `limit`, `heading` and `columns`. The React and Vue storefronts register the `related-products` component.

The Cart Contents block can turn cross-sells off (`showCrossSells`). Then the `cross-sells` key is dropped, even if a filter adds it back.

## Adding a section

The filter receives the sections and the shopper's cart (an engine `Cart`, or `null` when there is none):

```php
use ArtisanPackUI\Ecommerce\Models\Cart;

addFilter( 'ap.ecommerceStorefrontInertia.cart.sections', function ( array $sections, ?Cart $cart ): array {
	if ( null === $cart ) {
		return $sections;
	}

	$sections['gift-message'] = [
		'component' => 'gift-message',
		'position'  => 5,
		'params'    => [
			'message' => $cart->meta['gift_message'] ?? '',
			'saveUrl' => route( 'gifts.cart.message' ),
		],
	];

	return $sections;
} );
```

```tsx
import type { ComponentType } from 'react';
import { addAction } from '@artisanpack-ui/hooks-js';
import { HOOKS, type EcommerceStorefrontRegistries } from '@artisanpack-ui/ecommerce-storefront-core';
import { GiftMessage } from './GiftMessage';

addAction(HOOKS.register, (registries: EcommerceStorefrontRegistries<ComponentType<any>>) => {
  registries.cartSections.register('gift-message', GiftMessage);
});
```

- **Keys are strings and need a component.** An entry without a non-empty `component` is dropped. `position` defaults to 100.
- **`params` must be plain values.** Anything that isn't a scalar, `null` or an array of them is dropped before it reaches the browser.
- **The cart page is private.** It's never indexed or cached, so a section may show the shopper's own data. Still send only what the section draws.

## Writing back

A section that changes the cart posts to your own route. Put the route behind the `web` middleware, since the shopper's cart is found through the session, change only the cart `StorefrontCart` gives you, and end with a redirect back. Inertia then reloads the cart page's props, so the totals and every section show the new state. Queue a toast with `ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts` to say what happened:

```php
use ArtisanPackUI\EcommerceStorefrontInertia\Support\StorefrontCart;
use ArtisanPackUI\EcommerceStorefrontInertia\Support\Toasts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class GiftMessageController
{
	public function update( Request $request ): RedirectResponse
	{
		$validated = $request->validate( [ 'message' => [ 'nullable', 'string', 'max:300' ] ] );
		$cart      = app( StorefrontCart::class )->current();

		if ( null !== $cart ) {
			$cart->meta = [ ...( $cart->meta ?? [] ), 'gift_message' => (string) ( $validated['message'] ?? '' ) ];
			$cart->save();

			Toasts::success( __( 'Gift message saved.' ) );
		}

		return back( 303 );
	}
}
```

## Replacing or removing a section

Unset `cross-sells` to remove the cross-sells. To replace only the drawing, keep the server entry and register your own component under `related-products` in the `cartSections` registry.

## Related

- [Product page](product-page.md): the product page's sections work the same way.
- [Client hooks](client-hooks.md): `HOOKS.register` and the other client registries.
- [Cart](../usage/cart.md): what the shopper sees on the cart page.
- [Hooks reference](../reference/hooks.md)
