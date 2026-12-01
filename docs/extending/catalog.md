---
title: Catalog and Product Cards
menu_order: 20
meta_description: Add badges and buttons to the storefront's product cards, and change the catalog's sort options and filter groups.
---

# Catalog and Product Cards

The catalog, category, tag and search pages list products as product cards, with sort options and a set of filter groups. Product cards also appear in product grids, related products and the cart's cross-sells. Three filters change them.

## Product cards

`ArtisanPackUI\EcommerceStorefrontInertia\Inertia\Presenters\ProductCardPresenter` builds every card. Before it does, the card's fields go through `ap.ecommerceStorefrontInertia.catalog.productCard`, with the product as the second argument. The fields have the Livewire card's shape and keys, so a filter written for `ecommerce-storefront-livewire` ports as it is:

| Field | Type | Notes |
| --- | --- | --- |
| `id` | `int` | |
| `name` | `string` | |
| `url` | `string\|null` | The product page. Unsafe URLs are refused. |
| `image` | `array\|null` | `url`, `srcset`, `alt`, `width`, `height`. Unsafe image URLs are refused. |
| `category` | `string\|null` | The first category's name |
| `price` | `DisplayPrice\|null` | The engine's display price |
| `stock` | `StockStatus` | The engine's stock status |
| `rating` | `int\|float` | The average rating |
| `reviews` | `int` | The review count |
| `reviews_url` | `string\|null` | |
| `quick_add` | `bool` | Offer "Add to cart" on the card |
| `badges` | `string[]` | Extra labels on the image |
| `actions` | `string[]` | Client component keys from the `productCardActions` registry |
| `heading_level` | `int` | The name's heading level, 2 to 6 |

A value of the wrong type keeps the default. Empty badges are dropped, and so are action keys that don't start with a letter or number or that contain anything but letters, numbers, `.`, `_` and `-`.

### Badges

```php
use ArtisanPackUI\Ecommerce\Models\Product;

addFilter( 'ap.ecommerceStorefrontInertia.catalog.productCard', function ( array $card, Product $product ): array {
	if ( true === (bool) $product->is_featured ) {
		$card['badges'][] = __( 'Staff pick' );
	}

	return $card;
} );
```

### Card actions

Card actions are buttons on the card's image, such as a wishlist heart. Name the key on the server, and register the component under it in the `productCardActions` client registry:

```php
use ArtisanPackUI\Ecommerce\Models\Product;

addFilter( 'ap.ecommerceStorefrontInertia.catalog.productCard', function ( array $card, Product $product ): array {
	$card['actions'][] = 'wishlist-heart';

	return $card;
} );
```

```tsx
import type { ComponentType } from 'react';
import { addAction } from '@artisanpack-ui/hooks-js';
import { HOOKS, type EcommerceStorefrontRegistries } from '@artisanpack-ui/ecommerce-storefront-core';
import { WishlistHeart } from './WishlistHeart';

addAction(HOOKS.register, (registries: EcommerceStorefrontRegistries<ComponentType<any>>) => {
  registries.productCardActions.register('wishlist-heart', WishlistHeart);
});
```

Each action component gets the card (`StorefrontProductCard` in `-core`). The Livewire card's `actions` took view names; here they are client component keys.

### What the card sends

After the filter, the card is sent as a `StorefrontProductCard`: the price, stock and rating presented for display, the image's intrinsic size, and a call to action, `cta`:

| `cta` | When |
| --- | --- |
| `add` | `quick_add` is on: an in-stock simple product with a price |
| `options` | A product that needs choices first: a "Choose options" link to its page |
| `sold_out` | The product can't be bought |
| `null` | No call to action (or the listing doesn't offer one) |

## Sort options

The catalog's sort options run through `ap.ecommerceStorefrontInertia.catalog.sorts`, a map of sort key to label:

| Key | Label |
| --- | --- |
| `newest` | Newest |
| `price` | Price: low to high |
| `-price` | Price: high to low |
| `popularity` | Most popular |
| `rating` | Top rated |
| `name` | Name |

```php
addFilter( 'ap.ecommerceStorefrontInertia.catalog.sorts', function ( array $sorts ): array {
	unset( $sorts['popularity'] );

	$sorts['position'] = __( 'Recommended' );

	return $sorts;
} );
```

Keys must be sorts the engine's `ArtisanPackUI\Ecommerce\Catalog\CatalogQuery` knows (`CatalogQuery::SORTS`). `relevance` is left out, because it needs a search term; the search page offers it on its own. If nothing valid is left, the defaults are used.

## Filter groups

The catalog's filter groups (a sidebar on desktop, a drawer on mobile) run through `ap.ecommerceStorefrontInertia.catalog.filters`. It receives the groups keyed by name and a context array with the listing's scope: `category`, `tag` and `featured`.

| Key | Type | Filters by |
| --- | --- | --- |
| `category` | `category` | The category tree |
| `tag` | `tag` | A tag (left out on a tag page) |
| `price` | `price` | A price range |
| `attributes` | `attributes` | Attribute values, one group per attribute |
| `in_stock` | `toggle` | In stock only |
| `on_sale` | `toggle` | On sale |
| `rating` | `rating` | A minimum rating |

- **Remove a group** by unsetting its key.
- **Relabel a core group** by setting its `label`. Core groups keep their type; only the label (and `only`) can change.
- **Restrict the attribute groups** with `attributes.only`, a list of attribute keys. The `catalog.filter_attributes` config key sets the same list.
- **Add a group** with a new key:

```php
use ArtisanPackUI\Ecommerce\Catalog\CatalogQuery;

addFilter( 'ap.ecommerceStorefrontInertia.catalog.filters', function ( array $filters, array $context ): array {
	unset( $filters['rating'] );

	$filters['material'] = [
		'type'    => 'options',
		'label'   => __( 'Material' ),
		'options' => [
			'wool'  => __( 'Wool' ),
			'linen' => __( 'Linen' ),
		],
		'apply'   => fn ( CatalogQuery $query, array $values ) => $query->withAttribute( 'material', $values ),
	];

	return $filters;
} );
```

A custom group needs:

| Key | Value |
| --- | --- |
| The group key | 1 to 60 letters, numbers, `_` and `-` |
| `type` | `options` (pick one or more values) or `toggle` (on or off) |
| `label` | A string |
| `apply` | A callable that narrows the query: `( CatalogQuery $query, array\|true $values )`. An `options` group gets the chosen values; a `toggle` gets `true`. |
| `options` | For `options`: value => label, or value => `[ 'label' => …, 'count' => … ]` to show a count |

A malformed group, or an `options` group with no options, is dropped. A custom group's value is in the query string as `f[{key}]`, so a filtered listing can be shared. Values the group doesn't offer are ignored.

Facet counts for the core groups come from the engine. A group's own counts ignore its own selection, and options with no results are disabled rather than hidden unless they are selected.

## Related

- [Product page](product-page.md): sections and buttons on the product page.
- [Client hooks](client-hooks.md): the `productCardActions` registry.
- [Hooks reference](../reference/hooks.md)
