---
title: Navigation
menu_order: 10
meta_description: Change the storefront header's navigation, the footer's link columns and the header's action slots, such as a wishlist button.
---

# Navigation

The storefront layout draws a header with the store navigation and a row of action slots, and a footer with link columns. All three come from the server in the shared `ecommerceStorefront` prop, built by `ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\LayoutPresenter`:

| Key | What it is | Typed in `-core` as |
| --- | --- | --- |
| `navigation` | The header's store navigation | `StorefrontNavLink[]` |
| `footer` | The footer's link columns | `StorefrontFooterColumn[]` |
| `headerActions` | The header's action slots | `StorefrontHeaderAction[]` |

Each one runs through a filter, so a satellite or host changes it from PHP.

## Header navigation

By default the header lists "Shop all" (the catalog), then the first `storefront.nav_categories` top-level categories (3 by default). The link for the page the shopper is on is `current`: the catalog, or a category or anything under it.

Change the list with `ap.ecommerceStorefrontInertia.layout.navigation`. It receives a list of links, each with a `label`, a `url` and a `current` flag:

```php
addFilter( 'ap.ecommerceStorefrontInertia.layout.navigation', function ( array $links ): array {
	$links[] = [
		'label'   => __( 'Journal' ),
		'url'     => url( '/journal' ),
		'current' => request()->is( 'journal*' ),
	];

	return $links;
} );
```

Links without a label or URL, and links with an unsafe URL (`javascript:`, `data:` and other schemes the design system's safe-URL check refuses), are dropped. `current` is `true` only when you set it to `true`.

## Footer links

The footer has three columns by default, keyed `shop`, `help` and `account`:

| Key | Title | Links |
| --- | --- | --- |
| `shop` | Shop | "All products", then the same categories as the header |
| `help` | Help | "Find an order" (the guest order lookup) |
| `account` | Account | "Sign in" or "Account", then "Orders" and "Addresses" |

Change them with `ap.ecommerceStorefrontInertia.layout.footerLinks`. It receives the columns keyed by name, each with a `title` and a list of `links` (`label` and `url`):

```php
addFilter( 'ap.ecommerceStorefrontInertia.layout.footerLinks', function ( array $columns ): array {
	$columns['help']['links'][] = [ 'label' => __( 'Shipping & returns' ), 'url' => url( '/shipping' ) ];

	$columns['company'] = [
		'title' => __( 'Company' ),
		'links' => [
			[ 'label' => __( 'About us' ), 'url' => url( '/about' ) ],
		],
	];

	return $columns;
} );
```

A column needs a string key and a non-empty title. Links are cleaned the same way as the header's, a built-in link whose route isn't registered is left out, and a column with no links left is dropped. The prop sends the columns as a list, each with its `key`.

## Header actions

The header's action slots are, in order, `currency` (the currency switcher), `account` (the account link) and `cart` (the cart button). A satellite adds its own, such as a wishlist button.

Each slot has two halves that share a key:

- **The server half** is an entry in the `ap.ecommerceStorefrontInertia.header.actions` filter: a slot key mapped to a client component key.
- **The client half** is a React or Vue component, registered under that component key in the `headerActions` client registry.

```php
addFilter( 'ap.ecommerceStorefrontInertia.header.actions', function ( array $actions ): array {
	// Put the wishlist before the cart.
	$cart = $actions['cart'] ?? null;

	unset( $actions['cart'] );

	$actions['wishlist'] = 'wishlist';

	if ( null !== $cart ) {
		$actions['cart'] = $cart;
	}

	return $actions;
} );
```

The prop sends them in order as `{ key, component }`. A component key must start with a letter or number and contain only letters, numbers, `.`, `_` and `-`; anything else is dropped. Unset a key to remove a slot, such as `currency` on a single-currency store. `LayoutPresenter::HEADER_ACTIONS` holds the defaults.

Register the component before the storefront boots:

```tsx
import type { ComponentType } from 'react';
import { addAction } from '@artisanpack-ui/hooks-js';
import { HOOKS, type EcommerceStorefrontRegistries } from '@artisanpack-ui/ecommerce-storefront-core';
import { WishlistButton } from './WishlistButton';

addAction(HOOKS.register, (registries: EcommerceStorefrontRegistries<ComponentType<any>>) => {
  registries.headerActions.register('wishlist', WishlistButton);
});
```

The header renders each slot's component with no data of its own. If your button needs data, such as a count, add it to the shared props with the `ap.ecommerceStorefrontInertia.sharedProps` filter and read it from the page props. See [Shared props](../frontend/shared-props.md).

> **Note:** The Livewire storefront's `header.actions` filter took Blade view names and `Htmlable`s. Here the values are client component keys; a view name or object has no meaning to the React or Vue header and is dropped.

## Related

- [Client hooks](client-hooks.md): `HOOKS.register` and the other client registries.
- [Shared props](../frontend/shared-props.md): everything the layout receives.
- [Hooks reference](../reference/hooks.md)
